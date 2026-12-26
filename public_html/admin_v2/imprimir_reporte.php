<?php
$modulo = 'reportes';
require_once __DIR__ . '/includes/guard.php';
require_once __DIR__ . '/includes/session_init.php';
require_once "../conexion.php";
$fecha_inicio = !empty($_GET["desde"]) ? $_GET["desde"] : "2026-09-03";
$fecha_fin = !empty($_GET["hasta"]) ? $_GET["hasta"] : date("Y-m-d");
$sql = "SELECT p.id, p.nombre, COALESCE(SUM(vd.cantidad), 0) as vendidos FROM productos p LEFT JOIN ventas_detalle vd ON p.id = vd.producto_id LEFT JOIN ventas v ON vd.venta_id = v.id WHERE p.deleted_at IS NULL GROUP BY p.id, p.nombre ORDER BY vendidos DESC";
$res = $conexion->query($sql);
$todos = [];
while($row = $res->fetch_assoc()) { $todos[] = $row; }
$dias = max(1, (new DateTime($fecha_inicio))->diff(new DateTime($fecha_fin))->days);
$top = [];
foreach($todos as $p) {
    $v = (int)$p["vendidos"];
    if ($v >= 7) {
        $p["semanal"] = round(($v / $dias) * 7, 1);
        $p["lote"] = ceil(($p["semanal"] * 1.5) / 5) * 5;
        if ($p["lote"] < 5) $p["lote"] = 5;
        $top[] = $p;
    }
}
?>
<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Reporte</title><script src="https://cdn.tailwindcss.com"></script>
<style>@media print{body{font-size:11px;background:#fff!important;} .no-print{display:none!important;} table{page-break-inside:auto;} tr{page-break-inside:avoid;}}</style></head>
<body class="bg-white p-4">
<div class="fixed top-0 left-0 right-0 bg-slate-900 text-white p-4 flex justify-between items-center z-50 no-print">
<div><h2 class="font-bold">Reporte de Producción</h2><p class="text-xs"><?= $fecha_inicio ?> al <?= $fecha_fin ?></p></div>
<div><button onclick="window.close()" class="bg-slate-700 px-4 py-2 rounded mr-2">Cerrar</button>
<button onclick="window.print()" class="bg-emerald-500 px-4 py-2 rounded">Imprimir / PDF</button></div></div>
<div class="h-20"></div>
<div style="display:flex; align-items:center; gap:14px; border-bottom:2px solid #6a0973; padding-bottom:10px; margin-bottom:16px;"><img src="../logo-pinatas-bolita-final.png" alt="Piñatas Bolita" style="height:44px; width:auto; object-fit:contain;"><div><h1 class="text-xl font-bold" style="color:#6a0973; margin:0;">Análisis ABC - Top Ventas</h1><div class="text-xs text-slate-500">Piñatas Bolita · <?= date("d/m/Y H:i") ?></div></div></div>
<table class="w-full text-left text-sm"><thead><tr class="bg-gray-100 font-bold"><th class="p-2">Modelo</th><th class="p-2 text-center">Vendidos</th><th class="p-2 text-center">Producir</th></tr></thead><tbody>
<?php foreach($top as $p): ?>
<tr class="border-b"><td class="p-2"><?= htmlspecialchars($p["nombre"]) ?></td><td class="p-2 text-center font-bold text-emerald-600"><?= $p["vendidos"] ?></td><td class="p-2 text-center"><span class="bg-emerald-100 px-2 py-1 rounded font-bold"><?= $p["lote"] ?> pzas</span></td></tr>
<?php endforeach; ?>
</tbody></table></body></html>
