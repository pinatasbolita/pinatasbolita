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

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    die('Token CSRF inválido.');
}

$accion = $_POST['accion'] ?? '';
$id     = intval($_POST['id'] ?? 0);
$nombre = trim($_POST['nombre'] ?? '');
$slug   = trim($_POST['slug'] ?? '');

$redir = 'admin_v2/?modulo=configuracion&seccion=categorias_productos';

if (!in_array($accion, ['crear', 'editar', 'eliminar'], true)) {
    header("Location: ../$redir&error=accion_invalida");
    exit();
}

// ─── Helper: generar slug desde nombre ──────────────────────
function generarSlug($texto) {
    // Reemplazar caracteres acentuados
    $buscar  = ['á','é','í','ó','ú','Á','É','Í','Ó','Ú','ñ','Ñ','ü','Ü'];
    $reempl  = ['a','e','i','o','u','A','E','I','O','U','n','N','u','U'];
    $texto   = str_replace($buscar, $reempl, $texto);
    $texto   = strtolower($texto);
    $texto   = preg_replace('/[^a-z0-9]+/', '-', $texto);
    $texto   = trim($texto, '-');
    $texto   = preg_replace('/-+/', '-', $texto);
    return $texto;
}

// ─── Helper: slug único ─────────────────────────────────────
function slugUnico($conexion, $base, $excluir_id = 0) {
    $slug = $base;
    $i = 1;
    while (true) {
        $stmt = $conexion->prepare("SELECT id FROM categorias WHERE slug = ? AND id != ? AND deleted_at IS NULL LIMIT 1");
        $stmt->bind_param('si', $slug, $excluir_id);
        $stmt->execute();
        $existe = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$existe) return $slug;
        $i++;
        $slug = $base . '-' . $i;
    }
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
    if (mb_strlen($nombre) > 100) {
        $conexion->close();
        header("Location: ../$redir&error=nombre_muy_largo");
        exit();
    }

    // Verificar duplicado
    $stmt = $conexion->prepare("SELECT id FROM categorias WHERE LOWER(TRIM(nombre_categoria)) = LOWER(TRIM(?)) AND deleted_at IS NULL LIMIT 1");
    $stmt->bind_param('s', $nombre);
    $stmt->execute();
    if ($stmt->get_result()->fetch_assoc()) {
        $stmt->close();
        $conexion->close();
        header("Location: ../$redir&error=duplicado");
        exit();
    }
    $stmt->close();

    // Slug
    if ($slug === '') {
        $slug = generarSlug($nombre);
    } else {
        $slug = generarSlug($slug);
    }
    if ($slug === '') $slug = 'categoria';
    $slug = slugUnico($conexion, $slug);

    $stmt = $conexion->prepare("INSERT INTO categorias (nombre_categoria, slug) VALUES (?, ?)");
    $stmt->bind_param('ss', $nombre, $slug);
    $stmt->execute();
    $nuevo_id = $stmt->insert_id;
    $stmt->close();

    registrar_auditoria($conexion, 'categorias', $nuevo_id, 'INSERT', null, [
        'nombre_categoria' => $nombre, 'slug' => $slug
    ]);

    $conexion->close();
    header("Location: ../$redir&exito=categoria_creada&nombre=" . urlencode($nombre));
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

    $stmt = $conexion->prepare("SELECT nombre_categoria, slug FROM categorias WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $antes = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$antes) {
        $conexion->close();
        header("Location: ../$redir&error=no_encontrada");
        exit();
    }

    // Duplicado (otro ID con el mismo nombre)
    $stmt = $conexion->prepare("SELECT id FROM categorias WHERE LOWER(TRIM(nombre_categoria)) = LOWER(TRIM(?)) AND id != ? AND deleted_at IS NULL LIMIT 1");
    $stmt->bind_param('si', $nombre, $id);
    $stmt->execute();
    if ($stmt->get_result()->fetch_assoc()) {
        $stmt->close();
        $conexion->close();
        header("Location: ../$redir&error=duplicado");
        exit();
    }
    $stmt->close();

    // Slug
    if ($slug === '') {
        $slug = generarSlug($nombre);
    } else {
        $slug = generarSlug($slug);
    }
    if ($slug === '') $slug = 'categoria';
    $slug = slugUnico($conexion, $slug, $id);

    $stmt = $conexion->prepare("UPDATE categorias SET nombre_categoria = ?, slug = ? WHERE id = ?");
    $stmt->bind_param('ssi', $nombre, $slug, $id);
    $stmt->execute();
    $stmt->close();

    registrar_auditoria($conexion, 'categorias', $id, 'UPDATE', $antes, [
        'nombre_categoria' => $nombre, 'slug' => $slug
    ]);

    $conexion->close();
    header("Location: ../$redir&exito=categoria_editada");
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

    $stmt = $conexion->prepare("SELECT nombre_categoria, slug FROM categorias WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $antes = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$antes) {
        $conexion->close();
        header("Location: ../$redir&error=no_encontrada");
        exit();
    }

    // Verificar productos asociados
    $stmt = $conexion->prepare("SELECT COUNT(*) AS n FROM producto_categoria WHERE categoria_id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $n = intval($stmt->get_result()->fetch_assoc()['n']);
    $stmt->close();

    if ($n > 0) {
        $conexion->close();
        header("Location: ../$redir&error=con_productos&n=$n");
        exit();
    }

    $stmt = $conexion->prepare("UPDATE categorias SET deleted_at = NOW() WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();

    registrar_auditoria($conexion, 'categorias', $id, 'SOFT_DELETE', $antes, null);

    $conexion->close();
    header("Location: ../$redir&exito=categoria_eliminada");
    exit();
}

$conexion->close();
header("Location: ../$redir");
exit;
