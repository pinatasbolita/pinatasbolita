<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';
if (!isset($_SESSION['auth'])) {
    exit("Acceso no autorizado");
}

header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Content-Disposition: attachment; filename=Inventario_Pinatas_Bolita_" . date('Y-m-d') . ".xls");

$archivo_json = 'productos.json';
$productos = [];
if (file_exists($archivo_json)) {
    $productos = json_decode(file_get_contents($archivo_json), true);
}

echo "ID\tModelo / Piñata\tCategoría\tStock Disponible\tEstado\n";

foreach ($productos as $p) {
    $estado = $p['stock'] > 0 ? 'Disponible' : 'Agotado / Faltante';
    echo "{$p['id']}\t" . htmlspecialchars($p['nombre']) . "\t{$p['cat']}\t{$p['stock']}\t{$estado}\n";
}
exit;