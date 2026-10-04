<?php
require_once __DIR__ . '/includes/guard.php';
// Módulo Reportes — admin_v2
// Espera: $conexion, $rol_usuario, $nombre_usuario, $modulo


if (!function_exists('formatoMoneda')) {
    function formatoMoneda($valor) {
        $v = floatval($valor);
        if (abs($v - round($v)) < 0.001) return number_format($v, 0, '.', ',');
        return number_format($v, 2, '.', ',');
    }
}

// ─── Filtros de fecha ───────────────────────────────────────
$rango = $_GET['rango'] ?? 'mes';   // 'hoy', 'semana', 'mes', 'año', 'custom'
$desde = trim($_GET['desde'] ?? '');
$hasta = trim($_GET['hasta'] ?? '');

$hoy = date('Y-m-d');

switch ($rango) {
    case 'hoy':
        $fecha_inicio = $hoy;
        $fecha_fin    = $hoy;
        break;
    case 'semana':
        $fecha_inicio = date('Y-m-d', strtotime('monday this week'));
        $fecha_fin    = date('Y-m-d', strtotime('sunday this week'));
        break;
    case 'año':
        $fecha_inicio = date('Y-01-01');
        $fecha_fin    = date('Y-12-31');
        break;
    case 'custom':
        $fecha_inicio = $desde !== '' && strtotime($desde) ? $desde : date('Y-m-01');
        $fecha_fin    = $hasta !== '' && strtotime($hasta) ? $hasta : $hoy;
        break;
    case 'mes':
    default:
        $fecha_inicio = date('Y-m-01');
        $fecha_fin    = date('Y-m-t');
        break;
}

$rango_label = [
    'hoy'    => 'Hoy',
    'semana' => 'Esta semana',
    'mes'    => 'Este mes',
    'año'    => 'Este año',
    'custom' => date('d/m/Y', strtotime($fecha_inicio)) . ' — ' . date('d/m/Y', strtotime($fecha_fin)),
];
$rango_label_actual = $rango_label[$rango] ?? 'Este mes';

// ─── KPIs de VENTAS ─────────────────────────────────────────
$kpi_ventas = ['total' => 0, 'num' => 0, 'piezas' => 0, 'ticket' => 0];

$stmt = $conexion->prepare("
    SELECT COUNT(*) AS num, COALESCE(SUM(precio_de_venta), 0) AS total, COALESCE(SUM(total_piezas), 0) AS piezas
    FROM ventas
    WHERE DATE(fecha_venta) BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$kpi_ventas['num']    = intval($row['num']);
$kpi_ventas['total']  = floatval($row['total']);
$kpi_ventas['piezas'] = intval($row['piezas']);
$kpi_ventas['ticket'] = $kpi_ventas['num'] > 0 ? $kpi_ventas['total'] / $kpi_ventas['num'] : 0;

// ─── Ventas por día (para gráfico de línea) ─────────────────
$ventas_por_dia = [];
$stmt = $conexion->prepare("
    SELECT DATE(fecha_venta) AS dia, COUNT(*) AS num, COALESCE(SUM(precio_de_venta), 0) AS total
    FROM ventas
    WHERE DATE(fecha_venta) BETWEEN ? AND ?
    GROUP BY DATE(fecha_venta)
    ORDER BY dia ASC
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($v = $res->fetch_assoc()) {
    $ventas_por_dia[] = [
        'dia'   => $v['dia'],
        'label' => date('d/m', strtotime($v['dia'])),
        'num'   => intval($v['num']),
        'total' => floatval($v['total']),
    ];
}
$stmt->close();

// ─── Top 10 productos más vendidos ──────────────────────────
$top_productos = [];
$stmt = $conexion->prepare("
    SELECT p.id, p.nombre, SUM(vd.cantidad) AS piezas, SUM(vd.subtotal) AS monto
    FROM ventas_detalle vd
    INNER JOIN ventas v ON v.id = vd.venta_id
    LEFT JOIN productos p ON p.id = vd.producto_id
    WHERE DATE(v.fecha_venta) BETWEEN ? AND ?
    GROUP BY vd.producto_id, p.nombre
    ORDER BY piezas DESC
    LIMIT 25
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($p = $res->fetch_assoc()) {
    $top_productos[] = [
        'nombre' => $p['nombre'] ?? 'Producto eliminado',
        'piezas' => intval($p['piezas']),
        'monto'  => floatval($p['monto']),
    ];
}
$stmt->close();

// ─── Top 10 clientes ────────────────────────────────────────
$top_clientes = [];
$stmt = $conexion->prepare("
    SELECT c.nombre_negocio, COUNT(v.id) AS num_ventas, COALESCE(SUM(v.precio_de_venta), 0) AS total
    FROM ventas v
    LEFT JOIN clientes c ON c.id = v.cliente_id
    WHERE DATE(v.fecha_venta) BETWEEN ? AND ?
    GROUP BY v.cliente_id, c.nombre_negocio
    ORDER BY total DESC
    LIMIT 10
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($c = $res->fetch_assoc()) {
    $top_clientes[] = [
        'nombre' => $c['nombre_negocio'] ?? 'Cliente eliminado',
        'ventas' => intval($c['num_ventas']),
        'total'  => floatval($c['total']),
    ];
}
$stmt->close();

// ─── KPIs de INVENTARIO ─────────────────────────────────────
$kpi_inv = ['total' => 0, 'sin_stock' => 0, 'critico' => 0, 'valor' => 0];

$r = $conexion->query("SELECT COUNT(*) AS n FROM productos WHERE deleted_at IS NULL");
if ($r) $kpi_inv['total'] = intval($r->fetch_assoc()['n']);

$r = $conexion->query("SELECT COUNT(*) AS n FROM productos WHERE deleted_at IS NULL AND cantidad_disponible = 0");
if ($r) $kpi_inv['sin_stock'] = intval($r->fetch_assoc()['n']);

$r = $conexion->query("SELECT COUNT(*) AS n FROM productos WHERE deleted_at IS NULL AND cantidad_disponible BETWEEN 1 AND 5");
if ($r) $kpi_inv['critico'] = intval($r->fetch_assoc()['n']);

$r = $conexion->query("SELECT COALESCE(SUM(precio * cantidad_disponible), 0) AS v FROM productos WHERE deleted_at IS NULL");
if ($r) $kpi_inv['valor'] = floatval($r->fetch_assoc()['v']);

// ─── Top 10 productos con más stock ─────────────────────────
$top_stock = [];
$r = $conexion->query("
    SELECT nombre, cantidad_disponible, precio
    FROM productos
    WHERE deleted_at IS NULL
    ORDER BY cantidad_disponible DESC
    LIMIT 25
");
if ($r) {
    while ($p = $r->fetch_assoc()) {
        $top_stock[] = [
            'nombre' => $p['nombre'],
            'stock'  => intval($p['cantidad_disponible']),
            'valor'  => floatval($p['precio']) * intval($p['cantidad_disponible']),
        ];
    }
}

// ─── KPIs de COMPRAS ────────────────────────────────────────
$kpi_compras = ['total' => 0, 'num' => 0, 'ticket' => 0];

$stmt = $conexion->prepare("
    SELECT COUNT(*) AS num, COALESCE(SUM(mc.subtotal), 0) AS total
    FROM material_compras mc
    INNER JOIN inventario_materiales im ON im.id = mc.material_id
    WHERE im.categoria_id NOT IN (14,15,16,17,18,19)
      AND DATE(mc.fecha_compra) BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$kpi_compras['num']    = intval($row['num']);
$kpi_compras['total']  = floatval($row['total']);
$kpi_compras['ticket'] = $kpi_compras['num'] > 0 ? $kpi_compras['total'] / $kpi_compras['num'] : 0;

// ─── Gasto por categoría de material ────────────────────────
$gasto_por_categoria = [];
$stmt = $conexion->prepare("
    SELECT cm.nombre AS categoria, COALESCE(SUM(mc.subtotal), 0) AS total
    FROM material_compras mc
    LEFT JOIN inventario_materiales im ON im.id = mc.material_id
    LEFT JOIN categorias_materiales cm ON cm.id = im.categoria_id
    WHERE im.categoria_id NOT IN (14,15,16,17,18,19)
      AND DATE(mc.fecha_compra) BETWEEN ? AND ?
    GROUP BY im.categoria_id, cm.nombre
    ORDER BY total DESC
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($c = $res->fetch_assoc()) {
    $gasto_por_categoria[] = [
        'nombre' => $c['categoria'] ?? 'Sin categoría',
        'total'  => floatval($c['total']),
    ];
}
$stmt->close();

// ─── Top 10 proveedores ─────────────────────────────────────
$top_proveedores = [];
$stmt = $conexion->prepare("
    SELECT mc.proveedor, COUNT(*) AS num, COALESCE(SUM(mc.subtotal), 0) AS total
    FROM material_compras mc
    INNER JOIN inventario_materiales im ON im.id = mc.material_id
    WHERE im.categoria_id NOT IN (14,15,16,17,18,19)
      AND DATE(mc.fecha_compra) BETWEEN ? AND ? AND mc.proveedor IS NOT NULL AND mc.proveedor != ''
    GROUP BY mc.proveedor
    ORDER BY total DESC
    LIMIT 10
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($p = $res->fetch_assoc()) {
    $top_proveedores[] = [
        'nombre' => $p['proveedor'],
        'compras' => intval($p['num']),
        'total'   => floatval($p['total']),
    ];
}
$stmt->close();


// ─── KPIs de FINANZAS ───────────────────────────────────────
// Ingresos (cash-flow, excluye migración histórica)
$fin_ingresos = ['total' => 0, 'num' => 0];
$stmt = $conexion->prepare("
    SELECT COUNT(*) AS num, COALESCE(SUM(monto), 0) AS total
    FROM pagos_recibidos
    WHERE deleted_at IS NULL
      AND (nota IS NULL OR nota <> 'Migración histórica')
      AND DATE(fecha_pago) BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
$fin_ingresos['num']   = intval($row['num']);
$fin_ingresos['total'] = floatval($row['total']);

// Gastos de materiales de producción (excluye operativos 14-19)
$fin_mat_prod = ['total' => 0, 'num' => 0];
$stmt = $conexion->prepare("
    SELECT COUNT(*) AS num, COALESCE(SUM(mc.subtotal), 0) AS total
    FROM material_compras mc
    INNER JOIN inventario_materiales im ON im.id = mc.material_id
    WHERE im.categoria_id NOT IN (14,15,16,17,18,19)
      AND DATE(mc.fecha_compra) BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
$fin_mat_prod['num']   = intval($row['num']);
$fin_mat_prod['total'] = floatval($row['total']);

// Gastos operativos
$fin_gastos_op = ['total' => 0, 'num' => 0];
$stmt = $conexion->prepare("
    SELECT COUNT(*) AS num, COALESCE(SUM(monto), 0) AS total
    FROM gastos_operativos
    WHERE deleted_at IS NULL
      AND fecha BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
$fin_gastos_op['num']   = intval($row['num']);
$fin_gastos_op['total'] = floatval($row['total']);

// Salarios pagados (por fecha_pago)
$fin_salarios = ['total' => 0, 'num' => 0];
$stmt = $conexion->prepare("
    SELECT COUNT(*) AS num, COALESCE(SUM(monto_neto), 0) AS total
    FROM empleado_pagos
    WHERE fecha_pago BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
$fin_salarios['num']   = intval($row['num']);
$fin_salarios['total'] = floatval($row['total']);

// Totales
$fin_total_gastos = $fin_mat_prod['total'] + $fin_gastos_op['total'] + $fin_salarios['total'];
$fin_balance      = $fin_ingresos['total'] - $fin_total_gastos;
$fin_margen       = $fin_ingresos['total'] > 0
    ? round(($fin_balance / $fin_ingresos['total']) * 100, 1)
    : 0;

// ─── Serie diaria: ingresos vs gastos ───────────────────────
$fin_serie = [];

$stmt = $conexion->prepare("
    SELECT DATE(fecha_pago) AS dia, COALESCE(SUM(monto), 0) AS total
    FROM pagos_recibidos
    WHERE deleted_at IS NULL
      AND (nota IS NULL OR nota <> 'Migración histórica')
      AND DATE(fecha_pago) BETWEEN ? AND ?
    GROUP BY DATE(fecha_pago)
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $d = $row['dia'];
    if (!isset($fin_serie[$d])) $fin_serie[$d] = ['ingresos' => 0, 'gastos' => 0];
    $fin_serie[$d]['ingresos'] += floatval($row['total']);
}
$stmt->close();

$stmt = $conexion->prepare("
    SELECT DATE(mc.fecha_compra) AS dia, COALESCE(SUM(mc.subtotal), 0) AS total
    FROM material_compras mc
    INNER JOIN inventario_materiales im ON im.id = mc.material_id
    WHERE im.categoria_id NOT IN (14,15,16,17,18,19)
      AND DATE(mc.fecha_compra) BETWEEN ? AND ?
    GROUP BY DATE(mc.fecha_compra)
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $d = $row['dia'];
    if (!isset($fin_serie[$d])) $fin_serie[$d] = ['ingresos' => 0, 'gastos' => 0];
    $fin_serie[$d]['gastos'] += floatval($row['total']);
}
$stmt->close();

$stmt = $conexion->prepare("
    SELECT fecha AS dia, COALESCE(SUM(monto), 0) AS total
    FROM gastos_operativos
    WHERE deleted_at IS NULL AND fecha BETWEEN ? AND ?
    GROUP BY fecha
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $d = $row['dia'];
    if (!isset($fin_serie[$d])) $fin_serie[$d] = ['ingresos' => 0, 'gastos' => 0];
    $fin_serie[$d]['gastos'] += floatval($row['total']);
}
$stmt->close();

$stmt = $conexion->prepare("
    SELECT fecha_pago AS dia, COALESCE(SUM(monto_neto), 0) AS total
    FROM empleado_pagos
    WHERE fecha_pago BETWEEN ? AND ?
    GROUP BY fecha_pago
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $d = $row['dia'];
    if (!isset($fin_serie[$d])) $fin_serie[$d] = ['ingresos' => 0, 'gastos' => 0];
    $fin_serie[$d]['gastos'] += floatval($row['total']);
}
$stmt->close();

ksort($fin_serie);
$fin_labels    = array_keys($fin_serie);
$fin_data_ing  = array_column($fin_serie, 'ingresos');
$fin_data_gas  = array_column($fin_serie, 'gastos');

// ─── Datos para gráficos (JSON) ─────────────────────────────
$grafico_ventas_dias = json_encode([
    'labels' => array_column($ventas_por_dia, 'label'),
    'montos' => array_column($ventas_por_dia, 'total'),
    'nums'   => array_column($ventas_por_dia, 'num'),
], JSON_UNESCAPED_UNICODE);

$grafico_top_productos = json_encode([
    'labels' => array_column($top_productos, 'nombre'),
    'piezas' => array_column($top_productos, 'piezas'),
], JSON_UNESCAPED_UNICODE);

$grafico_gasto_categorias = json_encode([
    'labels' => array_column($gasto_por_categoria, 'nombre'),
    'montos' => array_column($gasto_por_categoria, 'total'),
], JSON_UNESCAPED_UNICODE);

// ─── Sección activa (tabs) ──────────────────────────────────
$seccion = $_GET['seccion'] ?? 'ventas';
if (!in_array($seccion, ['ventas', 'inventario', 'compras', 'produccion', 'ingresos', 'finanzas'], true)) $seccion = 'ventas';
// ─── KPIs de PRODUCCIÓN ─────────────────────────────────────
$kpi_produccion = ['piezas' => 0, 'tareas' => 0, 'armadores' => 0, 'promedio' => 0];

$stmt = $conexion->prepare("
    SELECT
        COUNT(*) AS tareas,
        COALESCE(SUM(cantidad), 0) AS piezas,
        COUNT(DISTINCT usuario_id) AS armadores
    FROM produccion_asignaciones
    WHERE estatus = 'Completado'
      AND deleted_at IS NULL
      AND producto_id NOT IN (274, 188)
      AND DATE(fecha_fin) BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$kpi_produccion['tareas']    = intval($row['tareas']);
$kpi_produccion['piezas']    = intval($row['piezas']);
$kpi_produccion['armadores'] = intval($row['armadores']);
$kpi_produccion['promedio']  = $kpi_produccion['tareas'] > 0 ? round($kpi_produccion['piezas'] / $kpi_produccion['tareas']) : 0;

// ─── Top 25 productos más producidos ────────────────────────
$top_producidos = [];
$stmt = $conexion->prepare("
    SELECT
        p.id,
        p.nombre,
        p.img,
        COUNT(pa.id) AS tareas,
        COALESCE(SUM(pa.cantidad), 0) AS piezas
    FROM produccion_asignaciones pa
    INNER JOIN productos p ON p.id = pa.producto_id
    WHERE pa.estatus = 'Completado'
      AND pa.deleted_at IS NULL
      AND DATE(pa.fecha_fin) BETWEEN ? AND ?
      AND pa.producto_id NOT IN (274, 188)
    GROUP BY p.id, p.nombre, p.img
    ORDER BY piezas DESC, tareas DESC
    LIMIT 25
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $top_producidos[] = [
        'id'     => intval($row['id']),
        'nombre' => $row['nombre'],
        'img'    => $row['img'],
        'tareas' => intval($row['tareas']),
        'piezas' => intval($row['piezas']),
    ];
}
$stmt->close();
// ─── KPIs de INGRESOS ───────────────────────────────────────
$kpi_ingresos = ['total' => 0, 'num' => 0, 'ticket' => 0, 'clientes' => 0];

$stmt = $conexion->prepare("
    SELECT
        COUNT(*) AS num,
        COALESCE(SUM(monto), 0) AS total,
        COUNT(DISTINCT cliente_id) AS clientes
    FROM pagos_recibidos
    WHERE deleted_at IS NULL
      AND DATE(fecha_pago) BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$kpi_ingresos['num']      = intval($row['num']);
$kpi_ingresos['total']    = floatval($row['total']);
$kpi_ingresos['clientes'] = intval($row['clientes']);
$kpi_ingresos['ticket']   = $kpi_ingresos['num'] > 0 ? $kpi_ingresos['total'] / $kpi_ingresos['num'] : 0;

// ─── Top 10 clientes con más pagos ──────────────────────────
$top_clientes_ingresos = [];
$stmt = $conexion->prepare("
    SELECT
        c.id,
        c.nombre_negocio AS nombre,
        COUNT(p.id) AS pagos,
        COALESCE(SUM(p.monto), 0) AS total
    FROM pagos_recibidos p
    INNER JOIN clientes c ON c.id = p.cliente_id
    WHERE p.deleted_at IS NULL
      AND DATE(p.fecha_pago) BETWEEN ? AND ?
    GROUP BY c.id, c.nombre_negocio
    ORDER BY total DESC
    LIMIT 10
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $top_clientes_ingresos[] = [
        'nombre' => $row['nombre'],
        'pagos'  => intval($row['pagos']),
        'total'  => floatval($row['total']),
    ];
}
$stmt->close();
?>

<!-- Header -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
    <div>
        <h2 class="text-xl font-black text-slate-900 flex items-center gap-2">
            <i class="fa-solid fa-chart-line text-slate-500"></i>
            Reportes
        </h2>
        <p class="text-xs text-slate-500 mt-0.5">
            Período: <strong class="text-slate-700"><?= htmlspecialchars($rango_label_actual) ?></strong>
        </p>
    </div>
</div>

<!-- Filtros de rango -->
<form method="GET" action="index.php" class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200 mb-5">
    <input type="hidden" name="modulo" value="reportes">
    <input type="hidden" name="seccion" value="<?= htmlspecialchars($seccion) ?>">
    <input type="hidden" name="rango" id="filtro-rango" value="<?= htmlspecialchars($rango) ?>">

    <div class="flex flex-wrap items-center gap-2 mb-3">
        <?php
        $chips_rango = [
            ['hoy',    'Hoy',         'bg-emerald-600 text-white',  'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'],
            ['semana', 'Esta semana', 'bg-indigo-600 text-white',   'bg-indigo-50 text-indigo-700 hover:bg-indigo-100'],
            ['mes',    'Este mes',    'bg-pink-600 text-white',     'bg-pink-50 text-pink-700 hover:bg-pink-100'],
            ['año',    'Este año',    'bg-purple-600 text-white',   'bg-purple-50 text-purple-700 hover:bg-purple-100'],
            ['custom', 'Personalizado','bg-slate-800 text-white',   'bg-slate-100 text-slate-700 hover:bg-slate-200'],
        ];
        foreach ($chips_rango as $c):
            $val = $c[0]; $lbl = $c[1];
            $activo = ($rango === $val);
        ?>
            <button type="button"
                    onclick="document.getElementById('filtro-rango').value='<?= $val ?>'; this.form.submit();"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $activo ? $c[2] : $c[3] ?>">
                <?= $lbl ?>
            </button>
        <?php endforeach; ?>
    </div>

    <?php if ($rango === 'custom'): ?>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
            <div>
                <label class="block font-bold text-slate-600 mb-1">Desde</label>
                <input type="date" name="desde" value="<?= htmlspecialchars($fecha_inicio) ?>"
                       class="w-full border border-slate-200 rounded-lg px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">Hasta</label>
                <input type="date" name="hasta" value="<?= htmlspecialchars($fecha_fin) ?>"
                       class="w-full border border-slate-200 rounded-lg px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
            </div>
            <div class="flex items-end">
                <button type="submit"
                        class="w-full px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-lg transition">
                    <i class="fa-solid fa-filter"></i> Aplicar rango
                </button>
            </div>
        </div>
    <?php endif; ?>
</form>

<!-- Tabs de sección -->
<div class="flex gap-1 bg-white p-1.5 rounded-2xl shadow-sm border border-slate-200 mb-5 w-fit overflow-x-auto">
    <?php
    $tabs = [
        'ventas'     => ['Ventas',       'fa-cart-shopping',  'bg-pink-600 text-white'],
        'inventario' => ['Inventario',   'fa-boxes-stacked',  'bg-indigo-600 text-white'],
        'compras'    => ['Compras',      'fa-money-bill-wave','bg-emerald-600 text-white'],
        'produccion' => ['Producción',   'fa-industry',       'bg-purple-600 text-white'],
        'ingresos'   => ['Ingresos',    'fa-hand-holding-dollar','bg-amber-600 text-white'],
        'finanzas'   => ['Finanzas',    'fa-scale-balanced',   'bg-slate-900 text-white'],
    ];
    foreach ($tabs as $slug => $t):
        $activo = ($seccion === $slug);
    ?>
        <a href="index.php?modulo=reportes&seccion=<?= $slug ?>&rango=<?= urlencode($rango) ?><?= $rango === 'custom' ? '&desde=' . urlencode($fecha_inicio) . '&hasta=' . urlencode($fecha_fin) : '' ?>"
           class="px-4 py-2 rounded-xl text-xs font-bold transition whitespace-nowrap <?= $activo ? $t[2] : 'text-slate-600 hover:bg-slate-100' ?>">
            <i class="fa-solid <?= $t[1] ?> mr-1"></i> <?= $t[0] ?>
        </a>
    <?php endforeach; ?>
</div>

<?php if ($seccion === 'ventas'): ?>

    <!-- KPIs Ventas -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Total vendido</span>
                <i class="fa-solid fa-dollar-sign text-emerald-500"></i>
            </div>
            <div class="text-2xl font-black text-emerald-600 num">$<?= formatoMoneda($kpi_ventas['total']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider"># Ventas</span>
                <i class="fa-solid fa-receipt text-pink-500"></i>
            </div>
            <div class="text-2xl font-black text-slate-900 num"><?= number_format($kpi_ventas['num']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Piezas vendidas</span>
                <i class="fa-solid fa-box text-indigo-500"></i>
            </div>
            <div class="text-2xl font-black text-indigo-600 num"><?= number_format($kpi_ventas['piezas']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Ticket promedio</span>
                <i class="fa-solid fa-chart-line text-amber-500"></i>
            </div>
            <div class="text-2xl font-black text-amber-600 num">$<?= formatoMoneda($kpi_ventas['ticket']) ?></div>
        </div>
    </div>

    <!-- Gráfico: Ventas por día -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-5">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-black text-slate-900 text-sm">📈 Ventas por día</h3>
            <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider"><?= htmlspecialchars($rango_label_actual) ?></span>
        </div>
        <div style="height: 320px; position: relative;">
            <canvas id="grafico-ventas-dias"></canvas>
        </div>
    </div>

    <!-- Gráfico: Top productos -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">🏆 Top 25 productos más vendidos</h3>
            <div style="height: 700px; position: relative;">
                <canvas id="grafico-top-productos"></canvas>
            </div>
        </div>

        <!-- Top clientes (tabla) -->
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">👑 Top 10 clientes</h3>
            <?php if (empty($top_clientes)): ?>
                <div class="text-center text-slate-400 py-12">
                    <i class="fa-solid fa-users text-3xl mb-2 block"></i>
                    <p class="text-xs">Sin ventas en este período</p>
                </div>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($top_clientes as $i => $c): ?>
                        <div class="flex items-center gap-3">
                            <span class="w-6 h-6 rounded-full <?= $i === 0 ? 'bg-amber-100 text-amber-700' : ($i === 1 ? 'bg-slate-200 text-slate-600' : ($i === 2 ? 'bg-orange-100 text-orange-700' : 'bg-slate-50 text-slate-400')) ?> text-[10px] font-black flex items-center justify-center shrink-0">
                                <?= $i + 1 ?>
                            </span>
                            <div class="flex-1 min-w-0">
                                <div class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($c['nombre']) ?></div>
                                <div class="text-[10px] text-slate-400"><?= $c['ventas'] ?> venta<?= $c['ventas'] === 1 ? '' : 's' ?></div>
                            </div>
                            <div class="text-xs font-extrabold text-emerald-600 num">$<?= formatoMoneda($c['total']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

<?php endif; ?>

<?php if ($seccion === 'inventario'): ?>

    <!-- KPIs Inventario -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Productos totales</span>
                <i class="fa-solid fa-boxes-stacked text-pink-500"></i>
            </div>
            <div class="text-2xl font-black text-slate-900 num"><?= number_format($kpi_inv['total']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Sin stock</span>
                <i class="fa-solid fa-circle-xmark text-red-500"></i>
            </div>
            <div class="text-2xl font-black text-red-600 num"><?= number_format($kpi_inv['sin_stock']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Stock crítico</span>
                <i class="fa-solid fa-triangle-exclamation text-amber-500"></i>
            </div>
            <div class="text-2xl font-black text-amber-600 num"><?= number_format($kpi_inv['critico']) ?></div>
            <div class="text-[10px] text-slate-400 mt-1">1 a 5 piezas</div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Valor inventario</span>
                <i class="fa-solid fa-dollar-sign text-emerald-500"></i>
            </div>
            <div class="text-2xl font-black text-emerald-600 num">$<?= formatoMoneda($kpi_inv['valor']) ?></div>
        </div>
    </div>

    <!-- Top productos con más stock -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-5">
        <h3 class="font-black text-slate-900 text-sm mb-4">📦 Top 25 productos con más stock</h3>
        <?php if (empty($top_stock)): ?>
            <div class="text-center text-slate-400 py-12">
                <i class="fa-solid fa-box text-3xl mb-2 block"></i>
                <p class="text-xs">Sin productos registrados</p>
            </div>
        <?php else: ?>
            <div style="height: 700px; position: relative;">
                <canvas id="grafico-top-stock"></canvas>
            </div>
        <?php endif; ?>
    </div>

<?php endif; ?>

<?php if ($seccion === 'compras'): ?>

    <!-- KPIs Compras -->
    <div class="grid grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Total comprado</span>
                <i class="fa-solid fa-money-bill-wave text-emerald-500"></i>
            </div>
            <div class="text-2xl font-black text-emerald-600 num">$<?= formatoMoneda($kpi_compras['total']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider"># Compras</span>
                <i class="fa-solid fa-receipt text-indigo-500"></i>
            </div>
            <div class="text-2xl font-black text-indigo-600 num"><?= number_format($kpi_compras['num']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Ticket promedio</span>
                <i class="fa-solid fa-chart-line text-pink-500"></i>
            </div>
            <div class="text-2xl font-black text-pink-600 num">$<?= formatoMoneda($kpi_compras['ticket']) ?></div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
        <!-- Gráfico: Gasto por categoría -->
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">📊 Gasto por categoría de material</h3>
            <?php if (empty($gasto_por_categoria)): ?>
                <div class="text-center text-slate-400 py-12">
                    <i class="fa-solid fa-chart-pie text-3xl mb-2 block"></i>
                    <p class="text-xs">Sin compras en este período</p>
                </div>
            <?php else: ?>
                <div style="height: 350px; position: relative;">
                    <canvas id="grafico-gasto-categorias"></canvas>
                </div>
            <?php endif; ?>
        </div>

        <!-- Top proveedores -->
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">🚚 Top 10 proveedores</h3>
            <?php if (empty($top_proveedores)): ?>
                <div class="text-center text-slate-400 py-12">
                    <i class="fa-solid fa-truck text-3xl mb-2 block"></i>
                    <p class="text-xs">Sin compras en este período</p>
                </div>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($top_proveedores as $i => $p): ?>
                        <div class="flex items-center gap-3">
                            <span class="w-6 h-6 rounded-full bg-slate-100 text-slate-500 text-[10px] font-black flex items-center justify-center shrink-0">
                                <?= $i + 1 ?>
                            </span>
                            <div class="flex-1 min-w-0">
                                <div class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($p['nombre']) ?></div>
                                <div class="text-[10px] text-slate-400"><?= $p['compras'] ?> compra<?= $p['compras'] === 1 ? '' : 's' ?></div>
                            </div>
                            <div class="text-xs font-extrabold text-emerald-600 num">$<?= formatoMoneda($p['total']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

<?php endif; ?>


<?php if ($seccion === 'produccion'): ?>

    <!-- KPIs de Producción -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Piezas producidas</span>
                <i class="fa-solid fa-industry text-purple-500"></i>
            </div>
            <div class="text-2xl font-black text-purple-600 num"><?= number_format($kpi_produccion['piezas']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Tareas completadas</span>
                <i class="fa-solid fa-circle-check text-emerald-500"></i>
            </div>
            <div class="text-2xl font-black text-emerald-600 num"><?= number_format($kpi_produccion['tareas']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Armadores activos</span>
                <i class="fa-solid fa-users text-indigo-500"></i>
            </div>
            <div class="text-2xl font-black text-indigo-600 num"><?= number_format($kpi_produccion['armadores']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Promedio por tarea</span>
                <i class="fa-solid fa-chart-simple text-amber-500"></i>
            </div>
            <div class="text-2xl font-black text-amber-600 num"><?= number_format($kpi_produccion['promedio']) ?></div>
        </div>
    </div>

    <!-- Top 25 productos más producidos -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-5">
        <h3 class="font-black text-slate-900 text-sm mb-4">🏭 Top 25 productos más producidos</h3>
        <?php if (empty($top_producidos)): ?>
            <div class="text-center text-slate-400 py-12">
                <i class="fa-solid fa-industry text-3xl mb-2 block"></i>
                <p class="text-xs">Sin producción completada en este período</p>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b border-slate-200">
                        <tr>
                            <th class="text-left py-2 px-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider w-12">#</th>
                            <th class="text-left py-2 px-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Producto</th>
                            <th class="text-right py-2 px-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Piezas</th>
                            <th class="text-right py-2 px-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Tareas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($top_producidos as $i => $p): ?>
                            <tr class="hover:bg-slate-50 transition">
                                <td class="py-2 px-3">
                                    <span class="w-6 h-6 rounded-full <?= $i === 0 ? 'bg-amber-100 text-amber-700' : ($i === 1 ? 'bg-slate-200 text-slate-600' : ($i === 2 ? 'bg-orange-100 text-orange-700' : 'bg-slate-50 text-slate-400')) ?> text-[10px] font-black inline-flex items-center justify-center">
                                        <?= $i + 1 ?>
                                    </span>
                                </td>
                                <td class="py-2 px-3 text-xs font-bold text-slate-800"><?= htmlspecialchars($p['nombre']) ?></td>
                                <td class="py-2 px-3 text-right text-xs font-black text-purple-600 num"><?= number_format($p['piezas']) ?></td>
                                <td class="py-2 px-3 text-right text-xs text-slate-500 num"><?= number_format($p['tareas']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php endif; ?>

<?php if ($seccion === 'ingresos'): ?>

    <!-- KPIs de Ingresos -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Total recibido</span>
                <i class="fa-solid fa-hand-holding-dollar text-amber-500"></i>
            </div>
            <div class="text-2xl font-black text-amber-600 num">$<?= formatoMoneda($kpi_ingresos['total']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Pagos recibidos</span>
                <i class="fa-solid fa-receipt text-emerald-500"></i>
            </div>
            <div class="text-2xl font-black text-emerald-600 num"><?= number_format($kpi_ingresos['num']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Ticket promedio</span>
                <i class="fa-solid fa-chart-line text-indigo-500"></i>
            </div>
            <div class="text-2xl font-black text-indigo-600 num">$<?= formatoMoneda($kpi_ingresos['ticket']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Clientes</span>
                <i class="fa-solid fa-users text-pink-500"></i>
            </div>
            <div class="text-2xl font-black text-pink-600 num"><?= number_format($kpi_ingresos['clientes']) ?></div>
        </div>
    </div>

    <!-- Top 10 clientes que más pagaron -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-5">
        <h3 class="font-black text-slate-900 text-sm mb-4">👑 Top 10 clientes (por monto pagado)</h3>
        <?php if (empty($top_clientes_ingresos)): ?>
            <div class="text-center text-slate-400 py-12">
                <i class="fa-solid fa-users text-3xl mb-2 block"></i>
                <p class="text-xs">Sin pagos en este período</p>
            </div>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($top_clientes_ingresos as $i => $c): ?>
                    <div class="flex items-center gap-3">
                        <span class="w-6 h-6 rounded-full <?= $i === 0 ? 'bg-amber-100 text-amber-700' : ($i === 1 ? 'bg-slate-200 text-slate-600' : ($i === 2 ? 'bg-orange-100 text-orange-700' : 'bg-slate-50 text-slate-400')) ?> text-[10px] font-black flex items-center justify-center shrink-0">
                            <?= $i + 1 ?>
                        </span>
                        <div class="flex-1 min-w-0">
                            <div class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($c['nombre']) ?></div>
                            <div class="text-[10px] text-slate-400"><?= $c['pagos'] ?> pago<?= $c['pagos'] === 1 ? '' : 's' ?></div>
                        </div>
                        <div class="text-sm font-black text-amber-600 num shrink-0">$<?= formatoMoneda($c['total']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

<?php endif; ?>
<?php if ($seccion === 'finanzas'): ?>

    <!-- KPIs Finanzas -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Ingresos</span>
                <i class="fa-solid fa-arrow-trend-up text-emerald-500"></i>
            </div>
            <div class="text-2xl font-black text-emerald-600 num">$<?= formatoMoneda($fin_ingresos['total']) ?></div>
            <div class="text-[10px] text-slate-400 mt-1"><?= number_format($fin_ingresos['num']) ?> pago<?= $fin_ingresos['num'] === 1 ? '' : 's' ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Gastos totales</span>
                <i class="fa-solid fa-arrow-trend-down text-rose-500"></i>
            </div>
            <div class="text-2xl font-black text-rose-600 num">$<?= formatoMoneda($fin_total_gastos) ?></div>
            <div class="text-[10px] text-slate-400 mt-1"><?= number_format($fin_mat_prod['num'] + $fin_gastos_op['num'] + $fin_salarios['num']) ?> movimientos</div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Balance</span>
                <i class="fa-solid fa-scale-balanced <?= $fin_balance >= 0 ? 'text-emerald-500' : 'text-rose-500' ?>"></i>
            </div>
            <div class="text-2xl font-black <?= $fin_balance >= 0 ? 'text-emerald-600' : 'text-rose-600' ?> num">$<?= formatoMoneda($fin_balance) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Margen</span>
                <i class="fa-solid fa-percent text-indigo-500"></i>
            </div>
            <div class="text-2xl font-black <?= $fin_margen >= 0 ? 'text-emerald-600' : 'text-rose-600' ?> num"><?= number_format($fin_margen, 1) ?>%</div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">Desglose de gastos</h3>
            <div class="space-y-3">
                <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                    <span class="text-xs text-slate-600">Materiales de produccion</span>
                    <span class="text-sm font-black text-slate-800 num">$<?= formatoMoneda($fin_mat_prod['total']) ?></span>
                </div>
                <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                    <span class="text-xs text-slate-600">Gastos operativos</span>
                    <span class="text-sm font-black text-slate-800 num">$<?= formatoMoneda($fin_gastos_op['total']) ?></span>
                </div>
                <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                    <span class="text-xs text-slate-600">Salarios pagados</span>
                    <span class="text-sm font-black text-slate-800 num">$<?= formatoMoneda($fin_salarios['total']) ?></span>
                </div>
                <div class="flex items-center justify-between pt-2">
                    <span class="text-xs font-bold text-rose-600 uppercase tracking-wider">Total gastos</span>
                    <span class="text-base font-black text-rose-600 num">$<?= formatoMoneda($fin_total_gastos) ?></span>
                </div>
            </div>
        </div>

        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">Ingresos vs Gastos por dia</h3>
            <?php if (empty($fin_serie)): ?>
                <div class="text-center text-slate-400 py-12">
                    <i class="fa-solid fa-chart-column text-3xl mb-2 block"></i>
                    <p class="text-xs">Sin movimientos en este periodo</p>
                </div>
            <?php else: ?>
                <div style="height: 320px; position: relative;">
                    <canvas id="grafico-finanzas-serie"></canvas>
                </div>
            <?php endif; ?>
        </div>
    </div>

<?php endif; ?>

<!-- Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<script>
    // Color palette
    const PALETA = ['#ec4899', '#8b5cf6', '#6366f1', '#10b981', '#f59e0b', '#ef4444', '#14b8a6', '#f97316', '#a855f7', '#06b6d4'];

    // Configuración global
    Chart.defaults.font.family = "'Inter', 'Poppins', sans-serif";
    Chart.defaults.font.size = 11;
    Chart.defaults.color = '#64748b';

    <?php if ($seccion === 'ventas'): ?>

        // ═══ Gráfico 1: Ventas por día (línea) ═══
        const dataVentas = <?= $grafico_ventas_dias ?>;
        if (dataVentas.labels.length > 0) {
            new Chart(document.getElementById('grafico-ventas-dias'), {
                type: 'line',
                data: {
                    labels: dataVentas.labels,
                    datasets: [{
                        label: 'Total vendido ($)',
                        data: dataVentas.montos,
                        borderColor: '#ec4899',
                        backgroundColor: 'rgba(236, 72, 153, 0.1)',
                        tension: 0.35,
                        fill: true,
                        pointRadius: 4,
                        pointBackgroundColor: '#ec4899',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => '$' + Number(ctx.parsed.y).toLocaleString('es-MX')
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: (v) => '$' + Number(v).toLocaleString('es-MX')
                            },
                            grid: { color: '#f1f5f9' }
                        },
                        x: { grid: { display: false } }
                    }
                }
            });
        }

        // ═══ Gráfico 2: Top productos (barras horizontales) ═══
        const dataTop = <?= $grafico_top_productos ?>;
        if (dataTop.labels.length > 0) {
            new Chart(document.getElementById('grafico-top-productos'), {
                type: 'bar',
                data: {
                    labels: dataTop.labels,
                    datasets: [{
                        label: 'Piezas vendidas',
                        data: dataTop.piezas,
                        backgroundColor: PALETA.slice(0, dataTop.labels.length),
                        borderRadius: 6,
                        borderSkipped: false,
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => ctx.parsed.x + ' piezas'
                            }
                        }
                    },
                    scales: {
                        x: { beginAtZero: true, grid: { color: '#f1f5f9' } },
                        y: {
                            grid: { display: false },
                            ticks: { font: { size: 10 } }
                        }
                    }
                }
            });
        }

    <?php endif; ?>

    <?php if ($seccion === 'inventario'): ?>

        // ═══ Gráfico: Top 10 con más stock ═══
        <?php if (!empty($top_stock)): ?>
            const dataStock = <?= json_encode([
                'labels' => array_column($top_stock, 'nombre'),
                'stocks' => array_column($top_stock, 'stock'),
            ], JSON_UNESCAPED_UNICODE) ?>;

            new Chart(document.getElementById('grafico-top-stock'), {
                type: 'bar',
                data: {
                    labels: dataStock.labels,
                    datasets: [{
                        label: 'Stock',
                        data: dataStock.stocks,
                        backgroundColor: '#6366f1',
                        borderRadius: 6,
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { beginAtZero: true, grid: { color: '#f1f5f9' } },
                        y: {
                            grid: { display: false },
                            ticks: { font: { size: 10 } }
                        }
                    }
                }
            });
        <?php endif; ?>

    <?php endif; ?>

    <?php if ($seccion === 'compras'): ?>

        // ═══ Gráfico: Gasto por categoría (doughnut) ═══
        <?php if (!empty($gasto_por_categoria)): ?>
            const dataGasto = <?= $grafico_gasto_categorias ?>;

            new Chart(document.getElementById('grafico-gasto-categorias'), {
                type: 'doughnut',
                data: {
                    labels: dataGasto.labels,
                    datasets: [{
                        data: dataGasto.montos,
                        backgroundColor: PALETA,
                        borderWidth: 2,
                        borderColor: '#fff',
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                padding: 12,
                                boxWidth: 12,
                                boxHeight: 12,
                                font: { size: 10, weight: '600' }
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => ctx.label + ': $' + Number(ctx.parsed).toLocaleString('es-MX')
                            }
                        }
                    }
                }
            });
        <?php endif; ?>

    <?php endif; ?>
    <?php if ($seccion === 'finanzas'): ?>
        const canvasFin = document.getElementById('grafico-finanzas-serie');
        const dataFin = {
            labels: <?= json_encode($fin_labels, JSON_UNESCAPED_UNICODE) ?>,
            ingresos: <?= json_encode($fin_data_ing, JSON_UNESCAPED_UNICODE) ?>,
            gastos: <?= json_encode($fin_data_gas, JSON_UNESCAPED_UNICODE) ?>
        };
        if (canvasFin && dataFin.labels.length > 0) {
            new Chart(canvasFin, {
                type: 'bar',
                data: {
                    labels: dataFin.labels,
                    datasets: [
                        { label: 'Ingresos', data: dataFin.ingresos, backgroundColor: '#10b981', borderRadius: 4 },
                        { label: 'Gastos',   data: dataFin.gastos,   backgroundColor: '#ef4444', borderRadius: 4 }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: { padding: 12, boxWidth: 12, boxHeight: 12, font: { size: 10, weight: '600' } }
                        },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => ctx.dataset.label + ': $' + Number(ctx.parsed.y).toLocaleString('es-MX')
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: { callback: (v) => '$' + Number(v).toLocaleString('es-MX') }
                        }
                    }
                }
            });
        }
    <?php endif; ?>

</script>
