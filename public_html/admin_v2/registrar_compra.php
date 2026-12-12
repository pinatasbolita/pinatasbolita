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
    echo json_encode(['error' => 'Sin permiso para registrar compras']);
    exit;
}

// CSRF
if (!isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Token CSRF inválido']);
    exit;
}

// Datos
$material_id     = intval($_POST['material_id'] ?? 0);
$cantidad        = floatval($_POST['cantidad'] ?? 0);
$unidad          = trim($_POST['unidad'] ?? 'pieza');
$precio_unitario = floatval($_POST['precio_unitario'] ?? 0);
$proveedor       = trim($_POST['proveedor'] ?? '');
$nota            = trim($_POST['nota'] ?? '');
$fecha_compra    = trim($_POST['fecha_compra'] ?? date('Y-m-d'));
$proveedor_id      = intval($_POST['proveedor_id'] ?? 0);
$tipo_documento    = trim($_POST['tipo_documento'] ?? 'ninguno');
$folio_documento   = trim($_POST['folio_documento'] ?? '');
$fecha_documento   = trim($_POST['fecha_documento'] ?? '');
$monto_documento   = floatval($_POST['monto_documento'] ?? 0);

// Validar tipo de documento
$tipos_validos = ['ninguno', 'factura', 'remision', 'nota', 'ticket'];
if (!in_array($tipo_documento, $tipos_validos, true)) $tipo_documento = 'ninguno';

// Validar fecha documento (opcional)
if ($fecha_documento !== '' && !strtotime($fecha_documento)) $fecha_documento = null;
if ($fecha_documento === '') $fecha_documento = null;
if ($monto_documento <= 0) $monto_documento = null;

$unidades_validas = ['pieza', 'metro', 'kilo', 'rollo', 'litro', 'paquete', 'bulto', 'cubeta', 'galon', 'carrete', 'otro'];
if (!in_array($unidad, $unidades_validas, true)) $unidad = 'pieza';

if ($material_id <= 0 || $cantidad <= 0 || $precio_unitario < 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Cantidad y precio deben ser mayores a 0']);
    exit;
}

// Validar y normalizar fecha estricta (evita 0000-00-00 y fechas previas al inicio del sistema)
$ts_compra = ($fecha_compra !== '') ? strtotime($fecha_compra) : false;
if ($ts_compra === false || date('Y-m-d', $ts_compra) < '2026-09-03') {
    $fecha_compra = date('Y-m-d');
} else {
    $fecha_compra = date('Y-m-d', $ts_compra);
}
$fecha_dt = $fecha_compra . ' ' . date('H:i:s');

$subtotal = round($cantidad * $precio_unitario, 2);

// Verificar que el material existe
$stmt = $conexion->prepare("SELECT id, nombre_material, comprar FROM inventario_materiales WHERE id = ? AND deleted_at IS NULL");
$stmt->bind_param('i', $material_id);
$stmt->execute();
$material = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$material) {
    http_response_code(404);
    echo json_encode(['error' => 'Material no encontrado']);
    exit;
}

// Obtener nombre del proveedor si aplica
$proveedor_nombre = '';
if ($proveedor_id > 0) {
    $stmt_pn = $conexion->prepare("SELECT nombre FROM proveedores WHERE id = ? AND deleted_at IS NULL");
    $stmt_pn->bind_param('i', $proveedor_id);
    $stmt_pn->execute();
    $row_pn = $stmt_pn->get_result()->fetch_assoc();
    $stmt_pn->close();
    if ($row_pn) {
        $proveedor_nombre = $row_pn['nombre'];
    } else {
        $proveedor_id = 0; // no existe
    }
}

$usuario_id = intval($_SESSION['admin_id'] ?? 0);
if ($usuario_id <= 0) {
    // Fallback: si no hay admin_id en sesión, buscar por nombre
    $usuario_id = 1;
}

$conexion->begin_transaction();

try {
    // 1. Insertar compra
    $stmt = $conexion->prepare("
        INSERT INTO material_compras
        (material_id, cantidad, unidad, precio_unitario, subtotal,
         proveedor, proveedor_id,
         tipo_documento, folio_documento, fecha_documento, monto_documento,
         nota, fecha_compra, usuario_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param(
        'idsddsissdsssi',
        $material_id, $cantidad, $unidad, $precio_unitario, $subtotal,
        $proveedor_nombre, $proveedor_id,
        $tipo_documento, $folio_documento, $fecha_documento, $monto_documento,
        $nota, $fecha_dt, $usuario_id
    );
    $stmt->execute();
    $compra_id = $stmt->insert_id;
    $stmt->close();

    // 2. Actualizar precio_ultimo + unidad + quitar flag comprar
    $stmt = $conexion->prepare("
        UPDATE inventario_materiales
        SET precio_ultimo = ?,
            unidad = ?,
            comprar = 0,
            cantidad_estimada = COALESCE(cantidad_estimada, 0) + ?
        WHERE id = ?
    ");
    $stmt->bind_param('dsdi', $precio_unitario, $unidad, $cantidad, $material_id);
    $stmt->execute();
    $stmt->close();

    // 3. Auditoría
    $detalle = [
        'compra_id'       => $compra_id,
        'material_id'     => $material_id,
        'material'        => $material['nombre_material'],
        'cantidad'        => $cantidad,
        'unidad'          => $unidad,
        'precio_unitario' => $precio_unitario,
        'subtotal'        => $subtotal,
        'proveedor'       => $proveedor_nombre,
        'proveedor_id'    => $proveedor_id,
        'tipo_documento'  => $tipo_documento,
        'folio_documento' => $folio_documento,
        'fecha_documento' => $fecha_documento,
        'monto_documento' => $monto_documento,
        'fecha_compra'    => $fecha_dt,
    ];
    registrar_auditoria($conexion, 'material_compras', $compra_id, 'INSERT', null, $detalle);

    $conexion->commit();
    $conexion->close();

    echo json_encode([
        'ok'          => true,
        'compra_id'   => $compra_id,
        'subtotal'    => $subtotal,
        'material'    => $material['nombre_material'],
    ]);

} catch (Exception $e) {
    $conexion->rollback();
    error_log('Error registrar_compra: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error al guardar la compra']);
}
