<?php
// Configuracion unificada de sesion para admin_v2 (8 horas, tmp_sessions)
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
    session_start();
}
