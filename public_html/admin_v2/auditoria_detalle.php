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
if ($rol_usuario !== 'superadmin') {
    http_response_code(403);
    echo json_encode(['error' => 'Sin permiso']);
    exit;
}

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'ID inválido']);
    exit;
}

$stmt = $conexion->prepare("SELECT * FROM audit_log WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$ev = $stmt->get_result()->fetch_assoc();
$stmt->close();
$conexion->close();

if (!$ev) {
    http_response_code(404);
    echo json_encode(['error' => 'Evento no encontrado']);
    exit;
}

// Badge de acción
$badges = [
    'INSERT'      => ['bg-emerald-100 text-emerald-700', 'fa-plus-circle', 'Insert'],
    'UPDATE'      => ['bg-blue-100 text-blue-700',       'fa-pen',         'Update'],
    'DELETE'      => ['bg-red-100 text-red-700',         'fa-trash',       'Delete'],
    'SOFT_DELETE' => ['bg-amber-100 text-amber-700',     'fa-box-archive', 'Soft Delete'],
    'RESTORE'     => ['bg-purple-100 text-purple-700',   'fa-rotate-left', 'Restore'],
];
$accion_badge = $badges[$ev['accion']] ?? ['bg-slate-100 text-slate-600', 'fa-circle', $ev['accion']];

// Nombres amigables de tablas
$nombres_tablas = [
    'productos'                => 'Productos',
    'clientes'                 => 'Clientes',
    'empleados'                => 'Empleados',
    'ventas'                   => 'Ventas',
    'ventas_detalle'           => 'Ventas (detalle)',
    'inventario_materiales'    => 'Materiales',
    'material_compras'         => 'Compras',
    'proveedores'              => 'Proveedores',
    'categorias_materiales'    => 'Cat. Materiales',
    'categorias'               => 'Cat. Productos',
    'produccion_asignaciones'  => 'Producción',
    'usuarios'                 => 'Usuarios',
    'empleado_pagos'           => 'Pagos Empleados',
];
$tabla_nombre = $nombres_tablas[$ev['tabla']] ?? ucfirst(str_replace('_', ' ', $ev['tabla']));

// Formatear JSON (pretty print)
function prettyJSON($json) {
    if (empty($json)) return null;
    $data = json_decode($json, true);
    if ($data === null) return $json;
    return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}

echo json_encode([
    'ok' => true,
    'evento' => [
        'id'              => intval($ev['id']),
        'fecha'           => $ev['fecha'],
        'fecha_fmt'       => date('d/m/Y H:i:s', strtotime($ev['fecha'])),
        'usuario_id'      => $ev['usuario_id'] ? intval($ev['usuario_id']) : null,
        'usuario_nombre'  => $ev['usuario_nombre'],
        'tabla'           => $ev['tabla'],
        'tabla_nombre'    => $tabla_nombre,
        'registro_id'     => $ev['registro_id'] ? intval($ev['registro_id']) : null,
        'accion'          => $ev['accion'],
        'accion_badge'    => $accion_badge,
        'datos_antes'     => prettyJSON($ev['datos_antes']),
        'datos_despues'   => prettyJSON($ev['datos_despues']),
        'ip'              => $ev['ip'],
    ],
]);
