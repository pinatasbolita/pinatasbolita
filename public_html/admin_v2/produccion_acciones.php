<?php
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../auditoria.php';

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    http_response_code(403);
    echo json_encode(['error' => 'Sin permiso']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Token CSRF inválido']);
    exit;
}

$accion        = $_POST['accion'] ?? '';
$asignacion_id = intval($_POST['id'] ?? 0);

if ($asignacion_id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'ID inválido']);
    exit;
}

// Cargar asignación actual
$stmt = $conexion->prepare("
    SELECT pa.*, p.nombre AS producto_nombre, p.cantidad_disponible AS stock_actual, u.nombre AS armador_nombre
    FROM produccion_asignaciones pa
    LEFT JOIN productos p ON pa.producto_id = p.id
    LEFT JOIN usuarios u ON pa.usuario_id = u.id
    WHERE pa.id = ?
");
$stmt->bind_param('i', $asignacion_id);
$stmt->execute();
$asig = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$asig) {
    http_response_code(404);
    echo json_encode(['error' => 'Asignación no encontrada']);
    exit;
}

// ═══════════════════════════════════════════════════════════
// ACCIÓN: COMPLETAR (suma stock + marca fecha_fin)
// ═══════════════════════════════════════════════════════════
if ($accion === 'completar') {
    if ($asig['estatus'] === 'Completado') {
        echo json_encode(['error' => 'Ya estaba completada']);
        exit;
    }

    $conexion->begin_transaction();
    try {
        // 1) Cambiar estatus + fecha_fin
        $stmt = $conexion->prepare("UPDATE produccion_asignaciones SET estatus = 'Completado', fecha_fin = NOW() WHERE id = ?");
        $stmt->bind_param('i', $asignacion_id);
        $stmt->execute();
        $stmt->close();

        // 2) Sumar stock al producto
        $stmt = $conexion->prepare("UPDATE productos SET cantidad_disponible = cantidad_disponible + ? WHERE id = ?");
        $stmt->bind_param('ii', $asig['cantidad'], $asig['producto_id']);
        $stmt->execute();
        $stmt->close();

        // 3) Auditoría
        registrar_auditoria($conexion, 'produccion_asignaciones', $asignacion_id, 'UPDATE',
            ['estatus' => $asig['estatus'], 'fecha_fin' => $asig['fecha_fin']],
            ['estatus' => 'Completado', 'fecha_fin' => date('Y-m-d H:i:s'), 'stock_sumado' => $asig['cantidad']]
        );

        $conexion->commit();
        $conexion->close();

        echo json_encode([
            'ok' => true,
            'mensaje' => 'Completado y sumado al stock',
            'stock_sumado' => intval($asig['cantidad']),
            'producto' => $asig['producto_nombre'],
        ]);

    } catch (Exception $e) {
        $conexion->rollback();
        error_log('Error completando producción: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Error al completar']);
    }
    exit;
}

// ═══════════════════════════════════════════════════════════
// ACCIÓN: REABRIR (vuelve a Pendiente, resta stock)
// ═══════════════════════════════════════════════════════════
if ($accion === 'reabrir') {
    if ($asig['estatus'] !== 'Completado') {
        echo json_encode(['error' => 'No estaba completada']);
        exit;
    }

    // Verificar que hay stock suficiente para restar
    if ($asig['stock_actual'] < $asig['cantidad']) {
        echo json_encode(['error' => 'No hay stock suficiente para revertir (' . $asig['stock_actual'] . ' disponibles, se necesitan ' . $asig['cantidad'] . ')']);
        exit;
    }

    $conexion->begin_transaction();
    try {
        $stmt = $conexion->prepare("UPDATE produccion_asignaciones SET estatus = 'Pendiente', fecha_fin = NULL WHERE id = ?");
        $stmt->bind_param('i', $asignacion_id);
        $stmt->execute();
        $stmt->close();

        $stmt = $conexion->prepare("UPDATE productos SET cantidad_disponible = cantidad_disponible - ? WHERE id = ?");
        $stmt->bind_param('ii', $asig['cantidad'], $asig['producto_id']);
        $stmt->execute();
        $stmt->close();

        registrar_auditoria($conexion, 'produccion_asignaciones', $asignacion_id, 'RESTORE',
            ['estatus' => 'Completado'], ['estatus' => 'Pendiente', 'stock_restado' => $asig['cantidad']]
        );

        $conexion->commit();
        $conexion->close();

        echo json_encode(['ok' => true, 'mensaje' => 'Reabierta']);
    } catch (Exception $e) {
        $conexion->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Error al reabrir']);
    }
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Acción no válida']);
