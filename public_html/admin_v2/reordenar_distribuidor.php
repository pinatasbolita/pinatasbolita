<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=UTF-8');

function out($arr) { echo json_encode($arr); exit; }

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    http_response_code(401); out(['ok' => false, 'error' => 'No autorizado']);
}

require_once __DIR__ . '/../conexion.php';

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    http_response_code(403); out(['ok' => false, 'error' => 'Sin permiso']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403); out(['ok' => false, 'error' => 'CSRF inválido']);
}

$accion = $_POST['accion'] ?? '';
$id     = intval($_POST['id'] ?? 0);
if ($id <= 0) out(['ok' => false, 'error' => 'ID inválido']);

// ─── TOGGLE activo/inactivo ───
if ($accion === 'toggle') {
    $stmt = $conexion->prepare("UPDATE distribuidores SET activo = 1 - activo, updated_at = NOW() WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id); $stmt->execute();
    $afectadas = $stmt->affected_rows; $stmt->close();
    $conexion->close();
    out(['ok' => $afectadas > 0]);
}

// ─── MOVER ↑↓ ───
if ($accion === 'mover') {
    $dir = intval($_POST['dir'] ?? 0);
    if ($dir !== -1 && $dir !== 1) out(['ok' => false, 'error' => 'Dirección inválida']);

    $stmt = $conexion->prepare("SELECT id, orden FROM distribuidores WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id); $stmt->execute();
    $actual = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$actual) { $conexion->close(); out(['ok' => false, 'error' => 'No encontrado']); }

    if ($dir === -1) {
        $stmt = $conexion->prepare("SELECT id, orden FROM distribuidores WHERE deleted_at IS NULL AND (orden < ? OR (orden = ? AND id < ?)) ORDER BY orden DESC, id DESC LIMIT 1");
        $stmt->bind_param('iii', $actual['orden'], $actual['orden'], $actual['id']);
    } else {
        $stmt = $conexion->prepare("SELECT id, orden FROM distribuidores WHERE deleted_at IS NULL AND (orden > ? OR (orden = ? AND id > ?)) ORDER BY orden ASC, id ASC LIMIT 1");
        $stmt->bind_param('iii', $actual['orden'], $actual['orden'], $actual['id']);
    }
    $stmt->execute();
    $vecino = $stmt->get_result()->fetch_assoc(); $stmt->close();

    if (!$vecino) { $conexion->close(); out(['ok' => false, 'error' => 'Sin vecino']); }

    $conexion->begin_transaction();
    try {
        $stmt = $conexion->prepare("UPDATE distribuidores SET orden = ? WHERE id = ?");
        $stmt->bind_param('ii', $vecino['orden'], $id); $stmt->execute(); $stmt->close();

        $stmt = $conexion->prepare("UPDATE distribuidores SET orden = ? WHERE id = ?");
        $stmt->bind_param('ii', $actual['orden'], $vecino['id']); $stmt->execute(); $stmt->close();

        $conexion->commit();
        $conexion->close();
        out(['ok' => true]);
    } catch (Exception $e) {
        $conexion->rollback();
        $conexion->close();
        out(['ok' => false, 'error' => 'Error en swap']);
    }
}

$conexion->close();
out(['ok' => false, 'error' => 'Acción inválida']);
