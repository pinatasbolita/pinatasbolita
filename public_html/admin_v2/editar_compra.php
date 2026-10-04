<?php
session_start();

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
    echo json_encode(['error' => 'Sin permiso para editar compras']);
    exit;
}

// CSRF
if (!isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Token CSRF invalido']);
    exit;
}

// Datos
$compra_id       = intval($_POST['compra_id'] ?? 0);
$cantidad        = floatval($_POST['cantidad'] ?? 0);
$unidad          = trim($_POST['unidad'] ?? 'pieza');
$precio_unitario = floatval($_POST['precio_unitario'] ?? 0);
$proveedor       = trim($_POST['proveedor'] ?? '');
$nota            = trim($_POST['nota'] ?? '');
$tipo_documento    = trim($_POST['tipo_documento'] ?? 'ninguno');
$folio_documento   = trim($_POST['folio_documento'] ?? '');
$fecha_documento   = trim($_POST['fecha_documento'] ?? '');
$monto_documento   = floatval($_POST['monto_documento'] ?? 0);

if ($compra_id <= 0 || $cantidad <= 0 || $precio_unitario < 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos invalidos']);
    exit;
}

$tipos_validos = ['ninguno', 'factura', 'remision', 'nota', 'ticket'];
if (!in_array($tipo_documento, $tipos_validos, true)) $tipo_documento = 'ninguno';

$unidades_validas = ['pieza', 'metro', 'kilo', 'rollo', 'litro', 'paquete', 'bulto', 'cubeta', 'galon', 'carrete', 'otro'];
if (!in_array($unidad, $unidades_validas, true)) $unidad = 'pieza';

if ($fecha_documento === '' || !strtotime($fecha_documento)) $fecha_documento = null;
if ($monto_documento <= 0) $monto_documento = null;

$subtotal = round($cantidad * $precio_unitario, 2);

$conexion->begin_transaction();

try {
    // 1. Leer compra original + verificar que existe
    $stmt = $conexion->prepare("SELECT * FROM material_compras WHERE id = ?");
    $stmt->bind_param('i', $compra_id);
    $stmt->execute();
    $orig = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$orig) {
        $conexion->rollback();
        http_response_code(404);
        echo json_encode(['error' => 'Compra no encontrada']);
        exit;
    }

    $material_id  = intval($orig['material_id']);
    $cant_orig    = floatval($orig['cantidad']);
    $delta_cant   = $cantidad - $cant_orig;

    // 2. UPDATE en material_compras
    $stmt = $conexion->prepare("
        UPDATE material_compras
        SET cantidad = ?, unidad = ?, precio_unitario = ?, subtotal = ?,
            proveedor = ?, nota = ?,
            tipo_documento = ?, folio_documento = ?, fecha_documento = ?, monto_documento = ?
        WHERE id = ?
    ");
    $stmt->bind_param(
        'dsdsssssssi',
        $cantidad, $unidad, $precio_unitario, $subtotal,
        $proveedor, $nota,
        $tipo_documento, $folio_documento, $fecha_documento, $monto_documento,
        $compra_id
    );
    $stmt->execute();
    $stmt->close();

    // 3. Ajustar inventario_materiales
    //    - cantidad_estimada += delta
    //    - si esta es la compra mas reciente del material → actualizar precio_ultimo
    $stmt = $conexion->prepare("SELECT id FROM material_compras WHERE material_id = ? ORDER BY fecha_compra DESC, id DESC LIMIT 1");
    $stmt->bind_param('i', $material_id);
    $stmt->execute();
    $ultima = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $es_ultima = ($ultima && intval($ultima['id']) === $compra_id);

    if ($es_ultima) {
        $stmt = $conexion->prepare("
            UPDATE inventario_materiales
            SET cantidad_estimada = COALESCE(cantidad_estimada, 0) + ?,
                precio_ultimo = ?,
                unidad = ?
            WHERE id = ?
        ");
        $stmt->bind_param('ddsi', $delta_cant, $precio_unitario, $unidad, $material_id);
    } else {
        $stmt = $conexion->prepare("
            UPDATE inventario_materiales
            SET cantidad_estimada = COALESCE(cantidad_estimada, 0) + ?
            WHERE id = ?
        ");
        $stmt->bind_param('di', $delta_cant, $material_id);
    }
    $stmt->execute();
    $stmt->close();

    // 4. Auditoria
    $detalle_antes = [
        'cantidad'        => $cant_orig,
        'unidad'          => $orig['unidad'],
        'precio_unitario' => floatval($orig['precio_unitario']),
        'subtotal'        => floatval($orig['subtotal']),
        'proveedor'       => $orig['proveedor'],
        'nota'            => $orig['nota'],
        'tipo_documento'  => $orig['tipo_documento'],
        'folio_documento' => $orig['folio_documento'],
    ];
    $detalle_nuevo = [
        'cantidad'        => $cantidad,
        'unidad'          => $unidad,
        'precio_unitario' => $precio_unitario,
        'subtotal'        => $subtotal,
        'proveedor'       => $proveedor,
        'nota'            => $nota,
        'tipo_documento'  => $tipo_documento,
        'folio_documento' => $folio_documento,
    ];
    registrar_auditoria($conexion, 'material_compras', $compra_id, 'UPDATE', $detalle_antes, $detalle_nuevo);

    $conexion->commit();
    $conexion->close();

    echo json_encode([
        'ok'        => true,
        'compra_id' => $compra_id,
        'subtotal'  => $subtotal,
        'delta'     => $delta_cant,
    ]);

} catch (Exception $e) {
    $conexion->rollback();
    error_log('Error editar_compra: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error al editar la compra']);
}

$conexion->begin_transaction();

try {
    // 1. Leer compra original + verificar que existe
    $stmt = $conexion->prepare("SELECT * FROM material_compras WHERE id = ?");
    $stmt->bind_param('i', $compra_id);
    $stmt->execute();
    $orig = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$orig) {
        $conexion->rollback();
        http_response_code(404);
        echo json_encode(['error' => 'Compra no encontrada']);
        exit;
    }

    $material_id  = intval($orig['material_id']);
    $cant_orig    = floatval($orig['cantidad']);
    $delta_cant   = $cantidad - $cant_orig;

    // 2. UPDATE en material_compras
    $stmt = $conexion->prepare("
        UPDATE material_compras
        SET cantidad = ?, unidad = ?, precio_unitario = ?, subtotal = ?,
            proveedor = ?, nota = ?,
            tipo_documento = ?, folio_documento = ?, fecha_documento = ?, monto_documento = ?
        WHERE id = ?
    ");
    $stmt->bind_param(
        'dsdsssssssi',
        $cantidad, $unidad, $precio_unitario, $subtotal,
        $proveedor, $nota,
        $tipo_documento, $folio_documento, $fecha_documento, $monto_documento,
        $compra_id
    );
    $stmt->execute();
    $stmt->close();

    // 3. Ajustar inventario_materiales
    //    - cantidad_estimada += delta
    //    - si esta es la compra mas reciente del material → actualizar precio_ultimo
    $stmt = $conexion->prepare("SELECT id FROM material_compras WHERE material_id = ? ORDER BY fecha_compra DESC, id DESC LIMIT 1");
    $stmt->bind_param('i', $material_id);
    $stmt->execute();
    $ultima = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $es_ultima = ($ultima && intval($ultima['id']) === $compra_id);

    if ($es_ultima) {
        $stmt = $conexion->prepare("
            UPDATE inventario_materiales
            SET cantidad_estimada = COALESCE(cantidad_estimada, 0) + ?,
                precio_ultimo = ?,
                unidad = ?
            WHERE id = ?
        ");
        $stmt->bind_param('ddsi', $delta_cant, $precio_unitario, $unidad, $material_id);
    } else {
        $stmt = $conexion->prepare("
            UPDATE inventario_materiales
            SET cantidad_estimada = COALESCE(cantidad_estimada, 0) + ?
            WHERE id = ?
        ");
        $stmt->bind_param('di', $delta_cant, $material_id);
    }
    $stmt->execute();
    $stmt->close();

    // 4. Auditoria
    $detalle_antes = [
        'cantidad'        => $cant_orig,
        'unidad'          => $orig['unidad'],
        'precio_unitario' => floatval($orig['precio_unitario']),
        'subtotal'        => floatval($orig['subtotal']),
        'proveedor'       => $orig['proveedor'],
        'nota'            => $orig['nota'],
        'tipo_documento'  => $orig['tipo_documento'],
        'folio_documento' => $orig['folio_documento'],
    ];
    $detalle_nuevo = [
        'cantidad'        => $cantidad,
        'unidad'          => $unidad,
        'precio_unitario' => $precio_unitario,
        'subtotal'        => $subtotal,
        'proveedor'       => $proveedor,
        'nota'            => $nota,
        'tipo_documento'  => $tipo_documento,
        'folio_documento' => $folio_documento,
    ];
    registrar_auditoria($conexion, 'material_compras', $compra_id, 'UPDATE', $detalle_antes, $detalle_nuevo);

    $conexion->commit();
    $conexion->close();

    echo json_encode([
        'ok'        => true,
        'compra_id' => $compra_id,
        'subtotal'  => $subtotal,
        'delta'     => $delta_cant,
    ]);

} catch (Exception $e) {
    $conexion->rollback();
    error_log('Error editar_compra: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error al editar la compra']);
}
