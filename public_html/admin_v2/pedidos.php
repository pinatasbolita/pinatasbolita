<?php
if (empty($_SESSION['csrf_pedidos'])) {
    $_SESSION['csrf_pedidos'] = bin2hex(random_bytes(32));
}
$csrf_pedidos = $_SESSION['csrf_pedidos'];

$accion_vista = trim($_GET['accion'] ?? '');
$es_vista_nuevo = ($accion_vista === 'nuevo');
$vista_activa = (($_GET['vista'] ?? 'pedidos') === 'demanda') ? 'demanda' : 'pedidos';

// ─── Filtros (vista Pedidos) ───────────────────────────────
$buscar     = trim($_GET['buscar'] ?? '');
$estado_f   = trim($_GET['estado'] ?? '');
$origen_f   = trim($_GET['origen'] ?? '');
$cliente_f  = intval($_GET['cliente_id'] ?? 0);

// ─── Filtros (vista Demanda por personaje) ─────────────────
$dem_buscar        = trim($_GET['dem_buscar'] ?? '');
$dem_solo_faltante = isset($_GET['dem_todos']) ? false : true;

// ─── KPIs globales de Pedidos ──────────────────────────────
$kpi_ped = [
    'pendientes' => 0,
    'parciales'  => 0,
    'piezas_pen' => 0,
    'completados'=> 0,
];
$r_kpi = $conexion->query("
    SELECT
        SUM(CASE WHEN estado = 'pendiente'  THEN 1 ELSE 0 END) AS pendientes,
        SUM(CASE WHEN estado = 'parcial'    THEN 1 ELSE 0 END) AS parciales,
        SUM(CASE WHEN estado IN ('pendiente','parcial') THEN total_pendientes ELSE 0 END) AS piezas_pen,
        SUM(CASE WHEN estado = 'completado' THEN 1 ELSE 0 END) AS completados
    FROM pedidos
    WHERE deleted_at IS NULL
");
if ($r_kpi) {
    $row_k = $r_kpi->fetch_assoc();
    $kpi_ped['pendientes']  = intval($row_k['pendientes'] ?? 0);
    $kpi_ped['parciales']   = intval($row_k['parciales'] ?? 0);
    $kpi_ped['piezas_pen']  = intval($row_k['piezas_pen'] ?? 0);
    $kpi_ped['completados'] = intval($row_k['completados'] ?? 0);
}

// ─── Catálogos para filtros y captura ──────────────────────
$clientes_arr = [];
$r_cli = $conexion->query("SELECT id, nombre_negocio, contacto FROM clientes WHERE deleted_at IS NULL ORDER BY nombre_negocio ASC");
if ($r_cli) {
    while ($c = $r_cli->fetch_assoc()) $clientes_arr[] = $c;
}

$productos_arr = [];
$r_prod = $conexion->query("SELECT id, nombre, codigo_interno, cantidad_disponible FROM productos WHERE deleted_at IS NULL ORDER BY nombre ASC");
if ($r_prod) {
    while ($pr = $r_prod->fetch_assoc()) $productos_arr[] = $pr;
}

$origen_labels = [
    'manual'    => 'Manual',
    'wa_texto'  => 'WhatsApp Texto',
    'wa_imagen' => 'WhatsApp Imagen',
    'web'       => 'Sitio Web',
];

$estado_badges = [
    'pendiente'  => 'bg-amber-100 text-amber-800',
    'parcial'    => 'pb-badge-turquoise',
    'completado' => 'bg-emerald-100 text-emerald-800',
    'cancelado'  => 'bg-slate-100 text-slate-500',
];

// ─── Datos según vista activa ──────────────────────────────
$pedidos_res = null;
$total_pedidos_mostrados = 0;
$stmt_list = null;

$demanda_filas = [];
$kpi_dem = [
    'modelos_faltante' => 0,
    'piezas_faltantes' => 0,
    'piezas_en_prod'   => 0,
    'demanda_total'    => 0,
];

if (!$es_vista_nuevo) {
    if ($vista_activa === 'pedidos') {
        $where  = ["p.deleted_at IS NULL"];
        $params = [];
        $types  = "";

        if ($buscar !== '') {
            $where[] = "(p.folio_pedido LIKE ? OR c.nombre_negocio LIKE ? OR c.contacto LIKE ?)";
            $like = '%' . $buscar . '%';
            $params[] = $like; $params[] = $like; $params[] = $like;
            $types .= "sss";
        }
        if (in_array($estado_f, ['pendiente', 'parcial', 'completado', 'cancelado'], true)) {
            $where[] = "p.estado = ?";
            $params[] = $estado_f;
            $types .= "s";
        }
        if (in_array($origen_f, ['wa_texto', 'wa_imagen', 'web', 'manual'], true)) {
            $where[] = "p.origen = ?";
            $params[] = $origen_f;
            $types .= "s";
        }
        if ($cliente_f > 0) {
            $where[] = "p.cliente_id = ?";
            $params[] = $cliente_f;
            $types .= "i";
        }

        $sql_list = "
            SELECT p.id, p.folio_pedido, p.cliente_id, p.fecha_pedido, p.origen, p.estado,
                   p.total_piezas, p.total_entregadas, p.total_pendientes, p.notas,
                   c.nombre_negocio, c.contacto
            FROM pedidos p
            LEFT JOIN clientes c ON p.cliente_id = c.id
            WHERE " . implode(" AND ", $where) . "
            ORDER BY FIELD(p.estado, 'pendiente', 'parcial', 'completado', 'cancelado'), p.fecha_pedido DESC
            LIMIT 150
        ";

        $stmt_list = $conexion->prepare($sql_list);
        if (!empty($params)) {
            $stmt_list->bind_param($types, ...$params);
        }
        $stmt_list->execute();
        $pedidos_res = $stmt_list->get_result();
        $total_pedidos_mostrados = $pedidos_res->num_rows;
    } else {
        $sql_dem = "
            SELECT
                pr.id AS producto_id,
                pr.nombre AS producto_nombre,
                pr.codigo_interno,
                GREATEST(0, COALESCE(pr.cantidad_disponible, 0)) AS stock_actual,
                COALESCE(SUM(pd.cantidad_pendiente), 0) AS demanda_pedidos,
                COUNT(DISTINCT pd.pedido_id) AS num_pedidos,
                COALESCE((
                    SELECT SUM(pa.cantidad)
                    FROM produccion_asignaciones pa
                    WHERE pa.producto_id = pr.id
                      AND pa.estatus IN ('Pendiente', 'En Proceso')
                      AND pa.deleted_at IS NULL
                ), 0) AS en_produccion
            FROM pedido_detalle pd
            JOIN pedidos p ON pd.pedido_id = p.id
            JOIN productos pr ON pd.producto_id = pr.id
            WHERE p.estado IN ('pendiente', 'parcial')
              AND p.deleted_at IS NULL
              AND pd.cantidad_pendiente > 0
            GROUP BY pr.id, pr.nombre, pr.codigo_interno, pr.cantidad_disponible
            HAVING demanda_pedidos > 0
            ORDER BY pr.nombre ASC
        ";
        $r_dem = $conexion->query($sql_dem);
        $todas_dem = [];
        if ($r_dem) {
            while ($d = $r_dem->fetch_assoc()) {
                $dem_p   = max(0, intval($d['demanda_pedidos']));
                $stock_a = max(0, intval($d['stock_actual']));
                $en_pr   = max(0, intval($d['en_produccion']));
                $falt_n  = max(0, $dem_p - $stock_a - $en_pr);

                $kpi_dem['demanda_total']  += $dem_p;
                $kpi_dem['piezas_en_prod'] += $en_pr;
                $kpi_dem['piezas_faltantes'] += $falt_n;
                if ($falt_n > 0) {
                    $kpi_dem['modelos_faltante']++;
                }

                $d['demanda_pedidos'] = $dem_p;
                $d['stock_actual']    = $stock_a;
                $d['en_produccion']   = $en_pr;
                $d['faltante_neto']   = $falt_n;
                $d['num_pedidos']     = intval($d['num_pedidos']);
                $todas_dem[] = $d;
            }
        }

        usort($todas_dem, function ($a, $b) {
            if ($a['faltante_neto'] !== $b['faltante_neto']) {
                return $b['faltante_neto'] <=> $a['faltante_neto'];
            }
            return strcasecmp($a['producto_nombre'], $b['producto_nombre']);
        });

        foreach ($todas_dem as $d) {
            if ($dem_solo_faltante && $d['faltante_neto'] <= 0) {
                continue;
            }
            if ($dem_buscar !== '') {
                $q = mb_strtolower($dem_buscar, 'UTF-8');
                $n = mb_strtolower((string)$d['producto_nombre'], 'UTF-8');
                $c = mb_strtolower((string)$d['codigo_interno'], 'UTF-8');
                if (mb_strpos($n, $q) === false && mb_strpos($c, $q) === false) {
                    continue;
                }
            }
            $demanda_filas[] = $d;
        }
    }
}
?>

<?php if (!empty($_GET['ok'])): ?>
    <div class="mb-4 px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-semibold flex items-center justify-between">
        <span>
            <i class="fa-solid fa-circle-check mr-2"></i>
            <?php if ($_GET['ok'] === 'creado'): ?>
                Pedido <strong><?= htmlspecialchars($_GET['folio'] ?? '') ?></strong> registrado correctamente.
            <?php elseif ($_GET['ok'] === 'cancelado'): ?>
                Pedido cancelado correctamente (el historial se conserva).
            <?php else: ?>
                Operación realizada correctamente.
            <?php endif; ?>
        </span>
        <a href="index.php?modulo=pedidos" class="text-emerald-700 hover:underline text-xs font-bold">Cerrar</a>
    </div>
<?php endif; ?>

<?php if (!empty($_GET['error'])): ?>
    <div class="mb-4 px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-semibold">
        <i class="fa-solid fa-triangle-exclamation mr-2"></i>
        No se pudo completar la operación (<?= htmlspecialchars($_GET['error']) ?>). Verifica los datos e intenta de nuevo.
    </div>
<?php endif; ?>

<?php if ($es_vista_nuevo): ?>
<!-- ══ PÁGINA DEDICADA: CAPTURA DE NUEVO PEDIDO ══════════════════════════════════════════════ -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
    <div>
        <h2 class="text-xl font-black text-slate-900">Nuevo Pedido</h2>
        <p class="text-xs text-slate-500">Captura rápida por texto o PDF, revisa los personajes y guarda sin perder controles de vista</p>
    </div>
    <a href="index.php?modulo=pedidos"
       class="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 font-bold text-xs transition">
        <i class="fa-solid fa-arrow-left"></i> Volver a Pedidos
    </a>
</div>

<form method="POST" action="pedidos_acciones.php" onsubmit="return validarEnvioPedido()" class="space-y-5">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_pedidos) ?>">
    <input type="hidden" name="accion" value="crear_pedido">

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        <!-- Columna izquierda: Datos del pedido + Texto/PDF -->
        <div class="lg:col-span-5 space-y-4">
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-3.5">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Cliente *</label>
                        <select name="cliente_id" required class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm bg-white focus:outline-none focus:border-slate-400">
                            <option value="">-- Selecciona un cliente --</option>
                            <?php foreach ($clientes_arr as $c): ?>
                                <option value="<?= intval($c['id']) ?>">
                                    <?= htmlspecialchars($c['nombre_negocio'] ?: $c['contacto']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Origen</label>
                        <select id="nuevo-pedido-origen" name="origen" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm bg-white focus:outline-none focus:border-slate-400">
                            <option value="wa_texto">WhatsApp Texto</option>
                            <option value="manual">Manual</option>
                            <option value="wa_imagen">WhatsApp Imagen</option>
                            <option value="web">Sitio Web</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Notas (opcional)</label>
                        <textarea name="notas" rows="2" placeholder="Fecha de entrega deseada, observaciones de envío..."
                                  class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs focus:outline-none focus:border-slate-400"></textarea>
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <span class="text-xs font-black uppercase tracking-wider pb-title">
                            <i class="fa-solid fa-wand-magic-sparkles mr-1"></i> Texto o PDF
                        </span>
                        <p class="text-[11px] text-slate-500">Pega lista de WhatsApp o sube PDF con texto.</p>
                    </div>
                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200 text-xs font-bold text-slate-700 cursor-pointer transition">
                        <i class="fa-solid fa-file-pdf text-rose-600"></i>
                        <span>Subir PDF</span>
                        <input type="file" id="input-pdf-pedido" accept="application/pdf,.pdf" class="hidden" onchange="procesarPDFPedido(this)">
                    </label>
                </div>

                <textarea id="texto-pedido-crudo" rows="4"
                          placeholder="Ejemplo:&#10;Cinnamoroll 2&#10;Harry Potter 3&#10;2x Elsa"
                          class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs bg-slate-50/50 focus:bg-white focus:outline-none focus:border-slate-400"></textarea>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <button type="button" onclick="limpiarParserTexto()" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-600 transition">
                        Limpiar
                    </button>
                    <button type="button" onclick="analizarTextoPedido()" class="pb-btn-primary px-4 py-1.5 rounded-xl text-xs font-bold shadow-sm">
                        <i class="fa-solid fa-magnifying-glass-chart mr-1"></i> Analizar texto
                    </button>
                </div>
                <div id="estado-parser-texto" class="text-[11px] text-slate-500 min-h-[16px]"></div>
            </div>
        </div>

        <!-- Columna derecha: Partidas del pedido -->
        <div class="lg:col-span-7 bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex flex-col">
            <div class="flex items-center justify-between gap-2 pb-3 mb-3 border-b border-slate-100">
                <div>
                    <h3 class="text-xs font-black text-slate-800 uppercase tracking-wider">Partidas del pedido</h3>
                    <p class="text-[11px] text-slate-400">Revisa modelo, cantidad o elimina renglones antes de guardar</p>
                </div>
                <button type="button" onclick="agregarFilaProducto()"
                        class="pb-badge-turquoise px-3 py-1.5 rounded-xl text-xs font-bold transition shrink-0">
                    <i class="fa-solid fa-plus mr-1"></i> Agregar modelo
                </button>
            </div>

            <div id="contenedor-partidas" class="space-y-2"></div>

            <div class="mt-5 pt-4 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="text-sm font-black text-slate-800">
                    Total: <span id="resumen-modelos" class="pb-title">0</span> modelos &nbsp;|&nbsp; <span id="resumen-piezas" class="pb-subtitle">0</span> piezas
                </div>
                <div class="flex items-center gap-2 justify-end">
                    <a href="index.php?modulo=pedidos" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition">
                        Cancelar
                    </a>
                    <button type="submit" class="pb-btn-primary px-5 py-2.5 rounded-xl text-xs font-bold shadow-sm transition">
                        <i class="fa-solid fa-floppy-disk mr-1"></i> Guardar Pedido
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<?php else: ?>
<!-- ══ VISTA PRINCIPAL: PEDIDOS Y DEMANDA POR PERSONAJE ═══════════════════════════════════════ -->
<?php if ($vista_activa === 'pedidos'): ?>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Pendientes</span>
            <i class="fa-solid fa-clock text-amber-500 text-base"></i>
        </div>
        <div class="text-2xl font-black text-slate-900"><?= number_format($kpi_ped['pendientes']) ?></div>
        <div class="text-xs text-slate-400 mt-1">sin surtir aún</div>
    </div>

    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Entrega Parcial</span>
            <i class="fa-solid fa-truck-fast text-base" style="color: var(--pb-pink);"></i>
        </div>
        <div class="text-2xl font-black pb-subtitle"><?= number_format($kpi_ped['parciales']) ?></div>
        <div class="text-xs text-slate-400 mt-1">con saldo pendiente</div>
    </div>

    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Piezas por Surtir</span>
            <i class="fa-solid fa-box-open text-base" style="color: var(--pb-purple);"></i>
        </div>
        <div class="text-2xl font-black pb-title"><?= number_format($kpi_ped['piezas_pen']) ?></div>
        <div class="text-xs text-slate-400 mt-1">en pedidos activos</div>
    </div>

    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Completados</span>
            <i class="fa-solid fa-circle-check text-emerald-600 text-base"></i>
        </div>
        <div class="text-2xl font-black text-emerald-600"><?= number_format($kpi_ped['completados']) ?></div>
        <div class="text-xs text-slate-400 mt-1">entregados al 100%</div>
    </div>
</div>
<?php else: ?>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Modelos con Faltante</span>
            <i class="fa-solid fa-triangle-exclamation text-amber-500 text-base"></i>
        </div>
        <div class="text-2xl font-black text-slate-900"><?= number_format($kpi_dem['modelos_faltante']) ?></div>
        <div class="text-xs text-slate-400 mt-1">sin cubrir con stock ni taller</div>
    </div>

    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Faltante Neto</span>
            <i class="fa-solid fa-hammer text-base" style="color: var(--pb-pink);"></i>
        </div>
        <div class="text-2xl font-black pb-subtitle"><?= number_format($kpi_dem['piezas_faltantes']) ?></div>
        <div class="text-xs text-slate-400 mt-1">piezas por programar</div>
    </div>

    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">En Producción</span>
            <i class="fa-solid fa-industry text-base" style="color: var(--pb-purple);"></i>
        </div>
        <div class="text-2xl font-black pb-title"><?= number_format($kpi_dem['piezas_en_prod']) ?></div>
        <div class="text-xs text-slate-400 mt-1">asignadas en taller</div>
    </div>

    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Demanda en Pedidos</span>
            <i class="fa-solid fa-boxes-stacked text-emerald-600 text-base"></i>
        </div>
        <div class="text-2xl font-black text-emerald-600"><?= number_format($kpi_dem['demanda_total']) ?></div>
        <div class="text-xs text-slate-400 mt-1">pendientes en pedidos activos</div>
    </div>
</div>
<?php endif; ?>

<!-- Encabezado, pestañas y botón principal -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
    <div>
        <h2 class="text-xl font-black text-slate-900">Pedidos</h2>
        <div class="inline-flex items-center gap-1 bg-slate-100 p-1 rounded-xl mt-1.5">
            <a href="index.php?modulo=pedidos&vista=pedidos"
               class="px-3 py-1 rounded-lg text-xs font-bold transition <?= $vista_activa === 'pedidos' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800' ?>">
                <i class="fa-solid fa-list-check mr-1"></i> Pedidos por cliente
            </a>
            <a href="index.php?modulo=pedidos&vista=demanda"
               class="px-3 py-1 rounded-lg text-xs font-bold transition <?= $vista_activa === 'demanda' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800' ?>">
                <i class="fa-solid fa-layer-group mr-1"></i> Demanda por personaje
            </a>
        </div>
    </div>

    <div class="flex items-center gap-2">
        <?php if ($vista_activa === 'demanda'): ?>
            <a href="index.php?modulo=produccion"
               class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-sm transition">
                <i class="fa-solid fa-hammer"></i> Ir a Producción
            </a>
        <?php endif; ?>
        <a href="index.php?modulo=pedidos&accion=nuevo"
           class="pb-btn-primary inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl font-bold text-sm shadow-sm transition">
            <i class="fa-solid fa-plus"></i> Nuevo pedido
        </a>
    </div>
</div>

<?php if ($vista_activa === 'pedidos'): ?>
<form method="GET" action="index.php" class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm mb-6">
    <input type="hidden" name="modulo" value="pedidos">
    <input type="hidden" name="vista" value="pedidos">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Buscar</label>
            <input type="text" name="buscar" value="<?= htmlspecialchars($buscar) ?>" placeholder="Folio o cliente..."
                   class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-slate-400">
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Estado</label>
            <select name="estado" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm bg-white focus:outline-none">
                <option value="">Todos</option>
                <option value="pendiente"  <?= $estado_f === 'pendiente'  ? 'selected' : '' ?>>Pendiente</option>
                <option value="parcial"    <?= $estado_f === 'parcial'    ? 'selected' : '' ?>>Parcial</option>
                <option value="completado" <?= $estado_f === 'completado' ? 'selected' : '' ?>>Completado</option>
                <option value="cancelado"  <?= $estado_f === 'cancelado'  ? 'selected' : '' ?>>Cancelado</option>
            </select>
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Origen</label>
            <select name="origen" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm bg-white focus:outline-none">
                <option value="">Todos</option>
                <?php foreach ($origen_labels as $k => $lbl): ?>
                    <option value="<?= $k ?>" <?= $origen_f === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Cliente</label>
            <select name="cliente_id" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm bg-white focus:outline-none">
                <option value="0">Todos</option>
                <?php foreach ($clientes_arr as $c): ?>
                    <option value="<?= intval($c['id']) ?>" <?= $cliente_f === intval($c['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['nombre_negocio'] ?: $c['contacto']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="flex items-center justify-between gap-4 mt-4">
        <span class="text-xs text-slate-500"><?= number_format($total_pedidos_mostrados) ?> pedidos registrados</span>
        <div class="flex items-center gap-4">
            <a href="index.php?modulo=pedidos&vista=pedidos" class="text-xs font-bold text-slate-600 hover:text-slate-900 transition">
                Limpiar
            </a>
            <button type="submit" class="inline-flex items-center gap-2 px-5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                <i class="fa-solid fa-magnifying-glass"></i> Filtrar
            </button>
        </div>
    </div>
</form>

<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                <tr>
                    <th class="px-5 py-3.5">Folio</th>
                    <th class="px-5 py-3.5">Cliente</th>
                    <th class="px-5 py-3.5">Fecha</th>
                    <th class="px-5 py-3.5">Origen</th>
                    <th class="px-5 py-3.5">Avance</th>
                    <th class="px-5 py-3.5">Estado</th>
                    <th class="px-5 py-3.5 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (!$pedidos_res || $pedidos_res->num_rows === 0): ?>
                    <tr>
                        <td colspan="7" class="px-5 py-10 text-center text-slate-400">
                            No se encontraron pedidos con los filtros actuales.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php while ($p = $pedidos_res->fetch_assoc()):
                        $tot = max(1, intval($p['total_piezas']));
                        $ent = intval($p['total_entregadas']);
                        $pen = intval($p['total_pendientes']);
                        $pct = min(100, round(($ent / $tot) * 100));
                        $badge = $estado_badges[$p['estado']] ?? 'bg-slate-100 text-slate-600';
                    ?>
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="px-5 py-3.5 font-bold pb-subtitle whitespace-nowrap">
                                <?= htmlspecialchars($p['folio_pedido']) ?>
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="font-bold text-slate-800"><?= htmlspecialchars($p['nombre_negocio'] ?: 'Sin cliente') ?></div>
                                <?php if (!empty($p['contacto'])): ?>
                                    <div class="text-xs text-slate-400"><?= htmlspecialchars($p['contacto']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3.5 text-xs text-slate-600 whitespace-nowrap">
                                <?= date('d/m/Y H:i', strtotime($p['fecha_pedido'])) ?>
                            </td>
                            <td class="px-5 py-3.5 text-xs font-medium text-slate-600 whitespace-nowrap">
                                <?= htmlspecialchars($origen_labels[$p['origen']] ?? $p['origen']) ?>
                            </td>
                            <td class="px-5 py-3.5 min-w-[140px]">
                                <div class="flex justify-between text-xs font-bold mb-1">
                                    <span class="text-slate-700"><?= $ent ?> / <?= intval($p['total_piezas']) ?> pzas</span>
                                    <span class="text-slate-400"><?= $pct ?>%</span>
                                </div>
                                <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                    <div class="h-full rounded-full" style="width: <?= $pct ?>%; background-color: var(--pb-turquoise);"></div>
                                </div>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase <?= $badge ?>">
                                    <?= htmlspecialchars($p['estado']) ?>
                                </span>
                            </td>
                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button" onclick="verDetallePedido(<?= intval($p['id']) ?>)"
                                            class="w-8 h-8 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs transition" title="Ver detalle">
                                        <i class="fa-solid fa-eye"></i>
                                    </button>
                                    <button type="button" onclick="imprimirPedidoPDF(<?= intval($p['id']) ?>)"
                                            class="w-8 h-8 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs transition" title="Generar / Imprimir PDF">
                                        <i class="fa-solid fa-file-pdf"></i>
                                    </button>
                                    <?php if (in_array($p['estado'], ['pendiente', 'parcial'], true) && $pen > 0): ?>
                                        <a href="index.php?modulo=ventas&pedido_id=<?= intval($p['id']) ?>"
                                           class="pb-btn-primary px-3 py-1.5 rounded-lg text-xs font-bold transition" title="Surtir y generar venta">
                                            <i class="fa-solid fa-cart-shopping mr-1"></i> Surtir
                                        </a>
                                        <form method="POST" action="pedidos_acciones.php" class="inline m-0"
                                              onsubmit="return confirm('¿Cancelar el pedido <?= htmlspecialchars($p['folio_pedido']) ?>? Las piezas pendientes pasarán a canceladas.');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_pedidos) ?>">
                                            <input type="hidden" name="accion" value="cancelar_pedido">
                                            <input type="hidden" name="pedido_id" value="<?= intval($p['id']) ?>">
                                            <button type="submit" class="w-8 h-8 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-red-100 text-slate-500 hover:text-red-600 text-xs transition" title="Cancelar pedido">
                                                <i class="fa-solid fa-ban"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php if ($stmt_list) $stmt_list->close(); ?>

<?php else: ?>
<form method="GET" action="index.php" class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm mb-6">
    <input type="hidden" name="modulo" value="pedidos">
    <input type="hidden" name="vista" value="demanda">
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
        <div class="md:col-span-2">
            <label class="block text-xs font-bold text-slate-700 mb-1">Buscar personaje o código</label>
            <input type="text" name="dem_buscar" value="<?= htmlspecialchars($dem_buscar) ?>" placeholder="Ej. Harry Potter, Abejita, 1PB..."
                   class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-slate-400">
        </div>

        <div class="flex items-center justify-between md:justify-end gap-4 pt-1">
            <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer select-none">
                <input type="checkbox" name="dem_todos" value="1" <?= !$dem_solo_faltante ? 'checked' : '' ?>
                       class="rounded border-slate-300">
                <span>Mostrar todos (incluye cubiertos)</span>
            </label>
        </div>
    </div>

    <div class="flex items-center justify-between gap-4 mt-4">
        <span class="text-xs text-slate-500">
            <?= number_format(count($demanda_filas)) ?> personajes mostrados · Acumulado sin distinguir cliente
        </span>
        <div class="flex items-center gap-4">
            <a href="index.php?modulo=pedidos&vista=demanda" class="text-xs font-bold text-slate-600 hover:text-slate-900 transition">
                Limpiar
            </a>
            <button type="submit" class="inline-flex items-center gap-2 px-5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                <i class="fa-solid fa-magnifying-glass"></i> Filtrar
            </button>
        </div>
    </div>
</form>

<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                <tr>
                    <th class="px-5 py-3.5">Personaje / Modelo</th>
                    <th class="px-5 py-3.5 text-center">Pedidos Activos</th>
                    <th class="px-5 py-3.5 text-center">Demanda Pedidos</th>
                    <th class="px-5 py-3.5 text-center">Stock Actual</th>
                    <th class="px-5 py-3.5 text-center">En Producción</th>
                    <th class="px-5 py-3.5 text-center">Faltante Neto</th>
                    <th class="px-5 py-3.5 text-right">Acción</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (empty($demanda_filas)): ?>
                    <tr>
                        <td colspan="7" class="px-5 py-10 text-center text-slate-400">
                            <?= $dem_solo_faltante
                                ? '¡Todo cubierto! No hay personajes con faltante neto considerando stock y producción en curso.'
                                : 'No se encontraron personajes con demanda activa para el filtro actual.' ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($demanda_filas as $df):
                        $falt = intval($df['faltante_neto']);
                        $cubierto_total = ($df['stock_actual'] + $df['en_produccion']) >= $df['demanda_pedidos'];
                    ?>
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="px-5 py-3.5">
                                <div class="font-bold text-slate-800"><?= htmlspecialchars($df['producto_nombre']) ?></div>
                                <?php if (!empty($df['codigo_interno'])): ?>
                                    <div class="text-xs text-slate-400"><?= htmlspecialchars($df['codigo_interno']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3.5 text-center text-xs font-semibold text-slate-600">
                                <?= $df['num_pedidos'] ?> <?= $df['num_pedidos'] === 1 ? 'pedido' : 'pedidos' ?>
                            </td>
                            <td class="px-5 py-3.5 text-center font-bold pb-subtitle">
                                <?= number_format($df['demanda_pedidos']) ?> pzas
                            </td>
                            <td class="px-5 py-3.5 text-center font-bold <?= $df['stock_actual'] > 0 ? 'text-emerald-600' : 'text-red-600' ?>">
                                <?= number_format($df['stock_actual']) ?>
                            </td>
                            <td class="px-5 py-3.5 text-center">
                                <?php if ($df['en_produccion'] > 0): ?>
                                    <span class="px-2.5 py-0.5 rounded-full bg-indigo-100 text-indigo-700 text-xs font-bold">
                                        <?= number_format($df['en_produccion']) ?> pzas
                                    </span>
                                <?php else: ?>
                                    <span class="text-slate-300 text-xs">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3.5 text-center whitespace-nowrap">
                                <?php if ($falt > 0): ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800">
                                        Faltan <?= number_format($falt) ?> pzas
                                    </span>
                                <?php elseif ($cubierto_total): ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-700">
                                        Cubierto
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <a href="index.php?modulo=produccion&producto_id=<?= intval($df['producto_id']) ?>"
                                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition"
                                   title="Programar lote en Producción (elige libremente piezas para pedidos y stock)">
                                    <i class="fa-solid fa-hammer"></i> Programar
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<!-- Modal: Detalle de Pedido -->
<div id="modal-detalle-pedido" class="hidden fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-4xl max-h-[90vh] flex flex-col overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
            <h3 id="det-titulo" class="font-bold text-base pb-title">Detalle del Pedido</h3>
            <button type="button" onclick="cerrarModalDetalle()" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <div id="det-cuerpo" class="flex-1 overflow-y-auto p-5 text-sm">
            Cargando...
        </div>
        <div id="det-footer" class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex flex-wrap justify-end gap-2">
            <button type="button" onclick="cerrarModalDetalle()" class="px-4 py-2 rounded-xl bg-slate-200 text-slate-700 text-sm font-bold">Cerrar</button>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script>
if (window.pdfjsLib && window.pdfjsLib.GlobalWorkerOptions) {
    window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
}

const PB_PRODUCTOS = <?= json_encode($productos_arr, JSON_UNESCAPED_UNICODE) ?>;
const PB_CSRF      = <?= json_encode($csrf_pedidos) ?>;
const ES_VISTA_NUEVO = <?= $es_vista_nuevo ? 'true' : 'false' ?>;
let DETALLE_ACTUAL = null;
let PEDIDO_ID_ACTUAL = 0;

if (ES_VISTA_NUEVO) {
    document.addEventListener('DOMContentLoaded', () => {
        const cont = document.getElementById('contenedor-partidas');
        if (cont && cont.children.length === 0) {
            agregarFilaProducto();
        }
    });
}

function limpiarParserTexto() {
    const ta = document.getElementById('texto-pedido-crudo');
    const st = document.getElementById('estado-parser-texto');
    if (ta) ta.value = '';
    if (st) st.textContent = '';
}

function normalizarTexto(s) {
    return String(s || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9\s]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

function buscarCoincidenciaProducto(textoCrudo) {
    const limpio = normalizarTexto(textoCrudo);
    if (!limpio) return { id: '', nivel: 'sin_match', sugerencia: '' };

    const tokens = limpio.split(' ').filter(t => t.length >= 2 && !['pza', 'pzas', 'pieza', 'piezas', 'pinata', 'pinatas', 'de', 'el', 'la', 'los', 'las', 'un', 'una'].includes(t));

    let mejorId = '';
    let mejorScore = 0;
    let mejorNombre = '';

    PB_PRODUCTOS.forEach(pr => {
        const nomNorm = normalizarTexto(pr.nombre);
        const codNorm = normalizarTexto(pr.codigo_interno);
        let score = 0;

        if (codNorm && limpio === codNorm) {
            score = 100;
        } else if (nomNorm === limpio) {
            score = 95;
        } else if (nomNorm.includes(limpio) && limpio.length >= 3) {
            score = 82;
        } else if (limpio.includes(nomNorm) && nomNorm.length >= 3) {
            score = 78;
        } else if (tokens.length > 0) {
            let hits = 0;
            tokens.forEach(tk => {
                if (nomNorm.includes(tk) || (codNorm && codNorm.includes(tk))) {
                    hits++;
                }
            });
            if (hits > 0) {
                score = Math.round((hits / tokens.length) * 70);
            }
        }

        if (score > mejorScore) {
            mejorScore = score;
            mejorId = String(pr.id);
            mejorNombre = pr.nombre;
        }
    });

    if (mejorScore >= 75) {
        return { id: mejorId, nivel: 'ok', sugerencia: mejorNombre };
    }
    if (mejorScore >= 45) {
        return { id: mejorId, nivel: 'revisar', sugerencia: mejorNombre };
    }
    return { id: '', nivel: 'sin_match', sugerencia: '' };
}

function extraerLineaCantidadYNombre(lineaRaw) {
    let l = String(lineaRaw || '')
        .replace(/^[\s•\-*·▪▸►\d+.)]+/, '')
        .trim();
    if (!l) return null;

    const norm = normalizarTexto(l);
    if (/^(hola|buenos dias|buenas tardes|buenas noches|gracias|pedido|lista|porfa|por favor)$/.test(norm)) {
        return null;
    }

    let cant = 1;
    let nombrePart = l;

    let mInicio = l.match(/^(\d+)\s*[xX*]?\s+(.+)$/);
    if (mInicio) {
        cant = Math.max(1, parseInt(mInicio[1], 10));
        nombrePart = mInicio[2].trim();
    } else {
        let mFin = l.match(/^(.+?)[\s:–—-]+(\d+)\s*(?:pzas?|piezas?|x)?$/i);
        if (!mFin) {
            mFin = l.match(/^(.+?)\s+x?\s*(\d+)$/i);
        }
        if (mFin) {
            const posibleNombre = mFin[1].trim();
            if (/[a-zA-ZáéíóúÁÉÍÓÚñÑ]/.test(posibleNombre)) {
                nombrePart = posibleNombre;
                cant = Math.max(1, parseInt(mFin[2], 10));
            }
        }
    }

    nombrePart = nombrePart.replace(/\(.*?\)/g, '').replace(/\b(pzas?|piezas?)\b/gi, '').trim();
    if (!nombrePart) return null;

    return { cantidad: cant, nombreTexto: nombrePart, original: lineaRaw.trim() };
}

function normalizarTextoMatch(str) {
    return String(str || '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9\s]/g, ' ' )
        .replace(/\s+/g, ' ')
        .trim();
}

function buscarProductoMatch(nombreCandidato) {
    const norm = normalizarTextoMatch(nombreCandidato);
    if (!norm || !Array.isArray(window.PB_PRODUCTOS)) return null;
    let exacto = null;
    let parcial = null;
    for (const p of window.PB_PRODUCTOS) {
        const pn = normalizarTextoMatch(p.nombre || '');
        if (!pn) continue;
        if (pn === norm) return p;
        if (!exacto && (pn.includes(norm) || norm.includes(pn))) {
            if (!parcial || pn.length < normalizarTextoMatch(parcial.nombre).length) {
                parcial = p;
            }
        }
    }
    return exacto || parcial;
}

function segmentarPartidasTexto(rawText) {
    const limpio = String(rawText || '').replace(/\r\n/g, '\n').replace(/\r/g, '\n').trim();
    if (!limpio) return [];
    const chunks = limpio.split(/[\n|•;]+/);
    const partidas = [];
    const reTrailing = /^(.*?)\s+(?:x\s*)?(\d{1,3})$/i;
    const reLeading  = /^(?:(\d{1,3})\s*x?\s+)(.+)$/i;
    const reInlinePairs = /([A-Za-zÁÉÍÓÚÑáéíóúñ][A-Za-zÁÉÍÓÚÑáéíóúñ0-9\s\.\-\/]*?)\s+(?:x\s*)?(\d{1,3})(?=(?:\s+[A-Za-zÁÉÍÓÚÑáéíóúñ])|$)/g;

    for (const rawChunk of chunks) {
        const chunk = rawChunk.replace(/^[\s\-\*\•\d\)\.]+/, '').trim();
        if (!chunk) continue;

        let m = chunk.match(reLeading);
        if (m) {
            const cant = parseInt(m[1], 10);
            const nom = m[2].trim();
            if (nom && cant > 0) {
                partidas.push({ nombre: nom, cantidad: cant, crudo: chunk });
                continue;
            }
        }

        m = chunk.match(reTrailing);
        if (m && m[1].trim() && !/^\d+$/.test(m[1].trim())) {
            const nom = m[1].trim();
            const cant = parseInt(m[2], 10);
            if (cant > 0) {
                partidas.push({ nombre: nom, cantidad: cant, crudo: chunk });
                continue;
            }
        }

        const matches = [...chunk.matchAll(reInlinePairs)];
        if (matches.length > 1) {
            for (const item of matches) {
                const nom = String(item[1] || '').replace(/^[\s,:-]+|[\s,:-]+$/g, '').trim();
                const cant = parseInt(item[2], 10);
                if (nom && cant > 0) {
                    partidas.push({ nombre: nom, cantidad: cant, crudo: `${nom} ${cant}` });
                }
            }
            continue;
        }

        partidas.push({ nombre: chunk, cantidad: 1, crudo: chunk });
    }
    return partidas;
}

function actualizarResumenPartidas() {
    const cont = document.getElementById('contenedor-partidas');
    const modEl = document.getElementById('resumen-modelos');
    const pzaEl = document.getElementById('resumen-piezas');
    if (!cont) return;
    const filas = [...cont.querySelectorAll('[data-fila-partida]')];
    let modelos = 0;
    let piezas = 0;
    for (const fila of filas) {
        const sel = fila.querySelector('select');
        const inp = fila.querySelector('input[type="number"]');
        const cant = Math.max(1, parseInt(inp ? inp.value : 1, 10) || 1);
        if (sel && sel.value) modelos++;
        piezas += cant;
    }
    if (modEl) modEl.textContent = String(modelos);
    if (pzaEl) pzaEl.textContent = String(piezas);
}

function agregarFilaProducto(productoId = '', cantidad = 1, textoCrudo = '') {
    const cont = document.getElementById('contenedor-partidas');
    if (!cont) return;
    const cantNum = Math.max(1, parseInt(cantidad, 10) || 1);
    const prods = Array.isArray(window.PB_PRODUCTOS) ? window.PB_PRODUCTOS : [];
    const optionsHtml = ['<option value="">-- Seleccionar modelo --</option>']
        .concat(prods.map(p => {
            const sel = String(p.id) === String(productoId) ? ' selected' : '';
            const stock = (p.cantidad_disponible !== undefined) ? ` [Stock: ${p.cantidad_disponible}]` : '';
            const nomEsc = String(p.nombre || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
            return `<option value="${p.id}"${sel}>${nomEsc}${stock}</option>`;
        }))
        .join('');
    const crudoEsc = String(textoCrudo || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
    const fila = document.createElement('div');
    fila.setAttribute('data-fila-partida', '');
    fila.className = 'p-3 rounded-xl border border-slate-200 bg-slate-50/70 space-y-1.5';
    fila.innerHTML = `<div class="flex items-center gap-2"><select name="producto_id[]" onchange="actualizarResumenPartidas()" class="flex-1 border border-slate-200 rounded-xl px-3 py-2 text-xs bg-white focus:outline-none focus:border-slate-400">${optionsHtml}</select><input type="number" name="cantidad[]" min="1" value="${cantNum}" oninput="actualizarResumenPartidas()" class="w-20 border border-slate-200 rounded-xl px-2.5 py-2 text-xs text-center font-bold bg-white focus:outline-none focus:border-slate-400"><button type="button" onclick="this.closest('[data-fila-partida]').remove(); actualizarResumenPartidas();" class="px-2.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 text-xs font-bold transition" title="Quitar"><i class="fa-solid fa-trash"></i></button></div>${crudoEsc ? `<div class="text-[11px] text-slate-500">Texto: <span class="font-medium text-slate-700">"${crudoEsc}"</span></div>` : ''}`;
    cont.appendChild(fila);
    actualizarResumenPartidas();
}

function analizarTextoPedido() {
    const ta = document.getElementById('texto-pedido-crudo');
    const estado = document.getElementById('estado-parser-texto');
    if (!ta) return;
    const txt = ta.value.trim();
    if (!txt) {
        if (estado) estado.textContent = 'Pega una lista o sube un PDF primero.';
        return;
    }

    const detectadas = segmentarPartidasTexto(txt);
    if (!detectadas.length) {
        if (estado) estado.textContent = 'No se detectaron partidas válidas.';
        return;
    }

    let claras = 0;
    let revisar = 0;
    let sinMatch = 0;

    const contPrev=document.getElementById("contenedor-partidas"); if(contPrev){ const unicas=[...contPrev.querySelectorAll("[data-fila-partida]")]; if(unicas.length===1 && !unicas[0].querySelector("select")?.value) unicas[0].remove(); }
    for (const det of detectadas) {
        const prod = buscarProductoMatch(det.nombre);
        if (prod) {
            if (typeof agregarFilaProducto === 'function') {
                agregarFilaProducto(prod.id, det.cantidad, det.crudo);
            }
            claras++;
        } else {
            if (typeof agregarFilaProducto === 'function') {
                agregarFilaProducto('', det.cantidad, det.crudo);
            }
            sinMatch++;
            revisar++;
        }
    }

    if (estado) {
        estado.innerHTML = `<span class="font-bold text-slate-700">${detectadas.length} partidas:</span> <span class="text-emerald-700 font-semibold">${claras} claras</span> · <span class="text-amber-700 font-semibold">${revisar} revisar</span> · <span class="text-rose-700 font-semibold">${sinMatch} sin match</span>`;
    }
}

async function procesarPDFPedido(input) {
    const file = input && input.files && input.files[0];
    const estado = document.getElementById('estado-parser-texto');
    const ta = document.getElementById('texto-pedido-crudo');
    if (!file) return;

    if (!window.pdfjsLib) {
        if (estado) estado.textContent = 'No se cargó PDF.js; pega el texto manualmente.';
        return;
    }

    if (estado) estado.textContent = 'Leyendo PDF...';

    try {
        const buf = await file.arrayBuffer();
        const pdf = await window.pdfjsLib.getDocument({ data: buf }).promise;
        const lineasTotales = [];

        for (let p = 1; p <= pdf.numPages; p++) {
            const page = await pdf.getPage(p);
            const content = await page.getTextContent();
            let lastY = null;
            let lineaActual = '';

            for (const item of (content.items || [])) {
                const str = String(item.str || '').trim();
                if (!str) continue;
                const y = Array.isArray(item.transform) ? Math.round(item.transform[5]) : null;
                if (lastY !== null && y !== null && Math.abs(y - lastY) > 4) {
                    if (lineaActual.trim()) lineasTotales.push(lineaActual.trim());
                    lineaActual = str;
                } else {
                    lineaActual += (lineaActual ? ' ' : '') + str;
                }
                if (y !== null) lastY = y;
            }
            if (lineaActual.trim()) lineasTotales.push(lineaActual.trim());
        }

        const textoExtraido = lineasTotales.join('\n').trim();
        if (ta) ta.value = textoExtraido;
        if (!textoExtraido) {
            if (estado) estado.textContent = 'El PDF no contiene texto seleccionable (puede ser imagen escaneada).';
            return;
        }
        analizarTextoPedido();
    } catch (err) {
        if (estado) estado.textContent = 'Error al leer el PDF: ' + (err && err.message ? err.message : 'archivo inválido');
    } finally {
        input.value = '';
    }
}</script>
