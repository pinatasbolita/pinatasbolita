<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: ../login_admin.php"); exit();
}

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../auditoria.php';

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
$redir = '../admin_v2/index.php?modulo=clientes&tab=web';

if ($rol_usuario !== 'superadmin') {
    header("Location: $redir&error=solo_superadmin"); exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403); die('Token CSRF inválido.');
}

$id = intval($_POST['id'] ?? 0);
if ($id <= 0) { header("Location: $redir&error=datos_invalidos"); exit(); }

$stmt = $conexion->prepare("SELECT nombre FROM distribuidores WHERE id = ? AND deleted_at IS NULL");
$stmt->bind_param('i', $id); $stmt->execute();
$antes = $stmt->get_result()->fetch_assoc(); $stmt->close();

if (!$antes) { $conexion->close(); header("Location: $redir&error=no_encontrado"); exit(); }

$stmt = $conexion->prepare("UPDATE distribuidores SET deleted_at = NOW() WHERE id = ?");
$stmt->bind_param('i', $id); $stmt->execute(); $stmt->close();

registrar_auditoria($conexion, 'distribuidores', $id, 'SOFT_DELETE', $antes, null);
$conexion->close();
header("Location: $redir&exito=eliminado"); exit;
