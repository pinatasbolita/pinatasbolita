<?php
$modulo = 'materiales';
require_once __DIR__ . '/includes/guard.php';

// Reporte imprimible: materiales para comprar (agotado / urgente / comprar)
$sql = "SELECT m.id, m.nombre_material, m.nivel_stock, m.cantidad_estimada, m.precio_ultimo, m.unidad, m.comprar, m.urgente, c.nombre AS categoria FROM inventario_materiales m LEFT JOIN categorias_materiales c ON c.id = m.categoria_id WHERE m.deleted_at IS NULL AND (m.nivel_stock = 'agotado' OR m.comprar = 1 OR m.urgente = 1) ORDER BY c.nombre ASC, CASE m.nivel_stock WHEN 'agotado' THEN 1 WHEN 'critico' THEN 2 WHEN 'medio' THEN 3 WHEN 'optimo' THEN 4 ELSE 5 END ASC, m.nombre_material ASC";
$r = $conexion->query($sql);
$materiales = [];
if ($r) { while ($row = $r->fetch_assoc()) $materiales[] = $row; }
$total = count($materiales);
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
<meta charset="UTF-8">
<title>Materiales para comprar | Piñatas Bolita</title>
<style>
body { font-family: system-ui, sans-serif; padding: 12px; color: #1e293b; font-size: 12px; }
.header-flex { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 8px; }
h1 { font-size: 18px; color: #D90D98; margin: 0; }
.meta { font-size: 10px; color: #64748b; margin-bottom: 12px; }
table { width: auto; border-collapse: collapse; margin: 12px 0 0 0; }
th { background: #f1f5f9; padding: 6px 8px; text-align: left; font-size: 10px; text-transform: uppercase; border-bottom: 2px solid #cbd5e1; }
td { padding: 5px 8px; border-bottom: 1px solid #e2e8f0; font-size: 11px; }
tr:nth-child(even) { background: #f8fafc; }
.badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-weight: 700; font-size: 10px; }
.badge-agotado { background: #fee2e2; color: #b91c1c; }
.badge-critico { background: #fed7aa; color: #c2410c; }
.badge-medio { background: #fef3c7; color: #b45309; }
.badge-optimo { background: #d1fae5; color: #047857; }
.urgente { color: #dc2626; font-weight: 700; }
@media print { body { padding: 0; } .no-print { display: none; } }
.no-print button { background: #0f172a; color: white; border: 0; padding: 6px 14px; border-radius: 6px; cursor: pointer; font-weight: bold; font-size: 11px; }
</style>
</head>
<body>
<div class="header-flex" style="align-items:center;">
<div style="display:flex; align-items:center; gap:14px;">
<img src="../logo-pinatas-bolita-final.png" alt="Piñatas Bolita" style="height:44px; width:auto; object-fit:contain;">
<div>
<h1 style="margin:0; color:#6a0973;">Materiales para comprar</h1>
<div class="meta">
Piñatas Bolita · <?= date("d/m/Y H:i") ?> · <?= $total ?> material<?= $total === 1 ? "" : "es" ?> (agotados, urgentes o marcados)
</div>
</div>
</div>
<div class="no-print">
<button onclick="window.print()">🖨️ Imprimir</button>
</div>
</div>

<table>
<thead>
<tr>
<th style="width:36px;text-align:center;">#</th>
<th>Material</th>
<th>Categoría</th>
<th style="width:80px;text-align:center;">Estado</th>
<th style="width:60px;text-align:center;">Cant.</th>
<th style="width:60px;text-align:center;">Unidad</th>
<th style="width:90px;text-align:right;">Últ. precio</th>
<th style="width:60px;text-align:center;">Urgente</th>
</tr>
</thead>
<tbody>
<?php $i = 1; foreach ($materiales as $m):
    $nivel = $m["nivel_stock"];
    $badge = "badge-" . $nivel;
    $cant = $m["cantidad_estimada"] !== null ? number_format((float)$m["cantidad_estimada"], 2, ".", ",") : "—";
    $precio = !empty($m["precio_ultimo"]) ? "$" . number_format((float)$m["precio_ultimo"], 2, ".", ",") : "—";
    $urg = ((int)$m["urgente"] === 1);
?>
<tr>
    <td style="text-align:center;color:#94a3b8;"><?= $i++ ?></td>
    <td style="font-weight:600;"><?= htmlspecialchars($m["nombre_material"]) ?></td>
    <td style="color:#64748b;"><?= htmlspecialchars($m["categoria"] ?? "—") ?></td>
    <td style="text-align:center;"><span class="badge <?= $badge ?>"><?= ucfirst($nivel) ?></span></td>
    <td style="text-align:center;"><?= $cant ?></td>
    <td style="text-align:center;color:#64748b;"><?= htmlspecialchars($m["unidad"] ?? "—") ?></td>
    <td style="text-align:right;"><?= $precio ?></td>
    <td style="text-align:center;"><?= $urg ? "<span class=\"urgente\">⚠️ Sí</span>" : "—" ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

<?php if ($total === 0): ?>
<p style="text-align:center;color:#64748b;padding:20px;font-style:italic;">¡Excelente! No hay materiales para comprar.</p>
<?php endif; ?>

</body>
</html>
