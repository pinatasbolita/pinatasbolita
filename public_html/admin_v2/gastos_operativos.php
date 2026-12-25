<?php
require_once __DIR__ . '/includes/guard.php';
// Módulo Gastos Operativos — admin_v2
// Solo superadmin y admin
// Espera: $conexion, $rol_usuario, $nombre_usuario, $modulo

if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    echo '<div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded-xl">No tienes permiso para ver este módulo.</div>';
    return;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token  = $_SESSION['csrf_token'];
$usuario_id  = intval($_SESSION['admin_id'] ?? 1);

// ─── POST handler ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($csrf_token, $_POST['csrf_token'])) {
        header('Location: index.php?modulo=gastos_operativos&error=csrf');
        exit;
    }

    $accion = $_POST['accion'] ?? '';

    if ($accion === 'guardar' || $accion === 'editar') {
        $id           = intval($_POST['id'] ?? 0);
        $categoria_id = intval($_POST['categoria_id'] ?? 0);
        $concepto     = trim($_POST['concepto'] ?? '');
        $monto        = floatval(str_replace(',', '', $_POST['monto'] ?? '0'));
        $fecha        = trim($_POST['fecha'] ?? '');
        $proveedor    = trim($_POST['proveedor'] ?? '');
        $referencia   = trim($_POST['referencia'] ?? '');
        $nota         = trim($_POST['nota'] ?? '');

        if ($categoria_id > 0 && $concepto !== '' && $monto > 0 && $fecha !== '') {
            $prov_sql  = $proveedor  !== '' ? $proveedor  : null;
            $ref_sql   = $referencia !== '' ? $referencia : null;
            $nota_sql  = $nota       !== '' ? $nota       : null;

            if ($accion === 'guardar') {
                $sql = "INSERT INTO gastos_operativos
                        (categoria_id, concepto, monto, fecha, proveedor, referencia, nota, usuario_id)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $conexion->prepare($sql);
                $stmt->bind_param('isdssssi', $categoria_id, $concepto, $monto, $fecha, $prov_sql, $ref_sql, $nota_sql, $usuario_id);
            } else {
                $sql = "UPDATE gastos_operativos
                        SET categoria_id=?, concepto=?, monto=?, fecha=?, proveedor=?, referencia=?, nota=?
                        WHERE id=? AND deleted_at IS NULL";
                $stmt = $conexion->prepare($sql);
                $stmt->bind_param('isdssssi', $categoria_id, $concepto, $monto, $fecha, $prov_sql, $ref_sql, $nota_sql, $id);
            }
            $stmt->execute();
            $stmt->close();
        }
        header('Location: index.php?modulo=gastos_operativos&ok=1');
        exit;
    }

    if ($accion === 'eliminar') {
        $id = intval($_POST['id'] ?? 0);
        if ($id > 0) {
            $sql = "UPDATE gastos_operativos SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL";
            $stmt = $conexion->prepare($sql);
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->close();
        }
        header('Location: index.php?modulo=gastos_operativos&ok=1');
        exit;
    }

    if ($accion === 'crear_categoria') {
        $nombre_cat = trim($_POST['nombre_categoria'] ?? '');
        if ($nombre_cat !== '') {
            $check = $conexion->prepare("SELECT id FROM gastos_operativos_categorias WHERE LOWER(nombre) = LOWER(?) AND deleted_at IS NULL");
            $check->bind_param('s', $nombre_cat);
            $check->execute();
            if ($check->get_result()->num_rows === 0) {
                $ins = $conexion->prepare("INSERT INTO gastos_operativos_categorias (nombre) VALUES (?)");
                $ins->bind_param('s', $nombre_cat);
                $ins->execute();
                $ins->close();
            }
            $check->close();
        }
        header('Location: index.php?modulo=gastos_operativos&ok=1');
        exit;
    }
}

// ─── Filtros ────────────────────────────────────────────────
$buscar       = trim($_GET['buscar'] ?? '');
$fecha_desde  = trim($_GET['fecha_desde'] ?? '');
$fecha_hasta  = trim($_GET['fecha_hasta'] ?? '');
$categoria_id = intval($_GET['categoria_id'] ?? 0);

// ─── Paginación ─────────────────────────────────────────────
$pagina     = max(1, intval($_GET['pagina'] ?? 1));
$por_pagina = 30;
$offset     = ($pagina - 1) * $por_pagina;

// ─── WHERE dinámico ─────────────────────────────────────────
$where  = ['g.deleted_at IS NULL'];
$params = [];
$types  = '';

if ($buscar !== '') {
    $where[]  = "(g.concepto LIKE ? OR g.proveedor LIKE ? OR g.nota LIKE ? OR g.referencia LIKE ?)";
    $like     = '%' . $buscar . '%';
    $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
    $types   .= 'ssss';
}
if ($fecha_desde !== '') {
    $where[]  = "g.fecha >= ?";
    $params[] = $fecha_desde;
    $types   .= 's';
}
if ($fecha_hasta !== '') {
    $where[]  = "g.fecha <= ?";
    $params[] = $fecha_hasta;
    $types   .= 's';
}
if ($categoria_id > 0) {
    $where[]  = "g.categoria_id = ?";
    $params[] = $categoria_id;
    $types   .= 'i';
}

$where_sql   = 'WHERE ' . implode(' AND ', $where);
$hay_filtros = ($buscar !== '' || $fecha_desde !== '' || $fecha_hasta !== '' || $categoria_id > 0);

// ─── KPIs globales (sin filtros) ────────────────────────────
$kpi = ['total_mes' => 0, 'total_anio' => 0, 'num_total' => 0, 'num_categorias' => 0];

$r = $conexion->query("SELECT COALESCE(SUM(monto), 0) AS v FROM gastos_operativos WHERE YEAR(fecha) = YEAR(CURDATE()) AND MONTH(fecha) = MONTH(CURDATE()) AND deleted_at IS NULL");
if ($r) $kpi['total_mes'] = floatval($r->fetch_assoc()['v']);

$r = $conexion->query("SELECT COALESCE(SUM(monto), 0) AS v FROM gastos_operativos WHERE YEAR(fecha) = YEAR(CURDATE()) AND deleted_at IS NULL");
if ($r) $kpi['total_anio'] = floatval($r->fetch_assoc()['v']);

$r = $conexion->query("SELECT COUNT(*) AS n FROM gastos_operativos WHERE deleted_at IS NULL");
if ($r) $kpi['num_total'] = intval($r->fetch_assoc()['n']);

$r = $conexion->query("SELECT COUNT(DISTINCT categoria_id) AS n FROM gastos_operativos WHERE deleted_at IS NULL");
if ($r) $kpi['num_categorias'] = intval($r->fetch_assoc()['n']);

// ─── Total de registros + monto filtrado ────────────────────
$total_registros = 0;
$monto_filtrado  = 0;

$sql_total = "SELECT COUNT(*) AS total, COALESCE(SUM(g.monto), 0) AS monto
              FROM gastos_operativos g
              $where_sql";
if ($params) {
    $stmt = $conexion->prepare($sql_total);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $row_total = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} else {
    $row_total = $conexion->query($sql_total)->fetch_assoc();
}
$total_registros = intval($row_total['total'] ?? 0);
$monto_filtrado  = floatval($row_total['monto'] ?? 0);

$total_paginas = max(1, (int)ceil($total_registros / $por_pagina));
if ($pagina > $total_paginas) $pagina = $total_paginas;

// ─── Query principal ────────────────────────────────────────
$sql_main = "SELECT g.id, g.categoria_id, g.concepto, g.monto, g.fecha,
                    g.proveedor, g.referencia, g.nota, g.usuario_id,
                    gc.nombre AS categoria_nombre,
                    u.nombre AS usuario_nombre
             FROM gastos_operativos g
             LEFT JOIN gastos_operativos_categorias gc ON gc.id = g.categoria_id
             LEFT JOIN usuarios u ON u.id = g.usuario_id
             $where_sql
             ORDER BY g.fecha DESC, g.id DESC
             LIMIT ? OFFSET ?";
$params_lim = array_merge($params, [$por_pagina, $offset]);
$types_lim  = $types . 'ii';
$stmt = $conexion->prepare($sql_main);
$stmt->bind_param($types_lim, ...$params_lim);
$stmt->execute();
$gastos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ─── Lista de categorías para selectores ────────────────────
$lista_categorias = [];
$r = $conexion->query("SELECT id, nombre FROM gastos_operativos_categorias WHERE deleted_at IS NULL ORDER BY nombre ASC");
if ($r) { while ($row = $r->fetch_assoc()) $lista_categorias[] = $row; }

// ─── Helper formatoMoneda ───────────────────────────────────
if (!function_exists('formatoMoneda')) {
    function formatoMoneda($valor) {
        return '$' . number_format(floatval($valor), 0, '.', ',');
    }
}
?>
<!-- ─── KPIs ──────────────────────────────────────────────── -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Este mes</span>
            <i class="fa-solid fa-calendar-week text-rose-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-rose-600 num">$<?= formatoMoneda($kpi['total_mes']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Este año</span>
            <i class="fa-solid fa-calendar text-indigo-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-indigo-600 num">$<?= formatoMoneda($kpi['total_anio']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Registros</span>
            <i class="fa-solid fa-receipt text-emerald-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-emerald-600 num"><?= number_format($kpi['num_total']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Categorías usadas</span>
            <i class="fa-solid fa-tags text-amber-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-amber-600 num"><?= number_format($kpi['num_categorias']) ?></div>
    </div>
</div>

<!-- ─── Encabezado ────────────────────────────────────────── -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
    <div>
        <h2 class="text-xl font-black text-slate-900">Gastos Operativos</h2>
        <p class="text-xs text-slate-500 mt-1">
            <?= number_format($total_registros) ?> registro<?= $total_registros === 1 ? '' : 's' ?> ·
            <span class="font-bold text-rose-600">$<?= formatoMoneda($monto_filtrado) ?></span> filtrado<?= $total_registros === 1 ? '' : 's' ?>
        </p>
    </div>
    <div class="flex flex-wrap gap-2">
        <button type="button" onclick="abrirModalCategoria()" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold rounded-xl shadow-sm text-sm transition">
            <i class="fa-solid fa-tags"></i> Nueva categoría
        </button>
        <button onclick="abrirModalRegistrar()" class="inline-flex items-center gap-2 px-4 py-2.5 bg-gradient-to-r from-red-600 to-orange-600 hover:from-red-700 hover:to-orange-700 text-white font-bold rounded-xl shadow-md text-sm transition">
            <i class="fa-solid fa-plus"></i> Registrar gasto
        </button>
    </div>
</div>

<!-- ─── Filtros ───────────────────────────────────────────── -->
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5 mb-6">
    <form method="GET" action="index.php" class="space-y-4">
        <input type="hidden" name="modulo" value="gastos_operativos">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Buscar</label>
                <input type="text" name="buscar" value="<?= htmlspecialchars($buscar) ?>" placeholder="Concepto, proveedor o nota..." class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-rose-500 text-sm">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Desde</label>
                <input type="date" name="fecha_desde" value="<?= htmlspecialchars($fecha_desde) ?>" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-rose-500 text-sm">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Hasta</label>
                <input type="date" name="fecha_hasta" value="<?= htmlspecialchars($fecha_hasta) ?>" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-rose-500 text-sm">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Categoría</label>
                <select name="categoria_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-rose-500 text-sm">
                    <option value="0">Todas</option>
                    <?php foreach ($lista_categorias as $cat): ?>
                        <option value="<?= $cat['id'] ?>" <?= $categoria_id === (int)$cat['id'] ? 'selected' : '' ?>><?= htmlspecialchars($cat['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="flex justify-end gap-2">
            <?php if ($hay_filtros): ?>
                <a href="index.php?modulo=gastos_operativos" class="px-4 py-2 text-sm font-bold text-slate-600 hover:text-slate-800 transition">Limpiar</a>
            <?php endif; ?>
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white font-bold rounded-xl shadow-sm text-sm transition">
                <i class="fa-solid fa-filter"></i> Filtrar
            </button>
        </div>
    </form>
</div>

<!-- ─── Tabla de gastos ──────────────────────────────────── -->
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
    <?php if (empty($gastos)): ?>
        <div class="p-12 text-center">
            <i class="fa-solid fa-inbox text-4xl text-slate-300 mb-3"></i>
            <p class="text-sm text-slate-500">
                <?= $hay_filtros ? 'No hay gastos con esos filtros.' : 'Aún no hay gastos registrados.' ?>
            </p>
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200">
                    <tr>
                        <th class="text-left px-4 py-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Fecha</th>
                        <th class="text-left px-4 py-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Categoría</th>
                        <th class="text-left px-4 py-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Concepto</th>
                        <th class="text-right px-4 py-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Monto</th>
                        <th class="text-left px-4 py-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Proveedor</th>
                        <th class="text-left px-4 py-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Nota</th>
                        <th class="text-center px-4 py-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($gastos as $g): ?>
                        <tr class="hover:bg-slate-50 transition">
                            <td class="px-4 py-3 text-slate-600 num"><?= date('d/m/Y', strtotime($g['fecha'])) ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700"><?= htmlspecialchars($g['categoria_nombre'] ?? '—') ?></span>
                            </td>
                            <td class="px-4 py-3 font-bold text-slate-800"><?= htmlspecialchars($g['concepto']) ?></td>
                            <td class="px-4 py-3 text-right font-extrabold text-rose-600 num">$<?= formatoMoneda($g['monto']) ?></td>
                            <td class="px-4 py-3 text-slate-600 text-xs"><?= htmlspecialchars($g['proveedor'] ?? '—') ?></td>
                            <td class="px-4 py-3 text-slate-500 text-xs max-w-xs truncate" title="<?= htmlspecialchars($g['nota'] ?? '') ?>"><?= htmlspecialchars($g['nota'] ?? '') ?></td>
                            <td class="px-4 py-3 text-center">
                                <button onclick='abrirModalRepetir(<?= json_encode($g, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-slate-400 hover:bg-emerald-50 hover:text-emerald-600 transition" title="Repetir gasto con fecha de hoy">
                                    <i class="fa-solid fa-copy"></i>
                                </button>
                                <button onclick='abrirModalEditar(<?= json_encode($g, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-slate-400 hover:bg-indigo-50 hover:text-indigo-600 transition" title="Editar">
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                                <button onclick="confirmarEliminar(<?= $g['id'] ?>)" class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-slate-400 hover:bg-red-50 hover:text-red-600 transition" title="Eliminar">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- ─── Paginación ──────────────────────────────────────── -->
<?php if ($total_paginas > 1): ?>
<div class="flex items-center justify-between mt-4 text-sm">
    <div class="text-slate-500">Página <?= $pagina ?> de <?= $total_paginas ?></div>
    <div class="flex gap-2">
        <?php if ($pagina > 1): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['pagina' => $pagina - 1])) ?>" class="px-3 py-1.5 bg-white border border-slate-200 rounded-lg hover:bg-slate-50 font-bold text-slate-700 transition">← Anterior</a>
        <?php endif; ?>
        <?php if ($pagina < $total_paginas): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['pagina' => $pagina + 1])) ?>" class="px-3 py-1.5 bg-white border border-slate-200 rounded-lg hover:bg-slate-50 font-bold text-slate-700 transition">Siguiente →</a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- ─── Modal Registrar Gasto ──────────────────────────────── -->
<?php
$proveedores_sugeridos = [];
$rp = $conexion->query("SELECT DISTINCT TRIM(proveedor) AS proveedor FROM gastos_operativos WHERE deleted_at IS NULL AND proveedor IS NOT NULL AND TRIM(proveedor) <> '' ORDER BY proveedor ASC");
if ($rp) { while ($row_p = $rp->fetch_assoc()) $proveedores_sugeridos[] = $row_p['proveedor']; }
?>
<datalist id="lista-proveedores-gastos">
    <?php foreach ($proveedores_sugeridos as $prov_sug): ?>
        <option value="<?= htmlspecialchars($prov_sug) ?>"></option>
    <?php endforeach; ?>
</datalist>
<div id="modal-registrar" class="hidden fixed inset-0 bg-slate-900/50 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4">
    <div class="bg-white rounded-t-3xl sm:rounded-2xl shadow-2xl max-w-xl w-full max-h-[92vh] flex flex-col overflow-hidden">
        <form id="form-registrar-gasto" method="POST" action="index.php?modulo=gastos_operativos" class="flex flex-col max-h-[92vh]" onsubmit="var b=document.getElementById('btn-guardar-gasto'); if(b){ b.disabled=true; b.innerHTML='<i class=\'fa-solid fa-spinner fa-spin mr-1\'></i> Guardando...'; }">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="accion" value="guardar">

            <!-- Encabezado fijo -->
            <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100 shrink-0">
                <h3 class="text-base sm:text-lg font-black text-slate-900">Registrar gasto operativo</h3>
                <button type="button" onclick="cerrarModal('modal-registrar')" class="w-9 h-9 inline-flex items-center justify-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>

            <!-- Cuerpo con scroll interno -->
            <div class="p-5 overflow-y-auto space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Categoría *</label>
                        <select name="categoria_id" required class="w-full px-3.5 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-pink-500 text-base sm:text-sm">
                            <option value="">Seleccionar...</option>
                            <?php foreach ($lista_categorias as $cat): ?>
                                <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Concepto *</label>
                        <input type="text" name="concepto" required placeholder="Ej: Gasolina, Renta, Luz..." class="w-full px-3.5 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-pink-500 text-base sm:text-sm">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Monto *</label>
                        <div class="relative">
                            <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 font-black text-base">$</span>
                            <input type="number" name="monto" step="0.01" min="0.01" inputmode="decimal" required placeholder="0.00" class="w-full pl-8 pr-3.5 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-pink-500 text-lg font-black text-slate-900">
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs font-bold text-slate-600 uppercase">Fecha *</label>
                            <div class="flex items-center gap-1">
                                <button type="button" onclick="setFechaGasto(0)" class="px-2 py-0.5 text-[11px] font-bold rounded-md bg-slate-100 hover:bg-slate-200 text-slate-700 transition">Hoy</button>
                                <button type="button" onclick="setFechaGasto(-1)" class="px-2 py-0.5 text-[11px] font-bold rounded-md bg-slate-100 hover:bg-slate-200 text-slate-700 transition">Ayer</button>
                            </div>
                        </div>
                        <input type="date" name="fecha" id="reg-fecha-gasto" required value="<?= date('Y-m-d') ?>" class="w-full px-3.5 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-pink-500 text-base sm:text-sm">
                    </div>
                </div>

                <!-- Toggle para campos opcionales -->
                <div class="pt-1">
                    <button type="button" id="btn-toggle-opcionales" onclick="toggleOpcionalesGasto()" class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200 text-xs font-bold text-slate-600 transition">
                        <span><i class="fa-solid fa-sliders mr-1.5 text-slate-400"></i> Proveedor, referencia o nota (opcional)</span>
                        <i id="icono-toggle-opcionales" class="fa-solid fa-chevron-down text-slate-400 transition-transform"></i>
                    </button>
                </div>

                <div id="bloque-opcionales-gasto" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-600 mb-1">Proveedor</label>
                        <input type="text" name="proveedor" list="lista-proveedores-gastos" autocomplete="off" placeholder="Escribe o elige de la lista..." class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-pink-500 text-base sm:text-sm">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-600 mb-1">Referencia</label>
                        <input type="text" name="referencia" placeholder="# factura, # ticket, etc." class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-pink-500 text-base sm:text-sm">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-600 mb-1">Nota</label>
                        <textarea name="nota" rows="2" placeholder="Observaciones..." class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-pink-500 text-base sm:text-sm"></textarea>
                    </div>
                </div>
            </div>

            <!-- Pie fijo siempre visible -->
            <div class="flex items-center justify-end gap-2 px-5 py-4 border-t border-slate-100 bg-white shrink-0">
                <button type="button" onclick="cerrarModal('modal-registrar')" class="px-4 py-3 text-sm font-bold text-slate-600 hover:bg-slate-100 rounded-xl transition">Cancelar</button>
                <button type="submit" id="btn-guardar-gasto" class="flex-1 sm:flex-none px-6 py-3 text-white font-bold rounded-xl text-sm transition hover:opacity-90" style="background-color:#d90d98;">Guardar gasto</button>
            </div>
        </form>
    </div>
</div>

<!-- ─── Modal Editar Gasto ──────────────────────────────────── -->
<div id="modal-editar" class="hidden fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
        <form method="POST" action="index.php?modulo=gastos_operativos" class="p-6">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="accion" value="editar">
            <input type="hidden" name="id" id="edit-id">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-black text-slate-900">Editar gasto</h3>
                <button type="button" onclick="cerrarModal('modal-editar')" class="text-slate-400 hover:text-slate-700">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Categoría *</label>
                    <select name="categoria_id" id="edit-categoria" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-rose-500 text-sm">
                        <?php foreach ($lista_categorias as $cat): ?>
                            <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Concepto *</label>
                    <input type="text" name="concepto" id="edit-concepto" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-rose-500 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Monto *</label>
                    <input type="number" name="monto" id="edit-monto" step="0.01" min="0.01" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-rose-500 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Fecha *</label>
                    <input type="date" name="fecha" id="edit-fecha" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-rose-500 text-sm">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Proveedor</label>
                    <input type="text" name="proveedor" id="edit-proveedor" list="lista-proveedores-gastos" autocomplete="off" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-rose-500 text-sm">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Referencia</label>
                    <input type="text" name="referencia" id="edit-referencia" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-rose-500 text-sm">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nota</label>
                    <textarea name="nota" id="edit-nota" rows="2" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-rose-500 text-sm"></textarea>
                </div>
            </div>
            <div class="flex justify-end gap-2 mt-6">
                <button type="button" onclick="cerrarModal('modal-editar')" class="px-4 py-2 text-sm font-bold text-slate-600 hover:text-slate-800 transition">Cancelar</button>
                <button type="submit" class="px-5 py-2.5 bg-gradient-to-r from-red-600 to-orange-600 hover:from-red-700 hover:to-orange-700 text-white font-bold rounded-xl shadow-md text-sm transition">Guardar cambios</button>
            </div>
        </form>
    </div>
</div>

<!-- ─── Form oculto para eliminar ─────────────────────────── -->
<form id="form-eliminar" method="POST" action="index.php?modulo=gastos_operativos" class="hidden">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
    <input type="hidden" name="accion" value="eliminar">
    <input type="hidden" name="id" id="delete-id">
</form>

<!-- ─── Modal Nueva Categoría ──────────────────────────────── -->
<div id="modal-categoria" class="hidden fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full">
        <form method="POST" action="index.php?modulo=gastos_operativos" class="p-6">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="accion" value="crear_categoria">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-black text-slate-900">Nueva categoría de gasto</h3>
                <button type="button" onclick="cerrarModal('modal-categoria')" class="text-slate-400 hover:text-slate-700">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
            <div class="mb-4">
                <label class="block text-xs font-bold text-slate-600 mb-1">Nombre de la categoría *</label>
                <input type="text" name="nombre_categoria" required placeholder="Ej: Papelería" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500 text-sm">
                <p class="text-[11px] text-slate-400 mt-1">Si ya existe (sin importar mayúsculas), no se duplicará.</p>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="cerrarModal('modal-categoria')" class="px-4 py-2 text-sm font-bold text-slate-600 hover:text-slate-800 transition">Cancelar</button>
                <button type="submit" class="px-5 py-2.5 bg-gradient-to-r from-red-600 to-orange-600 hover:from-red-700 hover:to-orange-700 text-white font-bold rounded-xl shadow-md text-sm transition">Guardar categoría</button>
            </div>
        </form>
    </div>
</div>
<script>
function setFechaGasto(offsetDias) {
    var d = new Date();
    d.setDate(d.getDate() + offsetDias);
    var y = d.getFullYear();
    var m = String(d.getMonth() + 1).padStart(2, '0');
    var day = String(d.getDate()).padStart(2, '0');
    var el = document.getElementById('reg-fecha-gasto');
    if (el) el.value = y + '-' + m + '-' + day;
}
function toggleOpcionalesGasto(forceOpen) {
    var bloque = document.getElementById('bloque-opcionales-gasto');
    var icono = document.getElementById('icono-toggle-opcionales');
    if (!bloque) return;
    var abrir = (typeof forceOpen === 'boolean') ? forceOpen : bloque.classList.contains('hidden');
    if (abrir) {
        bloque.classList.remove('hidden');
        if (icono) icono.classList.add('rotate-180');
    } else {
        bloque.classList.add('hidden');
        if (icono) icono.classList.remove('rotate-180');
    }
}
function resetBtnGuardarGasto() {
    var b = document.getElementById('btn-guardar-gasto');
    if (b) { b.disabled = false; b.textContent = 'Guardar gasto'; }
}
function abrirModalRegistrar() {
    var form = document.getElementById('form-registrar-gasto');
    if (form) {
        form.reset();
        setFechaGasto(0);
    }
    resetBtnGuardarGasto();
    toggleOpcionalesGasto(false);
    document.getElementById('modal-registrar').classList.remove('hidden');
}
function abrirModalRepetir(gasto) {
    var form = document.getElementById('form-registrar-gasto');
    if (form) {
        form.reset();
        var setVal = function(name, val) {
            var el = form.querySelector('[name="' + name + '"]');
            if (el) el.value = (val !== null && val !== undefined) ? val : '';
        };
        setVal('categoria_id', gasto.categoria_id);
        setVal('concepto', gasto.concepto);
        setVal('monto', gasto.monto);
        setFechaGasto(0);
        setVal('proveedor', gasto.proveedor || '');
        setVal('referencia', '');
        setVal('nota', gasto.nota || '');
        toggleOpcionalesGasto(Boolean(gasto.proveedor || gasto.nota));
    }
    resetBtnGuardarGasto();
    document.getElementById('modal-registrar').classList.remove('hidden');
}
function cerrarModal(id) {
    document.getElementById(id).classList.add('hidden');
}
function abrirModalEditar(gasto) {
    document.getElementById('edit-id').value          = gasto.id;
    document.getElementById('edit-categoria').value   = gasto.categoria_id;
    document.getElementById('edit-concepto').value    = gasto.concepto;
    document.getElementById('edit-monto').value       = gasto.monto;
    document.getElementById('edit-fecha').value       = gasto.fecha;
    document.getElementById('edit-proveedor').value   = gasto.proveedor || '';
    document.getElementById('edit-referencia').value  = gasto.referencia || '';
    document.getElementById('edit-nota').value        = gasto.nota || '';
    document.getElementById('modal-editar').classList.remove('hidden');
}
function confirmarEliminar(id) {
    if (confirm('¿Eliminar este gasto? Esta acción se puede revertir desde la base de datos.')) {
        document.getElementById('delete-id').value = id;
        document.getElementById('form-eliminar').submit();
    }
}
function abrirModalCategoria() {
    document.getElementById('modal-categoria').classList.remove('hidden');
}
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.getElementById('modal-registrar').classList.add('hidden');
        document.getElementById('modal-editar').classList.add('hidden');
        document.getElementById('modal-categoria').classList.add('hidden');
    }
});
</script>
