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
    http_response_code(403); die('Sin permiso.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403); die('Token CSRF inválido.');
}

$accion      = $_POST['accion'] ?? '';
$id          = intval($_POST['id'] ?? 0);
$nombre      = trim($_POST['nombre'] ?? '');
$direccion   = trim($_POST['direccion'] ?? '');
$descripcion = trim($_POST['descripcion'] ?? '');
$subtitulo   = trim($_POST['subtitulo'] ?? '');
$telefono    = trim($_POST['telefono'] ?? '');
$whatsapp    = trim($_POST['whatsapp'] ?? '');
$botones_json= trim($_POST['botones_json'] ?? '');
$link        = trim($_POST['link_mas_info'] ?? '');
$activo      = isset($_POST['activo']) ? 1 : 0;
$logo_actual = trim($_POST['logo_actual'] ?? '');

$cliente_id = (isset($_POST['cliente_id']) && intval($_POST['cliente_id']) > 0) ? intval($_POST['cliente_id']) : null;
$redir = '../admin_v2/index.php?modulo=clientes&tab=web';

if (!in_array($accion, ['crear', 'editar'], true)) {
    header("Location: $redir&error=datos_invalidos"); exit();
}
if ($nombre === '') { header("Location: $redir&error=nombre_vacio"); exit(); }
if (mb_strlen($nombre) > 150) { header("Location: $redir&error=nombre_largo"); exit(); }

// Validar JSON de botones
if ($botones_json !== '') {
    $decoded = json_decode($botones_json, true);
    if (!is_array($decoded)) {
        header("Location: $redir&error=datos_invalidos"); exit();
    }
}

// ─── Upload de logo ───
$logo = $logo_actual;
if (!empty($_FILES['logo_archivo']['name']) && $_FILES['logo_archivo']['error'] === UPLOAD_ERR_OK) {
    $tmp = $_FILES['logo_archivo']['tmp_name'];
    $size = $_FILES['logo_archivo']['size'];
    $info = @getimagesize($tmp);
    $mime = $info['mime'] ?? '';

    if ($size > 2 * 1024 * 1024) { header("Location: $redir&error=upload_size"); exit(); }

    $permitidos = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/svg+xml'=>'svg'];
    if (!isset($permitidos[$mime])) { header("Location: $redir&error=upload_tipo"); exit(); }

    $ext = $permitidos[$mime];
    $slug = preg_replace('/[^a-z0-9]+/i', '-', iconv('UTF-8', 'ASCII//TRANSLIT', $nombre));
    $slug = trim(strtolower($slug), '-');
    $fname = 'dist-' . $slug . '-' . substr(bin2hex(random_bytes(4)), 0, 8) . '.' . $ext;
    $dest = '/home/pinatasb/public_html/imagenes/' . $fname;

    if (!move_uploaded_file($tmp, $dest)) {
        header("Location: $redir&error=upload_fallo"); exit();
    }
    @chmod($dest, 0644);
    $logo = 'imagenes/' . $fname;
}

// ─── CREAR ───
if ($accion === 'crear') {
    $stmt = $conexion->prepare("SELECT id FROM distribuidores WHERE LOWER(TRIM(nombre)) = LOWER(TRIM(?)) AND deleted_at IS NULL LIMIT 1");
    $stmt->bind_param('s', $nombre); $stmt->execute();
    if ($stmt->get_result()->fetch_assoc()) {
        $stmt->close(); $conexion->close();
        header("Location: $redir&error=duplicado"); exit();
    }
    $stmt->close();

    $r = $conexion->query("SELECT COALESCE(MAX(orden), 0) + 1 AS sig FROM distribuidores WHERE deleted_at IS NULL");
    $orden = intval($r->fetch_assoc()['sig']);

    $stmt = $conexion->prepare("INSERT INTO distribuidores
        (cliente_id, nombre, direccion, descripcion, subtitulo, telefono, whatsapp, logo, link_mas_info, botones_json, activo, orden, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    $stmt->bind_param('isssssssssii',
        $cliente_id, $nombre, $direccion, $descripcion, $subtitulo,
        $telefono, $whatsapp, $logo, $link, $botones_json, $activo, $orden);
    if (!$stmt->execute()) {
        $stmt->close(); $conexion->close();
        header("Location: $redir&error=datos_invalidos"); exit();
    }
    $nuevo_id = $stmt->insert_id;
    $stmt->close();

    registrar_auditoria($conexion, 'distribuidores', $nuevo_id, 'INSERT', null, ['nombre' => $nombre]);
    $conexion->close();
    header("Location: $redir&exito=creado"); exit();
}

// ─── EDITAR ───
if ($accion === 'editar') {
    if ($id <= 0) { $conexion->close(); header("Location: $redir&error=datos_invalidos"); exit(); }

    $stmt = $conexion->prepare("SELECT * FROM distribuidores WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id); $stmt->execute();
    $antes = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$antes) { $conexion->close(); header("Location: $redir&error=no_encontrado"); exit(); }

    $stmt = $conexion->prepare("SELECT id FROM distribuidores WHERE LOWER(TRIM(nombre)) = LOWER(TRIM(?)) AND id != ? AND deleted_at IS NULL LIMIT 1");
    $stmt->bind_param('si', $nombre, $id); $stmt->execute();
    if ($stmt->get_result()->fetch_assoc()) {
        $stmt->close(); $conexion->close();
        header("Location: $redir&error=duplicado"); exit();
    }
    $stmt->close();

    $stmt = $conexion->prepare("UPDATE distribuidores SET
        cliente_id=?, nombre=?, direccion=?, descripcion=?, subtitulo=?, telefono=?, whatsapp=?,
        logo=?, link_mas_info=?, botones_json=?, activo=?, updated_at=NOW()
        WHERE id=?");
    $stmt->bind_param('isssssssssii',
        $cliente_id, $nombre, $direccion, $descripcion, $subtitulo,
        $telefono, $whatsapp, $logo, $link, $botones_json, $activo, $id);
    $stmt->execute(); $stmt->close();

    registrar_auditoria($conexion, 'distribuidores', $id, 'UPDATE', $antes, ['nombre' => $nombre]);
    $conexion->close();
    header("Location: $redir&exito=editado"); exit();
}

$conexion->close();
header("Location: $redir"); exit;
