<?php
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

require_once __DIR__ . '/../conexion.php';

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    http_response_code(403);
    echo json_encode(['error' => 'Sin permiso']);
    exit;
}

$venta_id = intval($_GET['id'] ?? 0);
if ($venta_id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'ID inválido']);
    exit;
}

// ─── Cabecera de la venta ────────────────────────────────────
$sql_v = "
    SELECT v.id, v.folio_venta, v.fecha_venta, v.total_piezas, v.precio_de_venta,
           c.nombre_negocio AS nombre_cliente, c.contacto AS contacto_cliente,
           c.telefono AS telefono_cliente
    FROM ventas v
    LEFT JOIN clientes c ON v.cliente_id = c.id
    WHERE v.id = ?
    LIMIT 1
";
$stmt = $conexion->prepare($sql_v);
$stmt->bind_param('i', $venta_id);
$stmt->execute();
$venta = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$venta) {
    http_response_code(404);
    echo json_encode(['error' => 'Venta no encontrada']);
    exit;
}

// ─── Detalle (productos) ─────────────────────────────────────
$sql_d = "
    SELECT vd.id, vd.producto_id, vd.cantidad, vd.precio_unitario, vd.subtotal,
           p.nombre AS nombre_producto, p.codigo_interno, p.img
    FROM ventas_detalle vd
    LEFT JOIN productos p ON vd.producto_id = p.id
    WHERE vd.venta_id = ?
    ORDER BY p.nombre ASC
";
$stmt = $conexion->prepare($sql_d);
$stmt->bind_param('i', $venta_id);
$stmt->execute();
$res = $stmt->get_result();

$productos = [];
while ($d = $res->fetch_assoc()) {
    $productos[] = [
        'id'              => intval($d['id']),
        'producto_id'     => intval($d['producto_id']),
        'nombre'          => $d['nombre_producto'] ?? 'Producto eliminado',
        'codigo_interno'  => $d['codigo_interno'] ?? '',
        'img'             => $d['img'] ?? '',
        'cantidad'        => intval($d['cantidad']),
        'precio_unitario' => (float)$d['precio_unitario'],
        'subtotal'        => (float)$d['subtotal'],
    ];
}
$stmt->close();
$conexion->close();

echo json_encode([
    'ok'      => true,
    'venta'   => [
        'id'                => intval($venta['id']),
        'folio'             => $venta['folio_venta'],
        'fecha'             => $venta['fecha_venta'],
        'total_piezas'      => intval($venta['total_piezas']),
        'precio_de_venta'   => (float)$venta['precio_de_venta'],
        'nombre_cliente'    => $venta['nombre_cliente'] ?? '—',
        'contacto_cliente'  => $venta['contacto_cliente'] ?? '',
        'telefono_cliente'  => $venta['telefono_cliente'] ?? '',
    ],
    'productos' => $productos,
]);
