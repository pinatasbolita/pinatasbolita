<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: ../login_admin.php");
    exit();
}

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../auditoria.php';

$rol_usuario    = $_SESSION['admin_rol'] ?? 'armador';
$usuario_actual = intval($_SESSION['admin_id'] ?? 0);

// Solo superadmin
if ($rol_usuario !== 'superadmin') {
    http_response_code(403);
    die('Solo el superadmin puede gestionar usuarios.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    die('Token CSRF inválido.');
}

$accion   = $_POST['accion'] ?? '';
$id       = intval($_POST['id'] ?? 0);
$nombre   = trim($_POST['nombre'] ?? '');
$email    = trim($_POST['email'] ?? '');
$rol      = $_POST['rol'] ?? 'armador';
$activo   = isset($_POST['activo']) ? 1 : 0;
$password = $_POST['password'] ?? '';

$redir = 'admin_v2/?modulo=configuracion&seccion=roles_permisos';

$roles_validos = ['superadmin', 'admin', 'inventario', 'armador'];
if (!in_array($rol, $roles_validos, true)) $rol = 'armador';

if (!in_array($accion, ['crear', 'editar', 'eliminar'], true)) {
    header("Location: ../$redir&error=accion_invalida");
    exit();
}

// ═══════════════════════════════════════════════════════════
// CREAR
// ═══════════════════════════════════════════════════════════
if ($accion === 'crear') {
    if ($nombre === '' || $email === '') {
        $conexion->close();
        header("Location: ../$redir&error=datos_incompletos");
        exit();
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $conexion->close();
        header("Location: ../$redir&error=email_invalido");
        exit();
    }
    if (strlen($password) < 6) {
        $conexion->close();
        header("Location: ../$redir&error=password_corto");
        exit();
    }

    // Duplicado de email
    $stmt = $conexion->prepare("SELECT id FROM usuarios WHERE LOWER(TRIM(email)) = LOWER(TRIM(?)) AND deleted_at IS NULL LIMIT 1");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    if ($stmt->get_result()->fetch_assoc()) {
        $stmt->close();
        $conexion->close();
        header("Location: ../$redir&error=email_duplicado");
        exit();
    }
    $stmt->close();

    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $conexion->prepare("INSERT INTO usuarios (nombre, email, password, rol, activo) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('ssssi', $nombre, $email, $hash, $rol, $activo);
    $stmt->execute();
    $nuevo_id = $stmt->insert_id;
    $stmt->close();

    registrar_auditoria($conexion, 'usuarios', $nuevo_id, 'INSERT', null, [
        'nombre' => $nombre, 'email' => $email, 'rol' => $rol, 'activo' => $activo
    ]);

    $conexion->close();
    header("Location: ../$redir&exito=usuario_creado&nombre=" . urlencode($nombre));
    exit();
}

// ═══════════════════════════════════════════════════════════
// EDITAR
// ═══════════════════════════════════════════════════════════
if ($accion === 'editar') {
    if ($id <= 0 || $nombre === '' || $email === '') {
        $conexion->close();
        header("Location: ../$redir&error=datos_incompletos");
        exit();
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $conexion->close();
        header("Location: ../$redir&error=email_invalido");
        exit();
    }

    // Capturar antes
    $stmt = $conexion->prepare("SELECT nombre, email, rol, activo FROM usuarios WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $antes = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$antes) {
        $conexion->close();
        header("Location: ../$redir&error=no_encontrado");
        exit();
    }

    // No permitir quitarse a sí mismo el rol superadmin
    if ($id === $usuario_actual && $antes['rol'] === 'superadmin' && $rol !== 'superadmin') {
        $conexion->close();
        header("Location: ../$redir&error=no_auto_degradar");
        exit();
    }

    // No permitir desactivarse a sí mismo
    if ($id === $usuario_actual && $activo === 0) {
        $conexion->close();
        header("Location: ../$redir&error=no_auto_desactivar");
        exit();
    }

    // Verificar último superadmin
    if ($antes['rol'] === 'superadmin' && ($rol !== 'superadmin' || $activo === 0)) {
        $r = $conexion->query("SELECT COUNT(*) AS n FROM usuarios WHERE rol = 'superadmin' AND activo = 1 AND deleted_at IS NULL AND id != $id");
        if ($r && intval($r->fetch_assoc()['n']) === 0) {
            $conexion->close();
            header("Location: ../$redir&error=ultimo_superadmin");
            exit();
        }
    }

    // Duplicado de email (otro ID)
    $stmt = $conexion->prepare("SELECT id FROM usuarios WHERE LOWER(TRIM(email)) = LOWER(TRIM(?)) AND id != ? AND deleted_at IS NULL LIMIT 1");
    $stmt->bind_param('si', $email, $id);
    $stmt->execute();
    if ($stmt->get_result()->fetch_assoc()) {
        $stmt->close();
        $conexion->close();
        header("Location: ../$redir&error=email_duplicado");
        exit();
    }
    $stmt->close();

    // Si viene password → cambiarla también
    if ($password !== '') {
        if (strlen($password) < 6) {
            $conexion->close();
            header("Location: ../$redir&error=password_corto");
            exit();
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conexion->prepare("UPDATE usuarios SET nombre = ?, email = ?, rol = ?, activo = ?, password = ? WHERE id = ?");
        $stmt->bind_param('sssisi', $nombre, $email, $rol, $activo, $hash, $id);
    } else {
        $stmt = $conexion->prepare("UPDATE usuarios SET nombre = ?, email = ?, rol = ?, activo = ? WHERE id = ?");
        $stmt->bind_param('sssii', $nombre, $email, $rol, $activo, $id);
    }
    $stmt->execute();
    $stmt->close();

    registrar_auditoria($conexion, 'usuarios', $id, 'UPDATE', $antes, [
        'nombre' => $nombre, 'email' => $email, 'rol' => $rol, 'activo' => $activo,
        'password_cambiada' => ($password !== '')
    ]);

    $conexion->close();
    header("Location: ../$redir&exito=usuario_editado");
    exit();
}

// ═══════════════════════════════════════════════════════════
// ELIMINAR (soft delete)
// ═══════════════════════════════════════════════════════════
if ($accion === 'eliminar') {
    if ($id <= 0) {
        $conexion->close();
        header("Location: ../$redir&error=id_invalido");
        exit();
    }

    // No permitir eliminarse a sí mismo
    if ($id === $usuario_actual) {
        $conexion->close();
        header("Location: ../$redir&error=no_auto_eliminar");
        exit();
    }

    // Capturar antes
    $stmt = $conexion->prepare("SELECT nombre, email, rol FROM usuarios WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $antes = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$antes) {
        $conexion->close();
        header("Location: ../$redir&error=no_encontrado");
        exit();
    }

    // Verificar último superadmin
    if ($antes['rol'] === 'superadmin') {
        $r = $conexion->query("SELECT COUNT(*) AS n FROM usuarios WHERE rol = 'superadmin' AND activo = 1 AND deleted_at IS NULL AND id != $id");
        if ($r && intval($r->fetch_assoc()['n']) === 0) {
            $conexion->close();
            header("Location: ../$redir&error=ultimo_superadmin");
            exit();
        }
    }

    $stmt = $conexion->prepare("UPDATE usuarios SET deleted_at = NOW(), activo = 0 WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();

    registrar_auditoria($conexion, 'usuarios', $id, 'SOFT_DELETE', $antes, null);

    $conexion->close();
    header("Location: ../$redir&exito=usuario_eliminado");
    exit();
}

$conexion->close();
header("Location: ../$redir");
exit;
