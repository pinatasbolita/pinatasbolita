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
    die('Sin permiso para gestionar proveedores.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    die('Token CSRF inválido.');
}

$accion    = $_POST['accion'] ?? '';
$id        = intval($_POST['id'] ?? 0);
$nombre    = trim($_POST['nombre'] ?? '');
$contacto  = trim($_POST['contacto'] ?? '');
$telefono  = trim($_POST['telefono'] ?? '');
$email     = trim($_POST['email'] ?? '');
$direccion = trim($_POST['direccion'] ?? '');
$notas     = trim($_POST['notas'] ?? '');
$activo    = isset($_POST['activo']) ? 1 : 0;
$sirve_todas = isset($_POST['sirve_todas']) ? 1 : 0;
$categorias_sel = $_POST['categorias'] ?? [];
if (!is_array($categorias_sel)) $categorias_sel = [];
$categorias_sel = array_map('intval', $categorias_sel);
$categorias_sel = array_filter($categorias_sel, fn($x) => $x > 0);

$redir = 'admin_v2/?modulo=configuracion&seccion=proveedores';

if (!in_array($accion, ['crear', 'editar', 'eliminar'], true)) {
    header("Location: ../$redir&error=accion_invalida");
    exit();
}

// ═══════════════════════════════════════════════════════════
// CREAR
// ═══════════════════════════════════════════════════════════
if ($accion === 'crear') {
    if ($nombre === '') {
        $conexion->close();
        header("Location: ../$redir&error=nombre_vacio");
        exit();
    }
    if (mb_strlen($nombre) > 150) {
        $conexion->close();
        header("Location: ../$redir&error=nombre_muy_largo");
        exit();
    }

    $stmt = $conexion->prepare("SELECT id FROM proveedores WHERE LOWER(TRIM(nombre)) = LOWER(TRIM(?)) AND deleted_at IS NULL LIMIT 1");
    $stmt->bind_param('s', $nombre);
    $stmt->execute();
    if ($stmt->get_result()->fetch_assoc()) {
        $stmt->close();
        $conexion->close();
        header("Location: ../$redir&error=duplicado");
        exit();
    }
    $stmt->close();

    $stmt = $conexion->prepare("INSERT INTO proveedores (nombre, contacto, telefono, email, direccion, notas, activo, sirve_todas) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param('ssssssii', $nombre, $contacto, $telefono, $email, $direccion, $notas, $activo, $sirve_todas);
    $stmt->execute();
    $nuevo_id = $stmt->insert_id;
    $stmt->close();

    // Guardar categorías
    if (!$sirve_todas && !empty($categorias_sel)) {
        $stmt_cat = $conexion->prepare("INSERT INTO proveedor_categoria (proveedor_id, categoria_id) VALUES (?, ?)");
        foreach ($categorias_sel as $cid) {
            $stmt_cat->bind_param('ii', $nuevo_id, $cid);
            $stmt_cat->execute();
        }
        $stmt_cat->close();
    }

    registrar_auditoria($conexion, 'proveedores', $nuevo_id, 'INSERT', null, [
        'nombre' => $nombre, 'contacto' => $contacto, 'telefono' => $telefono,
        'email' => $email, 'activo' => $activo
    ]);

    $conexion->close();
    header("Location: ../$redir&exito=proveedor_creado&nombre=" . urlencode($nombre));
    exit();
}

// ═══════════════════════════════════════════════════════════
// EDITAR
// ═══════════════════════════════════════════════════════════
if ($accion === 'editar') {
    if ($id <= 0 || $nombre === '') {
        $conexion->close();
        header("Location: ../$redir&error=datos_invalidos");
        exit();
    }

    $stmt = $conexion->prepare("SELECT nombre, contacto, telefono, email, direccion, notas, activo FROM proveedores WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $antes = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$antes) {
        $conexion->close();
        header("Location: ../$redir&error=no_encontrado");
        exit();
    }

    $stmt = $conexion->prepare("SELECT id FROM proveedores WHERE LOWER(TRIM(nombre)) = LOWER(TRIM(?)) AND id != ? AND deleted_at IS NULL LIMIT 1");
    $stmt->bind_param('si', $nombre, $id);
    $stmt->execute();
    if ($stmt->get_result()->fetch_assoc()) {
        $stmt->close();
        $conexion->close();
        header("Location: ../$redir&error=duplicado");
        exit();
    }
    $stmt->close();

    $stmt = $conexion->prepare("UPDATE proveedores SET nombre = ?, contacto = ?, telefono = ?, email = ?, direccion = ?, notas = ?, activo = ?, sirve_todas = ? WHERE id = ?");
    $stmt->bind_param('ssssssiii', $nombre, $contacto, $telefono, $email, $direccion, $notas, $activo, $sirve_todas, $id);
    $stmt->execute();
    $stmt->close();

    // Actualizar categorías
    $stmt_del = $conexion->prepare("DELETE FROM proveedor_categoria WHERE proveedor_id = ?");
    $stmt_del->bind_param('i', $id);
    $stmt_del->execute();
    $stmt_del->close();

    if (!$sirve_todas && !empty($categorias_sel)) {
        $stmt_cat = $conexion->prepare("INSERT INTO proveedor_categoria (proveedor_id, categoria_id) VALUES (?, ?)");
        foreach ($categorias_sel as $cid) {
            $stmt_cat->bind_param('ii', $id, $cid);
            $stmt_cat->execute();
        }
        $stmt_cat->close();
    }

    // Si cambió el nombre, actualizar el campo 'proveedor' (texto) en compras para mantener compatibilidad
    if ($antes['nombre'] !== $nombre) {
        $stmt = $conexion->prepare("UPDATE material_compras SET proveedor = ? WHERE proveedor_id = ?");
        $stmt->bind_param('si', $nombre, $id);
        $stmt->execute();
        $stmt->close();
    }

    registrar_auditoria($conexion, 'proveedores', $id, 'UPDATE', $antes, [
        'nombre' => $nombre, 'contacto' => $contacto, 'telefono' => $telefono,
        'email' => $email, 'activo' => $activo
    ]);

    $conexion->close();
    header("Location: ../$redir&exito=proveedor_editado");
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
    if ($rol_usuario !== 'superadmin') {
        $conexion->close();
        header("Location: ../$redir&error=solo_superadmin");
        exit();
    }

    $stmt = $conexion->prepare("SELECT nombre FROM proveedores WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $antes = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$antes) {
        $conexion->close();
        header("Location: ../$redir&error=no_encontrado");
        exit();
    }

    $stmt = $conexion->prepare("UPDATE proveedores SET deleted_at = NOW() WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();

    registrar_auditoria($conexion, 'proveedores', $id, 'SOFT_DELETE', $antes, null);

    $conexion->close();
    header("Location: ../$redir&exito=proveedor_eliminado");
    exit();
}

$conexion->close();
header("Location: ../$redir");
exit;
