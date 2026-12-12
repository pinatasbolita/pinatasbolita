<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';
header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'No autorizado']);
    exit;
}

require_once __DIR__ . '/conexion.php';

$q = trim($_REQUEST['q'] ?? '');
if (mb_strlen($q) < 2) {
    echo json_encode(['ok' => true, 'resultados' => []]);
    exit;
}

$like = '%' . $q . '%';
$resultados = [];

$rol_usuario = $_SESSION["admin_rol"] ?? "armador";
$puede_clientes  = in_array($rol_usuario, ["superadmin","admin"], true);
$puede_ventas    = in_array($rol_usuario, ["superadmin","admin"], true);
$puede_empleados = ($rol_usuario === "superadmin");

function cmdk_add(&$arr, $tipo, $id, $titulo, $subtitulo, $url) {
    $arr[] = compact('tipo', 'id', 'titulo', 'subtitulo', 'url');
}

// Productos
try {
    $stmt = $conexion->prepare("SELECT id, nombre, codigo_interno, cantidad_disponible FROM productos WHERE deleted_at IS NULL AND (nombre LIKE ? OR codigo_interno LIKE ? OR codigo_comercial LIKE ? OR codigo_barras LIKE ?) ORDER BY nombre ASC LIMIT 6");
    $stmt->bind_param('ssss', $like, $like, $like, $like);
    $stmt->execute();
    $r = $stmt->get_result();
    while ($row = $r->fetch_assoc()) {
        cmdk_add($resultados, 'producto', $row['id'], $row['nombre'],
            'Stock: ' . intval($row['cantidad_disponible']) . ' - ' . ($row['codigo_interno'] ?: 'sin codigo'),
            'index.php?modulo=inventario&buscar=' . urlencode($row['nombre']));
    }
    $stmt->close();
} catch (Exception $e) {}

if ($puede_clientes):
// Clientes
try {
    $stmt = $conexion->prepare("SELECT id, nombre_negocio, nombre_responsable FROM clientes WHERE deleted_at IS NULL AND (nombre_negocio LIKE ? OR nombre_responsable LIKE ?) ORDER BY nombre_negocio ASC LIMIT 6");
    $stmt->bind_param('ss', $like, $like);
    $stmt->execute();
    $r = $stmt->get_result();
    while ($row = $r->fetch_assoc()) {
        $sub = 'Cliente';
        if (!empty($row['nombre_responsable'])) $sub .= ' - ' . $row['nombre_responsable'];
        cmdk_add($resultados, 'cliente', $row['id'], $row['nombre_negocio'], $sub,
            'index.php?modulo=clientes&buscar=' . urlencode($row['nombre_negocio']));
    }
    $stmt->close();
} catch (Exception $e) {}
endif;

if ($puede_ventas):
// Ventas por folio
try {
    $stmt = $conexion->prepare("SELECT id, folio_venta, fecha_venta FROM ventas WHERE folio_venta LIKE ? ORDER BY fecha_venta DESC LIMIT 6");
    $stmt->bind_param('s', $like);
    $stmt->execute();
    $r = $stmt->get_result();
    while ($row = $r->fetch_assoc()) {
        cmdk_add($resultados, 'venta', $row['id'], 'Folio ' . $row['folio_venta'],
            date('d/m/Y', strtotime($row['fecha_venta'])),
            'index.php?modulo=ventas&buscar=' . urlencode($row['folio_venta']));
    }
    $stmt->close();
} catch (Exception $e) {}
endif;

if ($puede_empleados):
// Empleados
try {
    $stmt = $conexion->prepare("SELECT id, nombre, apellido_paterno, apellido_materno FROM empleados WHERE deleted_at IS NULL AND (nombre LIKE ? OR apellido_paterno LIKE ? OR apellido_materno LIKE ?) ORDER BY nombre ASC LIMIT 6");
    $stmt->bind_param('sss', $like, $like, $like);
    $stmt->execute();
    $r = $stmt->get_result();
    while ($row = $r->fetch_assoc()) {
        $nombre_completo = trim($row['nombre'] . ' ' . $row['apellido_paterno'] . ' ' . $row['apellido_materno']);
        cmdk_add($resultados, 'empleado', $row['id'], $nombre_completo, 'Empleado',
            'index.php?modulo=empleados&buscar=' . urlencode($nombre_completo));
    }
    $stmt->close();
} catch (Exception $e) {}
endif;

echo json_encode(['ok' => true, 'resultados' => $resultados]);
