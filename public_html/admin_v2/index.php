<?php
session_start();

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: ../login_admin.php");
    exit();
}

require_once __DIR__ . '/../conexion.php';

$rol_usuario    = $_SESSION['admin_rol']    ?? 'armador';
$nombre_usuario = $_SESSION['admin_nombre'] ?? 'Usuario';

$modulo = $_GET['modulo'] ?? 'inicio';

$roles_permitidos = require __DIR__ . '/includes/roles.php';

if (!isset($roles_permitidos[$modulo]) || !in_array($rol_usuario, $roles_permitidos[$modulo], true)) {
    header("Location: index.php?modulo=inicio");
    exit();
}

// ─── Redirección: 'usuarios' → Configuración > Roles y Permisos ───
if ($modulo === 'usuarios') {
    header("Location: index.php?modulo=configuracion&seccion=roles_permisos");
    exit();
}

// ─── Armador: no debe ver KPIs de negocio. Redirigir inicio → produccion. ───
if ($modulo === 'inicio' && $rol_usuario === 'armador') {
    header("Location: index.php?modulo=produccion");
    exit();
}


$kpis = [
    'ventas' => [
        'hoy'     => ['n'=>0,'total'=>0],
        'semana'  => ['n'=>0,'total'=>0],
        'sem_ant' => ['n'=>0,'total'=>0],
        'mes'     => ['n'=>0,'total'=>0],
        'mes_ant' => ['n'=>0,'total'=>0],
    ],
    'piezas' => [
        'hoy'     => 0,
        'semana'  => 0,
        'sem_ant' => 0,
        'mes'     => 0,
        'mes_ant' => 0,
    ],
    'produccion' => [
        'semana'  => ['tareas'=>0,'productos'=>0,'piezas'=>0],
        'sem_ant' => ['tareas'=>0,'productos'=>0,'piezas'=>0],
        'mes'     => ['tareas'=>0],
        'mes_ant' => ['tareas'=>0],
    ],
    'stock_critico' => 0,
    'stock_breakdown' => ['cero'=>0, 'uno'=>0, 'dos'=>0],
];

function calcPorcentaje($actual, $anterior) {
    if ($anterior == 0) return null;
    return round((($actual - $anterior) / $anterior) * 100);
}

function renderChip($actual, $anterior, $esDinero = false) {
    if ($anterior === 0 && $actual === 0) {
        return '<span class="text-slate-300 text-sm font-bold">—</span>';
    }
    if ($anterior == 0) {
        return '<span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-md bg-emerald-100 text-emerald-700 text-[11px] font-black">▲ nuevo</span>';
    }
    $pct = calcPorcentaje($actual, $anterior);
    if ($pct > 0) {
        return '<span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-md bg-emerald-100 text-emerald-700 text-[11px] font-black"><i class="fa-solid fa-arrow-up text-[9px]"></i>' . $pct . '%</span>';
    }
    if ($pct < 0) {
        return '<span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-md bg-red-100 text-red-700 text-[11px] font-black"><i class="fa-solid fa-arrow-down text-[9px]"></i>' . abs($pct) . '%</span>';
    }
    return '<span class="inline-flex items-center px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-500 text-[11px] font-black">= 0%</span>';
}

if ($modulo === 'inicio') {
    // ── Ventas HOY ──
    $r = $conexion->query("SELECT COUNT(*) AS n, COALESCE(SUM(precio_de_venta), 0) AS total FROM ventas WHERE DATE(fecha_venta) = CURDATE()");
    if ($r) $kpis['ventas']['hoy'] = $r->fetch_assoc();

    // ── Ventas SEMANA actual ──
    $r = $conexion->query("SELECT COUNT(*) AS n, COALESCE(SUM(precio_de_venta), 0) AS total FROM ventas WHERE YEARWEEK(fecha_venta, 1) = YEARWEEK(CURDATE(), 1)");
    if ($r) $kpis['ventas']['semana'] = $r->fetch_assoc();

    // ── Ventas SEMANA ANTERIOR ──
    $r = $conexion->query("SELECT COUNT(*) AS n, COALESCE(SUM(precio_de_venta), 0) AS total FROM ventas WHERE YEARWEEK(fecha_venta, 1) = YEARWEEK(DATE_SUB(CURDATE(), INTERVAL 7 DAY), 1)");
    if ($r) $kpis['ventas']['sem_ant'] = $r->fetch_assoc();

    // ── Ventas MES actual ──
    $r = $conexion->query("SELECT COUNT(*) AS n, COALESCE(SUM(precio_de_venta), 0) AS total FROM ventas WHERE YEAR(fecha_venta) = YEAR(CURDATE()) AND MONTH(fecha_venta) = MONTH(CURDATE())");
    if ($r) $kpis['ventas']['mes'] = $r->fetch_assoc();

    // ── Ventas MES ANTERIOR ──
    $r = $conexion->query("SELECT COUNT(*) AS n, COALESCE(SUM(precio_de_venta), 0) AS total FROM ventas WHERE YEAR(fecha_venta) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) AND MONTH(fecha_venta) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))");
    if ($r) $kpis['ventas']['mes_ant'] = $r->fetch_assoc();

    // ── Piezas HOY ──
    $r = $conexion->query("SELECT COALESCE(SUM(total_piezas), 0) AS n FROM ventas WHERE DATE(fecha_venta) = CURDATE()");
    if ($r) $kpis['piezas']['hoy'] = intval($r->fetch_assoc()['n']);

    // ── Piezas SEMANA actual ──
    $r = $conexion->query("SELECT COALESCE(SUM(total_piezas), 0) AS n FROM ventas WHERE YEARWEEK(fecha_venta, 1) = YEARWEEK(CURDATE(), 1)");
    if ($r) $kpis['piezas']['semana'] = intval($r->fetch_assoc()['n']);

    // ── Piezas SEMANA ANTERIOR ──
    $r = $conexion->query("SELECT COALESCE(SUM(total_piezas), 0) AS n FROM ventas WHERE YEARWEEK(fecha_venta, 1) = YEARWEEK(DATE_SUB(CURDATE(), INTERVAL 7 DAY), 1)");
    if ($r) $kpis['piezas']['sem_ant'] = intval($r->fetch_assoc()['n']);

    // ── Piezas MES actual ──
    $r = $conexion->query("SELECT COALESCE(SUM(total_piezas), 0) AS n FROM ventas WHERE YEAR(fecha_venta) = YEAR(CURDATE()) AND MONTH(fecha_venta) = MONTH(CURDATE())");
    if ($r) $kpis['piezas']['mes'] = intval($r->fetch_assoc()['n']);

    // ── Piezas MES ANTERIOR ──
    $r = $conexion->query("SELECT COALESCE(SUM(total_piezas), 0) AS n FROM ventas WHERE YEAR(fecha_venta) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) AND MONTH(fecha_venta) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))");
    if ($r) $kpis['piezas']['mes_ant'] = intval($r->fetch_assoc()['n']);

    // ── Producción SEMANA actual ──
    $r = $conexion->query("SELECT COUNT(*) AS tareas, COUNT(DISTINCT producto_id) AS productos, COALESCE(SUM(cantidad), 0) AS piezas FROM produccion_asignaciones WHERE YEARWEEK(fecha_asignacion, 1) = YEARWEEK(CURDATE(), 1) AND deleted_at IS NULL");
    if ($r) $kpis['produccion']['semana'] = $r->fetch_assoc();

    // ── Producción SEMANA ANTERIOR ──
    $r = $conexion->query("SELECT COUNT(*) AS tareas, COUNT(DISTINCT producto_id) AS productos, COALESCE(SUM(cantidad), 0) AS piezas FROM produccion_asignaciones WHERE YEARWEEK(fecha_asignacion, 1) = YEARWEEK(DATE_SUB(CURDATE(), INTERVAL 7 DAY), 1) AND deleted_at IS NULL");
    if ($r) $kpis['produccion']['sem_ant'] = $r->fetch_assoc();

    // ── Producción MES actual ──
    $r = $conexion->query("SELECT COUNT(*) AS tareas FROM produccion_asignaciones WHERE YEAR(fecha_asignacion) = YEAR(CURDATE()) AND MONTH(fecha_asignacion) = MONTH(CURDATE()) AND deleted_at IS NULL");
    if ($r) $kpis['produccion']['mes'] = $r->fetch_assoc();

    // ── Producción MES ANTERIOR ──
    $r = $conexion->query("SELECT COUNT(*) AS tareas FROM produccion_asignaciones WHERE YEAR(fecha_asignacion) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) AND MONTH(fecha_asignacion) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) AND deleted_at IS NULL");
    if ($r) $kpis['produccion']['mes_ant'] = $r->fetch_assoc();

    // ── Stock crítico con desglose ──
    $r = $conexion->query("
        SELECT 
            COUNT(*) AS total,
            SUM(CASE WHEN cantidad_disponible = 0 THEN 1 ELSE 0 END) AS cero,
            SUM(CASE WHEN cantidad_disponible = 1 THEN 1 ELSE 0 END) AS uno,
            SUM(CASE WHEN cantidad_disponible = 2 THEN 1 ELSE 0 END) AS dos
        FROM productos 
        WHERE cantidad_disponible >= 0 AND cantidad_disponible < 3 AND deleted_at IS NULL AND bajo_pedido = 0
    ");
    if ($r) {
        $sb = $r->fetch_assoc();
        $kpis['stock_critico'] = intval($sb['total']);
        $kpis['stock_breakdown'] = [
            'cero' => intval($sb['cero']),
            'uno'  => intval($sb['uno']),
            'dos'  => intval($sb['dos']),
        ];
    }
}

function formatoMoneda($valor) {
    $v = floatval($valor);
    if (abs($v - round($v)) < 0.001) {
        return '$' . number_format($v, 0, '.', ',');
    }
    return '$' . number_format($v, 2, '.', ',');
}

include __DIR__ . '/includes/header.php';
?>

<?php if ($modulo === 'inicio'): ?>

    <div class="mb-6">
        <h2 class="text-2xl font-black text-slate-900">
            <?php
            $hora = intval(date('H'));
            $saludo = $hora < 12 ? 'Buenos días' : ($hora < 19 ? 'Buenas tardes' : 'Buenas noches');
            echo $saludo . ', ' . htmlspecialchars($nombre_usuario);
            ?> 👋
        </h2>
        <p class="text-sm text-slate-500 mt-0.5">
            Hoy es <?= date('d/m/Y') ?>, <span id="reloj-vivo" class="font-bold text-slate-700"><?= date('H:i:s') ?></span>
        </p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">

        <div class="card-kpi bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex justify-between items-start mb-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center">
                    <i class="fa-solid fa-dollar-sign"></i>
                </div>
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Ventas</span>
            </div>
            <div class="text-2xl font-black text-slate-900 num">
                $<?= formatoMoneda($kpis['ventas']['hoy']['total'] ?? 0) ?>
            </div>
            <div class="text-xs text-slate-500 font-semibold mt-1">
                <?= intval($kpis['ventas']['hoy']['n'] ?? 0) ?> venta<?= intval($kpis['ventas']['hoy']['n'] ?? 0) === 1 ? '' : 's' ?> hoy
            </div>
            <div class="mt-4 pt-4 border-t border-slate-100 space-y-3 text-base">
                <div>
                    <div class="flex justify-between items-center">
                        <span class="text-slate-600 font-semibold">Semana</span>
                        <span class="font-black text-slate-800">$<?= formatoMoneda($kpis['ventas']['semana']['total'] ?? 0) ?> <span class="text-slate-400 text-sm">(<?= intval($kpis['ventas']['semana']['n'] ?? 0) ?>)</span></span>
                    </div>
                    <div class="flex justify-between items-center text-xs mt-0.5">
                        <span class="text-slate-400">ant: $<?= formatoMoneda($kpis['ventas']['sem_ant']['total'] ?? 0) ?></span>
                        <?= renderChip($kpis['ventas']['semana']['total'] ?? 0, $kpis['ventas']['sem_ant']['total'] ?? 0) ?>
                    </div>
                </div>
                <div>
                    <div class="flex justify-between items-center">
                        <span class="text-slate-600 font-semibold">Mes</span>
                        <span class="font-black text-slate-800">$<?= formatoMoneda($kpis['ventas']['mes']['total'] ?? 0) ?> <span class="text-slate-400 text-sm">(<?= intval($kpis['ventas']['mes']['n'] ?? 0) ?>)</span></span>
                    </div>
                    <div class="flex justify-between items-center text-xs mt-0.5">
                        <span class="text-slate-400">ant: $<?= formatoMoneda($kpis['ventas']['mes_ant']['total'] ?? 0) ?></span>
                        <?= renderChip($kpis['ventas']['mes']['total'] ?? 0, $kpis['ventas']['mes_ant']['total'] ?? 0) ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-kpi bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex justify-between items-start mb-3">
                <div class="w-10 h-10 rounded-xl bg-pink-100 text-pink-600 flex items-center justify-center">
                    <i class="fa-solid fa-box"></i>
                </div>
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Piezas</span>
            </div>
            <div class="text-2xl font-black text-slate-900 num"><?= number_format(intval($kpis['piezas']['hoy'] ?? 0)) ?></div>
            <div class="text-xs text-slate-500 font-semibold mt-1">vendidas hoy</div>
            <div class="mt-4 pt-4 border-t border-slate-100 space-y-3 text-base">
                <div>
                    <div class="flex justify-between items-center">
                        <span class="text-slate-600 font-semibold">Semana</span>
                        <span class="font-black text-slate-800"><?= number_format(intval($kpis['piezas']['semana'] ?? 0)) ?></span>
                    </div>
                    <div class="flex justify-between items-center text-xs mt-0.5">
                        <span class="text-slate-400">ant: <?= number_format(intval($kpis['piezas']['sem_ant'] ?? 0)) ?></span>
                        <?= renderChip($kpis['piezas']['semana'] ?? 0, $kpis['piezas']['sem_ant'] ?? 0) ?>
                    </div>
                </div>
                <div>
                    <div class="flex justify-between items-center">
                        <span class="text-slate-600 font-semibold">Mes</span>
                        <span class="font-black text-slate-800"><?= number_format(intval($kpis['piezas']['mes'] ?? 0)) ?></span>
                    </div>
                    <div class="flex justify-between items-center text-xs mt-0.5">
                        <span class="text-slate-400">ant: <?= number_format(intval($kpis['piezas']['mes_ant'] ?? 0)) ?></span>
                        <?= renderChip($kpis['piezas']['mes'] ?? 0, $kpis['piezas']['mes_ant'] ?? 0) ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-kpi bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex justify-between items-start mb-3">
                <div class="w-10 h-10 rounded-xl bg-indigo-100 text-indigo-600 flex items-center justify-center">
                    <i class="fa-solid fa-hammer"></i>
                </div>
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Semana</span>
            </div>
            <div class="text-2xl font-black text-slate-900 num"><?= number_format(intval($kpis['produccion']['semana']['tareas'] ?? 0)) ?></div>
            <div class="text-xs text-slate-500 font-semibold mt-1">tareas esta semana</div>
            <div class="mt-4 pt-4 border-t border-slate-100 space-y-3 text-base">
                <div>
                    <div class="flex justify-between items-center">
                        <span class="text-slate-600 font-semibold">Semana</span>
                        <span class="font-black text-slate-800"><?= number_format(intval($kpis['produccion']['semana']['tareas'] ?? 0)) ?></span>
                    </div>
                    <div class="flex justify-between items-center text-xs mt-0.5">
                        <span class="text-slate-400">ant: <?= number_format(intval($kpis['produccion']['sem_ant']['tareas'] ?? 0)) ?></span>
                        <?= renderChip($kpis['produccion']['semana']['tareas'] ?? 0, $kpis['produccion']['sem_ant']['tareas'] ?? 0) ?>
                    </div>
                </div>
                <div>
                    <div class="flex justify-between items-center">
                        <span class="text-slate-600 font-semibold">Mes</span>
                        <span class="font-black text-slate-800"><?= number_format(intval($kpis['produccion']['mes']['tareas'] ?? 0)) ?></span>
                    </div>
                    <div class="flex justify-between items-center text-xs mt-0.5">
                        <span class="text-slate-400">ant: <?= number_format(intval($kpis['produccion']['mes_ant']['tareas'] ?? 0)) ?></span>
                        <?= renderChip($kpis['produccion']['mes']['tareas'] ?? 0, $kpis['produccion']['mes_ant']['tareas'] ?? 0) ?>
                    </div>
                </div>
                <div>
                    <div class="flex justify-between items-center">
                        <span class="text-slate-600 font-semibold">Modelos</span>
                        <span class="font-black text-slate-800"><?= number_format(intval($kpis['produccion']['semana']['productos'] ?? 0)) ?></span>
                    </div>
                    <div class="flex justify-between items-center text-xs mt-0.5">
                        <span class="text-slate-400">ant: <?= number_format(intval($kpis['produccion']['sem_ant']['productos'] ?? 0)) ?></span>
                        <?= renderChip($kpis['produccion']['semana']['productos'] ?? 0, $kpis['produccion']['sem_ant']['productos'] ?? 0) ?>
                    </div>
                </div>
                <div>
                    <div class="flex justify-between items-center">
                        <span class="text-slate-600 font-semibold">Piezas por modelo</span>
                    <span class="font-black text-slate-800"><?= number_format(intval($kpis['produccion']['semana']['piezas'] ?? 0)) ?></span>
                    </div>
                    <div class="flex justify-between items-center text-xs mt-0.5">
                        <span class="text-slate-400">ant: <?= number_format(intval($kpis['produccion']['sem_ant']['piezas'] ?? 0)) ?></span>
                        <?= renderChip($kpis['produccion']['semana']['piezas'] ?? 0, $kpis['produccion']['sem_ant']['piezas'] ?? 0) ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-kpi bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex justify-between items-start mb-3">
                <div class="w-10 h-10 rounded-xl bg-red-100 text-red-600 flex items-center justify-center">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </div>
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Alerta</span>
            </div>
            <div class="text-2xl font-black text-slate-900 num"><?= number_format(intval($kpis['stock_critico'] ?? 0)) ?></div>
            <div class="text-xs text-slate-500 font-semibold mt-1">Productos con stock bajo</div>
            <div class="mt-4 pt-4 border-t border-slate-100 space-y-2 text-base">
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Modelos con 0 piezas</span>
                    <span class="font-black text-red-600"><?= number_format(intval($kpis['stock_breakdown']['cero'] ?? 0)) ?></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Modelos con 1 pieza</span>
                    <span class="font-black text-amber-600"><?= number_format(intval($kpis['stock_breakdown']['uno'] ?? 0)) ?></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Modelos con 2 piezas</span>
                    <span class="font-black text-slate-700"><?= number_format(intval($kpis['stock_breakdown']['dos'] ?? 0)) ?></span>
                </div>
            </div>
        </div>

    </div>

    

<?php elseif ($modulo === 'auditoria'): ?>
    <?php include __DIR__ . '/auditoria.php'; ?>
<?php elseif ($modulo === 'produccion'): ?>
    <?php include __DIR__ . '/produccion.php'; ?>
<?php elseif ($modulo === 'empleados'): ?>
    <?php include __DIR__ . '/empleados.php'; ?>
<?php elseif ($modulo === 'clientes'): ?>
    <?php include __DIR__ . '/clientes.php'; ?>
<?php elseif ($modulo === 'pagos_clientes'): ?>
    <?php include __DIR__ . '/pagos_clientes.php'; ?>
<?php elseif ($modulo === 'compras'): ?>
    <?php include __DIR__ . '/compras.php'; ?>
<?php elseif ($modulo === 'gastos_operativos'): ?>
    <?php include __DIR__ . '/gastos_operativos.php'; ?>
<?php elseif ($modulo === 'configuracion'): ?>
    <?php include __DIR__ . '/configuracion.php'; ?>
<?php elseif ($modulo === 'materiales'): ?>
    <?php include __DIR__ . '/materiales.php'; ?>
<?php elseif ($modulo === 'reportes'): ?>
    <?php include __DIR__ . '/reportes.php'; ?>
<?php elseif ($modulo === 'inventario'): ?>
    <?php include __DIR__ . '/inventario.php'; ?>
<?php elseif ($modulo === 'ventas'): ?>
    <?php include __DIR__ . '/ventas.php'; ?>
<?php else: ?>

    <div class="bg-white p-12 rounded-2xl shadow-sm border border-slate-200 text-center max-w-2xl mx-auto">
        <div class="w-20 h-20 bg-slate-100 text-slate-400 rounded-full flex items-center justify-center text-3xl mx-auto mb-4">
            <i class="fa-solid fa-person-digging"></i>
        </div>
        <h2 class="text-xl font-bold text-slate-800 mb-2 capitalize"><?= htmlspecialchars($modulo) ?></h2>
        <p class="text-sm text-slate-500 mb-6">
            Este módulo estará disponible en las próximas versiones.
        </p>
    </div>

<?php endif; ?>

<?php
$conexion->close();
include __DIR__ . '/includes/footer.php';
?>
