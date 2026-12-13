<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$modulo = 'inventario';
require_once __DIR__ . '/includes/guard.php';
header('Content-Type: application/json; charset=utf-8');

try {
    $armadores = [];
    // Solo armadores activos y no eliminados
    $res = $conexion->query("
        SELECT id, nombre 
        FROM usuarios 
        WHERE rol = 'armador' 
          AND activo = 1 
          AND deleted_at IS NULL 
        ORDER BY nombre ASC
    ");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $armadores[] = $row;
        }
    }

    echo json_encode(['ok' => true, 'armadores' => $armadores]);

} catch (Exception $e) {
    echo json_encode(['ok' => false, 'error' => 'Error en BD: ' . $e->getMessage()]);
}
