<?php
$modulo = 'produccion';
require_once __DIR__ . '/includes/guard.php';

// Reporte imprimible: productos con stock crítico (0-2)
$sql = "SELECT p.id, p.nombre, p.cantidad_disponible, (SELECT MAX(pa.fecha_fin) FROM produccion_asignaciones pa WHERE pa.producto_id = p.id AND pa.estatus = 'Completado' AND pa.deleted_at IS NULL) AS ultima_produccion FROM productos p WHERE p.cantidad_disponible >= 0 AND p.cantidad_disponible < 3 AND p.deleted_at IS NULL AND p.bajo_pedido = 0 ORDER BY p.nombre ASC";
$r = $conexion->query($sql);
$productos = [];
if ($r) { while ($row = $r->fetch_assoc()) $productos[] = $row; }
$total = count($productos);
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
<meta charset="UTF-8">
<title>Stock Crítico | Piñatas Bolita</title>
<style>
body { font-family: system-ui, sans-serif; padding: 12px; color: #1e293b; font-size: 12px; }
h1 { font-size: 18px; color: #D90D98; margin: 0; }
.meta { font-size: 10px; color: #64748b; margin-bottom: 12px; }
table { width: auto; border-collapse: collapse; margin: 12px 0 0 0; }
th { background: #f1f5f9; padding: 6px 8px; text-align: left; font-size: 10px; text-transform: uppercase; border-bottom: 2px solid #cbd5e1; }
td { padding: 5px 8px; border-bottom: 1px solid #e2e8f0; font-size: 11px; }
tr:nth-child(even) { background: #f8fafc; }
.stock { text-align: center; font-weight: 700; }
.stock-0 { color: #dc2626; }
.stock-1 { color: #d97706; }
.stock-2 { color: #64748b; }
.fecha { text-align: center; color: #64748b; }
@media print { body { padding: 0; } .no-print { display: none; } }
.header-flex { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 8px; }
.no-print button { background: #0f172a; color: white; border: 0; padding: 6px 14px; border-radius: 6px; cursor: pointer; font-weight: bold; font-size: 11px; }
</style>
</head>
<body>
<div class="no-print">
<button onclick="window.print()">🖨️ Imprimir</button>
</div>

<div style="display:flex; align-items:center; gap:14px; border-bottom:2px solid #6a0973; padding-bottom:10px; margin-bottom:14px;"><img src="../logo-pinatas-bolita-final.png" alt="Piñatas Bolita" style="height:44px; width:auto; object-fit:contain;"><div><h1 style="margin:0; color:#6a0973;">Modelos con stock crítico (0-2)</h1>
<div class="meta" style="margin-top:2px;">
Piñatas Bolita · <?= date("d/m/Y H:i") ?> · <?= $total ?> modelo<?= $total === 1 ? "" : "s" ?> requieren producción
</div></div></div>

<table>
<thead>
<tr>
<th style="width:40px;text-align:center;">#</th>
<th>Producto</th>
<th style="width:70px;text-align:center;">Stock</th>
<th style="width:100px;text-align:center;">Última prod.</th>
</tr>
</thead>
<tbody>
<?php $i = 1; foreach ($productos as $p):
    $stock = intval($p["cantidad_disponible"]);
    $cls = "stock-" . $stock;
    $ult = $p["ultima_produccion"] ? date("d/m/Y", strtotime($p["ultima_produccion"])) : "—";
?>
<tr>
    <td style="text-align:center;color:#94a3b8;"><?= $i++ ?></td>
    <td style="font-weight:600;"><?= htmlspecialchars($p["nombre"]) ?></td>
    <td class="stock <?= $cls ?>"><?= $stock ?></td>
    <td class="fecha"><?= $ult ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

<?php if ($total === 0): ?>
<p style="text-align:center;color:#64748b;padding:20px;font-style:italic;">¡Excelente! No hay modelos con stock crítico.</p>
<?php endif; ?>

</body>
</html>
