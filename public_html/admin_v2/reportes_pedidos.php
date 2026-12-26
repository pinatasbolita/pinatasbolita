<?php
$modulo = 'reportes';
require_once __DIR__ . '/includes/guard.php';
// Módulo de reporte: Pedidos (cruce de demanda pendiente vs inventario)
$ped_kpi = ['activos' => 0, 'cancelados' => 0, 'pedidas' => 0, 'entregadas' => 0, 'pendientes' => 0, 'monto_total' => 0.0, 'monto_pendiente' => 0.0];
$ped_por_estado = [];
$ped_por_origen = [];
$ped_demanda_inv = [];
$ped_clientes = [];

$stmt = $conexion->prepare("
    SELECT
        SUM(CASE WHEN estado <> 'cancelado' THEN 1 ELSE 0 END) AS activos,
        SUM(CASE WHEN estado = 'cancelado' AND COALESCE(notas, '') NOT LIKE '%[FUSIONADO →%' THEN 1 ELSE 0 END) AS cancelados,
        COALESCE(SUM(CASE WHEN estado <> 'cancelado' THEN total_piezas ELSE 0 END), 0) AS pedidas,
        COALESCE(SUM(CASE WHEN estado <> 'cancelado' THEN total_entregadas ELSE 0 END), 0) AS entregadas,
        COALESCE(SUM(CASE WHEN estado <> 'cancelado' THEN total_pendientes ELSE 0 END), 0) AS pendientes
    FROM pedidos
    WHERE deleted_at IS NULL AND DATE(fecha_pedido) BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
if ($r = $stmt->get_result()->fetch_assoc()) {
    $ped_kpi['activos']    = intval($r['activos']);
    $ped_kpi['cancelados'] = intval($r['cancelados']);
    $ped_kpi['pedidas']    = intval($r['pedidas']);
    $ped_kpi['entregadas'] = intval($r['entregadas']);
    $ped_kpi['pendientes'] = intval($r['pendientes']);
}
$stmt->close();

$stmt = $conexion->prepare("
    SELECT
        COALESCE(SUM(pd.cantidad_pedida * pd.precio_unitario), 0) AS monto_total,
        COALESCE(SUM(pd.cantidad_pendiente * pd.precio_unitario), 0) AS monto_pendiente
    FROM pedido_detalle pd
    INNER JOIN pedidos p ON p.id = pd.pedido_id
    WHERE p.deleted_at IS NULL AND p.estado <> 'cancelado' AND DATE(p.fecha_pedido) BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
if ($r = $stmt->get_result()->fetch_assoc()) {
    $ped_kpi['monto_total']     = floatval($r['monto_total']);
    $ped_kpi['monto_pendiente'] = floatval($r['monto_pendiente']);
}
$stmt->close();

$stmt = $conexion->prepare("
    SELECT estado, COUNT(*) AS num, COALESCE(SUM(total_piezas), 0) AS piezas, COALESCE(SUM(total_pendientes), 0) AS pendientes
    FROM pedidos
    WHERE deleted_at IS NULL AND DATE(fecha_pedido) BETWEEN ? AND ? AND NOT (estado = 'cancelado' AND COALESCE(notas, '') LIKE '%[FUSIONADO →%')
    GROUP BY estado ORDER BY num DESC
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $ped_por_estado[] = $row;
$stmt->close();

$stmt = $conexion->prepare("
    SELECT origen, COUNT(*) AS num, COALESCE(SUM(total_piezas), 0) AS piezas
    FROM pedidos
    WHERE deleted_at IS NULL AND estado <> 'cancelado' AND DATE(fecha_pedido) BETWEEN ? AND ?
    GROUP BY origen ORDER BY num DESC
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $ped_por_origen[] = $row;
$stmt->close();

$stmt = $conexion->prepare("
    SELECT
        pr.nombre, pr.codigo_interno, pr.cantidad_disponible AS stock_actual,
        COUNT(DISTINCT p.id) AS num_pedidos,
        COALESCE(SUM(pd.cantidad_pendiente), 0) AS pendientes,
        GREATEST(0, COALESCE(SUM(pd.cantidad_pendiente), 0) - pr.cantidad_disponible) AS faltante,
        COALESCE(SUM(pd.cantidad_pendiente * pd.precio_unitario), 0) AS monto_pendiente
    FROM pedido_detalle pd
    INNER JOIN pedidos p ON p.id = pd.pedido_id
    INNER JOIN productos pr ON pr.id = pd.producto_id
    WHERE p.deleted_at IS NULL AND p.estado IN ('pendiente', 'parcial')
      AND pd.cantidad_pendiente > 0 AND DATE(p.fecha_pedido) BETWEEN ? AND ?
    GROUP BY pr.id, pr.nombre, pr.codigo_interno, pr.cantidad_disponible
    ORDER BY faltante DESC, pendientes DESC
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $ped_demanda_inv[] = $row;
$stmt->close();

$stmt = $conexion->prepare("
    SELECT
        c.nombre_negocio AS cliente,
        COUNT(DISTINCT p.id) AS num_pedidos,
        COALESCE(SUM(pd.cantidad_pendiente), 0) AS pendientes,
        COALESCE(SUM(pd.cantidad_pendiente * pd.precio_unitario), 0) AS monto_pendiente
    FROM pedido_detalle pd
    INNER JOIN pedidos p ON p.id = pd.pedido_id
    INNER JOIN clientes c ON c.id = p.cliente_id
    WHERE p.deleted_at IS NULL AND p.estado IN ('pendiente', 'parcial')
      AND pd.cantidad_pendiente > 0 AND DATE(p.fecha_pedido) BETWEEN ? AND ?
    GROUP BY c.id, c.nombre_negocio
    ORDER BY pendientes DESC LIMIT 15
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $ped_clientes[] = $row;
$stmt->close();

$pct_surtido = $ped_kpi['pedidas'] > 0 ? round(($ped_kpi['entregadas'] / $ped_kpi['pedidas']) * 100, 1) : 0;
$origen_labels = ['wa_texto' => 'WhatsApp Texto', 'wa_imagen' => 'WhatsApp Imagen', 'web' => 'Catálogo Web', 'manual' => 'Manual'];
$estado_badges = [
    'pendiente'  => 'bg-amber-100 text-amber-800',
    'parcial'    => 'bg-cyan-100 text-cyan-800',
    'completado' => 'bg-emerald-100 text-emerald-800',
    'cancelado'  => 'bg-rose-100 text-rose-800',
];
?>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Pedidos Activos</span>
            <i class="fa-solid fa-clipboard-list text-cyan-600"></i>
        </div>
        <div class="text-2xl font-black text-slate-900 num"><?= number_format($ped_kpi['activos']) ?></div>
        <div class="text-[10px] text-slate-400 mt-1"><?= number_format($ped_kpi['cancelados']) ?> cancelados</div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Piezas Comprometidas</span>
            <i class="fa-solid fa-boxes-stacked text-indigo-600"></i>
        </div>
        <div class="text-2xl font-black text-slate-900 num"><?= number_format($ped_kpi['pedidas']) ?></div>
        <div class="text-[10px] text-emerald-600 font-bold mt-1"><?= number_format($ped_kpi['entregadas']) ?> entregadas (<?= $pct_surtido ?>%)</div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Piezas Pendientes</span>
            <i class="fa-solid fa-hourglass-half text-amber-500"></i>
        </div>
        <div class="text-2xl font-black text-amber-600 num"><?= number_format($ped_kpi['pendientes']) ?></div>
        <div class="text-[10px] text-slate-400 mt-1">Por surtir en el período</div>
    </div>
    <div class="bg-slate-900 p-5 rounded-2xl shadow-sm text-white">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-300 uppercase tracking-wider">Monto Proyectado Pendiente</span>
            <i class="fa-solid fa-sack-dollar text-cyan-400"></i>
        </div>
        <div class="text-2xl font-black num text-white" style="color:#fff !important">$<?= formatoMoneda($ped_kpi['monto_pendiente']) ?></div>
        <div class="text-[10px] text-slate-400 mt-1">Total pedido: $<?= formatoMoneda($ped_kpi['monto_total']) ?></div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-5">
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <h3 class="text-sm font-black text-slate-800 mb-3">Pedidos por estado</h3>
        <?php if (empty($ped_por_estado)): ?>
            <p class="text-xs text-slate-400">Sin pedidos en este período.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($ped_por_estado as $pe): ?>
                    <div class="flex items-center justify-between text-xs py-1.5 border-b border-slate-100 last:border-0">
                        <span class="px-2.5 py-0.5 rounded-full font-bold uppercase text-[10px] <?= $estado_badges[$pe['estado']] ?? 'bg-slate-100 text-slate-700' ?>"><?= htmlspecialchars($pe['estado']) ?></span>
                        <div class="text-right num">
                            <span class="font-black text-slate-800"><?= number_format($pe['num']) ?> pedidos</span>
                            <span class="text-slate-400 ml-2"><?= number_format($pe['piezas']) ?> pzas</span>
                            <?php if (intval($pe['pendientes']) > 0): ?><span class="text-amber-600 font-bold ml-2">(<?= number_format($pe['pendientes']) ?> pend.)</span><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <h3 class="text-sm font-black text-slate-800 mb-3">Pedidos activos por origen</h3>
        <?php if (empty($ped_por_origen)): ?>
            <p class="text-xs text-slate-400">Sin pedidos activos en este período.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($ped_por_origen as $po): ?>
                    <div class="flex items-center justify-between text-xs py-1.5 border-b border-slate-100 last:border-0">
                        <span class="font-bold text-slate-700"><?= htmlspecialchars($origen_labels[$po['origen']] ?? $po['origen']) ?></span>
                        <div class="text-right num">
                            <span class="font-black text-slate-900"><?= number_format($po['num']) ?> pedidos</span>
                            <span class="text-slate-400 ml-2"><?= number_format($po['piezas']) ?> pzas</span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-5">
    <div class="flex items-center justify-between mb-3">
        <h3 class="text-sm font-black text-slate-800">Demanda pendiente vs. Inventario actual</h3>
        <span class="text-[11px] font-bold text-slate-400"><?= count($ped_demanda_inv) ?> productos con piezas por surtir</span>
    </div>
    <?php if (empty($ped_demanda_inv)): ?>
        <p class="text-xs text-slate-400">No hay piezas pendientes por surtir en este período.</p>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead>
                    <tr class="text-left text-[10px] uppercase tracking-wider text-slate-400 border-b border-slate-200">
                        <th class="py-2 pr-3">Producto</th>
                        <th class="py-2 px-2 text-right">Pedidos</th>
                        <th class="py-2 px-2 text-right">Pendientes</th>
                        <th class="py-2 px-2 text-right">Stock Actual</th>
                        <th class="py-2 px-2 text-right">Faltante Fabricar</th>
                        <th class="py-2 pl-2 text-right">Monto Pendiente</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($ped_demanda_inv as $di): $falt = intval($di['faltante']); ?>
                        <tr class="hover:bg-slate-50">
                            <td class="py-2.5 pr-3 font-bold text-slate-800">
                                <?= htmlspecialchars($di['nombre']) ?>
                                <?php if (!empty($di['codigo_interno'])): ?><span class="text-[10px] text-slate-400 font-normal ml-1"><?= htmlspecialchars($di['codigo_interno']) ?></span><?php endif; ?>
                            </td>
                            <td class="py-2.5 px-2 text-right num text-slate-600"><?= number_format($di['num_pedidos']) ?></td>
                            <td class="py-2.5 px-2 text-right num font-bold text-amber-600"><?= number_format($di['pendientes']) ?></td>
                            <td class="py-2.5 px-2 text-right num text-slate-700"><?= number_format($di['stock_actual']) ?></td>
                            <td class="py-2.5 px-2 text-right num font-black <?= $falt > 0 ? 'text-rose-600' : 'text-emerald-600' ?>"><?= $falt > 0 ? number_format($falt) : 'Cubierto' ?></td>
                            <td class="py-2.5 pl-2 text-right num font-bold text-slate-800">$<?= formatoMoneda($di['monto_pendiente']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-5">
    <h3 class="text-sm font-black text-slate-800 mb-3">Clientes con piezas pendientes</h3>
    <?php if (empty($ped_clientes)): ?>
        <p class="text-xs text-slate-400">Sin clientes con saldo de piezas pendientes en este período.</p>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead>
                    <tr class="text-left text-[10px] uppercase tracking-wider text-slate-400 border-b border-slate-200">
                        <th class="py-2 pr-3">Cliente</th>
                        <th class="py-2 px-2 text-right">Pedidos</th>
                        <th class="py-2 px-2 text-right">Piezas Pendientes</th>
                        <th class="py-2 pl-2 text-right">Monto Proyectado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($ped_clientes as $pc): ?>
                        <tr class="hover:bg-slate-50">
                            <td class="py-2.5 pr-3 font-bold text-slate-800"><?= htmlspecialchars($pc['cliente']) ?></td>
                            <td class="py-2.5 px-2 text-right num text-slate-600"><?= number_format($pc['num_pedidos']) ?></td>
                            <td class="py-2.5 px-2 text-right num font-bold text-amber-600"><?= number_format($pc['pendientes']) ?></td>
                            <td class="py-2.5 pl-2 text-right num font-black text-slate-900">$<?= formatoMoneda($pc['monto_pendiente']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
