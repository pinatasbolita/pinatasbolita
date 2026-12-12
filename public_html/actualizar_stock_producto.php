<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'No autorizado']);
    exit;
}

$rol = $_SESSION['admin_rol'] ?? '';
if (!in_array($rol, ['superadmin', 'admin', 'inventario'], true)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Sin permiso']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Token CSRF inválido']);
    exit;
}

header('Content-Type: application/json; charset=UTF-8');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/auditoria.php';

$producto_id = intval($_POST['producto_id'] ?? 0);
$cantidad    = intval($_POST['cantidad'] ?? -1);

if ($producto_id <= 0 || $cantidad < 0) {
    echo json_encode(['ok' => false, 'error' => 'Datos inválidos']);
    exit;
}

try {
    // Verificar producto
    $stmt = $conexion->prepare("SELECT id, nombre, cantidad_disponible FROM productos WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $producto_id);
    $stmt->execute();
    $prod = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$prod) {
        echo json_encode(['ok' => false, 'error' => 'Producto no encontrado']);
        exit;
    }

    $antes = intval($prod['cantidad_disponible']);

    // Actualizar
    $stmt = $conexion->prepare("UPDATE productos SET cantidad_disponible = ? WHERE id = ?");
    $stmt->bind_param('ii', $cantidad, $producto_id);
    $stmt->execute();
    $stmt->close();

    // Auditoría
    registrar_auditoria($conexion, 'productos', $producto_id, 'UPDATE',
        ['cantidad_disponible' => $antes],
        ['cantidad_disponible' => $cantidad, 'nota' => 'Actualización rápida de stock']
    );

    $conexion->close();

    echo json_encode([
        'ok' => true,
        'producto' => $prod['nombre'],
        'antes' => $antes,
        'ahora' => $cantidad,
    ]);

} catch (Exception $e) {
    error_log('Error actualizar_stock_producto: ' . $e->getMessage());
    echo json_encode(['ok' => false, 'error' => 'Error al actualizar']);
}