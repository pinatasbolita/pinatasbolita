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

$rol = $_SESSION['admin_rol'] ?? '';
if ($rol !== 'superadmin') {
    http_response_code(403);
    echo json_encode(['error' => 'Solo superadmin']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['error' => 'CSRF invalido']);
    exit;
}

$id              = intval($_POST['id'] ?? 0);
$empleado_id     = intval($_POST['empleado_id'] ?? 0);
$tipo            = trim($_POST['tipo'] ?? '');
$fecha_inicio    = trim($_POST['fecha_inicio'] ?? '');
$fecha_fin       = trim($_POST['fecha_fin'] ?? '');
$porcentaje_pago = floatval($_POST['porcentaje_pago'] ?? 0);
$motivo          = trim($_POST['motivo'] ?? '');

$tipos_validos = ['permiso', 'descanso', 'vacaciones', 'otra'];
if (!in_array($tipo, $tipos_validos, true)) {
    http_response_code(400);
    echo json_encode(['error' => 'Tipo invalido']);
    exit;
}

// Reglas por tipo
if ($tipo === 'permiso')    $porcentaje_pago = 0;
if ($tipo === 'vacaciones') $porcentaje_pago = 100;
if ($porcentaje_pago < 0)   $porcentaje_pago = 0;
if ($porcentaje_pago > 100) $porcentaje_pago = 100;

if ($empleado_id <= 0 || !strtotime($fecha_inicio) || !strtotime($fecha_fin)) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos incompletos o invalidos']);
    exit;
}
if (strtotime($fecha_fin) < strtotime($fecha_inicio)) {
    http_response_code(400);
    echo json_encode(['error' => 'Fecha fin no puede ser anterior a inicio']);
    exit;
}
if ($tipo === 'otra' && $motivo === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Tipo Otra requiere motivo obligatorio']);
    exit;
}

$usuario_id = intval($_SESSION['admin_id'] ?? 1);

$conexion->begin_transaction();

try {
    // Verificar empleado
    $stmt = $conexion->prepare("SELECT id, nombre, apellido_paterno FROM empleados WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $empleado_id);
    $stmt->execute();
    $emp = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$emp) throw new Exception('Empleado no existe');

    // Verificar solapamiento con otra ausencia activa (excepto la misma si es edit)
    $sql_check = "SELECT id, tipo, fecha_inicio, fecha_fin FROM empleado_ausencias
                  WHERE empleado_id = ?
                    AND deleted_at IS NULL
                    AND NOT (fecha_fin < ? OR fecha_inicio > ?)
                    " . ($id > 0 ? "AND id <> ?" : "") . "
                  LIMIT 1";
    if ($id > 0) {
        $stmt = $conexion->prepare($sql_check);
        $stmt->bind_param('issi', $empleado_id, $fecha_inicio, $fecha_fin, $id);
    } else {
        $stmt = $conexion->prepare($sql_check);
        $stmt->bind_param('iss', $empleado_id, $fecha_inicio, $fecha_fin);
    }
    $stmt->execute();
    $overlap = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($overlap) {
        throw new Exception('Ya existe una ausencia que se solapa (' . $overlap['fecha_inicio'] . ' a ' . $overlap['fecha_fin'] . ')');
    }

    $motivo_sql = $motivo !== '' ? $motivo : null;

    if ($id > 0) {
        $sql = "UPDATE empleado_ausencias
                SET empleado_id = ?, tipo = ?, fecha_inicio = ?, fecha_fin = ?,
                    porcentaje_pago = ?, motivo = ?, updated_at = NOW()
                WHERE id = ? AND deleted_at IS NULL";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param('isssdsi', $empleado_id, $tipo, $fecha_inicio, $fecha_fin, $porcentaje_pago, $motivo_sql, $id);
        $stmt->execute();
        $stmt->close();
        $accion = 'UPDATE';
    } else {
        $sql = "INSERT INTO empleado_ausencias
                (empleado_id, tipo, fecha_inicio, fecha_fin, porcentaje_pago, motivo, usuario_id)
                VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param('isssdsi', $empleado_id, $tipo, $fecha_inicio, $fecha_fin, $porcentaje_pago, $motivo_sql, $usuario_id);
        $stmt->execute();
        $id = $stmt->insert_id;
        $stmt->close();
        $accion = 'INSERT';
    }

    registrar_auditoria($conexion, 'empleado_ausencias', $id, $accion, null, [
        'empleado_id'     => $empleado_id,
        'empleado'        => $emp['nombre'] . ' ' . $emp['apellido_paterno'],
        'tipo'            => $tipo,
        'fecha_inicio'    => $fecha_inicio,
        'fecha_fin'       => $fecha_fin,
        'porcentaje_pago' => $porcentaje_pago,
    ]);

    $conexion->commit();
    $conexion->close();

    echo json_encode(['ok' => true, 'id' => $id]);
} catch (Exception $e) {
    $conexion->rollback();
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
}
