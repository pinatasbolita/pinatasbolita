<?php
/**
 * admin_v2/includes/roles.php
 * FUENTE UNICA DE VERDAD para permisos por modulo.
 * Editar SOLO aqui.
 */
return [
    'inicio'        => ['superadmin', 'admin', 'inventario', 'armador'],
    'ventas'        => ['superadmin', 'admin'],
    'objetivos'        => ['superadmin', 'admin'],
    'pedidos'       => ['superadmin', 'admin'],
    'inventario'    => ['superadmin', 'admin', 'inventario'],
    'balance_inventario' => ['superadmin', 'admin', 'inventario'],
    'materiales'    => ['superadmin', 'admin', 'inventario'],
    'produccion'    => ['superadmin', 'admin', 'armador'],
    'clientes'      => ['superadmin', 'admin'],
    'pagos_clientes' => ['superadmin'],
    'empleados'     => ['superadmin'],
    'reportes'      => ['superadmin', 'admin', 'inventario'],
    'compras'       => ['superadmin', 'admin'],
    'gastos_operativos' => ['superadmin', 'admin'],
    'auditoria'     => ['superadmin'],
    'configuracion' => ['superadmin'],
    'distribuidores' => ['superadmin', 'admin'],
    'usuarios'      => ['superadmin'],
];
