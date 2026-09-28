<?php
/**
 * admin_v2/includes/guard.php
 * Guard de sesion + rol para modulos vista.
 * Se incluye al inicio de cada modulo.
 */

require_once __DIR__ . '/../../conexion.php';


// Iniciar sesion con cookie segura si aun no esta activa
if (session_status() === PHP_SESSION_NONE) {
    $es_https = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
        || (($_SERVER["SERVER_PORT"] ?? null) == 443)
        || (($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "") === "https");
    session_set_cookie_params([
        "lifetime" => 0,
        "path"     => "/",
        "domain"   => "",
        "secure"   => $es_https,
        "httponly" => true,
        "samesite" => "Lax",
    ]);
    session_start();
}

// Bloquear si no esta logueado
if (!isset($_SESSION["admin_logueado"]) || $_SESSION["admin_logueado"] !== true) {
    header("Location: ../login_admin.php");
    exit;
}

// Fallbacks por si $rol_usuario / $nombre_usuario no estan definidos
$rol_usuario    = $rol_usuario    ?? $_SESSION["admin_rol"]    ?? "armador";
$nombre_usuario = $nombre_usuario ?? $_SESSION["admin_nombre"] ?? "Usuario";

// Chequeo de rol contra la fuente unica de verdad
if (isset($modulo)) {
    $roles_map = require __DIR__ . "/roles.php";
    $permitidos = $roles_map[$modulo] ?? [];
    if (!in_array($rol_usuario, $permitidos, true)) {
        header("Location: index.php?modulo=inicio");
        exit;
    }
}
