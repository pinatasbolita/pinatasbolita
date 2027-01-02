<?php
/**
 * admin_v2/includes/guard.php
 * Guard de sesion + rol para modulos vista.
 * Endurecido (Sesion 13).
 */

// Forzar HTTPS
$es_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? null) == 443);

if (!$es_https && PHP_SAPI !== 'cli') {
    $destino = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'pinatasbolita.com') . ($_SERVER['REQUEST_URI'] ?? '/');
    header('Location: ' . $destino, true, 301);
    exit;
}

require_once __DIR__ . '/../../conexion.php';

// Enrutar error_log fuera del web root
ini_set('error_log', '/home/pinatasb/logs/php_errors.log');
// Helper: registrar eventos de seguridad
function guard_log($evento, $extra = '') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '?';
    $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '?', 0, 100);
    $mod = $GLOBALS['modulo'] ?? '?';
    $uid = $_SESSION['admin_id'] ?? 0;
    $rol = $_SESSION['admin_rol'] ?? '?';
    $msg = sprintf('[GUARD] %s | mod=%s | uid=%d | rol=%s | ip=%s | ua=%s%s',
        $evento, $mod, $uid, $rol, $ip, $ua, $extra ? ' | ' . $extra : '');
    error_log($msg);
    @file_put_contents(__DIR__ . '/../guard_debug.log', date('Y-m-d H:i:s') . ' ' . $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
}


// Configuracion segura de sesion
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.gc_maxlifetime', '28800');
    ini_set('session.save_path', '/home/pinatasb/tmp_sessions');

    session_set_cookie_params([
        'lifetime' => 28800,
        'path'     => '/',
        'domain'   => '',
        'secure'   => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('PB_ADMIN_SESSID');
    session_start();
}

// Timeout por inactividad: 60 minutos
$TIMEOUT = 28800;
if (isset($_SESSION['ultimo_acceso']) && (time() - $_SESSION['ultimo_acceso']) > $TIMEOUT) {
    session_unset();
    guard_log('sesion_expirada');
    session_destroy();
    header('Location: /login_admin.php?expirada=1');
    exit;
}
$_SESSION['ultimo_acceso'] = time();
if (!headers_sent()) {
    setcookie(session_name(), session_id(), [
        'expires'  => time() + 28800,
        'path'     => '/',
        'domain'   => '',
        'secure'   => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

// Bloquear si no esta logueado
if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    guard_log('sin_sesion');
    header('Location: /login_admin.php');
    exit;
}

// Revalidacion contra BD cada 5 minutos (detecta cambios de rol o bajas)
$REVALIDAR_CADA = 300;
if (!isset($_SESSION['ultimo_revalidado']) || (time() - $_SESSION['ultimo_revalidado']) > $REVALIDAR_CADA) {
    if (!empty($_SESSION['admin_id'])) {
        $stmt = $conexion->prepare('SELECT rol, activo FROM usuarios WHERE id = ? AND deleted_at IS NULL');
        $stmt->bind_param('i', $_SESSION['admin_id']);
        $stmt->execute();
        $u = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$u || !$u['activo']) {
            session_unset();
            session_destroy();
            header('Location: /login_admin.php?desactivado=1');
            exit;
        }

        $_SESSION['admin_rol'] = $u['rol'];
    }
    $_SESSION['ultimo_revalidado'] = time();
}

// Rol SOLO desde sesion
if (empty($_SESSION['admin_rol'])) {
    guard_log('sesion_sin_rol');
    session_unset();
    session_destroy();
    header('Location: /login_admin.php?invalida=1');
    exit;
}
$rol_usuario    = $_SESSION['admin_rol'];
$nombre_usuario = $_SESSION['admin_nombre'] ?? 'Usuario';

// Prevenir cacheo de paginas autenticadas
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-LiteSpeed-Cache-Control: no-cache');

// Chequeo de rol OBLIGATORIO
if (!isset($modulo)) {
    guard_log('modulo_no_definido');
    http_response_code(500);
    error_log('guard.php: $modulo no definido. Script: ' . ($_SERVER['SCRIPT_NAME'] ?? '?'));
    die('Error interno del servidor.');
}

$roles_map  = require __DIR__ . '/roles.php';
$permitidos = $roles_map[$modulo] ?? [];

if (!in_array($rol_usuario, $permitidos, true)) {
    http_response_code(403);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="es-MX"><head><meta charset="UTF-8">'
       . '<title>Acceso denegado</title>'
       . '<style>body{font-family:system-ui,sans-serif;text-align:center;padding:60px 20px;color:#1e293b}'
       . 'h1{color:#dc2626;font-size:26px}a{color:#db2777;font-weight:bold}</style>'
       . '</head><body>'
       . '<h1>403 - Acceso denegado</h1>'
       . '<p>No tienes permiso para acceder a <b>' . htmlspecialchars($modulo) . '</b>.</p>'
       . '<p><a href="/admin_v2/index.php?modulo=inicio">Volver al inicio</a></p>'
       . '</body></html>';
    guard_log('acceso_denegado');
    exit;
}
