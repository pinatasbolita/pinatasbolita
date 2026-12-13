<?php
// Configurar cookies de sesión seguras ANTES de session_start()
// Configuracion segura de sesion
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.gc_maxlifetime', '28800');
ini_set('session.save_path', '/home/pinatasb/tmp_sessions');

// Enrutar error_log fuera del web root
ini_set('error_log', '/home/pinatasb/logs/php_errors.log');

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

require_once 'conexion.php';

$error_mensaje = '';

// (bloque logout movido abajo, después del CSRF)

// ============================================================
// TOKEN CSRF
// ============================================================
if (empty($_SESSION['csrf_login'])) {
    $_SESSION['csrf_login'] = bin2hex(random_bytes(32));
}

// ============================================================
// CERRAR SESIÓN (POST + CSRF)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['accion'])
    && $_POST['accion'] === 'logout') {

    // Validar CSRF
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_login'], $_POST['csrf_token'])) {
        http_response_code(403);
        die('CSRF inválido.');
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']);
    }
    session_destroy();
    header('Location: /login_admin.php');
    exit();
}

// ============================================================
// RATE LIMITING
// ============================================================
const MAX_INTENTOS = 5;
const BLOQUEO_SEGUNDOS = 300;

$ip_cliente = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$bloqueado_sesion = false;
$intentos = 0;
if (isset($conexion) && $conexion) {
    $stmt_rl = $conexion->prepare("SELECT COUNT(*) AS n FROM login_intentos WHERE exitoso = 0 AND intento_en > DATE_SUB(NOW(), INTERVAL 5 MINUTE) AND ip = ?");
    $stmt_rl->bind_param('s', $ip_cliente);
    $stmt_rl->execute();
    $intentos = intval($stmt_rl->get_result()->fetch_assoc()['n']);
    $stmt_rl->close();
    $bloqueado_sesion = ($intentos >= 5);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_POST['csrf_token'], $_SESSION['csrf_login'])
        || !hash_equals($_SESSION['csrf_login'], $_POST['csrf_token'])) {
        $error_mensaje = "Sesión expirada. Recarga la página e inténtalo de nuevo.";
    } elseif ($bloqueado_sesion) {
        $error_mensaje = "Demasiados intentos fallidos. Espera 5 minutos antes de reintentar.";
    } else {
        $email_raw    = $_POST['email'] ?? '';
        $password_raw = $_POST['password'] ?? '';
        $email_ingresado    = is_string($email_raw)    ? trim($email_raw) : '';
        $password_ingresada = is_string($password_raw) ? $password_raw    : '';

        if ($email_ingresado !== '' && $password_ingresada !== '') {

            // Anti timing attack
            $hash_dummy = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

            $stmt = $conexion->prepare("
                SELECT id, nombre, email, password, rol 
                FROM usuarios 
                WHERE email = ? AND activo = 1 AND deleted_at IS NULL
                LIMIT 1
            ");
            $stmt->bind_param("s", $email_ingresado);
            $stmt->execute();
            $resultado = $stmt->get_result();

            $login_ok = false;

            if ($row = $resultado->fetch_assoc()) {
                $hash_a_verificar = $row['password'];
            } else {
                $hash_a_verificar = $hash_dummy;
                $row = null;
            }

            $password_valida = password_verify($password_ingresada, $hash_a_verificar);

            if ($password_valida && $row !== null) {
                $login_ok = true;

                if (password_needs_rehash($row['password'], PASSWORD_DEFAULT)) {
                    $nuevo_hash = password_hash($password_ingresada, PASSWORD_DEFAULT);
                    $stmt_up = $conexion->prepare("UPDATE usuarios SET password = ? WHERE id = ?");
                    $stmt_up->bind_param("si", $nuevo_hash, $row['id']);
                    $stmt_up->execute();
                    $stmt_up->close();
                }

                // Registrar login exitoso en BD
                $stmt_ok = $conexion->prepare("INSERT INTO login_intentos (ip, email, exitoso) VALUES (?, ?, 1)");
                $email_ok_db = substr($email_ingresado, 0, 100);
                $stmt_ok->bind_param('ss', $ip_cliente, $email_ok_db);
                $stmt_ok->execute();
                $stmt_ok->close();

                session_regenerate_id(true);
                // Rate limit migrado a BD

                $_SESSION['admin_logueado'] = true;
                $_SESSION['admin_id']       = $row['id'];
                $_SESSION['admin_nombre']   = $row['nombre'];
                $_SESSION['admin_rol']      = $row['rol'];
                $_SESSION['login_time']     = time();
                $_SESSION['ultimo_acceso']  = time();

                $_SESSION['csrf_login'] = bin2hex(random_bytes(32));

                $stmt->close();
                $conexion->close();
                header("Location: admin_v2/?modulo=inicio");
                exit();
            }
            $stmt->close();

            if (!$login_ok) {
                $email_log = preg_replace('/[^a-zA-Z0-9@._-]/', '', substr($email_ingresado, 0, 254));
                error_log(sprintf(
                    'Login fallido: email=%s ip=%s',
                    $email_log,
                    $_SERVER['REMOTE_ADDR'] ?? 'desconocida'
                ));

                // Registrar intento fallido en BD
                $stmt_log = $conexion->prepare("INSERT INTO login_intentos (ip, email, exitoso) VALUES (?, ?, 0)");
                $email_log_db = substr($email_ingresado, 0, 100);
                $stmt_log->bind_param('ss', $ip_cliente, $email_log_db);
                $stmt_log->execute();
                $stmt_log->close();

                // Recalcular intentos
                $stmt_rl2 = $conexion->prepare("SELECT COUNT(*) AS n FROM login_intentos WHERE exitoso = 0 AND intento_en > DATE_SUB(NOW(), INTERVAL 5 MINUTE) AND ip = ?");
                $stmt_rl2->bind_param('s', $ip_cliente);
                $stmt_rl2->execute();
                $intentos_ahora = intval($stmt_rl2->get_result()->fetch_assoc()['n']);
                $stmt_rl2->close();

                if ($intentos_ahora >= MAX_INTENTOS) {
                    $error_mensaje = "Demasiados intentos fallidos. Bloqueado por 5 minutos.";
                } else {
                    $restantes = MAX_INTENTOS - $intentos_ahora;
                    $error_mensaje = "Credenciales incorrectas. Te quedan {$restantes} intento(s).";
                }
            }

        } else {
            $error_mensaje = "Por favor, complete todos los campos.";
        }
    }
}
$conexion->close();
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso al Sistema | Piñatas Bolita</title>
    <link rel="stylesheet" href="css/tailwind.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>body { font-family: 'Poppins', sans-serif; background: #f8fafc; }</style>
</head>
<body class="flex items-center justify-center min-h-screen p-4">

    <div class="w-full max-w-md bg-white border border-slate-200 rounded-3xl p-8 shadow-xl space-y-6">
        
        <div class="text-center space-y-2">
            <img src="logo-pinatas-bolita.png" alt="Piñatas Bolita" class="h-24 mx-auto">
            <p class="text-sm text-[#D90D98] font-semibold uppercase tracking-wider mt-1">Sistema de Administración</p>
        </div>

        <?php if (!empty($error_mensaje)): ?>
            <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-2xl text-xs font-bold text-center">
                <?= htmlspecialchars($error_mensaje) ?>
            </div>
        <?php endif; ?>

        <?php if ($bloqueado_sesion): ?>
            <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-2xl text-xs font-bold text-center">
                <i class="fa-solid fa-lock"></i> Cuenta temporalmente bloqueada por seguridad.
            </div>
        <?php endif; ?>

        <form action="login_admin.php" method="POST" class="space-y-4 text-sm" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_login']) ?>">

            <input type="text" style="display:none" autocomplete="false">
            <input type="password" style="display:none" autocomplete="false">
            
            <div>
                <label class="block font-bold text-slate-700 text-xs mb-1">Correo Electrónico</label>
                <input type="email" name="email" required autocomplete="username" placeholder="usuario@pinatasbolita.com" class="w-full border border-slate-200 rounded-xl px-4 py-3 focus:ring-2 focus:ring-pink-500 focus:outline-none text-sm disabled:bg-slate-100" <?= $bloqueado_sesion ? 'disabled' : '' ?>>
            </div>
            
            <div>
                <label class="block font-bold text-slate-700 text-xs mb-1">Contraseña</label>
                <input type="password" name="password" required autocomplete="current-password" class="w-full border border-slate-200 rounded-xl px-4 py-3 focus:ring-2 focus:ring-pink-500 focus:outline-none text-sm disabled:bg-slate-100" <?= $bloqueado_sesion ? 'disabled' : '' ?>>
            </div>

            <button type="submit" class="w-full py-3.5 bg-[#D90D98] hover:bg-pink-700 text-white font-bold rounded-xl transition shadow-md text-xs uppercase tracking-wider disabled:opacity-50 disabled:cursor-not-allowed" <?= $bloqueado_sesion ? 'disabled' : '' ?>>
                <?= $bloqueado_sesion ? 'Bloqueado temporalmente' : 'Ingresar al Sistema' ?>
            </button>
        </form>

        <div class="text-center pt-2 border-t border-slate-100">
            <a href="index.php" class="text-xs font-semibold text-slate-400 hover:text-slate-600 transition">← Volver al Sitio Web Principal</a>
        </div>

    </div>

</body>
</html>