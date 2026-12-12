<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';
if (!isset($_SESSION['admin_logueado']) || ($_SESSION['admin_rol'] ?? '') !== 'superadmin') {
    die("Acceso denegado.");
}

// Validación CSRF
if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    die('Token CSRF inválido o expirado.');
}

require_once 'conexion.php';
require_once 'auditoria.php';

$id_usuario     = !empty($_POST['id_usuario']) ? intval($_POST['id_usuario']) : 0;
$nombre         = trim($_POST['nombre'] ?? '');
$email          = trim($_POST['email'] ?? '');
$password_plana = $_POST['password'] ?? '';
$rol            = $_POST['rol'] ?? 'armador';
$activo         = isset($_POST['activo']) ? intval($_POST['activo']) : 1;

// Lista blanca de roles
if (!in_array($rol, ['armador', 'inventario', 'admin', 'superadmin'], true)) {
    $rol = 'armador';
}

// Validación
if (empty($nombre) || empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $conexion->close();
    header("Location: admin_inventario.php?error=datos_invalidos");
    exit();
}

// Verificar email duplicado
$stmt_check = $conexion->prepare("SELECT id FROM usuarios WHERE email = ? AND id <> ? AND deleted_at IS NULL");
$stmt_check->bind_param("si", $email, $id_usuario);
$stmt_check->execute();
$stmt_check->store_result();
if ($stmt_check->num_rows > 0) {
    $stmt_check->close();
    $conexion->close();
    header("Location: admin_inventario.php?error=email_duplicado");
    exit();
}
$stmt_check->close();

if ($id_usuario > 0) {
    // ACTUALIZAR
    $stmt_antes = $conexion->prepare("SELECT nombre, email, rol, activo FROM usuarios WHERE id = ?");
    $stmt_antes->bind_param("i", $id_usuario);
    $stmt_antes->execute();
    $datos_antes = $stmt_antes->get_result()->fetch_assoc();
    $stmt_antes->close();

    if (!empty($password_plana)) {
        $pass_hash = password_hash($password_plana, PASSWORD_DEFAULT);
        $stmt = $conexion->prepare("UPDATE usuarios SET nombre=?, email=?, password=?, rol=?, activo=? WHERE id=?");
        $stmt->bind_param("ssssii", $nombre, $email, $pass_hash, $rol, $activo, $id_usuario);
    } else {
        $stmt = $conexion->prepare("UPDATE usuarios SET nombre=?, email=?, rol=?, activo=? WHERE id=?");
        $stmt->bind_param("sssii", $nombre, $email, $rol, $activo, $id_usuario);
    }
    $stmt->execute();
    $stmt->close();

    $datos_despues = [
        'nombre'             => $nombre,
        'email'              => $email,
        'rol'                => $rol,
        'activo'             => $activo,
        'password_cambiada'  => !empty($password_plana) ? 'sí' : 'no',
    ];
    registrar_auditoria($conexion, 'usuarios', $id_usuario, 'UPDATE', $datos_antes, $datos_despues);

} else {
    // CREAR
    if (empty($password_plana)) {
        $conexion->close();
        header("Location: admin_inventario.php?error=password_requerida");
        exit();
    }
    $pass_hash = password_hash($password_plana, PASSWORD_DEFAULT);
    $stmt = $conexion->prepare("INSERT INTO usuarios (nombre, email, password, rol, activo) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssi", $nombre, $email, $pass_hash, $rol, $activo);
    $stmt->execute();
    $nuevo_id = $stmt->insert_id;
    $stmt->close();

    $datos_despues = [
        'id'     => $nuevo_id,
        'nombre' => $nombre,
        'email'  => $email,
        'rol'    => $rol,
        'activo' => $activo,
    ];
    registrar_auditoria($conexion, 'usuarios', $nuevo_id, 'INSERT', null, $datos_despues);
}

$conexion->close();
header("Location: admin_inventario.php?exito=1");
exit();