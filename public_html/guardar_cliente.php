<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';
if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: login_admin.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    die('Token CSRF inválido o expirado.');
}

require_once 'conexion.php';
require_once 'auditoria.php';

// admin_v2 puede pedir volver al nuevo panel
$volver_v2 = (($_POST['volver'] ?? '') === 'admin_v2');
$redir_base = $volver_v2 ? 'admin_v2/?modulo=clientes' : 'admin_inventario.php';
$sep = $volver_v2 ? '&' : '?';

// ═══════════════════════════════════════════════════════════
// ELIMINAR CLIENTE (SOFT DELETE, solo superadmin)
// ═══════════════════════════════════════════════════════════
if (isset($_POST['eliminar']) && intval($_POST['eliminar']) > 0) {
    if (($_SESSION['admin_rol'] ?? '') !== 'superadmin') {
        $conexion->close();
        http_response_code(403);
        die('Solo el superadmin puede eliminar clientes.');
    }

    $id_elim = intval($_POST['eliminar']);

    $stmt = $conexion->prepare("SELECT nombre_negocio FROM clientes WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param("i", $id_elim);
    $stmt->execute();
    $antes = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($antes) {
        $stmt = $conexion->prepare("UPDATE clientes SET deleted_at = NOW() WHERE id = ?");
        $stmt->bind_param("i", $id_elim);
        $stmt->execute();
        $stmt->close();
        registrar_auditoria($conexion, 'clientes', $id_elim, 'SOFT_DELETE', $antes, null);
    }

    $conexion->close();
    header("Location: ../" . $redir_base . $sep . "exito=cliente_eliminado");
    exit();
}

// ═══════════════════════════════════════════════════════════
// GUARDAR / EDITAR CLIENTE
// ═══════════════════════════════════════════════════════════
$id_cliente         = intval($_POST['id_cliente'] ?? 0);
$nombre_negocio     = trim($_POST['nombre_negocio'] ?? '');
$nombre_responsable = trim($_POST['nombre_responsable'] ?? '');
$telefono           = trim($_POST['telefono'] ?? '');
$email              = trim($_POST['email'] ?? '');
$direccion          = trim($_POST['direccion'] ?? '');
$contacto           = trim($_POST['contacto'] ?? '');
$tipo_cliente       = $_POST['tipo_cliente'] ?? 'distribuidor';
$tipo_demanda       = $_POST['tipo_demanda'] ?? 'local';
if (!in_array($tipo_demanda, ['local', 'foraneo'], true)) { $tipo_demanda = 'local'; }
$precio_fijo_raw    = trim($_POST['precio_fijo'] ?? '');
$precio_fijo        = ($precio_fijo_raw !== '' && floatval($precio_fijo_raw) > 0) ? round(floatval($precio_fijo_raw), 2) : null;

if (!in_array($tipo_cliente, ['distribuidor', 'menudeo'], true)) {
    $tipo_cliente = 'distribuidor';
}

if (!empty($nombre_negocio)) {
    if ($id_cliente > 0) {
        // Capturar datos antes
        $stmt_antes = $conexion->prepare("SELECT nombre_negocio, nombre_responsable, telefono, email, direccion, contacto, tipo_cliente, tipo_demanda, precio_fijo FROM clientes WHERE id = ?");
        $stmt_antes->bind_param("i", $id_cliente);
        $stmt_antes->execute();
        $datos_antes = $stmt_antes->get_result()->fetch_assoc();
        $stmt_antes->close();

        $stmt = $conexion->prepare("UPDATE clientes SET nombre_negocio = ?, nombre_responsable = ?, telefono = ?, email = ?, direccion = ?, contacto = ?, tipo_cliente = ?, tipo_demanda = ?, precio_fijo = ? WHERE id = ?");
        $stmt->bind_param("ssssssssdi", $nombre_negocio, $nombre_responsable, $telefono, $email, $direccion, $contacto, $tipo_cliente, $tipo_demanda, $precio_fijo, $id_cliente);
        $stmt->execute();
        $stmt->close();

        $datos_despues = [
            'nombre_negocio'     => $nombre_negocio,
            'nombre_responsable' => $nombre_responsable,
            'telefono'           => $telefono,
            'email'              => $email,
            'direccion'          => $direccion,
            'contacto'           => $contacto,
            'tipo_cliente'       => $tipo_cliente,
            'tipo_demanda'       => $tipo_demanda,
            'precio_fijo'        => $precio_fijo,
        ];
        registrar_auditoria($conexion, 'clientes', $id_cliente, 'UPDATE', $datos_antes, $datos_despues);

    } else {
        $stmt = $conexion->prepare("INSERT INTO clientes (nombre_negocio, nombre_responsable, telefono, email, direccion, contacto, tipo_cliente, tipo_demanda, precio_fijo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssssssd", $nombre_negocio, $nombre_responsable, $telefono, $email, $direccion, $contacto, $tipo_cliente, $tipo_demanda, $precio_fijo);
        $stmt->execute();
        $nuevo_id = $stmt->insert_id;
        $stmt->close();

        $datos_despues = [
            'id'                 => $nuevo_id,
            'nombre_negocio'     => $nombre_negocio,
            'nombre_responsable' => $nombre_responsable,
            'telefono'           => $telefono,
            'email'              => $email,
            'direccion'          => $direccion,
            'contacto'           => $contacto,
            'tipo_cliente'       => $tipo_cliente,
            'tipo_demanda'       => $tipo_demanda,
            'precio_fijo'        => $precio_fijo,
        ];
        registrar_auditoria($conexion, 'clientes', $nuevo_id, 'INSERT', null, $datos_despues);
    }
}

$conexion->close();
header("Location: ../" . $redir_base . $sep . "exito=cliente_guardado");
exit;
