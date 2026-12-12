<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: ../login_admin.php");
    exit();
}

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../auditoria.php';

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    http_response_code(403);
    die('Sin permiso para gestionar categorías.');
}

// CSRF
if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    die('Token CSRF inválido.');
}

// Parámetros
$accion    = $_POST['accion'] ?? '';       // 'crear', 'editar', 'eliminar'
$id        = intval($_POST['id'] ?? 0);
$nombre    = trim($_POST['nombre'] ?? '');
$volver    = $_POST['volver'] ?? 'materiales';  // 'materiales' o 'configuracion'

// Redirect base según de dónde vino
if ($volver === 'configuracion') {
    $redir = 'admin_v2/?modulo=configuracion&seccion=categorias_materiales';
} else {
    $redir = 'admin_v2/?modulo=materiales';
}

// ─── Validar acción ─────────────────────────────────────────
if (!in_array($accion, ['crear', 'editar', 'eliminar'], true)) {
    header("Location: ../$redir&error=accion_invalida");
    exit();
}

// ═══════════════════════════════════════════════════════════
// ACCIÓN: CREAR
// ═══════════════════════════════════════════════════════════
if ($accion === 'crear') {
    if ($nombre === '') {
        $conexion->close();
        header("Location: ../$redir&error=nombre_vacio");
        exit();
    }
    if (mb_strlen($nombre) > 100) {
        $conexion->close();
        header("Location: ../$redir&error=nombre_muy_largo");
        exit();
    }

    // Verificar duplicado (case-insensitive, sin espacios extra)
    $stmt = $conexion->prepare("SELECT id FROM categorias_materiales WHERE LOWER(TRIM(nombre)) = LOWER(TRIM(?)) AND deleted_at IS NULL LIMIT 1");
    $stmt->bind_param('s', $nombre);
    $stmt->execute();
    $dup = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($dup) {
        $conexion->close();
        header("Location: ../$redir&error=duplicada");
        exit();
    }

    $stmt = $conexion->prepare("INSERT INTO categorias_materiales (nombre) VALUES (?)");
    $stmt->bind_param('s', $nombre);
    $stmt->execute();
    $nuevo_id = $stmt->insert_id;
    $stmt->close();

    registrar_auditoria($conexion, 'categorias_materiales', $nuevo_id, 'INSERT', null, ['nombre' => $nombre]);

    $conexion->close();
    header("Location: ../$redir&exito=categoria_creada&nombre=" . urlencode($nombre));
    exit();
}

// ═══════════════════════════════════════════════════════════
// ACCIÓN: EDITAR
// ═══════════════════════════════════════════════════════════
if ($accion === 'editar') {
    if ($id <= 0) {
        $conexion->close();
        header("Location: ../$redir&error=id_invalido");
        exit();
    }
    if ($nombre === '') {
        $conexion->close();
        header("Location: ../$redir&error=nombre_vacio");
        exit();
    }

    // Capturar antes
    $stmt = $conexion->prepare("SELECT nombre FROM categorias_materiales WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $antes = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$antes) {
        $conexion->close();
        header("Location: ../$redir&error=no_encontrada");
        exit();
    }

    // Duplicado en otra categoría
    $stmt = $conexion->prepare("SELECT id FROM categorias_materiales WHERE LOWER(TRIM(nombre)) = LOWER(TRIM(?)) AND id != ? AND deleted_at IS NULL LIMIT 1");
    $stmt->bind_param('si', $nombre, $id);
    $stmt->execute();
    $dup = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($dup) {
        $conexion->close();
        header("Location: ../$redir&error=duplicada");
        exit();
    }

    $stmt = $conexion->prepare("UPDATE categorias_materiales SET nombre = ? WHERE id = ?");
    $stmt->bind_param('si', $nombre, $id);
    $stmt->execute();
    $stmt->close();

    registrar_auditoria($conexion, 'categorias_materiales', $id, 'UPDATE', $antes, ['nombre' => $nombre]);

    $conexion->close();
    header("Location: ../$redir&exito=categoria_editada");
    exit();
}

// ═══════════════════════════════════════════════════════════
// ACCIÓN: ELIMINAR (soft delete)
// ═══════════════════════════════════════════════════════════
if ($accion === 'eliminar') {
    if ($id <= 0) {
        $conexion->close();
        header("Location: ../$redir&error=id_invalido");
        exit();
    }

    // Solo superadmin puede eliminar
    if ($rol_usuario !== 'superadmin') {
        $conexion->close();
        header("Location: ../$redir&error=solo_superadmin");
        exit();
    }

    // Capturar antes
    $stmt = $conexion->prepare("SELECT nombre FROM categorias_materiales WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $antes = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$antes) {
        $conexion->close();
        header("Location: ../$redir&error=no_encontrada");
        exit();
    }

    // Verificar que no tenga materiales activos
    $stmt = $conexion->prepare("SELECT COUNT(*) AS n FROM inventario_materiales WHERE categoria_id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $n_materiales = intval($stmt->get_result()->fetch_assoc()['n']);
    $stmt->close();

    if ($n_materiales > 0) {
        $conexion->close();
        header("Location: ../$redir&error=con_materiales&n=$n_materiales");
        exit();
    }

    $stmt = $conexion->prepare("UPDATE categorias_materiales SET deleted_at = NOW() WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();

    registrar_auditoria($conexion, 'categorias_materiales', $id, 'SOFT_DELETE', $antes, null);

    $conexion->close();
    header("Location: ../$redir&exito=categoria_eliminada");
    exit();
}

$conexion->close();
header("Location: ../$redir");
exit;
