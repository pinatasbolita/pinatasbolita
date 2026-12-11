<?php
// Dashboard Pro — Piñatas Bolita
$es_superadmin = (($rol_usuario ?? '') === 'superadmin');

// Detectar nombre de columna del producto de forma segura
$col_prod_nombre = 'nombre';
$r_pc = $conexion->query("SHOW COLUMNS FROM productos LIKE 'nombre%'");
if ($r_pc && ($c_pc = $r_pc->fetch_assoc())) {
    $col_prod_nombre = $c_pc['Field'];
}

// ── 1. Materiales en alerta (crítico, agotado o urgente) ──
$materiales_alerta = 0;
$r = $conexion->query("
    SELECT COUNT(*) AS n
    FROM inventario_materiales
    WHERE deleted_at IS NULL AND (nivel_stock IN ('critico','agotado') OR urgente = 1)
");
if ($r) $materiales_alerta = intval($r->fetch_assoc()['n']);

// ── 2. Datos financieros (exclusivo superadmin) ──
$fin = [
    'cobrado_hoy'       => 0.0,
    'cobrado_mes'       => 0.0,
    'vendido_mes'       => floatval($kpis['ventas']['mes']['total'] ?? 0),
    'por_cobrar'        => 0.0,
    'folios_pendientes' => 0,
    'compras_mes'       => 0.0,
    'gastos_mes'        => 0.0,
    'egresos_mes'       => 0.0,
    'flujo_neto'        => 0.0,
    'pct_cobranza'      => 0,
];
$serie_30d = [];

if ($es_superadmin) {
    $r = $conexion->query("SELECT COALESCE(SUM(monto), 0) AS total FROM pagos_recibidos WHERE DATE(fecha_pago) = CURDATE() AND deleted_at IS NULL");
    if ($r) $fin['cobrado_hoy'] = floatval($r->fetch_assoc()['total']);

    $r = $conexion->query("SELECT COALESCE(SUM(monto), 0) AS total FROM pagos_recibidos WHERE YEAR(fecha_pago) = YEAR(CURDATE()) AND MONTH(fecha_pago) = MONTH(CURDATE()) AND deleted_at IS NULL");
    if ($r) $fin['cobrado_mes'] = floatval($r->fetch_assoc()['total']);

    $r = $conexion->query("
        SELECT
            COALESCE(SUM(GREATEST(v.precio_de_venta - COALESCE(p.cobrado, 0), 0)), 0) AS por_cobrar,
            SUM(CASE WHEN (v.precio_de_venta - COALESCE(p.cobrado, 0)) > 0.01 THEN 1 ELSE 0 END) AS folios_pendientes
        FROM ventas v
        LEFT JOIN (
            SELECT venta_id, SUM(monto) AS cobrado
            FROM pagos_recibidos
            WHERE deleted_at IS NULL
            GROUP BY venta_id
        ) p ON p.venta_id = v.id
    ");
    if ($r) {
        $row = $r->fetch_assoc();
        $fin['por_cobrar']        = floatval($row['por_cobrar'] ?? 0);
        $fin['folios_pendientes'] = intval($row['folios_pendientes'] ?? 0);
    }

    $r = $conexion->query("SELECT COALESCE(SUM(subtotal), 0) AS total FROM material_compras WHERE YEAR(fecha_compra) = YEAR(CURDATE()) AND MONTH(fecha_compra) = MONTH(CURDATE()) AND deleted_at IS NULL");
    if ($r) $fin['compras_mes'] = floatval($r->fetch_assoc()['total']);

    $r = $conexion->query("SELECT COALESCE(SUM(monto), 0) AS total FROM gastos_operativos WHERE YEAR(fecha) = YEAR(CURDATE()) AND MONTH(fecha) = MONTH(CURDATE()) AND deleted_at IS NULL");
    if ($r) $fin['gastos_mes'] = floatval($r->fetch_assoc()['total']);

    $fin['egresos_mes']  = $fin['compras_mes'] + $fin['gastos_mes'];
    $fin['flujo_neto']   = $fin['cobrado_mes'] - $fin['egresos_mes'];
    $fin['pct_cobranza'] = $fin['vendido_mes'] > 0
        ? min(999, (int)round(($fin['cobrado_mes'] / $fin['vendido_mes']) * 100))
        : 0;

    // Serie diaria últimos 30 días: Ventas vs Cobranza
    $ventas_dia = [];
    $r = $conexion->query("
        SELECT DATE(fecha_venta) AS dia, COALESCE(SUM(precio_de_venta), 0) AS total
        FROM ventas
        WHERE fecha_venta >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
        GROUP BY DATE(fecha_venta)
    ");
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $ventas_dia[$row['dia']] = floatval($row['total']);
        }
    }

    $cobros_dia = [];
    $r = $conexion->query("
        SELECT DATE(fecha_pago) AS dia, COALESCE(SUM(monto), 0) AS total
        FROM pagos_recibidos
        WHERE fecha_pago >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) AND deleted_at IS NULL
        GROUP BY DATE(fecha_pago)
    ");
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $cobros_dia[$row['dia']] = floatval($row['total']);
        }
    }

    for ($i = 29; $i >= 0; $i--) {
        $ts  = strtotime("-{$i} days");
        $key = date('Y-m-d', $ts);
        $serie_30d[] = [
            'label'  => date('d/m', $ts),
            'ventas' => $ventas_dia[$key] ?? 0,
            'cobros' => $cobros_dia[$key] ?? 0,
        ];
    }
}

// ── 3. Pedidos activos urgentes (Top 5 más antiguos) ──
$pedidos_resumen = ['n' => 0, 'piezas' => 0];
$r = $conexion->query("
    SELECT COUNT(*) AS n, COALESCE(SUM(total_pendientes), 0) AS piezas
    FROM pedidos
    WHERE deleted_at IS NULL AND estado IN ('pendiente', 'parcial')
");
if ($r) {
    $row = $r->fetch_assoc();
    $pedidos_resumen['n']      = intval($row['n'] ?? 0);
    $pedidos_resumen['piezas'] = intval($row['piezas'] ?? 0);
}

$pedidos_urgentes = [];
$r = $conexion->query("
    SELECT p.id, p.folio_pedido, p.fecha_pedido, p.estado,
           p.total_piezas, p.total_entregadas, p.total_pendientes,
           c.nombre_negocio AS nombre_cliente
    FROM pedidos p
    LEFT JOIN clientes c ON p.cliente_id = c.id
    WHERE p.deleted_at IS NULL AND p.estado IN ('pendiente', 'parcial')
    ORDER BY p.fecha_pedido ASC
    LIMIT 5
");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $pedidos_urgentes[] = $row;
    }
}

// ── 4. Demanda crítica para producción (Top 6 con déficit real) ──
$demanda_critica = [];
$r = $conexion->query("
    SELECT pr.id, pr.`{$col_prod_nombre}` AS nombre,
           pr.cantidad_disponible AS stock,
           SUM(pd.cantidad_pendiente) AS demanda,
           COALESCE(pa.en_prod, 0) AS en_produccion,
           GREATEST(SUM(pd.cantidad_pendiente) - pr.cantidad_disponible, 0) AS faltante
    FROM pedido_detalle pd
    INNER JOIN pedidos p ON p.id = pd.pedido_id AND p.deleted_at IS NULL AND p.estado IN ('pendiente', 'parcial')
    INNER JOIN productos pr ON pr.id = pd.producto_id AND pr.deleted_at IS NULL
    LEFT JOIN (
        SELECT producto_id, SUM(cantidad) AS en_prod
        FROM produccion_asignaciones
        WHERE deleted_at IS NULL AND estatus IN ('Pendiente', 'En Proceso')
        GROUP BY producto_id
    ) pa ON pa.producto_id = pr.id
    WHERE pd.cantidad_pendiente > 0
    GROUP BY pr.id, pr.`{$col_prod_nombre}`, pr.cantidad_disponible, pa.en_prod
    HAVING SUM(pd.cantidad_pendiente) > pr.cantidad_disponible
    ORDER BY faltante DESC, demanda DESC
    LIMIT 6
");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $demanda_critica[] = $row;
    }
}
?>

<!-- ═══ ZONA 1: BARRA DE COMANDO ═══ -->
<div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
    <div>
        <h2 class="text-xl md:text-2xl font-black text-slate-900">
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

    <div class="flex flex-wrap items-center gap-2">
        <a href="index.php?modulo=pedidos"
           class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold text-white shadow-sm hover:opacity-90 transition"
           style="background-color:#D90D98;">
            <i class="fa-solid fa-box-open"></i> Nuevo Pedido
        </a>
        <a href="index.php?modulo=ventas"
           class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold text-white shadow-sm hover:opacity-90 transition"
           style="background-color:#6a0973;">
            <i class="fa-solid fa-cart-plus"></i> Nueva Venta
        </a>
        <?php if ($es_superadmin): ?>
        <a href="index.php?modulo=pagos_clientes&nuevo=1"
           class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold text-white shadow-sm hover:opacity-90 transition"
           style="background-color:#09cddb;">
            <i class="fa-solid fa-money-bill-wave"></i> Registrar Pago
        </a>
        <?php endif; ?>
    </div>
</div>

<!-- ═══ ZONA 2: 4 KPIs EJECUTIVOS CLICABLES ═══ -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">

    <!-- KPI 1: Ventas -->
    <a href="index.php?modulo=ventas"
       class="block bg-white p-5 rounded-2xl shadow-sm border border-slate-200 hover:border-pink-400 transition group">
        <div class="flex justify-between items-start mb-3">
            <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center">
                <i class="fa-solid fa-dollar-sign"></i>
            </div>
            <span class="text-[10px] font-bold text-slate-400 group-hover:text-pink-600 uppercase tracking-wider transition">
                Ventas <i class="fa-solid fa-arrow-up-right-from-square ml-0.5 text-[9px]"></i>
            </span>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num">
            $<?= formatoMoneda($kpis['ventas']['hoy']['total'] ?? 0) ?>
        </div>
        <div class="text-xs text-slate-500 font-semibold mt-1 flex items-center justify-between gap-2">
            <span><?= intval($kpis['ventas']['hoy']['n'] ?? 0) ?> venta<?= intval($kpis['ventas']['hoy']['n'] ?? 0) === 1 ? '' : 's' ?> hoy</span>
            <?php if ($es_superadmin): ?>
                <span class="font-bold" style="color:#09cddb;">Cobrado: $<?= formatoMoneda($fin['cobrado_hoy']) ?></span>
            <?php endif; ?>
        </div>
        <div class="mt-4 pt-3 border-t border-slate-100 space-y-2.5 text-sm">
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Semana</span>
                    <span class="font-black text-slate-800">$<?= formatoMoneda($kpis['ventas']['semana']['total'] ?? 0) ?> <span class="text-slate-400 text-xs">(<?= intval($kpis['ventas']['semana']['n'] ?? 0) ?>)</span></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: $<?= formatoMoneda($kpis['ventas']['sem_ant']['total'] ?? 0) ?></span>
                    <?= renderChip($kpis['ventas']['semana']['total'] ?? 0, $kpis['ventas']['sem_ant']['total'] ?? 0) ?>
                </div>
            </div>
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Mes</span>
                    <span class="font-black text-slate-800">$<?= formatoMoneda($kpis['ventas']['mes']['total'] ?? 0) ?> <span class="text-slate-400 text-xs">(<?= intval($kpis['ventas']['mes']['n'] ?? 0) ?>)</span></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: $<?= formatoMoneda($kpis['ventas']['mes_ant']['total'] ?? 0) ?></span>
                    <?= renderChip($kpis['ventas']['mes']['total'] ?? 0, $kpis['ventas']['mes_ant']['total'] ?? 0) ?>
                </div>
            </div>
        </div>
    </a>

    <!-- KPI 2: Piezas -->
    <a href="index.php?modulo=reportes"
       class="block bg-white p-5 rounded-2xl shadow-sm border border-slate-200 hover:border-pink-400 transition group">
        <div class="flex justify-between items-start mb-3">
            <div class="w-10 h-10 rounded-xl bg-pink-100 text-pink-600 flex items-center justify-center">
                <i class="fa-solid fa-box"></i>
            </div>
            <span class="text-[10px] font-bold text-slate-400 group-hover:text-pink-600 uppercase tracking-wider transition">
                Piezas <i class="fa-solid fa-arrow-up-right-from-square ml-0.5 text-[9px]"></i>
            </span>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format(intval($kpis['piezas']['hoy'] ?? 0)) ?></div>
        <div class="text-xs text-slate-500 font-semibold mt-1">vendidas hoy</div>
        <div class="mt-4 pt-3 border-t border-slate-100 space-y-2.5 text-sm">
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
    </a>

    <!-- KPI 3: Producción -->
    <a href="index.php?modulo=produccion"
       class="block bg-white p-5 rounded-2xl shadow-sm border border-slate-200 hover:border-pink-400 transition group">
        <div class="flex justify-between items-start mb-3">
            <div class="w-10 h-10 rounded-xl bg-indigo-100 text-indigo-600 flex items-center justify-center">
                <i class="fa-solid fa-hammer"></i>
            </div>
            <span class="text-[10px] font-bold text-slate-400 group-hover:text-pink-600 uppercase tracking-wider transition">
                Producción <i class="fa-solid fa-arrow-up-right-from-square ml-0.5 text-[9px]"></i>
            </span>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format(intval($kpis['produccion']['semana']['tareas'] ?? 0)) ?></div>
        <div class="text-xs text-slate-500 font-semibold mt-1">
            tareas esta semana · <span class="text-slate-700 font-bold"><?= number_format(intval($kpis['produccion']['semana']['piezas'] ?? 0)) ?> pzas</span>
        </div>
        <div class="mt-4 pt-3 border-t border-slate-100 space-y-2.5 text-sm">
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Semana (modelos)</span>
                    <span class="font-black text-slate-800"><?= number_format(intval($kpis['produccion']['semana']['productos'] ?? 0)) ?></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: <?= number_format(intval($kpis['produccion']['sem_ant']['productos'] ?? 0)) ?></span>
                    <?= renderChip($kpis['produccion']['semana']['productos'] ?? 0, $kpis['produccion']['sem_ant']['productos'] ?? 0) ?>
                </div>
            </div>
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Tareas del mes</span>
                    <span class="font-black text-slate-800"><?= number_format(intval($kpis['produccion']['mes']['tareas'] ?? 0)) ?></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: <?= number_format(intval($kpis['produccion']['mes_ant']['tareas'] ?? 0)) ?></span>
                    <?= renderChip($kpis['produccion']['mes']['tareas'] ?? 0, $kpis['produccion']['mes_ant']['tareas'] ?? 0) ?>
                </div>
            </div>
        </div>
    </a>

    <!-- KPI 4: Alerta Stock & Materiales -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 flex flex-col justify-between">
        <a href="index.php?modulo=inventario" class="block group">
            <div class="flex justify-between items-start mb-3">
                <div class="w-10 h-10 rounded-xl bg-red-100 text-red-600 flex items-center justify-center">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </div>
                <span class="text-[10px] font-bold text-slate-400 group-hover:text-pink-600 uppercase tracking-wider transition">
                    Stock bajo <i class="fa-solid fa-arrow-up-right-from-square ml-0.5 text-[9px]"></i>
                </span>
            </div>
            <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format(intval($kpis['stock_critico'] ?? 0)) ?></div>
            <div class="text-xs text-slate-500 font-semibold mt-1">modelos con 0 a 2 piezas</div>
            <div class="mt-4 pt-3 border-t border-slate-100 space-y-1.5 text-sm">
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Con 0 piezas</span>
                    <span class="font-black text-red-600"><?= number_format(intval($kpis['stock_breakdown']['cero'] ?? 0)) ?></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Con 1 pieza</span>
                    <span class="font-black text-amber-600"><?= number_format(intval($kpis['stock_breakdown']['uno'] ?? 0)) ?></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Con 2 piezas</span>
                    <span class="font-black text-slate-700"><?= number_format(intval($kpis['stock_breakdown']['dos'] ?? 0)) ?></span>
                </div>
            </div>
        </a>
        <?php if ($materiales_alerta > 0): ?>
        <a href="index.php?modulo=materiales"
           class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs font-bold text-amber-700 hover:underline">
            <span><i class="fa-solid fa-cubes-stacked mr-1"></i> Materiales críticos</span>
            <span class="px-2 py-0.5 rounded-full text-white text-[11px]" style="background-color:#c7990f;"><?= $materiales_alerta ?></span>
        </a>
        <?php endif; ?>
    </div>

</div>

<?php if ($es_superadmin): ?>
<!-- ═══ ZONA 3: INTELIGENCIA FINANCIERA (SUPERADMIN) ═══ -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-4 mb-6">

    <!-- Gráfica Ventas vs Cobranza (8 cols) -->
    <div class="lg:col-span-8 bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
            <div>
                <h3 class="text-base font-black text-slate-900">Ventas vs. Cobranza</h3>
                <p class="text-xs text-slate-500">Comparativa diaria de facturación contra dinero cobrado</p>
            </div>
            <div class="inline-flex rounded-xl bg-slate-100 p-1 self-start">
                <button type="button" id="btn-chart-14" onclick="actualizarGraficaDias(14)"
                        class="px-3 py-1 rounded-lg text-xs font-bold text-white transition"
                        style="background-color:#D90D98;">14 días</button>
                <button type="button" id="btn-chart-30" onclick="actualizarGraficaDias(30)"
                        class="px-3 py-1 rounded-lg text-xs font-bold text-slate-600 hover:text-slate-900 transition">30 días</button>
            </div>
        </div>
        <div class="relative h-64 w-full">
            <canvas id="chartVentasCobranza"></canvas>
        </div>
    </div>

    <!-- Pulso Financiero del Mes (4 cols) -->
    <div class="lg:col-span-4 bg-white p-5 rounded-2xl shadow-sm border border-slate-200 flex flex-col justify-between">
        <div>
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base font-black text-slate-900">Pulso Financiero</h3>
                <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-md bg-slate-100 text-slate-600">Mes actual</span>
            </div>

            <div class="space-y-3 text-sm">
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Vendido del mes</span>
                    <span class="font-black text-slate-900 num">$<?= formatoMoneda($fin['vendido_mes']) ?></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Cobrado del mes</span>
                    <div class="text-right">
                        <span class="font-black num" style="color:#09cddb;">$<?= formatoMoneda($fin['cobrado_mes']) ?></span>
                        <span class="ml-1 text-[11px] font-bold text-slate-400">(<?= $fin['pct_cobranza'] ?>%)</span>
                    </div>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Egresos (Compras + Gastos)</span>
                    <span class="font-black text-red-600 num">-$<?= formatoMoneda($fin['egresos_mes']) ?></span>
                </div>
                <div class="text-[11px] text-slate-400 flex justify-between pl-2">
                    <span>Compras: $<?= formatoMoneda($fin['compras_mes']) ?></span>
                    <span>Gastos Op: $<?= formatoMoneda($fin['gastos_mes']) ?></span>
                </div>

                <div class="pt-3 border-t border-slate-100 flex justify-between items-center">
                    <span class="font-bold text-slate-800">Flujo neto operativo</span>
                    <span class="text-lg font-black num <?= $fin['flujo_neto'] >= 0 ? 'text-emerald-600' : 'text-red-600' ?>">
                        <?= $fin['flujo_neto'] >= 0 ? '+' : '-' ?>$<?= formatoMoneda(abs($fin['flujo_neto'])) ?>
                    </span>
                </div>
            </div>
        </div>

        <a href="index.php?modulo=pagos_clientes"
           class="mt-4 p-3 rounded-xl bg-slate-50 border border-slate-200 hover:border-pink-400 transition flex items-center justify-between">
            <div>
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Cartera por cobrar</div>
                <div class="text-lg font-black text-slate-900 num">$<?= formatoMoneda($fin['por_cobrar']) ?></div>
            </div>
            <div class="text-right">
                <span class="inline-block px-2.5 py-1 rounded-lg text-xs font-bold text-white" style="background-color:#6a0973;">
                    <?= $fin['folios_pendientes'] ?> folio<?= $fin['folios_pendientes'] === 1 ? '' : 's' ?>
                </span>
            </div>
        </a>
    </div>

</div>
<?php endif; ?>

<!-- ═══ ZONA 4: CENTRO DE ACCIÓN DIARIA ═══ -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">

    <!-- Pedidos urgentes por surtir -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h3 class="text-base font-black text-slate-900">Pedidos activos por surtir</h3>
                <p class="text-xs text-slate-500">
                    <?= $pedidos_resumen['n'] ?> pedido<?= $pedidos_resumen['n'] === 1 ? '' : 's' ?> activo<?= $pedidos_resumen['n'] === 1 ? '' : 's' ?> ·
                    <span class="font-bold text-slate-700"><?= number_format($pedidos_resumen['piezas']) ?> pzas pendientes</span>
                </p>
            </div>
            <a href="index.php?modulo=pedidos" class="text-xs font-bold hover:underline" style="color:#D90D98;">Ver todos →</a>
        </div>

        <?php if (empty($pedidos_urgentes)): ?>
            <div class="py-10 text-center text-slate-400 text-sm">
                <i class="fa-solid fa-circle-check text-2xl text-emerald-500 mb-2 block"></i>
                No hay pedidos pendientes por surtir.
            </div>
        <?php else: ?>
            <div class="divide-y divide-slate-100">
                <?php foreach ($pedidos_urgentes as $ped):
                    $tot_p = max(1, intval($ped['total_piezas']));
                    $ent_p = intval($ped['total_entregadas']);
                    $pct_p = min(100, (int)round(($ent_p / $tot_p) * 100));
                ?>
                <div class="py-3 flex items-center justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <span class="font-bold text-sm text-slate-900 truncate"><?= htmlspecialchars($ped['nombre_cliente'] ?? 'Cliente') ?></span>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full uppercase <?= $ped['estado'] === 'parcial' ? 'bg-cyan-100 text-cyan-800' : 'bg-amber-100 text-amber-800' ?>">
                                <?= htmlspecialchars($ped['estado']) ?>
                            </span>
                        </div>
                        <div class="text-xs text-slate-500 mt-0.5 flex items-center gap-2">
                            <span class="font-semibold" style="color:#D90D98;"><?= htmlspecialchars($ped['folio_pedido']) ?></span>
                            <span>·</span>
                            <span><?= date('d/m/Y', strtotime($ped['fecha_pedido'])) ?></span>
                        </div>
                        <div class="mt-1.5 flex items-center gap-2">
                            <div class="flex-1 h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                <div class="h-full rounded-full" style="width:<?= $pct_p ?>%; background-color:#09cddb;"></div>
                            </div>
                            <span class="text-[11px] font-bold text-slate-600 num whitespace-nowrap"><?= $ent_p ?>/<?= intval($ped['total_piezas']) ?> pzas</span>
                        </div>
                    </div>
                    <a href="index.php?modulo=pedidos&buscar=<?= urlencode($ped['folio_pedido']) ?>"
                       class="px-3 py-1.5 rounded-lg text-xs font-bold text-white shrink-0 hover:opacity-90 transition"
                       style="background-color:#D90D98;">
                        Surtir
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Demanda crítica para producción -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h3 class="text-base font-black text-slate-900">Demanda crítica para producción</h3>
                <p class="text-xs text-slate-500">Modelos pedidos que superan el stock disponible actual</p>
            </div>
            <a href="index.php?modulo=produccion" class="text-xs font-bold hover:underline" style="color:#6a0973;">Ir a Producción →</a>
        </div>

        <?php if (empty($demanda_critica)): ?>
            <div class="py-10 text-center text-slate-400 text-sm">
                <i class="fa-solid fa-thumbs-up text-2xl text-emerald-500 mb-2 block"></i>
                Tu stock actual cubre toda la demanda de pedidos activos.
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-[10px] font-bold text-slate-400 uppercase tracking-wider border-b border-slate-100">
                            <th class="text-left pb-2">Modelo</th>
                            <th class="text-center pb-2">Stock</th>
                            <th class="text-center pb-2">Pedidos</th>
                            <th class="text-center pb-2">En Prod.</th>
                            <th class="text-right pb-2">Faltan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($demanda_critica as $dc): ?>
                        <tr>
                            <td class="py-2.5 font-bold text-slate-800 pr-2"><?= htmlspecialchars($dc['nombre']) ?></td>
                            <td class="py-2.5 text-center font-bold num <?= intval($dc['stock']) === 0 ? 'text-red-600' : 'text-slate-600' ?>">
                                <?= intval($dc['stock']) ?>
                            </td>
                            <td class="py-2.5 text-center font-bold text-slate-700 num"><?= intval($dc['demanda']) ?></td>
                            <td class="py-2.5 text-center num">
                                <?php if (intval($dc['en_produccion']) > 0): ?>
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-100 text-indigo-700">
                                        <?= intval($dc['en_produccion']) ?> pzas
                                    </span>
                                <?php else: ?>
                                    <span class="text-slate-300">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-2.5 text-right">
                                <span class="px-2 py-0.5 rounded-md text-xs font-black text-white num" style="background-color:#D90D98;">
                                    -<?= intval($dc['faltante']) ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

</div>

<?php if ($es_superadmin): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
(function() {
    const serie30 = <?= json_encode($serie_30d, JSON_UNESCAPED_UNICODE) ?>;
    const ctx = document.getElementById('chartVentasCobranza');
    if (!ctx || typeof Chart === 'undefined') return;

    let chartInst = null;

    window.actualizarGraficaDias = function(dias) {
        const slice = serie30.slice(-dias);
        const labels = slice.map(x => x.label);
        const ventas = slice.map(x => x.ventas);
        const cobros = slice.map(x => x.cobros);

        const b14 = document.getElementById('btn-chart-14');
        const b30 = document.getElementById('btn-chart-30');
        if (b14 && b30) {
            if (dias === 14) {
                b14.style.backgroundColor = '#D90D98'; b14.classList.add('text-white'); b14.classList.remove('text-slate-600');
                b30.style.backgroundColor = 'transparent'; b30.classList.remove('text-white'); b30.classList.add('text-slate-600');
            } else {
                b30.style.backgroundColor = '#D90D98'; b30.classList.add('text-white'); b30.classList.remove('text-slate-600');
                b14.style.backgroundColor = 'transparent'; b14.classList.remove('text-white'); b14.classList.add('text-slate-600');
            }
        }

        if (chartInst) {
            chartInst.data.labels = labels;
            chartInst.data.datasets[0].data = ventas;
            chartInst.data.datasets[1].data = cobros;
            chartInst.update();
            return;
        }

        chartInst = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Vendido',
                        data: ventas,
                        backgroundColor: '#D90D98',
                        borderRadius: 5,
                        maxBarThickness: 18
                    },
                    {
                        label: 'Cobrado',
                        data: cobros,
                        backgroundColor: '#09cddb',
                        borderRadius: 5,
                        maxBarThickness: 18
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { usePointStyle: true, boxWidth: 8, font: { weight: 'bold', size: 11 } }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(c) {
                                return ' ' + c.dataset.label + ': $' + Number(c.parsed.y || 0).toLocaleString('es-MX');
                            }
                        }
                    }
                },
                scales: {
                    x: { grid: { display: false }, ticks: { font: { size: 11 } } },
                    y: {
                        beginAtZero: true,
                        grid: { color: '#f1f5f9' },
                        ticks: {
                            font: { size: 11 },
                            callback: v => '$' + Number(v).toLocaleString('es-MX')
                        }
                    }
                }
            }
        });
    };

    actualizarGraficaDias(14);
})();
</script>
<?php endif; ?>
