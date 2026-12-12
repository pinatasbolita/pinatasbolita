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
$bajo_pedido = intval($_POST['bajo_pedido'] ?? -1);

if ($producto_id <= 0 || ($bajo_pedido !== 0 && $bajo_pedido !== 1)) {
    echo json_encode(['ok' => false, 'error' => 'Datos inválidos']);
    exit;
}

try {
    $stmt = $conexion->prepare("SELECT id, nombre, bajo_pedido FROM productos WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $producto_id);
    $stmt->execute();
    $prod = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$prod) {
        echo json_encode(['ok' => false, 'error' => 'Producto no encontrado']);
        exit;
    }

    $antes = intval($prod['bajo_pedido']);

    $stmt = $conexion->prepare("UPDATE productos SET bajo_pedido = ? WHERE id = ?");
    $stmt->bind_param('ii', $bajo_pedido, $producto_id);
    $stmt->execute();
    $stmt->close();

    registrar_auditoria($conexion, 'productos', $producto_id, 'UPDATE',
        ['bajo_pedido' => $antes],
        ['bajo_pedido' => $bajo_pedido, 'nota' => 'Cambio de bajo pedido']
    );

    $conexion->close();

    echo json_encode([
        'ok' => true,
        'producto' => $prod['nombre'],
        'antes' => $antes,
        'ahora' => $bajo_pedido,
    ]);

} catch (Exception $e) {
    error_log('Error actualizar_bajo_pedido: ' . $e->getMessage());
    echo json_encode(['ok' => false, 'error' => 'Error al actualizar']);
}
