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
$dem_estado        = trim($_GET['dem_estado'] ?? '');
$dem_mercado       = trim($_GET['dem_mercado'] ?? '');
if (!in_array($dem_mercado, ['', 'local', 'foraneo'], true)) { $dem_mercado = ''; }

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
$r_cli = $conexion->query("SELECT id, nombre_negocio, contacto, precio_fijo FROM clientes WHERE deleted_at IS NULL ORDER BY nombre_negocio ASC");
if ($r_cli) {
    while ($c = $r_cli->fetch_assoc()) $clientes_arr[] = $c;
}

$productos_arr = [];
$r_prod = $conexion->query("SELECT id, nombre, codigo_interno, cantidad_disponible, precio FROM productos WHERE deleted_at IS NULL ORDER BY nombre ASC");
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

        // ─── Resumen semanal de pedidos (respeta filtros activos) ───
        $resumen_semanal_pedidos = [];
        $sql_sem_ped = "
            SELECT DATE_SUB(DATE(p.fecha_pedido), INTERVAL WEEKDAY(p.fecha_pedido) DAY) AS semana_inicio,
                   COUNT(*) AS total_pedidos,
                   COALESCE(SUM(p.total_piezas), 0) AS total_piezas,
                   COALESCE(SUM(p.total_entregadas), 0) AS total_entregadas,
                   COALESCE(SUM(p.total_pendientes), 0) AS total_pendientes,
                   COUNT(DISTINCT p.cliente_id) AS total_clientes,
                   SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) = 'local' THEN 1 ELSE 0 END) AS pedidos_local,
                   SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) <> 'local' THEN 1 ELSE 0 END) AS pedidos_foraneo,
                   COALESCE(SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) = 'local' THEN p.total_piezas ELSE 0 END), 0) AS pzas_local,
                   COALESCE(SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) <> 'local' THEN p.total_piezas ELSE 0 END), 0) AS pzas_foraneo
            FROM pedidos p
            LEFT JOIN clientes c ON p.cliente_id = c.id
            WHERE " . implode(" AND ", $where) . " AND NOT (p.estado = 'cancelado' AND COALESCE(p.notas, '') LIKE '%[FUSIONADO →%')
            GROUP BY semana_inicio
            ORDER BY semana_inicio DESC
            LIMIT 8
        ";
        $stmt_sem_ped = $conexion->prepare($sql_sem_ped);
        if (!empty($params)) {
            $stmt_sem_ped->bind_param($types, ...$params);
        }
        $stmt_sem_ped->execute();
        $res_sem_ped = $stmt_sem_ped->get_result();
        while ($rsp = $res_sem_ped->fetch_assoc()) {
            $resumen_semanal_pedidos[] = $rsp;
        }

        // ─── Resumen compacto de pedidos según filtros activos ───
        $resumen_estado_pedidos = [
            'total_pedidos'           => 0,
            'pzas_pedidas'            => 0,
            'pzas_entregadas'         => 0,
            'pzas_pendientes'         => 0,
            'monto_total'             => 0,
            'monto_entregado'         => 0,
            'monto_pendiente'         => 0,
            'local_pedidos'           => 0,
            'local_pzas_pedidas'      => 0,
            'local_pzas_entregadas'   => 0,
            'local_pzas_pendientes'   => 0,
            'local_monto_total'       => 0,
            'local_monto_entregado'   => 0,
            'local_monto_pendiente'   => 0,
            'foraneo_pedidos'         => 0,
            'foraneo_pzas_pedidas'    => 0,
            'foraneo_pzas_entregadas' => 0,
            'foraneo_pzas_pendientes' => 0,
            'foraneo_monto_total'     => 0,
            'foraneo_monto_entregado' => 0,
            'foraneo_monto_pendiente' => 0,
        ];
        $sql_res_est = "
            SELECT COUNT(*) AS total_pedidos,
                   COALESCE(SUM(pd_sum.pzas_pedidas), 0) AS pzas_pedidas,
                   COALESCE(SUM(pd_sum.pzas_entregadas), 0) AS pzas_entregadas,
                   COALESCE(SUM(pd_sum.pzas_pendientes), 0) AS pzas_pendientes,
                   COALESCE(SUM(pd_sum.monto_total), 0) AS monto_total,
                   COALESCE(SUM(pd_sum.monto_entregado), 0) AS monto_entregado,
                   COALESCE(SUM(pd_sum.monto_pendiente), 0) AS monto_pendiente,
                   SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) = 'local' THEN 1 ELSE 0 END) AS local_pedidos,
                   COALESCE(SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) = 'local' THEN pd_sum.pzas_pedidas ELSE 0 END), 0) AS local_pzas_pedidas,
                   COALESCE(SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) = 'local' THEN pd_sum.pzas_entregadas ELSE 0 END), 0) AS local_pzas_entregadas,
                   COALESCE(SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) = 'local' THEN pd_sum.pzas_pendientes ELSE 0 END), 0) AS local_pzas_pendientes,
                   COALESCE(SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) = 'local' THEN pd_sum.monto_total ELSE 0 END), 0) AS local_monto_total,
                   COALESCE(SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) = 'local' THEN pd_sum.monto_entregado ELSE 0 END), 0) AS local_monto_entregado,
                   COALESCE(SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) = 'local' THEN pd_sum.monto_pendiente ELSE 0 END), 0) AS local_monto_pendiente,
                   SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) <> 'local' THEN 1 ELSE 0 END) AS foraneo_pedidos,
                   COALESCE(SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) <> 'local' THEN pd_sum.pzas_pedidas ELSE 0 END), 0) AS foraneo_pzas_pedidas,
                   COALESCE(SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) <> 'local' THEN pd_sum.pzas_entregadas ELSE 0 END), 0) AS foraneo_pzas_entregadas,
                   COALESCE(SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) <> 'local' THEN pd_sum.pzas_pendientes ELSE 0 END), 0) AS foraneo_pzas_pendientes,
                   COALESCE(SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) <> 'local' THEN pd_sum.monto_total ELSE 0 END), 0) AS foraneo_monto_total,
                   COALESCE(SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) <> 'local' THEN pd_sum.monto_entregado ELSE 0 END), 0) AS foraneo_monto_entregado,
                   COALESCE(SUM(CASE WHEN LOWER(COALESCE(c.tipo_demanda, 'local')) <> 'local' THEN pd_sum.monto_pendiente ELSE 0 END), 0) AS foraneo_monto_pendiente
            FROM pedidos p
            LEFT JOIN clientes c ON p.cliente_id = c.id
            LEFT JOIN (
                SELECT pd.pedido_id,
                       COALESCE(SUM(pd.cantidad_pedida), 0) AS pzas_pedidas,
                       COALESCE(SUM(pd.cantidad_entregada), 0) AS pzas_entregadas,
                       COALESCE(SUM(pd.cantidad_pendiente), 0) AS pzas_pendientes,
                       COALESCE(SUM(pd.cantidad_pedida * COALESCE(NULLIF(pd.precio_unitario, 0), pr.precio, 0)), 0) AS monto_total,
                       COALESCE(SUM(pd.cantidad_entregada * COALESCE(NULLIF(pd.precio_unitario, 0), pr.precio, 0)), 0) AS monto_entregado,
                       COALESCE(SUM(pd.cantidad_pendiente * COALESCE(NULLIF(pd.precio_unitario, 0), pr.precio, 0)), 0) AS monto_pendiente
                FROM pedido_detalle pd
                LEFT JOIN productos pr ON pr.id = pd.producto_id
                GROUP BY pd.pedido_id
            ) pd_sum ON pd_sum.pedido_id = p.id
            WHERE " . implode(" AND ", $where) . " AND NOT (p.estado = 'cancelado' AND COALESCE(p.notas, '') LIKE '%[FUSIONADO →%')
        ";
        $stmt_res_est = $conexion->prepare($sql_res_est);
        if (!empty($params)) {
            $stmt_res_est->bind_param($types, ...$params);
        }
        $stmt_res_est->execute();
        if ($row_re = $stmt_res_est->get_result()->fetch_assoc()) {
            $resumen_estado_pedidos = $row_re;
        }
        $stmt_res_est->close();
        $stmt_sem_ped->close();
    } else {
        $sql_dem = "
            SELECT
                pr.id AS producto_id,
                pr.nombre AS producto_nombre,
                pr.codigo_interno,
                GREATEST(0, COALESCE(pr.cantidad_disponible, 0)) AS stock_actual,
                COALESCE(SUM(pd.cantidad_pendiente), 0) AS demanda_pedidos,
                COUNT(DISTINCT pd.pedido_id) AS num_pedidos,
                GROUP_CONCAT(CONCAT(COALESCE(NULLIF(TRIM(c.nombre_negocio), ''), NULLIF(TRIM(c.contacto), ''), CONCAT('Cliente #', p.cliente_id)), '::', pd.cantidad_pendiente, '::', COALESCE(c.tipo_demanda, 'local')) ORDER BY c.nombre_negocio ASC SEPARATOR '||') AS clientes_raw,
                COALESCE((
                    SELECT SUM(pa.cantidad)
                    FROM produccion_asignaciones pa
                    WHERE pa.producto_id = pr.id
                      AND pa.estatus IN ('Pendiente', 'En Proceso')
                      AND pa.deleted_at IS NULL
                ), 0) AS en_produccion
            FROM pedido_detalle pd
            JOIN pedidos p ON pd.pedido_id = p.id
            LEFT JOIN clientes c ON p.cliente_id = c.id
            JOIN productos pr ON pd.producto_id = pr.id
            WHERE p.estado IN ('pendiente', 'parcial')
              AND p.deleted_at IS NULL
              AND pd.cantidad_pendiente > 0
              " . ($dem_mercado !== '' ? "AND COALESCE(c.tipo_demanda, 'local') = '" . $conexion->real_escape_string($dem_mercado) . "'" : "") . "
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
                $clientes_map = [];
                $clientes_tipo = [];
                $dem_loc = 0;
                $dem_exp = 0;
                if (!empty($d['clientes_raw'])) {
                    foreach (explode('||', $d['clientes_raw']) as $par_c) {
                        $partes_c = explode('::', $par_c, 3);
                        $nom_c = trim($partes_c[0] ?? '');
                        $pzas_c = intval($partes_c[1] ?? 0);
                        $tipo_c = trim($partes_c[2] ?? 'local');
                        if ($nom_c !== '' && $pzas_c > 0) {
                            $clientes_map[$nom_c] = ($clientes_map[$nom_c] ?? 0) + $pzas_c;
                            $clientes_tipo[$nom_c] = $tipo_c;
                            if ($tipo_c === 'foraneo') { $dem_exp += $pzas_c; } else { $dem_loc += $pzas_c; }
                        }
                    }
                    uksort($clientes_map, 'strcasecmp');
                }
                $d['clientes_lista']  = $clientes_map;
                $d['clientes_tipo']   = $clientes_tipo;
                $d['demanda_local']   = $dem_loc;
                $d['demanda_foraneo'] = $dem_exp;
                $todas_dem[] = $d;
            }
        }

        usort($todas_dem, function ($a, $b) {
            return strcasecmp($a['producto_nombre'], $b['producto_nombre']);
        });

        foreach ($todas_dem as $d) {
            if ($dem_estado === 'faltante' && $d['faltante_neto'] <= 0) {
                continue;
            }
            if ($dem_estado === 'produccion' && !($d['faltante_neto'] <= 0 && $d['stock_actual'] < $d['demanda_pedidos'])) {
                continue;
            }
            if ($dem_estado === 'cubierto' && $d['stock_actual'] < $d['demanda_pedidos']) {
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
            <?php elseif ($_GET['ok'] === 'fusionado'): ?>
                Pedidos fusionados correctamente en el nuevo folio <strong><?= htmlspecialchars($_GET['folio'] ?? '') ?></strong>.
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
                        <select name="cliente_id" id="nuevo-pedido-cliente" onchange="actualizarPreciosPedidoNuevo()" required class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm bg-white focus:outline-none focus:border-slate-400">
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
        <span class="text-xs text-slate-500"><?= number_format($resumen_estado_pedidos['total_pedidos']) ?> pedidos registrados</span>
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

<?php
$tab_counts = ['todos' => 0, 'pendiente' => 0, 'parcial' => 0, 'completado' => 0, 'cancelado' => 0];
$r_tc = $conexion->query("SELECT estado, COUNT(*) AS cnt FROM pedidos WHERE NOT (estado = 'cancelado' AND COALESCE(notas, '') LIKE '%[FUSIONADO →%') GROUP BY estado");
if ($r_tc) {
    while ($tc = $r_tc->fetch_assoc()) {
        $st = $tc['estado'];
        $cnt = intval($tc['cnt']);
        $tab_counts['todos'] += $cnt;
        if (isset($tab_counts[$st])) $tab_counts[$st] = $cnt;
    }
}
$tabs_estado = [
    'pendiente'  => ['label' => 'Pendientes',  'cnt' => $tab_counts['pendiente']],
    'parcial'    => ['label' => 'Parciales',   'cnt' => $tab_counts['parcial']],
    'completado' => ['label' => 'Completados', 'cnt' => $tab_counts['completado']],
    'cancelado'  => ['label' => 'Cancelados',  'cnt' => $tab_counts['cancelado']],
    ''           => ['label' => 'Todos',       'cnt' => $tab_counts['todos']],
];
?>
<div class="flex flex-wrap items-center gap-2 mb-4">
    <?php foreach ($tabs_estado as $k => $info):
        $activo_tab = ($estado_f === $k);
        $q_tab = array_filter([
            'modulo' => 'pedidos',
            'vista' => 'pedidos',
            'estado' => $k,
            'buscar' => $buscar,
            'origen' => $origen_f,
            'cliente_id' => $cliente_f > 0 ? $cliente_f : '',
        ], function($v){ return $v !== '' && $v !== null; });
    ?>
        <a href="index.php?<?= htmlspecialchars(http_build_query($q_tab)) ?>"
           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold transition <?= $activo_tab ? 'pb-btn-primary text-white shadow-sm' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
            <span><?= $info['label'] ?></span>
            <span class="px-2 py-0.5 rounded-full text-[11px] <?= $activo_tab ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' ?>"><?= number_format($info['cnt']) ?></span>
        </a>
    <?php endforeach; ?>
    <button type="button" onclick="abrirModalFusionPedidos()" class="ml-auto inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold text-white shadow-sm hover:opacity-90 transition cursor-pointer" style="background-color:#ea580c !important; border-color:#ea580c !important; color:#ffffff !important;" title="Fusionar 2 o mas pedidos pendientes del mismo cliente en un folio nuevo">
        <i class="fa-solid fa-code-merge"></i>
        <span>Fusionar pedidos</span>
    </button>
</div>

<?php
$_etiquetas_est = [
    'pendiente'  => 'Pendientes',
    'parcial'    => 'Parciales',
    'completado' => 'Completados',
    'cancelado'  => 'Cancelados',
];
$_titulo_res_est = $_etiquetas_est[$estado_f] ?? 'Todos los pedidos';
$_re = $resumen_estado_pedidos;
?>
<div class="bg-slate-100 border border-slate-200 rounded-2xl px-4 py-3 mb-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2 font-black text-xs uppercase tracking-wider" style="color:#6a0973;">
            <i class="fa-solid fa-chart-simple"></i>
            <span>Resumen: <?= htmlspecialchars($_titulo_res_est) ?></span>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-slate-700 font-semibold">
                <i class="fa-solid fa-clipboard-list text-slate-400"></i>
                <?= number_format((int)$_re['total_pedidos']) ?> <?= ((int)$_re['total_pedidos'] === 1 ? 'pedido' : 'pedidos') ?>
            </span>

            <?php if ($estado_f === 'pendiente'): ?>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 font-semibold">
                    <i class="fa-solid fa-cubes text-amber-500"></i>
                    <?= number_format((int)$_re['pzas_pendientes']) ?> pzas
                </span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-white font-bold" style="background-color:#6a0973;">
                    Venta est. $<?= number_format((float)$_re['monto_pendiente'], 0) ?>
                </span>

            <?php elseif ($estado_f === 'parcial'): ?>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 font-bold" title="Piezas y monto ya surtido/vendido">
                    <i class="fa-solid fa-circle-check text-emerald-600"></i>
                    Vendido: <?= number_format((int)$_re['pzas_entregadas']) ?> pzas ($<?= number_format((float)$_re['monto_entregado'], 0) ?>)
                </span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 font-bold" title="Piezas y monto que falta por surtir">
                    <i class="fa-solid fa-clock text-amber-500"></i>
                    Pendiente: <?= number_format((int)$_re['pzas_pendientes']) ?> pzas ($<?= number_format((float)$_re['monto_pendiente'], 0) ?>)
                </span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-white font-bold" style="background-color:#6a0973;" title="Total pedido">
                    Total: <?= number_format((int)$_re['pzas_pedidas']) ?> pzas ($<?= number_format((float)$_re['monto_total'], 0) ?>)
                </span>

            <?php elseif ($estado_f === 'completado'): ?>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-slate-700 font-semibold">
                    <i class="fa-solid fa-cubes text-slate-400"></i>
                    <?= number_format((int)$_re['pzas_entregadas']) ?> pzas surtidas
                </span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 font-bold">
                    <i class="fa-solid fa-circle-check text-emerald-600"></i>
                    Vendido $<?= number_format((float)$_re['monto_entregado'], 0) ?>
                </span>

            <?php else: ?>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 font-bold">
                    <i class="fa-solid fa-circle-check text-emerald-600"></i>
                    Surtido: <?= number_format((int)$_re['pzas_entregadas']) ?> pzas ($<?= number_format((float)$_re['monto_entregado'], 0) ?>)
                </span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 font-bold">
                    <i class="fa-solid fa-clock text-amber-500"></i>
                    Pendiente: <?= number_format((int)$_re['pzas_pendientes']) ?> pzas ($<?= number_format((float)$_re['monto_pendiente'], 0) ?>)
                </span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-white font-bold" style="background-color:#6a0973;">
                    Total: <?= number_format((int)$_re['pzas_pedidas']) ?> pzas ($<?= number_format((float)$_re['monto_total'], 0) ?>)
                </span>
            <?php endif; ?>
        </div>
    </div>
    <?php
    $_mercados_res = [
        [
            'label' => 'Local',
            'icon'  => 'fa-store',
            'bg'    => '#6a0973',
            'pref'  => 'local_',
        ],
        [
            'label' => 'Foráneo',
            'icon'  => 'fa-truck-fast',
            'bg'    => '#0d9488',
            'pref'  => 'foraneo_',
        ],
    ];
    ?>
    <div class="mt-3 pt-3 border-t border-slate-200/80 grid grid-cols-1 lg:grid-cols-2 gap-3">
        <?php foreach ($_mercados_res as $_mr):
            $_p = $_mr['pref'];
            $_m_ped  = (int)($_re[$_p . 'pedidos'] ?? 0);
            $_m_pzas = (int)($_re[$_p . 'pzas_pedidas'] ?? 0);
            $_m_ent  = (int)($_re[$_p . 'pzas_entregadas'] ?? 0);
            $_m_pend = (int)($_re[$_p . 'pzas_pendientes'] ?? 0);
            $_m_mtot = (float)($_re[$_p . 'monto_total'] ?? 0);
            $_m_ment = (float)($_re[$_p . 'monto_entregado'] ?? 0);
            $_m_mpen = (float)($_re[$_p . 'monto_pendiente'] ?? 0);
        ?>
        <div class="bg-white border border-slate-200 rounded-xl px-3.5 py-2.5">
            <div class="flex items-center justify-between gap-2 mb-2">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-white font-bold text-xs uppercase tracking-wide" style="background-color:<?= $_mr['bg'] ?>;">
                    <i class="fa-solid <?= $_mr['icon'] ?>"></i> <?= $_mr['label'] ?>
                </span>
                <span class="text-xs text-slate-600 font-bold">
                    <?= number_format($_m_ped) ?> <?= ($_m_ped === 1 ? 'pedido' : 'pedidos') ?>
                </span>
            </div>
            <?php if ($estado_f === 'pendiente'): ?>
                <div class="grid grid-cols-2 gap-2">
                    <div class="px-2.5 py-1.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-800">
                        <div class="text-[11px] font-semibold uppercase tracking-wide opacity-80">Pendiente</div>
                        <div class="text-[13px] font-bold leading-tight"><?= number_format($_m_pend) ?> pzas</div>
                    </div>
                    <div class="px-2.5 py-1.5 rounded-lg bg-slate-100 border border-slate-200 text-slate-800">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Venta est.</div>
                        <div class="text-[13px] font-bold leading-tight">$<?= number_format($_m_mpen, 0) ?></div>
                    </div>
                </div>
            <?php elseif ($estado_f === 'completado'): ?>
                <div class="grid grid-cols-2 gap-2">
                    <div class="px-2.5 py-1.5 rounded-lg bg-slate-100 border border-slate-200 text-slate-700">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Surtido</div>
                        <div class="text-[13px] font-bold leading-tight"><?= number_format($_m_ent) ?> pzas</div>
                    </div>
                    <div class="px-2.5 py-1.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700">
                        <div class="text-[11px] font-semibold uppercase tracking-wide opacity-80">Vendido</div>
                        <div class="text-[13px] font-bold leading-tight">$<?= number_format($_m_ment, 0) ?></div>
                    </div>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-3 gap-2">
                    <div class="px-2.5 py-1.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700">
                        <div class="text-[11px] font-semibold uppercase tracking-wide opacity-80">Surtido</div>
                        <div class="text-[13px] font-bold leading-tight"><?= number_format($_m_ent) ?> pzas</div>
                        <div class="text-xs font-semibold opacity-90">$<?= number_format($_m_ment, 0) ?></div>
                    </div>
                    <div class="px-2.5 py-1.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-800">
                        <div class="text-[11px] font-semibold uppercase tracking-wide opacity-80">Pendiente</div>
                        <div class="text-[13px] font-bold leading-tight"><?= number_format($_m_pend) ?> pzas</div>
                        <div class="text-xs font-semibold opacity-90">$<?= number_format($_m_mpen, 0) ?></div>
                    </div>
                    <div class="px-2.5 py-1.5 rounded-lg bg-slate-100 border border-slate-200 text-slate-800">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Total</div>
                        <div class="text-[13px] font-bold leading-tight"><?= number_format($_m_pzas) ?> pzas</div>
                        <div class="text-xs font-semibold text-slate-600">$<?= number_format($_m_mtot, 0) ?></div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php if (!empty($resumen_semanal_pedidos)): ?>
<?php $_meses_ped = [1=>'Ene',2=>'Feb',3=>'Mar',4=>'Abr',5=>'May',6=>'Jun',7=>'Jul',8=>'Ago',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dic']; ?>
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden mb-5">
    <button type="button"
            onclick="const b=document.getElementById('resumen-semanal-pedidos-body'); const i=document.getElementById('resumen-semanal-pedidos-ico'); b.classList.toggle('hidden'); i.classList.toggle('rotate-180');"
            class="w-full px-5 py-3 flex items-center justify-between hover:bg-slate-50 transition cursor-pointer text-left">
        <div class="flex items-center gap-2 font-black text-xs uppercase tracking-wider" style="color:#6a0973;">
            <i class="fa-regular fa-calendar-days"></i>
            <span>Resumen semanal de pedidos</span>
        </div>
        <div class="flex items-center gap-2.5">
            <span class="text-[11px] text-slate-400">Últimas <?= count($resumen_semanal_pedidos) ?> semanas (clic para ver)</span>
            <i id="resumen-semanal-pedidos-ico" class="fa-solid fa-chevron-down text-xs text-slate-400 transition-transform duration-200"></i>
        </div>
    </button>
    <div id="resumen-semanal-pedidos-body" class="overflow-x-auto hidden border-t border-slate-100">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                <tr>
                    <th class="px-5 py-2.5">Semana</th>
                    <th class="px-4 py-2.5 text-center">Pedidos</th>
                    <th class="px-4 py-2.5 text-center">Local</th>
                    <th class="px-4 py-2.5 text-center">Foráneo</th>
                    <th class="px-4 py-2.5 text-center">Total piezas</th>
                    <th class="px-4 py-2.5 text-center">Entregadas / Pend.</th>
                    <th class="px-5 py-2.5 text-center">Clientes</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($resumen_semanal_pedidos as $rsp):
                    $_lun = strtotime($rsp['semana_inicio']);
                    $_dom = strtotime('+6 days', $_lun);
                    $_m_l = $_meses_ped[(int)date('n', $_lun)];
                    $_m_d = $_meses_ped[(int)date('n', $_dom)];
                    $_rango = (date('n', $_lun) === date('n', $_dom))
                        ? date('j', $_lun) . ' al ' . date('j', $_dom) . ' ' . $_m_d . ' ' . date('Y', $_dom)
                        : date('j', $_lun) . ' ' . $_m_l . ' al ' . date('j', $_dom) . ' ' . $_m_d . ' ' . date('Y', $_dom);
                ?>
                <tr class="hover:bg-slate-50/70">
                    <td class="px-5 py-2.5 font-bold text-slate-800"><?= htmlspecialchars($_rango) ?></td>
                    <td class="px-4 py-2.5 text-center font-semibold text-slate-700"><?= number_format((int)$rsp['total_pedidos']) ?></td>
                    <td class="px-4 py-2.5 text-center">
                        <?php if ((int)$rsp['pzas_local'] > 0): ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md font-bold text-white" style="background-color:#6a0973;">
                                <?= number_format((int)$rsp['pzas_local']) ?> pzas
                            </span>
                            <span class="block text-[10px] text-slate-400 mt-0.5"><?= number_format((int)$rsp['pedidos_local']) ?> ped.</span>
                        <?php else: ?>
                            <span class="text-slate-300">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-2.5 text-center">
                        <?php if ((int)$rsp['pzas_foraneo'] > 0): ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md font-bold text-white" style="background-color:#0d9488;">
                                <?= number_format((int)$rsp['pzas_foraneo']) ?> pzas
                            </span>
                            <span class="block text-[10px] text-slate-400 mt-0.5"><?= number_format((int)$rsp['pedidos_foraneo']) ?> ped.</span>
                        <?php else: ?>
                            <span class="text-slate-300">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-2.5 text-center">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg bg-slate-800 text-white font-bold">
                            <?= number_format((int)$rsp['total_piezas']) ?> pzas
                        </span>
                    </td>
                    <td class="px-4 py-2.5 text-center text-slate-600">
                        <span class="font-semibold text-emerald-700"><?= number_format((int)$rsp['total_entregadas']) ?></span>
                        <span class="text-slate-300 mx-1">/</span>
                        <span class="font-semibold text-amber-600"><?= number_format((int)$rsp['total_pendientes']) ?></span>
                    </td>
                    <td class="px-5 py-2.5 text-center font-semibold text-slate-700"><?= number_format((int)$rsp['total_clientes']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                <tr>
                    <th class="px-5 py-3.5">Cliente</th>
                    <th class="px-5 py-3.5">Folio</th>
                    <th class="px-5 py-3.5">Fecha</th>
                    <th class="px-5 py-3.5">Origen</th>
                    <th class="px-5 py-3.5">Estado</th>
                    <th class="px-5 py-3.5">Avance</th>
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
                        $es_fus = ($p['estado'] === 'cancelado' && strpos((string)($p['notas'] ?? ''), '[FUSIONADO →') !== false);
                        $badge = $es_fus ? 'bg-purple-100 text-purple-700' : ($estado_badges[$p['estado']] ?? 'bg-slate-100 text-slate-600');
                        $estado_lbl = $es_fus ? 'fusionado' : $p['estado'];
                    ?>
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="px-5 py-3.5">
                                <div class="font-bold text-slate-800"><?= htmlspecialchars($p['nombre_negocio'] ?: 'Sin cliente') ?></div>
                                <?php if (!empty($p['contacto'])): ?>
                                    <div class="text-xs text-slate-400"><?= htmlspecialchars($p['contacto']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <button type="button" onclick="verDetallePedido(<?= intval($p['id']) ?>)"
                                        class="font-bold pb-subtitle hover:underline cursor-pointer text-left"
                                        title="Ver detalle y surtir">
                                    <?= htmlspecialchars($p['folio_pedido']) ?>
                                </button>
                            </td>
                            <td class="px-5 py-3.5 text-xs text-slate-600 whitespace-nowrap">
                                <?= date('d/m/Y', strtotime($p['fecha_pedido'])) ?>
                            </td>
                            <td class="px-5 py-3.5 text-xs font-medium text-slate-600 whitespace-nowrap">
                                <?= htmlspecialchars($origen_labels[$p['origen']] ?? $p['origen']) ?>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase <?= $badge ?>">
                                    <?= htmlspecialchars($estado_lbl) ?>
                                </span>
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
                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button" onclick="verDetallePedido(<?= intval($p['id']) ?>)"
                                            class="pb-btn-primary px-3 py-1.5 inline-flex items-center gap-1.5 rounded-lg text-xs font-bold transition" title="Ver detalle y surtir">
                                        <i class="fa-solid fa-eye"></i> <?= (in_array($p['estado'], ['pendiente', 'parcial'], true) && $pen > 0) ? 'Ver / Surtir' : 'Detalle' ?>
                                    </button>
                                    <button type="button" onclick="imprimirPedidoTicket(<?= intval($p['id']) ?>)"
                                            class="w-8 h-8 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs transition" title="Imprimir Ticket (58mm)">
                                        <i class="fa-solid fa-receipt"></i>
                                    </button>
                                    <button type="button" onclick="imprimirPedidoPDF(<?= intval($p['id']) ?>)"
                                            class="w-8 h-8 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs transition" title="Generar / Imprimir PDF">
                                        <i class="fa-solid fa-file-pdf"></i>
                                    </button>
                                    <?php if (in_array($p['estado'], ['pendiente', 'parcial'], true) && $pen > 0): ?>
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

<?php else:
$cnt_dem = ['todos' => count($todas_dem), 'faltante' => 0, 'produccion' => 0, 'cubierto' => 0];
foreach ($todas_dem as $_d_cnt) {
    if ($_d_cnt['faltante_neto'] > 0) {
        $cnt_dem['faltante']++;
    } elseif ($_d_cnt['stock_actual'] < $_d_cnt['demanda_pedidos']) {
        $cnt_dem['produccion']++;
    } else {
        $cnt_dem['cubierto']++;
    }
}
$tabs_demanda = [
    'faltante'   => ['label' => 'Con faltante',  'cnt' => $cnt_dem['faltante']],
    'produccion' => ['label' => 'En producción', 'cnt' => $cnt_dem['produccion']],
    'cubierto'   => ['label' => 'Cubiertos',     'cnt' => $cnt_dem['cubierto']],
    ''           => ['label' => 'Todos',         'cnt' => $cnt_dem['todos']],
];
?>
<form method="GET" action="index.php" class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm mb-4">
    <input type="hidden" name="modulo" value="pedidos">
    <input type="hidden" name="vista" value="demanda">
    <?php if ($dem_estado !== ''): ?>
        <input type="hidden" name="dem_estado" value="<?= htmlspecialchars($dem_estado) ?>">
    <?php endif; ?>
    <?php if ($dem_mercado !== ''): ?>
        <input type="hidden" name="dem_mercado" value="<?= htmlspecialchars($dem_mercado) ?>">
    <?php endif; ?>
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div class="flex-1">
            <label class="block text-xs font-bold text-slate-700 mb-1">Buscar personaje o código</label>
            <input type="text" name="dem_buscar" value="<?= htmlspecialchars($dem_buscar) ?>" placeholder="Ej. Harry Potter, Abejita, 1PB..."
                   class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-slate-400">
        </div>
        <div class="flex items-center gap-4">
            <a href="index.php?modulo=pedidos&vista=demanda" class="text-xs font-bold text-slate-600 hover:text-slate-900 transition">
                Limpiar
            </a>
            <button type="submit" class="inline-flex items-center gap-2 px-5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                <i class="fa-solid fa-magnifying-glass"></i> Filtrar
            </button>
            <a href="imprimir_demanda.php?<?= htmlspecialchars(http_build_query(array_filter(['dem_estado' => $dem_estado, 'dem_mercado' => $dem_mercado, 'dem_buscar' => $dem_buscar]))) ?>" target="_blank" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 text-xs font-bold transition">
                <i class="fa-solid fa-print"></i> Imprimir
            </a>
        </div>
    </div>
    <?php $res_dem=0;$res_stk=0;$res_prod=0;$res_falt=0;$res_loc=0;$res_exp=0; foreach($demanda_filas as $_r){ $d_p=intval($_r["demanda_pedidos"]??0); $s_a=intval($_r["stock_actual"]??0); $e_p=intval($_r["en_produccion"]??0); $res_dem+=$d_p; $res_stk+=$s_a; $res_prod+=$e_p; $res_falt+=max(0,$d_p-$s_a-$e_p); $res_loc+=intval($_r["demanda_local"]??0); $res_exp+=intval($_r["demanda_foraneo"]??0); } ?><div class="mt-3 flex flex-wrap items-center text-xs text-slate-500" style="gap: 6px 16px;"><span class="font-bold text-slate-700"><?= number_format(count($demanda_filas)) ?> personajes</span><span>Demanda: <strong class="pb-subtitle"><?= number_format($res_dem) ?> pzas</strong><?php if ($dem_mercado === '' && $res_exp > 0): ?> <span class="text-slate-400">(Local: <strong class="text-slate-600"><?= number_format($res_loc) ?></strong> · Exportación: <strong class="text-sky-700"><?= number_format($res_exp) ?></strong>)</span><?php endif; ?></span><span>Stock: <strong class="text-emerald-600"><?= number_format($res_stk) ?> pzas</strong></span><span>En producción: <strong class="text-indigo-700"><?= number_format($res_prod) ?> pzas</strong></span><span>Faltante neto: <strong class="text-amber-700"><?= number_format($res_falt) ?> pzas</strong></span></div>
</form>

<div style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 14px;">
    <div style="display: inline-flex; align-items: center; gap: 4px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 4px; box-shadow: 0 1px 2px rgba(15,23,42,0.04);">
        <span style="font-size: 11px; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.06em; padding: 0 10px;">Mercado</span>
        <?php
        $mercados_tabs = [
            ''        => ['label' => 'Todos',       'icon' => 'fa-layer-group',  'bg' => '#0f172a'],
            'local'   => ['label' => 'Local',       'icon' => 'fa-location-dot', 'bg' => '#0f172a'],
            'foraneo' => ['label' => 'Exportación', 'icon' => 'fa-globe',        'bg' => '#0284c7'],
        ];
        foreach ($mercados_tabs as $mk => $minfo):
            $activo_m = ($dem_mercado === $mk);
            $q_m = array_filter([
                'modulo'      => 'pedidos',
                'vista'       => 'demanda',
                'dem_mercado' => $mk,
                'dem_estado'  => $dem_estado,
                'dem_buscar'  => $dem_buscar,
            ], function ($v) { return $v !== ''; });
            $estilo_btn = $activo_m
                ? 'background:' . $minfo['bg'] . '; color:#ffffff; box-shadow:0 1px 2px rgba(15,23,42,0.12);'
                : 'background:transparent; color:#475569;';
        ?>
            <a href="index.php?<?= htmlspecialchars(http_build_query($q_m)) ?>"
               style="display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; border-radius: 8px; font-size: 12px; font-weight: 700; text-decoration: none; transition: all 0.15s ease; <?= $estilo_btn ?>">
                <i class="fa-solid <?= $minfo['icon'] ?>" style="font-size: 11px;"></i>
                <span><?= $minfo['label'] ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<div class="flex flex-wrap items-center gap-2 mb-4">
    <?php foreach ($tabs_demanda as $k => $info):
        $activo_dem = ($dem_estado === $k);
        $q_dem = array_filter([
            'modulo'     => 'pedidos',
            'vista'      => 'demanda',
            'dem_estado' => $k,
            'dem_buscar' => $dem_buscar,
            'dem_mercado' => $dem_mercado,
        ], function($v){ return $v !== '' && $v !== null; });
    ?>
        <a href="index.php?<?= htmlspecialchars(http_build_query($q_dem)) ?>"
           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold transition <?= $activo_dem ? 'pb-btn-primary text-white shadow-sm' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
            <span><?= $info['label'] ?></span>
            <span class="px-2 py-0.5 rounded-full text-[11px] <?= $activo_dem ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' ?>"><?= number_format($info['cnt']) ?></span>
        </a>
    <?php endforeach; ?>
</div>

<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                <tr>
                    <th class="px-5 py-3.5">Personaje / Modelo</th>
                    <th class="px-5 py-3.5 text-center">Pedidos Activos</th>
                    <th class="px-5 py-3.5">Clientes</th>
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
                        <td colspan="8" class="px-5 py-10 text-center text-slate-400">
                            <?= $dem_estado === 'faltante'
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
                            <td class="px-5 py-3.5">
                                <?php if (!empty($df['clientes_lista'])): ?>
                                    <div class="flex flex-wrap gap-1.5 max-w-md">
                                        <?php foreach ($df['clientes_lista'] as $c_nom => $c_pzas):
                                            $es_exp = (($df['clientes_tipo'][$c_nom] ?? 'local') === 'foraneo'); ?>
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-sm font-semibold <?= $es_exp ? 'bg-sky-50 text-sky-900 border border-sky-200' : 'bg-slate-100 text-slate-800' ?>">
                                                <?php if ($es_exp): ?><i class="fa-solid fa-globe text-sky-600 text-xs" title="Exportación"></i><?php endif; ?>
                                                <?= htmlspecialchars($c_nom) ?>
                                                <span class="font-bold <?= $es_exp ? 'text-sky-700' : 'pb-subtitle' ?>">(<?= number_format($c_pzas) ?>)</span>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-slate-300 text-xs">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3.5 text-center font-bold pb-subtitle">
                                <div><?= number_format($df['demanda_pedidos']) ?> pzas</div>
                                <?php if (intval($df['demanda_foraneo'] ?? 0) > 0): ?>
                                    <div class="text-[13px] font-semibold text-slate-600 mt-1 whitespace-nowrap">
                                        Local: <span class="font-bold text-slate-900"><?= number_format($df['demanda_local'] ?? 0) ?></span> · Exp: <span class="font-bold text-sky-700"><?= number_format($df['demanda_foraneo'] ?? 0) ?></span>
                                    </div>
                                <?php endif; ?>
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
                                <?php if ($falt > 0):
                                    $disp_tot = intval($df['stock_actual']) + intval($df['en_produccion']);
                                    $d_loc_f  = intval($df['demanda_local'] ?? 0);
                                    $d_exp_f  = intval($df['demanda_foraneo'] ?? 0);
                                    $falt_loc = max(0, $d_loc_f - $disp_tot);
                                    $sobra_l  = max(0, $disp_tot - $d_loc_f);
                                    $falt_exp = max(0, $d_exp_f - $sobra_l);
                                ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800">
                                        Faltan <?= number_format($falt) ?> pzas
                                    </span>
                                    <?php if ($falt_exp > 0): ?>
                                        <div class="text-[13px] font-semibold text-slate-600 mt-1.5 whitespace-nowrap">
                                            Local: <span class="font-bold text-slate-900"><?= number_format($falt_loc) ?></span> · Exp: <span class="font-bold text-sky-700"><?= number_format($falt_exp) ?></span>
                                        </div>
                                    <?php endif; ?>
                                <?php elseif ($df['stock_actual'] >= $df['demanda_pedidos']): ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-700">
                                        Cubierto
                                    </span>
                                <?php elseif ($cubierto_total): ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-100 text-indigo-700">
                                        En producción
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

<!-- Modal: Fusionar Pedidos -->
<div id="modal-fusionar-pedidos" class="hidden fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-3xl max-h-[90vh] flex flex-col overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <i class="fa-solid fa-code-merge" style="color:#6a0973;"></i>
                <h3 class="font-bold text-base pb-title">Fusionar Pedidos en Folio Nuevo</h3>
            </div>
            <button type="button" onclick="cerrarModalFusionPedidos()" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <div id="fusion-cuerpo" class="flex-1 overflow-y-auto p-5 text-sm space-y-4">
            <div class="px-3.5 py-2.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs leading-relaxed">
                <i class="fa-solid fa-shield-halved mr-1"></i>
                <strong>Regla de integridad:</strong> solo se muestran clientes con 2 o más pedidos <strong>100% pendientes</strong> (0 piezas surtidas y sin ventas asociadas). Si un pedido ya tiene surtido parcial, reversa primero su venta antes de fusionar.
            </div>
            <div id="fusion-estado-carga" class="text-center py-6 text-slate-400 text-xs font-semibold">
                Cargando pedidos elegibles...
            </div>
            <div id="fusion-contenido" class="hidden space-y-4">
                <div>
                    <label for="fusion-cliente-sel" class="block text-xs font-bold text-slate-700 mb-1">1. Selecciona el cliente</label>
                    <select id="fusion-cliente-sel" onchange="renderPedidosClienteFusion()"
                            class="w-full border border-slate-300 rounded-xl px-3 py-2 text-sm bg-white focus:outline-none focus:border-slate-500">
                    </select>
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <span class="text-xs font-bold text-slate-700">2. Marca los pedidos a fusionar (mínimo 2)</span>
                        <span id="fusion-sel-count" class="text-xs font-bold" style="color:#6a0973;">0 seleccionados</span>
                    </div>
                    <div id="fusion-lista-pedidos" class="space-y-2"></div>
                </div>
                <div id="fusion-alerta-conflicto" class="hidden px-3.5 py-2.5 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs font-semibold"></div>
                <div id="fusion-preview-wrap" class="hidden">
                    <div class="flex items-center justify-between mb-1.5">
                        <span class="text-xs font-bold text-slate-700">3. Vista previa del nuevo folio consolidado</span>
                        <span id="fusion-preview-totales" class="text-xs font-bold text-slate-700"></span>
                    </div>
                    <div class="border border-slate-200 rounded-xl overflow-hidden">
                        <div class="max-h-52 overflow-y-auto">
                            <table class="w-full text-xs text-left">
                                <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase">
                                    <tr>
                                        <th class="px-3 py-2">Modelo</th>
                                        <th class="px-3 py-2 text-center">Piezas</th>
                                        <th class="px-3 py-2 text-right">Precio Unit.</th>
                                        <th class="px-3 py-2 text-right">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody id="fusion-preview-tbody" class="divide-y divide-slate-100"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div>
                    <label for="fusion-notas" class="block text-xs font-bold text-slate-700 mb-1">Notas adicionales (opcional)</label>
                    <textarea id="fusion-notas" rows="2" placeholder="Observaciones para el nuevo pedido consolidado..."
                              class="w-full border border-slate-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-slate-500"></textarea>
                </div>
            </div>
        </div>
        <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2">
            <span class="text-[11px] text-slate-500">Se generará un folio nuevo con fecha actual y los originales quedarán archivados.</span>
            <div class="flex items-center gap-2">
                <button type="button" onclick="cerrarModalFusionPedidos()" class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold transition">Cancelar</button>
                <button type="button" id="btn-confirmar-fusion" onclick="ejecutarFusionPedidos()" disabled
                        class="pb-btn-primary px-4 py-2 rounded-xl text-xs font-bold transition opacity-50 cursor-not-allowed">
                    <i class="fa-solid fa-code-merge mr-1"></i> Fusionar en folio nuevo
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Detalle de Pedido -->
<div id="modal-detalle-pedido" class="hidden fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-2 sm:p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-6xl max-h-[90vh] flex flex-col overflow-hidden" style="max-height: 90vh;">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between shrink-0">
            <h3 id="det-titulo" class="font-bold text-base pb-title">Detalle del Pedido</h3>
            <button type="button" onclick="cerrarModalDetalle()" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <div id="det-cuerpo" class="flex-1 min-h-0 overflow-y-auto p-5 text-sm">
            Cargando...
        </div>
        <div id="det-footer" class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex flex-wrap justify-end gap-2 shrink-0">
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
const PB_CLIENTES_TARIFAS = <?php
    $__tar = [];
    foreach ($clientes_arr as $__cl) {
        if (isset($__cl['precio_fijo']) && $__cl['precio_fijo'] !== null && floatval($__cl['precio_fijo']) > 0) {
            $__tar[intval($__cl['id'])] = floatval($__cl['precio_fijo']);
        }
    }
    echo json_encode($__tar);
?>;

function obtenerPrecioAutomaticoPedido(clienteId, productoId) {
    const cid = parseInt(clienteId || 0, 10);
    if (cid > 0 && PB_CLIENTES_TARIFAS[cid] !== undefined) {
        return parseFloat(PB_CLIENTES_TARIFAS[cid]);
    }
    const pid = parseInt(productoId || 0, 10);
    if (pid > 0) {
        const prod = PB_PRODUCTOS.find(p => parseInt(p.id, 10) === pid);
        if (prod && parseFloat(prod.precio || 0) > 0) {
            return parseFloat(prod.precio);
        }
    }
    return 300.00;
}

function actualizarPrecioFila(selectEl) {
    if (!selectEl) return;
    const row = selectEl.closest('.pb-partida-row');
    if (!row) return;
    const selCli = document.getElementById('nuevo-pedido-cliente');
    const cid = selCli ? selCli.value : 0;
    const pu = obtenerPrecioAutomaticoPedido(cid, selectEl.value);
    const inpPrecio = row.querySelector('input[name="precio_unitario[]"]');
    if (inpPrecio) inpPrecio.value = pu.toFixed(2);
}

function actualizarPreciosPedidoNuevo() {
    document.querySelectorAll('#contenedor-partidas .pb-partida-row select[name="producto_id[]"]').forEach(sel => {
        actualizarPrecioFila(sel);
    });
    if (typeof recalcularResumen === 'function') recalcularResumen();
}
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

function analizarTextoPedido() {
    const ta = document.getElementById("texto-pedido-crudo");
    const st = document.getElementById("estado-parser-texto");
    const raw = (ta ? ta.value : "").trim();
    if (!raw) {
        if (st) st.innerHTML = `<span class="text-amber-700 font-semibold">Pega primero una lista o texto para analizar.</span>`;
        return;
    }

    const fragmentos = raw.split(/\r?\n|;|•|\|/);
    const parseados = [];
    const reInlinePairs = /([A-Za-zÁÉÍÓÚÑáéíóúñ][A-Za-zÁÉÍÓÚÑáéíóúñ0-9\s\.\-\/]*?)\s+(?:x\s*)?(\d{1,3})(?=(?:\s+[A-Za-zÁÉÍÓÚÑáéíóúñ])|$)/g;

    fragmentos.forEach(frag => {
        const partesComa = (frag.match(/,/g) || []).length >= 1 && !/\d/.test(frag.split(",")[0])
            ? [frag]
            : frag.split(",");

        partesComa.forEach(sub => {
            const subLimpio = sub.trim();
            if (!subLimpio) return;

            const inlineMatches = [...subLimpio.matchAll(reInlinePairs)];
            const segmentos = inlineMatches.length > 1
                ? inlineMatches.map(m => `${m[1].trim()} ${m[2]}`)
                : [subLimpio];

            segmentos.forEach(seg => {
                const item = extraerLineaCantidadYNombre(seg);
                if (!item) return;
                const match = buscarCoincidenciaProducto(item.nombreTexto);
                parseados.push({
                    cantidad: item.cantidad,
                    nombreTexto: item.nombreTexto,
                    productoId: match.id,
                    nivel: match.nivel,
                    sugerencia: match.sugerencia
                });
            });
        });
    });

    if (parseados.length === 0) {
        if (st) st.innerHTML = `<span class="text-red-600 font-semibold">No se detectaron partidas con nombre y cantidad.</span>`;
        return;
    }

    const cont = document.getElementById("contenedor-partidas");
    cont.innerHTML = "";

    let okCount = 0, revCount = 0, errCount = 0;
    parseados.forEach(p => {
        if (p.nivel === "ok") okCount++;
        else if (p.nivel === "revisar") revCount++;
        else errCount++;

        agregarFilaProducto({
            productoId: p.productoId,
            cantidad: p.cantidad,
            precio: obtenerPrecioAutomaticoPedido(document.getElementById('nuevo-pedido-cliente')?.value, p.productoId),
            textoDetectado: p.nombreTexto,
            nivel: p.nivel
        });
    });

    const origenSel = document.getElementById("nuevo-pedido-origen");
    if (origenSel && origenSel.value === "manual") {
        origenSel.value = "wa_texto";
    }

    if (st) {
        st.innerHTML = `<span class="font-bold text-slate-700">${parseados.length} partidas:</span> `
            + `<span class="text-emerald-700 font-bold">${okCount} claras</span> · `
            + `<span class="text-amber-700 font-bold">${revCount} revisar</span> · `
            + `<span class="text-red-600 font-bold">${errCount} sin match</span>`;
    }
}

function procesarPDFPedido(input) {
    const file = input.files && input.files[0];
    const st = document.getElementById("estado-parser-texto");
    if (!file) return;

    if (!window.pdfjsLib) {
        if (st) st.innerHTML = `<span class="text-amber-700 font-semibold">No se cargó el lector PDF; pega el texto manualmente.</span>`;
        input.value = "";
        return;
    }

    if (st) st.innerHTML = `<span class="text-slate-600 font-semibold"><i class="fa-solid fa-spinner fa-spin mr-1"></i>Leyendo PDF...</span>`;

    const reader = new FileReader();
    reader.onload = async function() {
        try {
            const typedarray = new Uint8Array(this.result);
            const pdf = await window.pdfjsLib.getDocument({ data: typedarray }).promise;
            const lineasTotales = [];

            for (let pageNum = 1; pageNum <= pdf.numPages; pageNum++) {
                const page = await pdf.getPage(pageNum);
                const content = await page.getTextContent();
                let lastY = null;
                let lineaActual = "";

                for (const it of (content.items || [])) {
                    const str = String(it.str || "").trim();
                    if (!str) continue;
                    const y = Array.isArray(it.transform) ? Math.round(it.transform[5]) : null;
                    if (lastY !== null && y !== null && Math.abs(y - lastY) > 4) {
                        if (lineaActual.trim()) lineasTotales.push(lineaActual.trim());
                        lineaActual = str;
                    } else {
                        lineaActual += (lineaActual ? " " : "") + str;
                    }
                    if (y !== null) lastY = y;
                }
                if (lineaActual.trim()) lineasTotales.push(lineaActual.trim());
            }

            const limpio = lineasTotales.join("\n").trim();
            if (!limpio) {
                if (st) st.innerHTML = `<span class="text-amber-700 font-semibold">El PDF es imagen/escaneo sin texto seleccionable. Pega o escribe las partidas.</span>`;
                input.value = "";
                return;
            }

            const ta = document.getElementById("texto-pedido-crudo");
            if (ta) {
                ta.value = limpio;
            }
            analizarTextoPedido();
        } catch (err) {
            if (st) st.innerHTML = `<span class="text-red-600 font-semibold">No se pudo leer el PDF. Pega el texto para analizarlo.</span>`;
        } finally {
            input.value = "";
        }
    };
    reader.readAsArrayBuffer(file);
}

function agregarFilaProducto(cfg = {}) {
    const cont = document.getElementById('contenedor-partidas');
    if (!cont) return;
    const row = document.createElement('div');

    const nivel = cfg.nivel || 'manual';
    let borderClass = 'border-slate-200 bg-slate-50/70';
    let badgeHtml = '';
    if (nivel === 'ok') {
        borderClass = 'border-emerald-200 bg-emerald-50/40';
        badgeHtml = `<span class="text-[10px] font-bold text-emerald-700">Texto: "${escapeHtml(cfg.textoDetectado || '')}"</span>`;
    } else if (nivel === 'revisar') {
        borderClass = 'border-amber-200 bg-amber-50/50';
        badgeHtml = `<span class="text-[10px] font-bold text-amber-800">Sugerencia de "${escapeHtml(cfg.textoDetectado || '')}" — confirma</span>`;
    } else if (nivel === 'sin_match') {
        borderClass = 'border-red-200 bg-red-50/40';
        badgeHtml = `<span class="text-[10px] font-bold text-red-600">No reconocido: "${escapeHtml(cfg.textoDetectado || '')}" — selecciona modelo</span>`;
    }

    row.className = `pb-partida-row px-3 py-2 rounded-xl border ${borderClass}`;

    let opts = '<option value="">-- Selecciona modelo --</option>';
    PB_PRODUCTOS.forEach(p => {
        const stock = parseInt(p.cantidad_disponible || 0, 10);
        const sel = (String(cfg.productoId || '') === String(p.id)) ? 'selected' : '';
        opts += `<option value="${p.id}" ${sel}>${escapeHtml(p.nombre)} [Stock: ${stock}]</option>`;
    });

    const cantVal   = parseInt(cfg.cantidad || 1, 10);
    const _cidActual = document.getElementById('nuevo-pedido-cliente')?.value || 0;
    const _puAuto = (cfg.precio !== undefined && cfg.precio !== null) ? parseFloat(cfg.precio) : obtenerPrecioAutomaticoPedido(_cidActual, cfg.productoId);
    const precioVal = _puAuto.toFixed(2);

    row.innerHTML = `
        <div class="flex items-center gap-2">
            <div class="flex-1 min-w-0">
                <select name="producto_id[]" required onchange="limpiarAlertaFila(this); actualizarPrecioFila(this); recalcularResumen();"
                        class="w-full border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs bg-white font-medium text-slate-800">${opts}</select>
            </div>
            <div class="w-24 shrink-0">
                <input type="number" name="cantidad[]" min="1" value="${cantVal > 0 ? cantVal : 1}" required oninput="recalcularResumen()"
                       class="w-full border border-slate-200 rounded-lg px-2 py-1.5 text-xs text-center font-bold bg-white" title="Cantidad" placeholder="Cant.">
            </div>
            <input type="hidden" name="precio_unitario[]" value="${precioVal}">
            <button type="button" onclick="this.closest('.pb-partida-row').remove(); recalcularResumen();"
                    class="w-8 h-8 shrink-0 rounded-lg bg-red-50 hover:bg-red-100 text-red-600 text-xs inline-flex items-center justify-center transition"
                    title="Quitar modelo">
                <i class="fa-solid fa-trash"></i>
            </button>
        </div>
        ${badgeHtml ? `<div class="mt-1">${badgeHtml}</div>` : ''}
    `;
    cont.appendChild(row);
    recalcularResumen();
}

function limpiarAlertaFila(selectEl) {
    if (!selectEl || !selectEl.value) return;
    const box = selectEl.closest('.pb-partida-row');
    if (box) {
        box.className = 'pb-partida-row px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/70';
    }
}

function validarEnvioPedido() {
    const selects = Array.from(document.querySelectorAll('#contenedor-partidas select[name="producto_id[]"]'));
    if (selects.length === 0) {
        alert('Agrega al menos un modelo al pedido antes de guardar.');
        return false;
    }
    for (const s of selects) {
        if (!s.value) {
            s.focus();
            alert('Hay una partida sin modelo seleccionado. Selecciona un personaje o bórrala con el bote de basura.');
            return false;
        }
    }
    return true;
}

function recalcularResumen() {
    let modelos = 0, piezas = 0;
    document.querySelectorAll('#contenedor-partidas > .pb-partida-row').forEach(r => {
        const pid = r.querySelector('select[name="producto_id[]"]')?.value || '';
        const c = parseInt(r.querySelector('input[name="cantidad[]"]')?.value || 0, 10);
        if (pid) modelos++;
        if (c > 0) piezas += c;
    });
    const elMod = document.getElementById('resumen-modelos');
    const elPza = document.getElementById('resumen-piezas');
    if (elMod) elMod.textContent = modelos;
    if (elPza) elPza.textContent = piezas;
}

function cerrarModalDetalle() {
    document.getElementById('modal-detalle-pedido').classList.add('hidden');
}

function fmtDinero(v) {
    return '$' + Number(v || 0).toLocaleString('es-MX', {minimumFractionDigits: 0, maximumFractionDigits: 0});
}

function renderFilaItem(it, estadoPedido, activo, esPendiente) {
    const detId    = parseInt(it.id || 0, 10);
    const stock    = Math.max(0, parseInt(it.cantidad_disponible || 0, 10));
    const ped      = Math.max(0, parseInt(it.cantidad_pedida || 0, 10));
    const ent      = Math.max(0, parseInt(it.cantidad_entregada || 0, 10));
    const pend     = Math.max(0, parseInt(it.cantidad_pendiente || 0, 10));
    const canc     = Math.max(0, parseInt(it.cantidad_cancelada || 0, 10));
    const globalD  = parseInt(it.demanda_global || 0, 10);
    const enProd   = parseInt(it.en_produccion || 0, 10);
    const precio   = parseFloat(it.precio_unitario || 0) > 0 ? parseFloat(it.precio_unitario) : 300;
    const surtible = Math.min(stock, pend);
    const puedeSurtir = activo && esPendiente && surtible > 0;
    const fueEliminado = (it.estatus === 'cancelado') || (canc > 0 && ent === 0 && pend === 0);

    let estatusBadge = '';
    if (estadoPedido === 'cancelado') {
        estatusBadge = '<span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 font-bold">Cancelado</span>';
    } else if (fueEliminado) {
        estatusBadge = '<span class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-600 font-bold">Eliminado</span>';
    } else if (!esPendiente || pend <= 0) {
        estatusBadge = '<span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-bold">Entregado</span>';
    } else if (stock >= pend) {
        estatusBadge = '<span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-bold">Disponible</span>';
    } else if (stock > 0) {
        const faltan = pend - stock;
        estatusBadge = `<span class="px-2 py-0.5 rounded-full pb-badge-turquoise font-bold">Parcial (faltan ${faltan})</span>`;
    } else {
        estatusBadge = `<span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-bold">Sin stock (faltan ${pend})</span>`;
    }

    const enProdCell = enProd > 0
        ? `<span class="px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700 font-bold">${enProd} pzas</span>`
        : '<span class="text-slate-300">—</span>';

    const chkCell = puedeSurtir
        ? `<input type="checkbox" class="chk-surtir-item rounded border-slate-300 cursor-pointer" checked
                  data-pid="${it.producto_id}" data-surtible="${surtible}" data-precio="${precio}"
                  onchange="recalcularSeleccionDetalle()">`
        : `<input type="checkbox" disabled class="rounded border-slate-200 opacity-40">`;

    const stockClass = !esPendiente
        ? 'text-slate-500'
        : (stock >= pend ? 'text-emerald-600' : (stock > 0 ? 'text-amber-600' : 'text-red-600'));

    const accionesItem = (activo && esPendiente && pend > 0)
        ? `
            <div class="inline-flex items-center justify-end gap-1">
                <button type="button" onclick="editarCantidadPartida(${detId}, ${ped}, ${ent}, '${escapeJs(it.producto_nombre)}')"
                        class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-indigo-100 text-slate-600 hover:text-indigo-700 transition"
                        title="Modificar cantidad pedida">
                    <i class="fa-solid fa-pen text-[11px]"></i>
                </button>
                <button type="button" onclick="quitarPartidaPedido(${detId}, ${pend}, ${ent}, '${escapeJs(it.producto_nombre)}')"
                        class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition"
                        title="Quitar / cancelar pendiente de este personaje">
                    <i class="fa-solid fa-trash text-[11px]"></i>
                </button>
            </div>
        `
        : '<span class="text-slate-300">—</span>';

    return `
                <tr class="${esPendiente ? 'hover:bg-slate-50/80 transition-colors' : 'bg-slate-50/40 text-slate-500'}">
            <td class="px-2 py-2 text-center">${chkCell}</td>
            <td class="px-2 py-2 font-semibold ${esPendiente ? 'text-slate-800' : 'text-slate-600'}">${escapeHtml(it.producto_nombre)}</td>
            <td class="px-2 py-2 text-center font-semibold text-slate-700">${ped}</td>
            <td class="px-2 py-2 text-center font-bold ${stockClass}">${stock}</td>
            <td class="px-2 py-2 text-center text-slate-500">${ent}</td>
            <td class="px-2 py-2 text-center font-bold ${pend > 0 ? 'pb-subtitle' : 'text-slate-400'}">${pend}</td>
            <td class="px-2 py-2 text-center">${puedeSurtir ? `<input type="number" class="inp-surtir-cant w-14 text-center text-xs font-bold border border-slate-300 rounded-lg py-1 bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none" min="1" max="${surtible}" value="${surtible}" data-pid="${it.producto_id}" data-max="${surtible}" oninput="onCambiarCantSurtir(this)">` : '<span class="text-slate-300">—</span>'}</td>
            <td class="px-2 py-2 text-center whitespace-nowrap">${esPendiente ? enProdCell : '<span class="text-slate-300">—</span>'}</td>
            <td class="px-2 py-2 whitespace-nowrap">${estatusBadge}</td>
            <td class="px-2 py-2 text-right whitespace-nowrap">${accionesItem}</td>
        </tr>
    `;
}

function verDetallePedido(id) {
    PEDIDO_ID_ACTUAL = id;
    const modal = document.getElementById('modal-detalle-pedido');
    const cuerpo = document.getElementById('det-cuerpo');
    cuerpo.innerHTML = '<div class="py-8 text-center text-slate-400">Cargando detalle...</div>';
    modal.classList.remove('hidden');

    fetch('pedidos_acciones.php?accion=detalle&id=' + encodeURIComponent(id))
        .then(r => r.json())
        .then(data => {
            if (!data.ok) {
                cuerpo.innerHTML = '<div class="text-red-600 font-bold">' + escapeHtml(data.error || 'Error') + '</div>';
                return;
            }
            DETALLE_ACTUAL = data;
            const p = data.pedido;
            document.getElementById('det-titulo').textContent = 'Pedido ' + p.folio_pedido;

            const cmpAlf = (a, b) => String(a.producto_nombre || '').localeCompare(String(b.producto_nombre || ''), 'es', {sensitivity: 'base'});
            const pendientesItems = data.items.filter(it => Math.max(0, parseInt(it.cantidad_pendiente || 0, 10)) > 0).sort(cmpAlf);
            const entregadosItems = data.items.filter(it => Math.max(0, parseInt(it.cantidad_pendiente || 0, 10)) <= 0).sort(cmpAlf);

            let montoPendTot = 0;
            pendientesItems.forEach(it => {
                const pend = Math.max(0, parseInt(it.cantidad_pendiente || 0, 10));
                const precio = parseFloat(it.precio_unitario || 0) > 0 ? parseFloat(it.precio_unitario) : 300;
                montoPendTot += pend * precio;
            });

            const activo = (p.estado === 'pendiente' || p.estado === 'parcial') && parseInt(p.total_pendientes || 0, 10) > 0;

            let html = `
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 mb-4 bg-slate-50 p-3.5 rounded-xl border border-slate-200 text-xs">
                    <div>
                        <span class="text-slate-400 font-bold block">CLIENTE</span>
                        <strong class="text-slate-800 text-sm">${escapeHtml(p.nombre_negocio || 'Sin cliente')}</strong>
                        <div class="uppercase pb-title font-bold mt-0.5">${escapeHtml(p.estado)}</div>
                    </div>
                    <div>
                        <span class="text-slate-400 font-bold block">AVANCE DEL PEDIDO</span>
                        <strong class="text-slate-800 text-sm">${p.total_entregadas} / ${p.total_piezas} pzas</strong>
                        <div class="text-slate-500 mt-0.5">${p.total_pendientes} pzas pendientes (${fmtDinero(montoPendTot)})</div>
                    </div>
                    <div>
                        <span class="text-slate-400 font-bold block">SELECCIONADO PARA SURTIR</span>
                        <strong id="det-pzas-disp" class="text-emerald-600 text-sm">0 pzas listas</strong>
                        <div id="det-pers-disp" class="text-slate-500 mt-0.5">0 de ${pendientesItems.length} personajes</div>
                    </div>
                    <div>
                        <span class="text-slate-400 font-bold block">MONTO A SURTIR HOY</span>
                        <strong id="det-monto-disp" class="text-emerald-600 text-sm">$0</strong>
                        <div id="det-msg-disp" class="text-slate-500 mt-0.5">Marca o desmarca modelos</div>
                    </div>
                </div>
            `;
            const ventasAsociadas = Array.isArray(data.ventas) ? data.ventas : [];
            if (ventasAsociadas.length > 0) {
                const badgesVentas = ventasAsociadas.map(v => {
                    const f = v.fecha_venta ? String(v.fecha_venta).slice(0, 16).replace('T', ' ') : '';
                    return `<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-emerald-200 text-emerald-900 font-semibold">` +
                           `<span>${escapeHtml(v.folio_venta || ('#' + v.id))}</span>` +
                           `<span class="text-emerald-600 font-bold">· ${parseInt(v.piezas || 0, 10)} pzas</span>` +
                           (f ? `<span class="text-slate-400 font-normal">(${escapeHtml(f)})</span>` : '') +
                           `</span>`;
                }).join('');
                html += `<div class="mb-4 p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-900"><strong class="block mb-1.5">Folios de venta asociados (${ventasAsociadas.length}):</strong><div class="flex flex-wrap gap-1.5">${badgesVentas}</div></div>`;
            }
            if (p.notas) {
                html += `<div class="mb-4 p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 whitespace-pre-line"><strong>Notas:</strong> ${escapeHtml(p.notas)}</div>`;
            }

                        const theadHtml = `
                <thead class="bg-slate-100/80 border-b border-slate-200 text-[11px] font-bold text-slate-600 uppercase tracking-wide">
                    <tr>
                        <th class="px-2 py-2 text-center w-8">
                            ${activo ? '<input type="checkbox" id="chk-surtir-todos" checked onchange="toggleTodosSurtir(this.checked)" class="rounded border-slate-300 cursor-pointer" title="Seleccionar todos los disponibles">' : ''}
                        </th>
                        <th class="px-2 py-2 whitespace-nowrap">Modelo</th>
                        <th class="px-2 py-2 text-center whitespace-nowrap">Pedido</th>
                        <th class="px-2 py-2 text-center whitespace-nowrap">Stock</th>
                        <th class="px-2 py-2 text-center whitespace-nowrap">Entregado</th>
                        <th class="px-2 py-2 text-center whitespace-nowrap">Pendiente</th>
                        <th class="px-2 py-2 text-center whitespace-nowrap">A Entregar</th>
                        <th class="px-2 py-2 text-center whitespace-nowrap" title="Piezas actualmente asignadas en Producción">En Producción</th>
                        <th class="px-2 py-2 whitespace-nowrap">Estatus</th>
                        <th class="px-2 py-2 text-right whitespace-nowrap">Ajustes</th>
                    </tr>
                </thead>
            `;

            let optsProd = '<option value="">-- Selecciona personaje --</option>';
            PB_PRODUCTOS.forEach(pr => {
                const st = parseInt(pr.cantidad_disponible || 0, 10);
                optsProd += `<option value="${pr.id}">${escapeHtml(pr.nombre)} [Stock: ${st}]</option>`;
            });

            html += `
                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                    <span class="inline-flex items-center gap-2 text-xs font-black uppercase tracking-wider pb-title" style="display:inline-flex; align-items:center; gap:6px;"><i class="fa-solid fa-hourglass-half"></i><span>Pendientes de entrega (${pendientesItems.length})</span></span>
                    <div class="flex items-center gap-3">
                        <span class="text-[11px] text-slate-400">Orden alfabético</span>
                        ${p.estado !== 'cancelado' ? `
                            <button type="button" onclick="toggleFormAgregarPartida()"
                                    class="pb-badge-turquoise px-2.5 py-1 rounded-lg text-xs font-bold transition" title="Agregar personaje al pedido">
                                <i class="fa-solid fa-plus mr-1"></i> Agregar personaje
                            </button>
                        ` : ''}
                    </div>
                </div>
            `;

            if (p.estado !== 'cancelado') {
                html += `
                    <div id="box-agregar-partida" class="hidden mb-3 p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="grid grid-cols-12 gap-2 items-end">
                            <div class="col-span-12 sm:col-span-6 relative">
                                <label class="block text-[11px] font-bold text-slate-600 mb-1">Personaje / Modelo</label>
                                <input type="hidden" id="add-prod-id" value="">
                                <div class="flex items-center gap-1.5">
                                    <input type="text" id="add-prod-buscar" autocomplete="off"
                                           placeholder="Escribe o dicta personaje / código..."
                                           oninput="filtrarPersonajesAgregar(this.value, false)"
                                           onfocus="filtrarPersonajesAgregar(this.value, false)"
                                           class="w-full border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs bg-white focus:outline-none focus:border-slate-400">
                                    <button type="button" id="btn-voz-add-prod" onclick="iniciarVozAgregarPartida()"
                                            title="Dictar personaje por voz"
                                            class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-600 text-xs transition shrink-0">
                                        <i class="fa-solid fa-microphone"></i>
                                    </button>
                                </div>
                                <div id="add-prod-sugerencias"
                                     class="hidden absolute z-30 left-0 right-0 mt-1 bg-white border border-slate-200 rounded-xl shadow-lg max-h-52 overflow-y-auto divide-y divide-slate-100"></div>
                                <div id="add-prod-voz-estado" class="hidden text-[11px] mt-1 font-semibold" style="color:#D90D98;"></div>
                            </div>
                            <div class="col-span-6 sm:col-span-2">
                                <label class="block text-[11px] font-bold text-slate-600 mb-1">Cantidad</label>
                                <input type="number" id="add-prod-cant" min="1" value="1" class="w-full border border-slate-200 rounded-lg px-2 py-1.5 text-xs text-center font-bold bg-white">
                            </div>
                            <div class="col-span-6 sm:col-span-2">
                                <label class="block text-[11px] font-bold text-slate-600 mb-1">Precio est.</label>
                                <input type="number" id="add-prod-precio" min="0" step="0.01" value="300.00" class="w-full border border-slate-200 rounded-lg px-2 py-1.5 text-xs text-right bg-white">
                            </div>
                            <div class="col-span-12 sm:col-span-2 flex justify-end">
                                <button type="button" onclick="guardarAgregarPartida(${p.id})"
                                        class="w-full pb-btn-primary px-3 py-1.5 rounded-lg text-xs font-bold shadow-sm">
                                    <i class="fa-solid fa-plus mr-1"></i> Sumar
                                </button>
                            </div>
                        </div>
                    </div>
                `;
            }

            if (pendientesItems.length > 0) {
                html += `<div class="overflow-x-auto border border-slate-200 rounded-xl mb-5"><table class="w-full text-xs text-left">${theadHtml}<tbody class="divide-y divide-slate-100">`;
                pendientesItems.forEach(it => { html += renderFilaItem(it, p.estado, activo, true); });
                html += '</tbody></table></div>';
            } else {
                html += `<div class="p-4 mb-5 rounded-xl bg-emerald-50/60 border border-emerald-200 text-xs text-emerald-800 font-semibold">No hay piezas pendientes en este pedido.</div>`;
            }

            if (entregadosItems.length > 0) {
                const elimCount = entregadosItems.filter(it => (it.estatus === 'cancelado') || (parseInt(it.cantidad_cancelada || 0, 10) > 0 && parseInt(it.cantidad_entregada || 0, 10) === 0)).length;
                const entCount = entregadosItems.length - elimCount;
                const partesResumen = [];
                if (entCount > 0) partesResumen.push(`${entCount} entregados`);
                if (elimCount > 0) partesResumen.push(`${elimCount} eliminados`);
                const textoResumen = partesResumen.length > 0 ? partesResumen.join(' · ') : `${entregadosItems.length} modelos`;
                html += `
                    <details class="group border border-slate-200 rounded-xl overflow-hidden bg-slate-50/40">
                        <summary class="px-4 py-2.5 bg-slate-100/80 cursor-pointer flex items-center justify-between text-xs font-bold text-slate-600 select-none">
                            <span><i class="fa-solid fa-list-check text-slate-500 mr-1.5"></i>Cerrados / sin pendiente (${textoResumen})</span>
                            <span class="text-[11px] text-slate-400 group-open:hidden">Mostrar</span>
                            <span class="text-[11px] text-slate-400 hidden group-open:inline">Ocultar</span>
                        </summary>
                        <div class="overflow-x-auto border-t border-slate-200 bg-white">
                            <table class="w-full text-xs text-left">
                                ${theadHtml}
                                <tbody class="divide-y divide-slate-100">
                                    ${entregadosItems.map(it => renderFilaItem(it, p.estado, false, false)).join('')}
                                </tbody>
                            </table>
                        </div>
                    </details>
                `;
            }

            cuerpo.innerHTML = html;
            recalcularSeleccionDetalle();
        })
        .catch(() => {
            cuerpo.innerHTML = '<div class="text-red-600 font-bold">Error de conexión al cargar el detalle.</div>';
        });
}

function imprimirPedidoPDF(id) {
    fetch('pedidos_acciones.php?accion=detalle&id=' + encodeURIComponent(id))
        .then(r => r.json())
        .then(data => {
            if (!data.ok) {
                alert(data.error || 'No se pudo generar el PDF.');
                return;
            }
            const p = data.pedido;
            const itemsActivos = data.items.filter(it => {
                const ped = parseInt(it.cantidad_pedida || 0, 10);
                const ent = parseInt(it.cantidad_entregada || 0, 10);
                const pen = parseInt(it.cantidad_pendiente || 0, 10);
                return (ped > 0 || ent > 0 || pen > 0);
            });
            const filas = itemsActivos.map(it => {
                const ped = parseInt(it.cantidad_pedida || 0, 10);
                const ent = parseInt(it.cantidad_entregada || 0, 10);
                const pen = parseInt(it.cantidad_pendiente || 0, 10);
                return `<tr>
                    <td style="padding:8px;border-bottom:1px solid #e2e8f0;">${escapeHtml(it.producto_nombre)}</td>
                    <td style="padding:8px;border-bottom:1px solid #e2e8f0;text-align:center;">${ped}</td>
                    <td style="padding:8px;border-bottom:1px solid #e2e8f0;text-align:center;">${ent}</td>
                    <td style="padding:8px;border-bottom:1px solid #e2e8f0;text-align:center;font-weight:bold;">${pen}</td>
                </tr>`;
            }).join('');

            const w = window.open('', '_blank', 'width=820,height=700');
            if (!w) {
                alert('Permite las ventanas emergentes para ver o guardar el PDF.');
                return;
            }
            w.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>${escapeHtml(p.folio_pedido)}</title>
                <style>body{font-family:Poppins,Arial,sans-serif;padding:28px;color:#0f172a;} h1{margin:0 0 6px;color:#6A0973;font-size:22px;} .meta{font-size:13px;color:#475569;margin-bottom:18px;} table{width:100%;border-collapse:collapse;font-size:13px;} th{background:#f8fafc;text-align:left;padding:8px;border-bottom:2px solid #cbd5e1;font-size:11px;text-transform:uppercase;color:#64748b;} @media print{.noprint{display:none;}}</style>
                </head><body>
                <div class="noprint" style="margin-bottom:16px;"><button onclick="window.print()" style="padding:8px 16px;background:#6A0973;color:#fff;border:0;border-radius:8px;font-weight:bold;cursor:pointer;">Imprimir / Guardar como PDF</button></div>
                <div style="display:flex;align-items:center;gap:14px;border-bottom:2px solid #6A0973;padding-bottom:10px;margin-bottom:16px;">
                    <img src="${window.location.origin}/logo-pinatas-bolita-final.png" alt="Piñatas Bolita" style="height:48px;width:auto;object-fit:contain;">
                    <div>
                        <h1 style="margin:0 0 4px;">Pedido ${escapeHtml(p.folio_pedido)}</h1>
                        <div class="meta" style="margin-bottom:0;"><strong>Cliente:</strong> ${escapeHtml(p.nombre_negocio || 'Sin cliente')} &nbsp;|&nbsp; <strong>Estado:</strong> ${escapeHtml(String(p.estado || '').toUpperCase())} &nbsp;|&nbsp; <strong>Avance:</strong> ${p.total_entregadas} / ${p.total_piezas} pzas (${p.total_pendientes} pend.)</div>
                    </div>
                </div>
                ${p.notas ? `<div style="background:#fffbeb;border:1px solid #fde68a;padding:10px 12px;border-radius:8px;margin-bottom:16px;font-size:12px;white-space:pre-line;"><strong>Notas:</strong> ${escapeHtml(p.notas)}</div>` : ''}
                <table><thead><tr><th>Modelo</th><th style="text-align:center;">Pedido</th><th style="text-align:center;">Entregado</th><th style="text-align:center;">Pendiente</th></tr></thead><tbody>${filas}</tbody></table>
                </body></html>`);
            w.document.close();
        })
        .catch(() => alert('Error al obtener los datos del pedido.'));
}

function imprimirPedidoTicket(id) {
    fetch('pedidos_acciones.php?accion=detalle&id=' + encodeURIComponent(id))
        .then(r => r.json())
        .then(data => {
            if (!data.ok) {
                alert(data.error || 'No se pudo generar el ticket.');
                return;
            }
            const p = data.pedido;
            const modalAbierto = !document.getElementById('modal-detalle-pedido')?.classList.contains('hidden') && parseInt(PEDIDO_ID_ACTUAL || 0, 10) === parseInt(id, 10);
            let seleccionModal = null;
            if (modalAbierto) {
                const chksModal = Array.from(document.querySelectorAll('#det-cuerpo .chk-surtir-item'));
                if (chksModal.length > 0) {
                    seleccionModal = {};
                    chksModal.forEach(chk => {
                        const prodId = String(chk.dataset.pid);
                        if (!chk.checked) {
                            seleccionModal[prodId] = 0;
                            return;
                        }
                        const maxS = parseInt(chk.dataset.surtible || 0, 10);
                        const inp = document.querySelector(`#det-cuerpo .inp-surtir-cant[data-pid="${prodId}"]`);
                        const v = inp ? parseInt(inp.value || 0, 10) : maxS;
                        seleccionModal[prodId] = isNaN(v) ? 0 : Math.max(0, Math.min(maxS, v));
                    });
                }
            }

            const itemsDisponibles = data.items
                .map(it => {
                    const pen = Math.max(0, parseInt(it.cantidad_pendiente || 0, 10));
                    const disp = Math.max(0, parseInt(it.cantidad_disponible || 0, 10));
                    let entregar = Math.min(pen, disp);
                    if (seleccionModal !== null) {
                        const key = String(it.producto_id);
                        entregar = Object.prototype.hasOwnProperty.call(seleccionModal, key)
                            ? Math.min(entregar, seleccionModal[key])
                            : 0;
                    }
                    return {
                        nombre: it.producto_nombre,
                        pen,
                        entregar
                    };
                })
                .filter(it => it.entregar > 0);

            if (itemsDisponibles.length === 0) {
                alert('Este pedido no tiene piezas disponibles en stock para entregar en este momento.');
                return;
            }

                        const totalEntregar = itemsDisponibles.reduce((acc, it) => acc + it.entregar, 0);
            const ahora = new Date();
            const pad2 = n => String(n).padStart(2, '0');
            const fechaImp = `${pad2(ahora.getDate())}/${pad2(ahora.getMonth()+1)}/${ahora.getFullYear()} ${pad2(ahora.getHours())}:${pad2(ahora.getMinutes())}`;
            const logoUrl = `${window.location.origin}/img/logo.png`;

            const filas = itemsDisponibles.map(it => `<tr>
                <td class="col-cant">${it.entregar}</td>
                <td class="col-mod">${escapeHtml(it.nombre)}</td>
            </tr>`).join('');

            const w = window.open('', '_blank');
            if (!w) {
                alert('Permite las ventanas emergentes para imprimir el ticket.');
                return;
            }
            w.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>Ticket Surtido - ${escapeHtml(p.folio_pedido)}</title>
                <style>
                    @page { size: 58mm auto; margin: 0; }
                    * { box-sizing: border-box; }
                    body { font-family: Arial, Helvetica, sans-serif; margin: 0; padding: 16px 0 32px; background: #fff; color: #000; -webkit-print-color-adjust: exact; }
                    .noprint-bar { width: 220px; margin: 0 auto 18px; padding: 10px; background: #f1f5f9; border-radius: 14px; display: flex; flex-direction: column; gap: 8px; }
                    .btn-imp { width: 100%; padding: 10px 14px; background: #D90D98; color: #fff; border: 0; border-radius: 10px; font-weight: 700; font-size: 13px; cursor: pointer; }
                    .btn-imp:hover { background: #b80a80; }
                    .btn-cerrar { width: 100%; padding: 9px 14px; background: #e2e8f0; color: #1e293b; border: 0; border-radius: 10px; font-weight: 700; font-size: 13px; cursor: pointer; }
                    .btn-cerrar:hover { background: #cbd5e1; }
                    .ticket { width: 54mm; margin: 0 auto; padding: 2mm 1mm; font-size: 11px; line-height: 1.35; }
                    .center { text-align: center; }
                    .logo { max-width: 34mm; height: auto; margin: 0 auto 4px; display: block; }
                    .titulo { font-size: 13px; font-weight: 800; letter-spacing: 0.3px; }
                    .sub { font-size: 10px; font-weight: 700; }
                    .sep { border-top: 1px dashed #000; margin: 6px 0; }
                    .meta { font-size: 11px; margin: 2px 0; }
                    .notas { font-size: 11px; border: 1px solid #000; padding: 4px; margin: 6px 0; }
                    table { width: 100%; border-collapse: collapse; font-size: 11px; }
                    th { text-align: left; border-bottom: 1px solid #000; padding: 3px 2px; font-size: 10px; font-weight: 800; }
                    td { padding: 3px 2px; vertical-align: top; font-weight: 700; }
                    .col-cant { width: 18%; text-align: left; }
                    .col-mod { width: 82%; word-break: break-word; }
                    .totales { font-size: 11px; margin-top: 4px; }
                    .totales div { display: flex; justify-content: space-between; margin: 2px 0; }
                    @media print {
                        body { padding: 0; }
                        .noprint-bar { display: none !important; }
                        .ticket { width: 54mm; padding: 1mm; }
                    }
                </style>
                </head><body>
                <div class="noprint-bar">
                    <button type="button" class="btn-imp" onclick="window.print()">&#128424; Imprimir Ticket</button>
                    <button type="button" class="btn-cerrar" onclick="window.close()">Cerrar</button>
                </div>
                <div class="ticket">
                    <img src="${logoUrl}" class="logo" onerror="this.style.display='none'">
                    <div class="center titulo">PIÑATAS BOLITA</div>
                    <div class="center sub">Piñatas Artesanales Mexicanas</div>
                    <div class="center sub">www.pinatasbolita.com</div>
                    <div class="sep"></div>
                    <div class="meta"><strong>Surtido Pedido:</strong> ${escapeHtml(p.folio_pedido)}</div>
                    <div class="meta"><strong>Impresión:</strong> ${fechaImp}</div>
                    <div class="sep"></div>
                    <div class="meta"><strong>Cliente:</strong><br>${escapeHtml(p.nombre_negocio || 'Sin cliente')}</div>
                    ${p.notas ? `<div class="notas" style="white-space:pre-line;"><strong>Notas:</strong> ${escapeHtml(p.notas)}</div>` : ''}
                    <div class="sep"></div>
                    <table>
                        <thead><tr><th class="col-cant">Cant</th><th class="col-mod">Producto</th></tr></thead>
                        <tbody>${filas}</tbody>
                    </table>
                    <div class="sep"></div>
                    <div class="totales">
                        <div><span>Modelos:</span><strong>${itemsDisponibles.length}</strong></div>
                        <div><span>A entregar hoy:</span><strong>${totalEntregar} pzas</strong></div>
                        <div><span>Pendiente pedido:</span><strong>${p.total_pendientes} pzas</strong></div>
                    </div>
                </div>
                </body></html>`);
            w.document.close();
        })
        .catch(() => alert('Error al obtener los datos del pedido.'));
}

function toggleFormAgregarPartida() {
    const box = document.getElementById('box-agregar-partida');
    if (!box) return;
    box.classList.toggle('hidden');
    if (!box.classList.contains('hidden')) {
        const inp = document.getElementById('add-prod-buscar');
        if (inp) setTimeout(() => inp.focus(), 50);
    }
}

function normalizarTxtPed(txt) {
    return String(txt || '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .trim();
}

function seleccionarPersonajeAgregar(pr) {
    const hid = document.getElementById('add-prod-id');
    const inp = document.getElementById('add-prod-buscar');
    const sug = document.getElementById('add-prod-sugerencias');
    const cant = document.getElementById('add-prod-cant');
    const st = parseInt(pr.cantidad_disponible || 0, 10);

    if (hid) hid.value = pr.id;
    if (inp) inp.value = `${pr.nombre} [Stock: ${st}]`;
    if (sug) sug.classList.add('hidden');
    if (cant) {
        cant.focus();
        cant.select();
    }
}

function filtrarPersonajesAgregar(texto, autoSeleccionar) {
    const hid = document.getElementById('add-prod-id');
    const sug = document.getElementById('add-prod-sugerencias');
    if (!sug) return;

    if (hid) hid.value = '';
    const q = normalizarTxtPed(texto);

    const matches = (typeof PB_PRODUCTOS !== 'undefined' ? PB_PRODUCTOS : []).filter(pr => {
        if (!q) return true;
        const nom = normalizarTxtPed(pr.nombre);
        const cod = normalizarTxtPed(pr.codigo_interno || '');
        return nom.includes(q) || cod.includes(q);
    });

    if (autoSeleccionar && q) {
        const exacto = matches.find(pr =>
            normalizarTxtPed(pr.nombre) === q || normalizarTxtPed(pr.codigo_interno || '') === q
        );
        if (exacto) {
            seleccionarPersonajeAgregar(exacto);
            return;
        }
        if (matches.length === 1) {
            seleccionarPersonajeAgregar(matches[0]);
            return;
        }
    }

    if (matches.length === 0) {
        sug.innerHTML = '<div class="px-3 py-2 text-xs text-slate-400">Sin coincidencias</div>';
        sug.classList.remove('hidden');
        return;
    }

    const top = matches.slice(0, 25);
    sug.innerHTML = top.map(pr => {
        const st = parseInt(pr.cantidad_disponible || 0, 10);
        const cod = pr.codigo_interno ? `<span class="text-[10px] text-slate-400 ml-1.5">${escapeHtml(pr.codigo_interno)}</span>` : '';
        return `<button type="button" onclick="seleccionarPersonajeAgregarPorId(${pr.id})"
                    class="w-full text-left px-3 py-2 hover:bg-slate-50 flex items-center justify-between text-xs transition">
                    <span class="font-semibold text-slate-800">${escapeHtml(pr.nombre)}${cod}</span>
                    <span class="text-[11px] font-bold ${st > 0 ? 'text-emerald-600' : 'text-rose-500'}">Stock: ${st}</span>
                </button>`;
    }).join('');
    sug.classList.remove('hidden');
}

function seleccionarPersonajeAgregarPorId(id) {
    const pr = (typeof PB_PRODUCTOS !== 'undefined' ? PB_PRODUCTOS : []).find(x => parseInt(x.id, 10) === parseInt(id, 10));
    if (pr) seleccionarPersonajeAgregar(pr);
}

let _pbSpeechRec = null;
function iniciarVozAgregarPartida() {
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    const est = document.getElementById('add-prod-voz-estado');
    const btn = document.getElementById('btn-voz-add-prod');

    if (!SpeechRecognition) {
        alert('Tu navegador no soporta dictado por voz. Usa Chrome o Edge.');
        return;
    }

    if (_pbSpeechRec) {
        try { _pbSpeechRec.stop(); } catch (e) {}
        _pbSpeechRec = null;
        return;
    }

    const rec = new SpeechRecognition();
    rec.lang = 'es-MX';
    rec.interimResults = false;
    rec.maxAlternatives = 1;
    _pbSpeechRec = rec;

    if (est) {
        est.textContent = 'Escuchando... di el nombre del personaje';
        est.classList.remove('hidden');
    }
    if (btn) {
        btn.style.backgroundColor = '#D90D98';
        btn.style.color = '#ffffff';
        btn.style.borderColor = '#D90D98';
    }

    const limpiarEstadoVoz = () => {
        _pbSpeechRec = null;
        if (btn) {
            btn.style.backgroundColor = '';
            btn.style.color = '';
            btn.style.borderColor = '';
        }
    };

    rec.onresult = (ev) => {
        const texto = (ev.results[0]?.[0]?.transcript || '').replace(/\.$/, '').trim();
        const inp = document.getElementById('add-prod-buscar');
        if (inp) inp.value = texto;
        if (est) est.textContent = `Dictado: "${texto}"`;
        filtrarPersonajesAgregar(texto, true);
        setTimeout(() => { if (est) est.classList.add('hidden'); }, 2500);
        limpiarEstadoVoz();
    };

    rec.onerror = () => {
        if (est) {
            est.textContent = 'No se pudo escuchar. Intenta de nuevo.';
            setTimeout(() => est.classList.add('hidden'), 2500);
        }
        limpiarEstadoVoz();
    };

    rec.onend = () => {
        limpiarEstadoVoz();
    };

    rec.start();
}

document.addEventListener('click', function(ev) {
    const sug = document.getElementById('add-prod-sugerencias');
    const inp = document.getElementById('add-prod-buscar');
    const btn = document.getElementById('btn-voz-add-prod');
    if (sug && !sug.classList.contains('hidden')) {
        if (!sug.contains(ev.target) && ev.target !== inp && (!btn || !btn.contains(ev.target))) {
            sug.classList.add('hidden');
        }
    }
});

function guardarAgregarPartida(pedidoId) {
    const prodId = document.getElementById('add-prod-id')?.value || '';
    const cant   = parseInt(document.getElementById('add-prod-cant')?.value || '0', 10);
    const precio = parseFloat(document.getElementById('add-prod-precio')?.value || '300');

    if (!prodId || cant <= 0) {
        alert('Selecciona un personaje y una cantidad mayor a 0.');
        return;
    }

    const fd = new FormData();
    fd.append('csrf_token', PB_CSRF);
    fd.append('accion', 'agregar_partida');
    fd.append('pedido_id', pedidoId);
    fd.append('producto_id', prodId);
    fd.append('cantidad', cant);
    fd.append('precio_unitario', isNaN(precio) ? 300 : precio);

    fetch('pedidos_acciones.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (!res.ok) {
                alert(res.error || 'No se pudo agregar el personaje.');
                return;
            }
            verDetallePedido(pedidoId);
        })
        .catch(() => alert('Error de conexión al agregar el personaje.'));
}

function editarCantidadPartida(detalleId, pedActual, entActual, nombreModelo) {
    const nuevaStr = prompt(`Nueva cantidad pedida para "${nombreModelo}" (entregadas: ${entActual}):`, String(pedActual));
    if (nuevaStr === null) return;
    const nuevaCant = parseInt(nuevaStr, 10);
    if (isNaN(nuevaCant) || nuevaCant <= 0) {
        alert('Ingresa una cantidad válida mayor a 0.');
        return;
    }
    if (nuevaCant < entActual) {
        alert(`La cantidad pedida no puede ser menor a las ${entActual} piezas ya entregadas.`);
        return;
    }

    const fd = new FormData();
    fd.append('csrf_token', PB_CSRF);
    fd.append('accion', 'editar_partida');
    fd.append('detalle_id', detalleId);
    fd.append('cantidad_pedida', nuevaCant);

    fetch('pedidos_acciones.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (!res.ok) {
                alert(res.error || 'No se pudo modificar la cantidad.');
                return;
            }
            verDetallePedido(PEDIDO_ID_ACTUAL);
        })
        .catch(() => alert('Error de conexión al modificar la cantidad.'));
}

function quitarPartidaPedido(detalleId, pendActual, entActual, nombreModelo) {
    const msg = entActual > 0
        ? `¿Cancelar las ${pendActual} piezas pendientes de "${nombreModelo}"? Las ${entActual} piezas ya entregadas se conservarán.`
        : `¿Quitar/cancelar las ${pendActual} piezas pendientes de "${nombreModelo}" de este pedido?`;

    if (!confirm(msg)) return;

    const fd = new FormData();
    fd.append('csrf_token', PB_CSRF);
    fd.append('accion', 'quitar_partida');
    fd.append('detalle_id', detalleId);

    fetch('pedidos_acciones.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (!res.ok) {
                alert(res.error || 'No se pudo quitar la partida.');
                return;
            }
            alert(res.mensaje || 'Se eliminó un personaje del pedido.');
            verDetallePedido(PEDIDO_ID_ACTUAL);
        })
        .catch(() => alert('Error de conexión al quitar la partida.'));
}

function onCambiarCantSurtir(inp) {
    const maxVal = parseInt(inp.dataset.max || inp.max || 0, 10);
    let val = parseInt(inp.value || 0, 10);
    if (isNaN(val)) val = 0;
    if (val > maxVal) {
        val = maxVal;
        inp.value = maxVal;
    } else if (val < 0) {
        val = 0;
        inp.value = 0;
    }
    recalcularSeleccionDetalle();
}

function toggleTodosSurtir(marcar) {
    document.querySelectorAll('.chk-surtir-item').forEach(chk => {
        chk.checked = marcar;
    });
    recalcularSeleccionDetalle();
}

function recalcularSeleccionDetalle() {
    if (!DETALLE_ACTUAL) return;
    const p = DETALLE_ACTUAL.pedido;
    const totPend = parseInt(p.total_pendientes || 0, 10);
    const activo = (p.estado === 'pendiente' || p.estado === 'parcial') && totPend > 0;

    const persPendTot = DETALLE_ACTUAL.items.filter(it => Math.max(0, parseInt(it.cantidad_pendiente || 0, 10)) > 0).length;

    const checks = Array.from(document.querySelectorAll('.chk-surtir-item'));
    let pzasSel = 0, persSel = 0, montoSel = 0;
    const selectedIds = [];

    checks.forEach(chk => {
        const pid = chk.dataset.pid;
        const maxS = parseInt(chk.dataset.surtible || 0, 10);
        const inp = document.querySelector(`#det-cuerpo .inp-surtir-cant[data-pid="${pid}"]`);
        if (inp) {
            inp.disabled = !chk.checked;
            inp.classList.toggle('opacity-40', !chk.checked);
            inp.classList.toggle('bg-slate-100', !chk.checked);
        }
        if (chk.checked) {
            let s = maxS;
            if (inp) {
                const v = parseInt(inp.value || 0, 10);
                s = isNaN(v) ? 0 : Math.max(0, Math.min(maxS, v));
            }
            if (s > 0) {
                const pr = parseFloat(chk.dataset.precio || 300);
                pzasSel += s;
                persSel++;
                montoSel += s * pr;
                selectedIds.push(pid);
            }
        }
    });

    const chkTodos = document.getElementById('chk-surtir-todos');
    if (chkTodos && checks.length > 0) {
        chkTodos.checked = (persSel === checks.length);
    }

    const elPzas  = document.getElementById('det-pzas-disp');
    const elPers  = document.getElementById('det-pers-disp');
    const elMonto = document.getElementById('det-monto-disp');
    const elMsg   = document.getElementById('det-msg-disp');

    if (elPzas)  elPzas.textContent  = pzasSel + ' pzas listas';
    if (elPers)  elPers.textContent  = persSel + ' de ' + persPendTot + ' personajes seleccionados';
    if (elMonto) elMonto.textContent = fmtDinero(montoSel);
    if (elMsg) {
        if (pzasSel === 0) {
            elMsg.textContent = 'Ningún modelo seleccionado';
        } else if (pzasSel < totPend) {
            elMsg.textContent = 'Listo para entrega parcial';
        } else {
            elMsg.textContent = 'Listo para surtir completo';
        }
    }

    const footer = document.getElementById('det-footer');
    let fHtml = `
        <button type="button" onclick="imprimirPedidoTicket(${p.id})" class="px-4 py-2 rounded-xl bg-white hover:bg-slate-100 border border-slate-200 text-slate-700 text-sm font-bold">
            <i class="fa-solid fa-receipt text-slate-700 mr-1"></i> Ticket
        </button>
        <button type="button" onclick="imprimirPedidoPDF(${p.id})" class="px-4 py-2 rounded-xl bg-white hover:bg-slate-100 border border-slate-200 text-slate-700 text-sm font-bold">
            <i class="fa-solid fa-file-pdf text-rose-600 mr-1"></i> PDF
        </button>
        <button type="button" onclick="cerrarModalDetalle()" class="px-4 py-2 rounded-xl bg-slate-200 text-slate-700 text-sm font-bold">Cerrar</button>
    `;
    if (activo) {
        const prodCsv = selectedIds.join(',');
        const prodParam = selectedIds.length > 0 ? '&productos=' + encodeURIComponent(prodCsv) : '';
        const urlSurtir = `index.php?modulo=ventas&pedido_id=${p.id}${prodParam}`;
        let btnSurtir = '';
        if (pzasSel > 0 && pzasSel < totPend) {
            btnSurtir = `<button type="button" onclick="irASurtirPedido(${p.id}, '${escapeJs(prodCsv)}')" class="pb-btn-primary px-4 py-2 rounded-xl text-sm font-bold cursor-pointer"><i class="fa-solid fa-truck-fast mr-1"></i> Entrega parcial (${pzasSel} pzas)</button>`;
        } else if (pzasSel >= totPend && pzasSel > 0) {
            btnSurtir = `<button type="button" onclick="irASurtirPedido(${p.id}, '${escapeJs(prodCsv)}')" class="pb-btn-primary px-4 py-2 rounded-xl text-sm font-bold cursor-pointer"><i class="fa-solid fa-cart-shopping mr-1"></i> Surtir completo (${pzasSel} pzas)</button>`;
        } else {
            btnSurtir = `<span class="px-4 py-2 rounded-xl bg-slate-100 text-slate-400 text-sm font-bold cursor-not-allowed"><i class="fa-solid fa-cart-shopping mr-1"></i> Selecciona al menos 1 modelo</span>`;
        }
        fHtml = `
            <button type="button" onclick="window.location.assign('index.php?modulo=produccion')" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-bold cursor-pointer"><i class="fa-solid fa-hammer mr-1"></i> Ir a Producción</button>
            ${btnSurtir}
        ` + fHtml;
    }
    footer.innerHTML = fHtml;
}

function irASurtirPedido(pedidoId, prodCsv) {
    const pid = parseInt(pedidoId || 0, 10);
    if (!pid) return;

    const checks = Array.from(document.querySelectorAll('#det-cuerpo .chk-surtir-item'));
    let pzasSel = 0;
    const ids = [];
    const cantidadesMap = {};
    checks.forEach(chk => {
        if (chk.checked) {
            const prodId = chk.dataset.pid;
            const maxS = parseInt(chk.dataset.surtible || 0, 10);
            const inp = document.querySelector(`#det-cuerpo .inp-surtir-cant[data-pid="${prodId}"]`);
            let cant = maxS;
            if (inp) {
                const v = parseInt(inp.value || 0, 10);
                cant = isNaN(v) ? 0 : Math.max(0, Math.min(maxS, v));
            }
            if (cant > 0) {
                pzasSel += cant;
                ids.push(prodId);
                cantidadesMap[prodId] = cant;
            }
        }
    });

    const csvFinal = ids.length > 0 ? ids.join(',') : (prodCsv || '');
    if (pzasSel <= 0) {
        alert('No hay piezas válidas seleccionadas para generar la venta.');
        return;
    }

    const okConf = confirm(`¿Generar venta con ${pzasSel} piezas seleccionadas de este pedido?\n\nSe descontará el inventario y se actualizará el avance del pedido.`);
    if (!okConf) return;

    const fd = new FormData();
    fd.append('csrf_token', PB_CSRF);
    fd.append('accion', 'generar_venta_pedido');
    fd.append('pedido_id', pid);
    fd.append('productos', csvFinal);
    fd.append('cantidades', JSON.stringify(cantidadesMap));

    fetch('pedidos_acciones.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (!res.ok) {
                alert(res.error || 'No se pudo generar la venta.');
                return;
            }
            const montoFmt = Number(res.monto || 0).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            alert(`¡Venta generada con éxito!\n\nFolio: ${res.folio_venta}\nPiezas: ${res.piezas} | Monto: $${montoFmt}\n\nSe descontó el inventario y se actualizó el pedido.`);
            verDetallePedido(pid);
            if (confirm('¿Deseas ir ahora al módulo de Ventas para ver o cobrar la venta?') ) {
                window.location.assign('index.php?modulo=ventas');
            }
        })
        .catch(() => alert('Error de conexión al generar la venta.'));
}

let FUSION_CLIENTES = [];
let FUSION_CONFLICTO = false;

function abrirModalFusionPedidos() {
    const modal = document.getElementById('modal-fusionar-pedidos');
    const carga = document.getElementById('fusion-estado-carga');
    const cont  = document.getElementById('fusion-contenido');
    const btn   = document.getElementById('btn-confirmar-fusion');
    const notas = document.getElementById('fusion-notas');
    if (!modal) return;

    FUSION_CLIENTES = [];
    FUSION_CONFLICTO = false;
    if (notas) notas.value = '';
    carga.textContent = 'Cargando pedidos elegibles...';
    carga.classList.remove('hidden');
    cont.classList.add('hidden');
    btn.disabled = true;
    btn.classList.add('opacity-50', 'cursor-not-allowed');
    modal.classList.remove('hidden');

    fetch('pedidos_acciones.php?accion=elegibles_fusion', {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    })
        .then(r => r.json())
        .then(res => {
            if (!res.ok) {
                carga.textContent = res.error || 'No se pudieron consultar los pedidos elegibles.';
                return;
            }
            FUSION_CLIENTES = res.clientes || [];
            if (FUSION_CLIENTES.length === 0) {
                carga.innerHTML = '<div class="py-4 text-slate-500">Actualmente no hay clientes con 2 o más pedidos 100% pendientes (sin surtido) para fusionar.</div>';
                return;
            }
            const sel = document.getElementById('fusion-cliente-sel');
            sel.innerHTML = FUSION_CLIENTES.map((c, idx) =>
                `<option value="${idx}">${escapeHtml(c.cliente_nombre)} (${c.pedidos.length} pedidos pendientes)</option>`
            ).join('');
            carga.classList.add('hidden');
            cont.classList.remove('hidden');
            renderPedidosClienteFusion();
        })
        .catch(() => {
            carga.textContent = 'Error de conexión al cargar pedidos elegibles.';
        });
}

function cerrarModalFusionPedidos() {
    document.getElementById('modal-fusionar-pedidos')?.classList.add('hidden');
}

function renderPedidosClienteFusion() {
    const sel = document.getElementById('fusion-cliente-sel');
    const lista = document.getElementById('fusion-lista-pedidos');
    const idx = parseInt(sel?.value ?? '0', 10);
    const cliente = FUSION_CLIENTES[idx];
    if (!cliente || !lista) return;

    lista.innerHTML = cliente.pedidos.map(p => {
        const montoFmt = Number(p.monto || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const notaHtml = p.notas ? `<div class="text-[11px] text-slate-400 truncate mt-0.5">${escapeHtml(p.notas)}</div>` : '';
        return `
            <label class="flex items-start gap-3 p-3 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer transition">
                <input type="checkbox" class="chk-fusion-pedido mt-0.5 w-4 h-4 rounded accent-[#6a0973]" value="${p.id}" checked onchange="actualizarPreviewFusion()">
                <div class="flex-1 min-w-0">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-bold text-slate-800">${escapeHtml(p.folio_pedido)}</span>
                        <span class="text-xs font-bold text-slate-700">${p.total_piezas} pzas · $${montoFmt}</span>
                    </div>
                    <div class="text-[11px] text-slate-500 mt-0.5">Fecha: ${escapeHtml(p.fecha_fmt)} · Modelos: ${(p.items || []).length}</div>
                    ${notaHtml}
                </div>
            </label>
        `;
    }).join('');

    actualizarPreviewFusion();
}

function actualizarPreviewFusion() {
    const sel = document.getElementById('fusion-cliente-sel');
    const idx = parseInt(sel?.value ?? '0', 10);
    const cliente = FUSION_CLIENTES[idx];
    const chks = Array.from(document.querySelectorAll('.chk-fusion-pedido:checked'));
    const selIds = chks.map(c => parseInt(c.value, 10));

    const lblCount = document.getElementById('fusion-sel-count');
    const alerta   = document.getElementById('fusion-alerta-conflicto');
    const wrap     = document.getElementById('fusion-preview-wrap');
    const tbody    = document.getElementById('fusion-preview-tbody');
    const lblTot   = document.getElementById('fusion-preview-totales');
    const btn      = document.getElementById('btn-confirmar-fusion');

    lblCount.textContent = `${selIds.length} ${selIds.length === 1 ? 'seleccionado' : 'seleccionados'}`;
    alerta.classList.add('hidden');
    alerta.textContent = '';
    FUSION_CONFLICTO = false;

    if (!cliente || selIds.length < 2) {
        wrap.classList.add('hidden');
        btn.disabled = true;
        btn.classList.add('opacity-50', 'cursor-not-allowed');
        return;
    }

    const mapa = {};
    const conflictos = [];
    cliente.pedidos.forEach(p => {
        if (!selIds.includes(p.id)) return;
        (p.items || []).forEach(it => {
            const pid = it.producto_id;
            const prec = Math.round(Number(it.precio_unitario || 0) * 100) / 100;
            if (mapa[pid]) {
                if (Math.abs(mapa[pid].precio - prec) > 0.009) {
                    conflictos.push(`${it.producto_nombre} ($${mapa[pid].precio.toFixed(2)} vs $${prec.toFixed(2)})`);
                }
                mapa[pid].cantidad += Number(it.cantidad || 0);
            } else {
                mapa[pid] = {
                    nombre: it.producto_nombre,
                    cantidad: Number(it.cantidad || 0),
                    precio: prec
                };
            }
        });
    });

    const itemsOrdenados = Object.values(mapa).sort((a, b) => a.nombre.localeCompare(b.nombre, 'es', { sensitivity: 'base' }));
    let totalPzas = 0;
    let totalMonto = 0;

    tbody.innerHTML = itemsOrdenados.map(it => {
        const sub = it.cantidad * it.precio;
        totalPzas += it.cantidad;
        totalMonto += sub;
        return `
            <tr>
                <td class="px-3 py-2 font-semibold text-slate-800">${escapeHtml(it.nombre)}</td>
                <td class="px-3 py-2 text-center font-bold text-slate-700">${it.cantidad}</td>
                <td class="px-3 py-2 text-right text-slate-600">$${it.precio.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                <td class="px-3 py-2 text-right font-bold text-slate-800">$${sub.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
            </tr>
        `;
    }).join('');

    lblTot.textContent = `${itemsOrdenados.length} modelos · ${totalPzas} pzas · $${totalMonto.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    wrap.classList.remove('hidden');

    if (conflictos.length > 0) {
        FUSION_CONFLICTO = true;
        alerta.innerHTML = `<i class="fa-solid fa-triangle-exclamation mr-1"></i> Conflicto de precio unitario en el mismo modelo: <strong>${escapeHtml(conflictos.join(', '))}</strong>. Iguala el precio antes de fusionar o mantenlos separados.`;
        alerta.classList.remove('hidden');
        btn.disabled = true;
        btn.classList.add('opacity-50', 'cursor-not-allowed');
        return;
    }

    btn.disabled = false;
    btn.classList.remove('opacity-50', 'cursor-not-allowed');
}

function ejecutarFusionPedidos() {
    if (FUSION_CONFLICTO) return;
    const chks = Array.from(document.querySelectorAll('.chk-fusion-pedido:checked'));
    const selIds = chks.map(c => parseInt(c.value, 10));
    if (selIds.length < 2) {
        alert('Selecciona al menos 2 pedidos para fusionar.');
        return;
    }

    const okConf = confirm(`¿Confirmas fusionar estos ${selIds.length} pedidos en un FOLIO NUEVO con fecha de hoy?\n\nLos pedidos originales quedarán cerrados con referencia al nuevo folio.`);
    if (!okConf) return;

    const btn = document.getElementById('btn-confirmar-fusion');
    btn.disabled = true;
    btn.classList.add('opacity-50', 'cursor-not-allowed');

    const fd = new FormData();
    fd.append('csrf_token', PB_CSRF);
    fd.append('accion', 'fusionar_pedidos');
    selIds.forEach(id => fd.append('pedido_ids[]', String(id)));
    fd.append('notas', document.getElementById('fusion-notas')?.value || '');

    fetch('pedidos_acciones.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        body: fd
    })
        .then(r => r.json())
        .then(res => {
            if (!res.ok) {
                alert(res.error || 'No se pudo completar la fusión.');
                btn.disabled = false;
                btn.classList.remove('opacity-50', 'cursor-not-allowed');
                return;
            }
            window.location.assign('index.php?modulo=pedidos&ok=fusionado&folio=' + encodeURIComponent(res.folio_nuevo || ''));
        })
        .catch(() => {
            alert('Error de conexión al fusionar los pedidos.');
            btn.disabled = false;
            btn.classList.remove('opacity-50', 'cursor-not-allowed');
        });
}

function escapeHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}

function escapeJs(str) {
    return String(str ?? '').replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/\n/g, ' ');
}
</script>
