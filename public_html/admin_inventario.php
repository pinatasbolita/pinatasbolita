<?php
// Manejo de errores: se registran en el log del servidor pero
// NO se muestran al usuario (evita filtrar rutas y consultas).
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/admin_v2/includes/session_init.php';

// 1) Verificar sesión
if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: login_admin.php");
    exit();
}

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
$nombre_usuario = $_SESSION['admin_nombre'] ?? 'Usuario';

// 2) Verificar que existe conexion.php
$ruta_conexion = __DIR__ . '/conexion.php';
if (!file_exists($ruta_conexion)) {
    die("<div style='font-family:sans-serif;padding:20px;background:#fee;border:2px solid #c00;border-radius:8px;'>
            <h2 style='color:#c00;'>ERROR: no se encuentra el archivo</h2>
            <p>Buscando en: <code>" . htmlspecialchars($ruta_conexion) . "</code></p>
            <p>Sube <strong>conexion.php</strong> a la misma carpeta que <code>admin_inventario.php</code>.</p>
         </div>");
}
require_once $ruta_conexion;

// 3) Verificar conexión a la BD
if (!isset($conexion) || !($conexion instanceof mysqli) || $conexion->connect_error) {
    die("<div style='font-family:sans-serif;padding:20px;background:#fee;border:2px solid #c00;border-radius:8px;'>
            <h2 style='color:#c00;'>ERROR: no hay conexión a la base de datos</h2>
            <p>" . htmlspecialchars($conexion->connect_error ?? 'Variable $conexion no definida en conexion.php') . "</p>
         </div>");
}

// 4) Verificar que las tablas existan
$tablas_requeridas = [
    'productos', 'categorias', 'producto_categoria',
    'clientes', 'ventas', 'ventas_detalle',
    'usuarios', 'folios_borrados',
    'categorias_materiales', 'inventario_materiales', 'empleados'
];
$tablas_faltantes = [];
foreach ($tablas_requeridas as $tabla) {
    $res = $conexion->query("SHOW TABLES LIKE '" . $conexion->real_escape_string($tabla) . "'");
    if (!$res || $res->num_rows === 0) {
        $tablas_faltantes[] = $tabla;
    }
}
if (!empty($tablas_faltantes)) {
    die("<div style='font-family:sans-serif;padding:20px;background:#fee;border:2px solid #c00;border-radius:8px;'>
            <h2 style='color:#c00;'>ERROR: faltan tablas en la base de datos</h2>
            <p>Tablas no encontradas: <strong>" . implode(', ', $tablas_faltantes) . "</strong></p>
            <p>Revisa en phpMyAdmin que existan todas estas tablas.</p>
         </div>");
}

// ============================================================
// DECIDIR QUÉ PESTAÑA SE MUESTRA POR DEFECTO (desde PHP)
// ============================================================
$es_admin      = in_array($rol_usuario, ['superadmin', 'admin']);
$es_inventario = in_array($rol_usuario, ['superadmin', 'admin', 'inventario']);
$clase_tab_ventas     = $es_admin ? '' : 'hidden';
$clase_tab_inventario = (!$es_admin && $es_inventario) ? '' : 'hidden';

// Token CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

function validarCsrf(): bool {
    return isset($_POST['csrf_token'], $_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}

$mensaje_flash = '';

// PROCESAR NUEVA CATEGORÍA DE MATERIALES
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['registrar_categoria_material']) && validarCsrf()) {
    $nueva_cat = trim($_POST['nombre_categoria_material'] ?? '');
    if (!empty($nueva_cat)) {
        $stmt_nc = $conexion->prepare("INSERT INTO categorias_materiales (nombre) VALUES (?)");
        $stmt_nc->bind_param("s", $nueva_cat);
        $stmt_nc->execute();
        $stmt_nc->close();
        $mensaje_flash = "¡Nueva categoría de material registrada con éxito!";
    }
}

// ACTUALIZACIÓN MASIVA DEL INVENTARIO (FLASH)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['actualizar_masivo_flash']) 
    && in_array($rol_usuario, ['superadmin', 'admin', 'inventario']) && validarCsrf()) {
    
    if (isset($_POST['stocks']) && is_array($_POST['stocks'])) {
        $conexion->begin_transaction();
        $ok = true;
        
        $stmt = $conexion->prepare("UPDATE productos SET cantidad_disponible = ? WHERE id = ?");
        
        if (!$stmt) {
            $ok = false;
        } else {
            foreach ($_POST['stocks'] as $prod_id => $nueva_cantidad) {
                $p_id   = intval($prod_id);
                $n_cant = max(0, intval($nueva_cantidad));
                $stmt->bind_param("ii", $n_cant, $p_id);
                if (!$stmt->execute()) {
                    $ok = false;
                    break;
                }
            }
            $stmt->close();
        }
        
        if ($ok) {
            $conexion->commit();
            $mensaje_flash = "¡Inventario actualizado masivamente con éxito!";
        } else {
            $conexion->rollback();
            $mensaje_flash = "Error al actualizar el inventario. No se aplicó ningún cambio.";
        }
    }
}

// ============================================================
// CONSULTAS DE DATOS
// ============================================================
$resultado_ventas = null;
if (in_array($rol_usuario, ['superadmin', 'admin'])) {
    // ============================================================
// PAGINACIÓN DEL HISTORIAL DE VENTAS
// ============================================================
$pagina_ventas = max(1, intval($_GET['pagina_ventas'] ?? 1));
$por_pagina_ventas = 50;
$offset_ventas = ($pagina_ventas - 1) * $por_pagina_ventas;

$total_ventas = 0;
$total_paginas_ventas = 1;
$res_total = $conexion->query("SELECT COUNT(*) AS total FROM ventas");
if ($res_total) {
    $total_ventas = intval($res_total->fetch_assoc()['total'] ?? 0);
    $total_paginas_ventas = max(1, ceil($total_ventas / $por_pagina_ventas));
}
if ($pagina_ventas > $total_paginas_ventas) {
    $pagina_ventas = $total_paginas_ventas;
    $offset_ventas = ($pagina_ventas - 1) * $por_pagina_ventas;
}

$resultado_ventas = null;
$stmt_ventas = $conexion->prepare("
    SELECT v.*, c.nombre_negocio as nombre_cliente, c.telefono as telefono_cliente 
    FROM ventas v 
    LEFT JOIN clientes c ON v.cliente_id = c.id 
    ORDER BY v.fecha_venta DESC 
    LIMIT ? OFFSET ?
");
$stmt_ventas->bind_param("ii", $por_pagina_ventas, $offset_ventas);
$stmt_ventas->execute();
$resultado_ventas = $stmt_ventas->get_result();
$stmt_ventas->close();
    if (!$resultado_ventas) {
        error_log('Error query ventas: ' . $conexion->error);
    }
}

// Filtros del reporte
$filtro_cliente = $_GET['filtro_cliente'] ?? '';
$filtro_fec_inicio = $_GET['filtro_fec_inicio'] ?? '';
$filtro_fec_fin = $_GET['filtro_fec_fin'] ?? '';
$orden_reporte = $_GET['orden'] ?? 'fecha';

$sql_query = "SELECT v.*, c.nombre_negocio as nombre_cliente, c.telefono as telefono_cliente FROM ventas v LEFT JOIN clientes c ON v.cliente_id = c.id WHERE 1=1";
$params = [];
$types = "";

if (!empty($filtro_cliente)) {
    $sql_query .= " AND v.cliente_id = ?";
    $params[] = intval($filtro_cliente);
    $types .= "i";
}
if (!empty($filtro_fec_inicio)) {
    $sql_query .= " AND DATE(v.fecha_venta) >= ?";
    $params[] = $filtro_fec_inicio;
    $types .= "s";
}
if (!empty($filtro_fec_fin)) {
    $sql_query .= " AND DATE(v.fecha_venta) <= ?";
    $params[] = $filtro_fec_fin;
    $types .= "s";
}

if ($orden_reporte === 'cliente') {
    $sql_query .= " ORDER BY nombre_cliente ASC, v.fecha_venta DESC";
} elseif ($orden_reporte === 'folio') {
    $sql_query .= " ORDER BY v.folio_venta ASC";
} else {
    $sql_query .= " ORDER BY v.fecha_venta DESC";
}

// Límite de seguridad: máximo 300 filas en el reporte.
$limite_reporte = 300;
$sql_query .= " LIMIT " . $limite_reporte;

$resultado_reporte_ventas = null;
$aviso_limite_reporte = false;
if (in_array($rol_usuario, ['superadmin', 'admin'])) {
    if (!empty($params)) {
        $stmt_rep = $conexion->prepare($sql_query);
        $stmt_rep->bind_param($types, ...$params);
        $stmt_rep->execute();
        $resultado_reporte_ventas = $stmt_rep->get_result();
        $stmt_rep->close();
    } else {
        $resultado_reporte_ventas = $conexion->query($sql_query);
    }
    if ($resultado_reporte_ventas && $resultado_reporte_ventas->num_rows >= $limite_reporte) {
        $aviso_limite_reporte = true;
    }
}

// PRODUCTOS con subquery
$resultado_productos = null;
if (in_array($rol_usuario, ['superadmin', 'admin', 'inventario'])) {
    $resultado_productos = $conexion->query("
        SELECT 
            p.*,
            (SELECT GROUP_CONCAT(c.nombre_categoria ORDER BY c.nombre_categoria SEPARATOR ', ')
             FROM producto_categoria pc 
             JOIN categorias c ON pc.categoria_id = c.id 
             WHERE pc.producto_id = p.id) AS categorias_nombres
        FROM productos p
        WHERE p.deleted_at IS NULL
        ORDER BY p.nombre ASC
    ");
    if (!$resultado_productos) {
        error_log('Error query productos: ' . $conexion->error);
        $resultado_productos = $conexion->query("SELECT *, NULL as categorias_nombres FROM productos ORDER BY nombre ASC");
    }
}

// PRECARGA DE DETALLES DE VENTAS (elimina N+1)
$detalles_por_folio = [];
if ($resultado_ventas && $resultado_ventas->num_rows > 0) {
    $folios_visibles = [];
    $resultado_ventas->data_seek(0);
    while ($tmp = $resultado_ventas->fetch_assoc()) {
        $folios_visibles[] = $tmp['folio_venta'];
    }
    $resultado_ventas->data_seek(0);

    if (!empty($folios_visibles)) {
        $placeholders = implode(',', array_fill(0, count($folios_visibles), '?'));
        $types_det = str_repeat('s', count($folios_visibles));
        // ============================================================
        // NUEVO (Fase B): JOIN por venta_id en lugar de folio_venta.
        // El array sigue indexado por folio_venta (que viene en vd.*)
        // porque el HTML del historial usa $v['folio_venta'] como key.
        // ============================================================

        $stmt_all = $conexion->prepare("
            SELECT vd.*, v.folio_venta AS folio_venta, p.nombre 
            FROM ventas_detalle vd 
            JOIN ventas v ON vd.venta_id = v.id
            JOIN productos p ON vd.producto_id = p.id 
            WHERE v.folio_venta IN ($placeholders) 
            ORDER BY p.nombre ASC
        ");

        $stmt_all->bind_param($types_det, ...$folios_visibles);
        $stmt_all->execute();
        $res_all = $stmt_all->get_result();
        while ($d = $res_all->fetch_assoc()) {
            $detalles_por_folio[$d['folio_venta']][] = $d;
        }
        $stmt_all->close();
    }
}

$resultado_usuarios = null;
if ($rol_usuario === 'superadmin') {
    $resultado_usuarios = $conexion->query("SELECT id, nombre, email, rol, activo FROM usuarios WHERE deleted_at IS NULL ORDER BY nombre ASC");
}

$resultado_empleados = null;
if ($rol_usuario === 'superadmin') {
    $resultado_empleados = $conexion->query("SELECT * FROM empleados WHERE deleted_at IS NULL ORDER BY apellido_paterno ASC, nombre ASC");
}

$resultado_clientes = $conexion->query("SELECT id, nombre_negocio, telefono, direccion, contacto FROM clientes WHERE deleted_at IS NULL ORDER BY nombre_negocio ASC");
$resultado_tabla_clientes = $conexion->query("SELECT * FROM clientes WHERE deleted_at IS NULL ORDER BY nombre_negocio ASC");
$total_clientes_num = $resultado_tabla_clientes ? $resultado_tabla_clientes->num_rows : 0;

$resultado_borrados = $conexion->query("
    SELECT fb.*, u.nombre AS nombre_usuario_borro
    FROM folios_borrados fb
    LEFT JOIN usuarios u ON fb.usuario_id = u.id
    ORDER BY fb.fecha_eliminacion DESC
    LIMIT 50
");

$resultado_categorias = $conexion->query("SELECT id, nombre_categoria FROM categorias WHERE deleted_at IS NULL ORDER BY nombre_categoria ASC");
$lista_categorias = [];
if ($resultado_categorias) {
    while($cat = $resultado_categorias->fetch_assoc()) { $lista_categorias[] = $cat; }
}

// ============================================================
// HELPER: formatea moneda sin decimales innecesarios
// - 300     -> "300"
// - 300.5   -> "300.50"
// - 1250.00 -> "1,250"
// ============================================================
function formatoMoneda($valor) {
    $v = floatval($valor);
    if (abs($v - round($v)) < 0.001) {
        return number_format($v, 0, '.', ',');
    }
    return number_format($v, 2, '.', ',');
}

function formatearFolio($folio) {
    $limpio = preg_replace('/^(Bolita[\s-]*)?/i', '', trim($folio));
    if (stripos($limpio, 'PB') === 0) {
        return strtoupper($limpio);
    }
    return 'PB-' . $limpio;
}
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Administrativo | Piñatas Bolita</title>
    <link rel="stylesheet" href="css/tailwind.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Poppins', sans-serif; background: #f8fafc; }
        @media print {
            body { background: white !important; }
            header, .no-print { display: none !important; }
            .print-container { box-shadow: none !important; border: none !important; width: 100% !important; margin: 0 !important; padding: 0 !important; }
        }
    </style>
</head>
<body class="text-slate-800">
    
    <header class="bg-white shadow-sm border-b border-slate-200 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 py-3 flex justify-between items-center">
            <div class="flex items-center gap-3">
                <h1 class="text-xl font-black text-transparent bg-clip-text bg-gradient-to-r from-pink-600 to-purple-600 flex items-center gap-2">
                    <i class="fa-solid fa-box-open text-pink-600"></i> Piñatas Bolita
                </h1>
                <span class="hidden md:inline-block bg-slate-100 text-slate-500 px-2 py-0.5 rounded text-xs font-bold uppercase">
                    Hola, <?= htmlspecialchars($nombre_usuario) ?> (<?= strtoupper($rol_usuario) ?>)
                </span>
            </div>
            
            <div class="flex items-center gap-4">
                <a href="index.php" target="_blank" class="text-sm font-bold text-slate-500 hover:text-pink-600 transition flex items-center gap-1.5 no-print">
                    <i class="fa-solid fa-globe"></i> <span class="hidden sm:inline">Ver Web</span>
                </a>
                <div class="w-px h-5 bg-slate-200 no-print"></div>
                <a href="login_admin.php?logout=1" class="text-sm font-bold text-red-500 hover:text-red-700 transition flex items-center gap-1.5 no-print">
                    <i class="fa-solid fa-arrow-right-from-bracket"></i> <span class="hidden sm:inline">Salir</span>
                </a>
            </div>
        </div>

        <div class="bg-slate-50 border-t border-slate-100 px-4 py-2.5 no-print">
            <div class="max-w-7xl mx-auto flex flex-col lg:flex-row lg:items-center justify-between gap-3 overflow-x-auto no-scrollbar">
                
                <div class="flex items-center gap-2 shrink-0">
                    <?php if (in_array($rol_usuario, ['superadmin', 'admin'])): ?>
                        <button onclick="cambiarTab('ventas')" id="btn-tab-ventas" class="px-4 py-2 bg-pink-600 text-white font-bold text-xs rounded-xl shadow-sm transition flex items-center gap-2">
                            <i class="fa-solid fa-cart-shopping"></i> Ventas
                        </button>
                    <?php endif; ?>
                    
                    <?php if (in_array($rol_usuario, ['superadmin', 'admin', 'inventario'])): ?>
                        <button onclick="cambiarTab('inventario')" id="btn-tab-inventario" class="px-4 py-2 bg-white text-slate-700 hover:bg-slate-100 font-bold text-xs rounded-xl border border-slate-200 transition flex items-center gap-2">
                            <i class="fa-solid fa-boxes-stacked"></i> Inventario
                        </button>
                        <button onclick="cambiarTab('materiales')" id="btn-tab-materiales" class="px-4 py-2 bg-white text-slate-700 hover:bg-slate-100 font-bold text-xs rounded-xl border border-slate-200 transition flex items-center gap-2">
                            <i class="fa-solid fa-cubes-stacked"></i> Materiales
                        </button>
                    <?php endif; ?>

                    <?php if (in_array($rol_usuario, ['superadmin', 'admin'])): ?>
                        <button onclick="cambiarTab('clientes')" id="btn-tab-clientes" class="px-4 py-2 bg-white text-slate-700 hover:bg-slate-100 font-bold text-xs rounded-xl border border-slate-200 transition flex items-center gap-2">
                            <i class="fa-solid fa-address-book"></i> Clientes
                        </button>
                    <?php endif; ?>

                    <?php if ($rol_usuario === 'superadmin'): ?>
                        <button onclick="cambiarTab('empleados')" id="btn-tab-empleados" class="px-4 py-2 bg-white text-slate-700 hover:bg-slate-100 font-bold text-xs rounded-xl border border-slate-200 transition flex items-center gap-2">
                            <i class="fa-solid fa-id-badge"></i> Empleados
                        </button>
                        <button onclick="cambiarTab('usuarios')" id="btn-tab-usuarios" class="px-4 py-2 bg-white text-slate-700 hover:bg-slate-100 font-bold text-xs rounded-xl border border-slate-200 transition flex items-center gap-2">
                            <i class="fa-solid fa-users-gear"></i> Usuarios
                        </button>
                    <?php endif; ?>

                    <?php if (file_exists(__DIR__ . '/asignar_produccion.php')): ?>
                        <a href="asignar_produccion.php" class="px-4 py-2 bg-gradient-to-r from-purple-600 to-indigo-600 text-white font-bold text-xs rounded-xl shadow-sm hover:shadow-md transition flex items-center gap-2">
                            <i class="fa-solid fa-hammer"></i> Producción
                        </a>
                    <?php endif; ?>
                </div>

                <?php if ($rol_usuario !== 'armador'): ?>
                <div class="flex items-center gap-2 overflow-x-auto pb-1 lg:pb-0 shrink-0 border-l border-slate-200 pl-3">
                    <span class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mr-1"><i class="fa-solid fa-chart-pie mr-1"></i> Reportes:</span>
                    <?php if ($rol_usuario === 'superadmin' && file_exists(__DIR__ . '/auditoria_visor.php')): ?>
                    <a href="auditoria_visor.php" class="px-3 py-1.5 bg-purple-600 hover:bg-purple-700 text-white font-bold text-xs rounded-lg transition shadow-sm flex items-center gap-1.5">
                        <i class="fa-solid fa-history"></i> Auditoría
                    </a>
                    <?php endif; ?>
                    <?php if (file_exists(__DIR__ . '/reporte_tareas_produccion.php')): ?>
                    <a href="reporte_tareas_produccion.php" target="_blank" class="px-3 py-1.5 bg-white text-slate-700 font-bold text-xs rounded-lg border border-slate-200 hover:bg-pink-50 hover:border-pink-300 transition shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-pink-500 inline-block mr-1"></span> Tareas Producción
                    </a>
                    <?php endif; ?>
                    <?php if (file_exists(__DIR__ . '/reporte_stock_disponible.php')): ?>
                    <a href="reporte_stock_disponible.php" target="_blank" class="px-3 py-1.5 bg-white text-slate-700 font-bold text-xs rounded-lg border border-slate-200 hover:bg-emerald-50 hover:border-emerald-300 transition shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 inline-block mr-1"></span> Stock Disponible
                    </a>
                    <?php endif; ?>
                    <?php if (file_exists(__DIR__ . '/reporte_stock_critico.php')): ?>
                    <a href="reporte_stock_critico.php" target="_blank" class="px-3 py-1.5 bg-white text-slate-700 font-bold text-xs rounded-lg border border-slate-200 hover:bg-amber-50 hover:border-amber-300 transition shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-amber-500 inline-block mr-1"></span> Stock Crítico
                    </a>
                    <?php endif; ?>
                    <?php if (file_exists(__DIR__ . '/reporte_stock_cero.php')): ?>
                    <a href="reporte_stock_cero.php" target="_blank" class="px-3 py-1.5 bg-white text-slate-700 font-bold text-xs rounded-lg border border-slate-200 hover:bg-red-50 hover:border-red-300 transition shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-red-600 inline-block mr-1"></span> Stock en 0
                    </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 py-8 space-y-8">
        
        <?php if (isset($_GET['exito']) || !empty($mensaje_flash)): ?>
            <div class="bg-emerald-100 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-2xl text-sm font-bold flex items-center gap-2 no-print">
                <i class="fa-solid fa-check-circle"></i> <?= !empty($mensaje_flash) ? $mensaje_flash : "Operación realizada con éxito." ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['error']) && $_GET['error'] !== ''): ?>
            <div class="bg-red-100 border border-red-200 text-red-800 px-4 py-3 rounded-2xl text-sm font-bold flex items-center gap-2 no-print">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <?= htmlspecialchars($_GET['error']) ?>
            </div>
        <?php endif; ?>

        <?php if ($rol_usuario === 'armador'): ?>
            <div class="bg-white p-8 rounded-3xl shadow-sm border border-slate-200 text-center max-w-2xl mx-auto mt-10 space-y-6">
                <div class="w-20 h-20 bg-pink-100 text-pink-600 rounded-full flex items-center justify-center text-4xl mx-auto">
                    <i class="fa-solid fa-hammer"></i>
                </div>
                <h2 class="text-2xl font-bold text-slate-800">Bienvenido, <?= htmlspecialchars($nombre_usuario) ?></h2>
                <p class="text-slate-500 text-sm">Tu cuenta está configurada para visualizar únicamente las tareas de producción y armado que tienes asignadas.</p>
                <?php if (file_exists(__DIR__ . '/asignar_produccion.php')): ?>
                    <a href="asignar_produccion.php" class="inline-block px-8 py-4 bg-gradient-to-r from-pink-500 to-purple-600 text-white font-bold rounded-xl shadow-lg transition hover:-translate-y-1">
                        Ir al Panel de Producción
                    </a>
                <?php else: ?>
                    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-xs">
                        <i class="fa-solid fa-triangle-exclamation"></i> El archivo <code>asignar_produccion.php</code> no está en el servidor todavía.
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- PESTAÑA 1: VENTAS -->
        <?php if (in_array($rol_usuario, ['superadmin', 'admin'])): ?>
        <div id="tab-content-ventas" class="tab-content grid grid-cols-1 lg:grid-cols-2 gap-8 pt-2 <?= $clase_tab_ventas ?>">
            <div class="space-y-6">
                <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200 h-fit no-print">
                    <h2 class="text-lg font-bold text-[#6a0973] mb-4"><i class="fa-solid fa-cart-shopping text-pink-600"></i> Registrar Pedido</h2>
                    <form action="procesar_venta.php" method="POST" class="space-y-4 text-sm">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <div>
                            <label class="block font-bold text-slate-700 text-xs mb-1">Seleccionar Cliente / Distribuidor *</label>
                            <select name="cliente_id" required class="w-full border border-slate-200 rounded-xl px-3 py-2 text-slate-800 focus:outline-none focus:ring-2 focus:ring-pink-500 bg-white">
                                <option value="">-- Selecciona un cliente registrado --</option>
                                <?php 
                                if ($resultado_clientes) {
                                    $resultado_clientes->data_seek(0);
                                    while ($c = $resultado_clientes->fetch_assoc()): 
                                    ?>
                                        <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['nombre_negocio']) ?> <?= !empty($c['contacto']) ? '('.htmlspecialchars($c['contacto']).')' : '' ?></option>
                                    <?php 
                                    endwhile; 
                                }
                                ?>
                            </select>
                        </div>
                        <div>
                            <div class="flex justify-between items-center mb-1">
                                <label class="block font-bold text-slate-700 text-xs">Selecciona las piezas (Precio estándar $300):</label>
                            </div>
                            <input type="text" id="buscador-modal-pedido" onkeyup="filtrarProductosPedido()" placeholder="🔍 Buscar por nombre, código de barras o interno..." class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs mb-2 focus:ring-2 focus:ring-pink-500 focus:outline-none bg-slate-50 font-medium">

                            <?php $res_sel = $conexion->query("SELECT id, nombre, codigo_interno, codigo_barras, cantidad_disponible, precio, img FROM productos WHERE deleted_at IS NULL ORDER BY nombre ASC"); ?>
                            <div id="lista-productos-pedido" class="max-h-[300px] overflow-y-auto space-y-2 pr-2 border border-slate-100 p-2 rounded-xl bg-slate-50">
                                <?php if ($res_sel): while($p = $res_sel->fetch_assoc()): 
                                    $texto_busqueda = strtolower($p['nombre'] . ' ' . ($p['codigo_interno'] ?? '') . ' ' . ($p['codigo_barras'] ?? ''));
                                ?>
                                    <div class="item-producto-pedido flex items-center justify-between bg-white p-2 rounded-lg border border-slate-200 text-xs gap-2" data-busqueda="<?= htmlspecialchars($texto_busqueda) ?>">
                                        <div class="flex items-center gap-2 flex-1">
                                            <img src="<?= htmlspecialchars($p['img']) ?>" class="w-8 h-8 object-cover rounded" onerror="this.style.display='none'">
                                            <div class="leading-tight">
                                                <span class="font-bold block text-slate-800"><?= htmlspecialchars($p['nombre']) ?></span>
                                                <span class="text-[10px] text-slate-400 block">Int: <?= htmlspecialchars($p['codigo_interno'] ?? 'N/D') ?> | Barres: <?= htmlspecialchars($p['codigo_barras'] ?? 'N/D') ?></span>
                                                <span class="<?= ($p['cantidad_disponible'] == 0) ? 'font-extrabold text-red-600' : 'text-slate-500' ?>">Stock: <strong><?= $p['cantidad_disponible'] ?></strong></span>
                                            </div>
                                        </div>
                                        <div class="w-14">
                                            <input type="number" name="cantidad_pedido[<?= $p['id'] ?>]" min="0" max="<?= $p['cantidad_disponible'] ?>" value="0" class="w-full text-center border rounded-md py-1 font-bold text-slate-800 text-sm focus:ring-1 focus:ring-pink-500">
                                        </div>
                                    </div>
                                <?php endwhile; endif; ?>
                            </div>
                        </div>
                        <button type="submit" onclick="return confirm('¿Confirmar pedido?');" class="w-full py-3 bg-gradient-to-r from-pink-500 to-purple-600 hover:from-pink-600 hover:to-purple-700 text-white font-bold rounded-xl shadow-md transition text-xs uppercase tracking-wider">
                            <i class="fa-solid fa-file-invoice-dollar"></i> Procesar Venta y Descontar Stock
                        </button>
                    </form>
                </div>

                <!-- REPORTE RESUMIDO -->
                <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200 print-container">
                    <div class="hidden print:flex items-center justify-between border-b-2 border-pink-600 pb-4 mb-4">
                        <div class="flex items-center gap-3">
                            <img src="https://www.pinatasbolita.com/Logo%20Pi%C3%B1atas%20Bolita_A.png" alt="Piñatas Bolita" class="w-14 h-14 object-contain">
                            <div>
                                <h2 class="text-xl font-black text-slate-900 tracking-wide">Piñatas Bolita</h2>
                                <p class="text-xs text-slate-500 font-semibold">Reporte General de Ventas con Subtotales y Totales</p>
                            </div>
                        </div>
                        <div class="text-right text-xs text-slate-500">
                            <p><strong>Emisión:</strong> <?= date('d/m/Y') ?></p>
                            <p><strong>Periodo:</strong> <?= !empty($filtro_fec_inicio)?$filtro_fec_inicio:'Inicio' ?> al <?= !empty($filtro_fec_fin)?$filtro_fec_fin:'Hoy' ?></p>
                        </div>
                    </div>

                    <div class="flex flex-col gap-3 mb-4 no-print">
                        <div class="flex justify-between items-center">
                            <h2 class="text-base font-bold text-[#6a0973]"><i class="fa-solid fa-file-lines text-pink-600"></i> Resumen de Ventas Filtrado</h2>
                            <div class="flex items-center gap-2">
                                <button onclick="window.print()" class="px-3 py-1.5 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-xl shadow-sm transition flex items-center gap-1.5" title="Imprimir o Guardar PDF">
                                    <i class="fa-solid fa-print"></i> Imprimir Reporte
                                </button>
                            </div>
                        </div>

                        <form method="GET" action="admin_inventario.php#reporte-ventas" class="bg-slate-50 p-3 rounded-xl border border-slate-200 grid grid-cols-1 sm:grid-cols-4 gap-2 text-xs">
                            <input type="hidden" name="orden" value="<?= htmlspecialchars($orden_reporte) ?>">
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Cliente:</label>
                                <select name="filtro_cliente" class="w-full border rounded-lg p-1.5 bg-white">
                                    <option value="">-- Todos los clientes --</option>
                                    <?php 
                                    if ($resultado_clientes) {
                                        $resultado_clientes->data_seek(0);
                                        while($cl = $resultado_clientes->fetch_assoc()): 
                                        ?>
                                            <option value="<?= $cl['id'] ?>" <?= ($filtro_cliente == $cl['id']) ? 'selected' : '' ?>><?= htmlspecialchars($cl['nombre_negocio']) ?></option>
                                        <?php 
                                        endwhile; 
                                    }
                                    ?>
                                </select>
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Desde:</label>
                                <input type="date" name="filtro_fec_inicio" value="<?= htmlspecialchars($filtro_fec_inicio) ?>" class="w-full border rounded-lg p-1.5 bg-white">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Hasta:</label>
                                <input type="date" name="filtro_fec_fin" value="<?= htmlspecialchars($filtro_fec_fin) ?>" class="w-full border rounded-lg p-1.5 bg-white">
                            </div>
                            <div class="flex items-end gap-1">
                                <button type="submit" class="flex-1 bg-pink-600 hover:bg-pink-700 text-white font-bold py-1.5 px-3 rounded-lg shadow-sm">Filtrar</button>
                                <a href="admin_inventario.php#reporte-ventas" class="bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold py-1.5 px-2.5 rounded-lg text-center" title="Limpiar filtros">✕</a>
                            </div>
                        </form>

                        <?php
                        $filtro_cliente_url = urlencode($filtro_cliente);
                        $filtro_fec_inicio_url = urlencode($filtro_fec_inicio);
                        $filtro_fec_fin_url = urlencode($filtro_fec_fin);
                        ?>
                        <div class="flex justify-between items-center pt-1">
                            <span class="text-[11px] text-slate-500 font-semibold">Opciones de Orden:</span>
                            <div class="flex items-center gap-1 bg-slate-100 p-1 rounded-xl text-xs font-bold">
                                <a href="admin_inventario.php?orden=fecha&filtro_cliente=<?= $filtro_cliente_url ?>&filtro_fec_inicio=<?= $filtro_fec_inicio_url ?>&filtro_fec_fin=<?= $filtro_fec_fin_url ?>#reporte-ventas" class="px-2.5 py-1 rounded-lg transition <?= ($orden_reporte === 'fecha') ? 'bg-pink-600 text-white shadow-sm' : 'text-slate-600 hover:bg-white' ?>">Fecha</a>
                                <a href="admin_inventario.php?orden=cliente&filtro_cliente=<?= $filtro_cliente_url ?>&filtro_fec_inicio=<?= $filtro_fec_inicio_url ?>&filtro_fec_fin=<?= $filtro_fec_fin_url ?>#reporte-ventas" class="px-2.5 py-1 rounded-lg transition <?= ($orden_reporte === 'cliente') ? 'bg-pink-600 text-white shadow-sm' : 'text-slate-600 hover:bg-white' ?>">Cliente</a>
                                <a href="admin_inventario.php?orden=folio&filtro_cliente=<?= $filtro_cliente_url ?>&filtro_fec_inicio=<?= $filtro_fec_inicio_url ?>&filtro_fec_fin=<?= $filtro_fec_fin_url ?>#reporte-ventas" class="px-2.5 py-1 rounded-lg transition <?= ($orden_reporte === 'folio') ? 'bg-pink-600 text-white shadow-sm' : 'text-slate-600 hover:bg-white' ?>">Folio</a>
                            </div>
                        </div>
                    </div>

                    <?php if ($aviso_limite_reporte): ?>
                        <div class="mb-3 bg-amber-50 border border-amber-200 text-amber-800 px-3 py-2 rounded-xl text-[11px] font-bold flex items-center gap-2">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                            Mostrando las primeras <?= $limite_reporte ?> ventas. Usa los filtros de <strong>Cliente</strong> o <strong>Fecha</strong> para acotar los resultados.
                        </div>
                    <?php endif; ?>

                    <div id="reporte-ventas" class="overflow-x-auto max-h-[350px] print:max-h-none overflow-y-auto pr-1">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50 print:bg-slate-100 border-b border-slate-200 text-slate-600">
                                    <th class="p-2.5">Cliente / Negocio</th>
                                    <th class="p-2.5">Folio</th>
                                    <th class="p-2.5 text-center">Piezas</th>
                                    <th class="p-2.5 text-right">Total</th>
                                    <th class="p-2.5 text-center">Fecha</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php 
                                $gran_total_piezas = 0;
                                $gran_total_monto = 0.00;
                                $gran_total_folios = 0;
                                $cliente_actual = null;
                                $subtotal_cliente_piezas = 0;
                                $subtotal_cliente_monto = 0.00;
                                if ($resultado_reporte_ventas && $resultado_reporte_ventas->num_rows > 0): 
                                    $todas_ventas = [];
                                    while($rep = $resultado_reporte_ventas->fetch_assoc()) {
                                        $todas_ventas[] = $rep;
                                    }

                                    foreach($todas_ventas as $index => $rep):
                                        $nombre_cli = $rep['nombre_cliente'] ?? 'Desconocido';
                                        $piezas_venta = intval($rep['total_piezas']);
                                        $monto_venta = floatval($rep['precio_de_venta']);

                                        if ($cliente_actual !== null && $cliente_actual !== $nombre_cli) {
                                ?>
                                            <tr class="bg-indigo-50/70 font-bold text-slate-800 border-t border-indigo-100">
                                                <td colspan="2" class="p-2.5 text-right text-indigo-900">Subtotal de <?= htmlspecialchars($cliente_actual) ?>:</td>
                                                <td class="p-2.5 text-center text-pink-600"><?= $subtotal_cliente_piezas ?> pzas</td>
                                                <td class="p-2.5 text-right text-emerald-700">$<?= 	formatoMoneda($subtotal_cliente_monto) ?></td>
                                                <td></td>
                                            </tr>
                                <?php
                                            $subtotal_cliente_piezas = 0;
                                            $subtotal_cliente_monto = 0.00;
                                        }

                                        $cliente_actual = $nombre_cli;
                                        $subtotal_cliente_piezas += $piezas_venta;
                                        $subtotal_cliente_monto += $monto_venta;

                                        $gran_total_piezas += $piezas_venta;
                                        $gran_total_monto += $monto_venta;
                                        $gran_total_folios++;
                                ?>
                                        <tr class="hover:bg-slate-50">
                                            <td class="p-2.5 font-bold text-slate-800"><?= htmlspecialchars($nombre_cli) ?></td>
                                            <td class="p-2.5 font-bold text-pink-600">
                                                <a href="imprimir_remision.php?folio=<?= urlencode($rep['folio_venta']) ?>" target="_blank" class="hover:underline" title="Ver Nota"><?= formatearFolio($rep['folio_venta']) ?></a>
                                            </td>
                                            <td class="p-2.5 text-center font-semibold"><?= $rep['total_piezas'] ?> pzas</td>
                                            <td class="p-2.5 text-right font-extrabold text-emerald-600">$<?= formatoMoneda($rep['precio_de_venta']) ?></td>
                                            <td class="p-2.5 text-center text-slate-500"><?= date('d/m/Y', strtotime($rep['fecha_venta'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>

                                    <tr class="bg-indigo-50/70 font-bold text-slate-800 border-t border-indigo-100">
                                        <td colspan="2" class="p-2.5 text-right text-indigo-900">Subtotal de <?= htmlspecialchars($cliente_actual) ?>:</td>
                                        <td class="p-2.5 text-center text-pink-600"><?= $subtotal_cliente_piezas ?> pzas</td>
                                        <td class="p-2.5 text-right text-emerald-700">$<?= number_format($subtotal_cliente_monto, 2) ?></td>
                                        <td></td>
                                    </tr>
                                    
                                    <tr class="bg-slate-200 border-t-2 border-slate-400 font-black text-slate-900">
                                        <td colspan="2" class="p-3 text-right uppercase tracking-wider text-slate-900">
                                            Gran Total General:
                                            <span class="block text-[10px] font-bold text-slate-600 mt-0.5 normal-case tracking-normal">
                                                <?= number_format($gran_total_folios) ?> folio<?= $gran_total_folios === 1 ? '' : 's' ?> registrado<?= $gran_total_folios === 1 ? '' : 's' ?>
                                            </span>
                                        </td>
                                        <td class="p-3 text-center text-pink-700"><?= $gran_total_piezas ?> pzas</td>
                                        <td class="p-3 text-right text-emerald-800">$<?= formatoMoneda($gran_total_monto) ?></td>
                                        <td></td>
                                    </tr>

                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" class="p-4 text-center text-slate-400">No hay ventas registradas para este filtro.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Historial de Ventas Detallado -->
            <div class="no-print space-y-6">

                <!-- PAGINACIÓN DEL HISTORIAL -->
                <?php if ($total_ventas > 0): ?>
                    <div class="bg-white px-5 py-3 rounded-2xl shadow-sm border border-slate-200 flex flex-col sm:flex-row justify-between items-center gap-3 text-xs">
                        <span class="text-slate-500 font-semibold">
                            <?php if ($total_paginas_ventas > 1): ?>
                                Historial — Página <?= $pagina_ventas ?> de <?= $total_paginas_ventas ?> 
                                (<?= number_format($total_ventas) ?> ventas en total)
                            <?php else: ?>
                                Historial — Mostrando <?= number_format($total_ventas) ?> venta<?= $total_ventas === 1 ? '' : 's' ?>
                            <?php endif; ?>
                        </span>
                        <?php if ($total_paginas_ventas > 1): ?>
                            <div class="flex items-center gap-1">
                                <?php if ($pagina_ventas > 1): ?>
                                    <a href="admin_inventario.php?pagina_ventas=<?= $pagina_ventas - 1 ?>" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg">← Anterior</a>
                                <?php else: ?>
                                    <span class="px-3 py-1.5 bg-slate-50 text-slate-300 font-bold rounded-lg cursor-not-allowed">← Anterior</span>
                                <?php endif; ?>

                                <?php 
                                $inicio_pag = max(1, $pagina_ventas - 2);
                                $fin_pag = min($total_paginas_ventas, $pagina_ventas + 2);
                                for ($i = $inicio_pag; $i <= $fin_pag; $i++): 
                                ?>
                                    <a href="admin_inventario.php?pagina_ventas=<?= $i ?>" class="px-3 py-1.5 rounded-lg font-bold <?= $i === $pagina_ventas ? 'bg-pink-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>"><?= $i ?></a>
                                <?php endfor; ?>

                                <?php if ($pagina_ventas < $total_paginas_ventas): ?>
                                    <a href="admin_inventario.php?pagina_ventas=<?= $pagina_ventas + 1 ?>" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg">Siguiente →</a>
                                <?php else: ?>
                                    <span class="px-3 py-1.5 bg-slate-50 text-slate-300 font-bold rounded-lg cursor-not-allowed">Siguiente →</span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 mb-4">
                        <h2 class="text-lg font-bold text-[#6a0973]"><i class="fa-solid fa-clock-rotate-left text-pink-600"></i> Historial Detallado de Ventas</h2>
                        <div class="w-full sm:w-72">
                            <input type="text" id="buscador-historial" onkeyup="filtrarHistorialDetallado()" placeholder="🔍 Buscar por folio o cliente..." class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs focus:ring-2 focus:ring-pink-500 focus:outline-none bg-slate-50 font-medium">
                        </div>
                    </div>
                    
                    <div id="contenedor-historial" class="space-y-6 max-h-[750px] overflow-y-auto pr-2">
                        <?php 
                        if($resultado_ventas) $resultado_ventas->data_seek(0);
                        if ($resultado_ventas): while ($v = $resultado_ventas->fetch_assoc()): 
                            $folio_formateado = formatearFolio($v['folio_venta']);
                            $nombre_cli = $v['nombre_cliente'] ?? 'Cliente Desconocido';
                        ?>
                            <div class="item-historial-venta bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden group" data-busqueda="<?= strtolower($folio_formateado . ' ' . $v['folio_venta'] . ' ' . $nombre_cli) ?>">
                                <div class="bg-slate-50 px-5 py-3 border-b border-slate-200 flex justify-between items-center gap-2">
                                    <div>
                                        <span class="text-[10px] text-slate-400 uppercase font-bold tracking-wider">Cliente</span>
                                        <div class="font-bold text-slate-800 text-sm"><?= htmlspecialchars($nombre_cli) ?></div>
                                    </div>
                                    <div class="text-right flex items-center gap-2">
                                        <div>
                                            <span class="text-[10px] text-slate-400 uppercase font-bold tracking-wider">Folio</span>
                                            <div class="font-bold text-pink-600 text-sm flex items-center gap-1.5 justify-end">
                                                <span><?= $folio_formateado ?></span>
                                                <a href="imprimir_remision.php?folio=<?= urlencode($v['folio_venta']) ?>" target="_blank" class="w-6 h-6 inline-flex items-center justify-center bg-white text-slate-600 hover:bg-slate-800 hover:text-white rounded border border-slate-300 shadow-sm transition" title="Imprimir Nota / Remisión">
                                                    <i class="fa-solid fa-print text-[10px]"></i>
                                                </a>
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-1.5 ml-2 border-l border-slate-200 pl-3">
                                            <button onclick="abrirModalAgregarProducto(<?= htmlspecialchars(json_encode($v['folio_venta']), ENT_QUOTES) ?>)" class="w-8 h-8 flex items-center justify-center bg-white text-indigo-600 hover:bg-indigo-600 hover:text-white rounded-lg border border-indigo-200 shadow-sm transition" title="Agregar producto">
                                                <i class="fa-solid fa-plus text-xs"></i>
                                            </button>
                                            <?php if ($rol_usuario === 'superadmin'): ?>
                                                <form method="POST" action="eliminar_folio.php" class="inline" onsubmit="return confirm('⚠️ ¿Estás seguro de eliminar el folio <?= htmlspecialchars($v['folio_venta'], ENT_QUOTES) ?>?');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                                    <input type="hidden" name="folio" value="<?= htmlspecialchars($v['folio_venta']) ?>">
                                                    <button type="submit" class="w-8 h-8 flex items-center justify-center bg-white text-red-500 hover:bg-red-600 hover:text-white rounded-lg border border-red-200 shadow-sm transition" title="Eliminar Folio">
                                                        <i class="fa-solid fa-trash text-xs"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left border-collapse text-xs">
                                        <thead>
                                            <tr class="border-b border-slate-100 text-slate-500">
                                                <th class="px-5 py-2">Producto</th>
                                                <th class="px-5 py-2 text-center">Cant.</th>
                                                <th class="px-5 py-2 text-right">Precio Unit.</th>
                                                <th class="px-5 py-2 text-right">Sub Total</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-50">
                                            <?php 
                                            $items_detalle = $detalles_por_folio[$v['folio_venta']] ?? [];
                                            foreach ($items_detalle as $item):
                                                $precio_unit = isset($item['precio_unitario']) && floatval($item['precio_unitario']) > 0 
                                                        ? floatval($item['precio_unitario']) 
                                                        : ($item['cantidad'] > 0 ? floatval($item['subtotal']) / intval($item['cantidad']) : 0);
                                            ?>
                                                <tr class="hover:bg-slate-50/50">
                                                    <td class="px-5 py-2 font-medium text-slate-700"><?= htmlspecialchars($item['nombre']) ?></td>
                                                    <td class="px-5 py-2 text-center font-bold text-pink-600">
                                                        <div class="inline-flex items-center gap-1.5 justify-center">
                                                            <span><?= $item['cantidad'] ?></span>
                                                            <button type="button" onclick="abrirModalModificarCantidad(<?= htmlspecialchars(json_encode($v['folio_venta']), ENT_QUOTES) ?>, <?= (int)$item['producto_id'] ?>, <?= htmlspecialchars(json_encode($item['nombre']), ENT_QUOTES) ?>, <?= (int)$item['cantidad'] ?>)" class="w-8 h-8 inline-flex items-center justify-center bg-blue-50 text-blue-600 hover:bg-blue-600 hover:text-white rounded-lg border border-blue-200 shadow-sm transition ml-2" title="Ajustar piezas">
                                                                <i class="fa-solid fa-pen text-xs"></i>
                                                            </button>
                                                        </div>
                                                    </td>
                                                    <td class="px-5 py-2 text-right text-slate-600 font-semibold">$<?= 	formatoMoneda($precio_unit) ?></td>
                                                    <td class="px-5 py-2 text-right font-bold text-slate-800">$<?= formatoMoneda($item['subtotal']) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="bg-slate-50 px-5 py-3 border-t border-slate-200 flex justify-between items-center">
                                    <span class="text-xs text-slate-500 font-bold"><?= $v['total_piezas'] ?> pzas</span>
                                    <div class="text-right flex items-center gap-3">
                                        <span class="font-extrabold text-emerald-600 text-base">$<?= formatoMoneda($v['precio_de_venta']) ?></span>
                                        <button onclick="abrirModalPrecioGlobal(<?= htmlspecialchars(json_encode($v['folio_venta']), ENT_QUOTES) ?>, <?= (float)$v['precio_de_venta'] ?>)" class="w-7 h-7 flex items-center justify-center bg-white text-emerald-600 hover:bg-emerald-600 hover:text-white rounded-lg border border-emerald-200 shadow-sm transition" title="Actualizar Precio Unitario del Folio">
                                            <i class="fa-solid fa-tags text-[10px]"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endwhile; endif; ?>
                    </div>
                </div>

                <!-- FOLIOS BORRADOS -->
                <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200 space-y-4">
                    <h2 class="text-base font-bold text-red-600 flex items-center gap-2">
                        <i class="fa-solid fa-trash-arrow-up"></i> Folios de Venta Borrados
                    </h2>
                    <div class="overflow-x-auto max-h-[400px] overflow-y-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-slate-600">
                                    <th class="p-2.5">Folio Eliminado</th>
                                    <th class="p-2.5">Cliente / Negocio</th>
                                    <th class="p-2.5 text-center">Piezas</th>
                                    <th class="p-2.5 text-right">Monto</th>
                                    <th class="p-2.5 text-center">Fecha Venta</th>
                                    <th class="p-2.5 text-red-600 text-center">Fecha Eliminación</th>
                                    <th class="p-2.5 text-slate-700 text-center">Eliminado por</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if ($resultado_borrados && $resultado_borrados->num_rows > 0): ?>
                                    <?php while ($b = $resultado_borrados->fetch_assoc()): ?>
                                        <tr class="hover:bg-slate-50">
                                            <td class="p-2.5 font-bold text-red-600"><?= formatearFolio($b['folio_venta']) ?></td>
                                            <td class="p-2.5 font-semibold text-slate-800"><?= htmlspecialchars($b['nombre_cliente'] ?? 'Desconocido') ?></td>
                                            <td class="p-2.5 text-center font-bold"><?= $b['total_piezas'] ?> pzas</td>
                                            <td class="p-2.5 text-right font-extrabold">$<?= formatoMoneda($b['precio_de_venta']) ?></td>
                                            <td class="p-2.5 text-center text-slate-600">
                                                <?= !empty($b['fecha_venta']) ? date('d/m/Y H:i', strtotime($b['fecha_venta'])) : '<span class="text-slate-300">—</span>' ?>
                                            </td>
                                            <td class="p-2.5 text-red-500 font-semibold text-center"><?= date('d/m/Y H:i', strtotime($b['fecha_eliminacion'])) ?></td>
                                            <td class="p-2.5 text-center">
                                                <?php if (!empty($b['nombre_usuario_borro'])): ?>
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-slate-100 text-slate-700 rounded-full font-bold text-[10px]">
                                                        <i class="fa-solid fa-user text-slate-500 text-[9px]"></i>
                                                        <?= htmlspecialchars($b['nombre_usuario_borro']) ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-slate-400 italic text-[10px]">Sistema / Desconocido</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="p-4 text-center text-slate-400">No hay registros de folios borrados.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="text-[10px] text-slate-400 italic border-t border-slate-100 pt-2">
                        Los registros anteriores al 19/09/2026 pueden no tener información de auditoría completa (fecha de venta y usuario que eliminó).
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- PESTAÑA 2: INVENTARIO -->
        <?php if (in_array($rol_usuario, ['superadmin', 'admin', 'inventario'])): ?>
        <div id="tab-content-inventario" class="tab-content <?= $clase_tab_inventario ?> grid grid-cols-1 lg:grid-cols-3 gap-8 pt-2">
            <div class="space-y-6 h-fit">
                <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
                    <h2 id="titulo-form" class="text-lg font-bold text-[#6a0973] mb-4"><i class="fa-solid fa-plus-circle text-pink-600"></i> Agregar o Actualizar Producto</h2>
                    <form action="guardar_producto.php" method="POST" class="space-y-3 text-sm">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="id" id="form-id">
                        <div>
                            <label class="block font-bold text-slate-700 text-xs mb-1">Nombre *</label>
                            <input type="text" name="nombre" id="form-nombre" required class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs">
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block font-bold text-slate-700 text-xs mb-1">Código de Barras</label>
                                <input type="text" name="codigo_barras" id="form-codigo-barras" placeholder="Ej. 750123456" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 text-xs mb-1">Código Interno</label>
                                <input type="text" name="codigo_interno" id="form-codigo-interno" placeholder="PB-00001" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs">
                            </div>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 text-xs mb-1">Código Comercial</label>
                            <input type="text" name="codigo_comercial" id="form-codigo-comercial" placeholder="Opcional" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 text-xs mb-1">URL o Ruta de la Imagen</label>
                            <input type="text" name="img" id="form-img" placeholder="Ej. imagenes/producto.jpg" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 text-xs mb-1">Descripción</label>
                            <textarea name="desc" id="form-desc" rows="2" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs">Piñata ideal para ti para tu fiesta o evento.</textarea>
                        </div>
                        <div class="border border-slate-200 rounded-xl p-3 bg-slate-50">
                            <label class="block font-bold text-slate-700 text-xs mb-2">Categorías</label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs" id="categorias-container">
                                <?php foreach($lista_categorias as $cat): ?>
                                    <label class="flex items-center space-x-2">
                                        <input type="checkbox" name="categorias[]" value="<?= $cat['id'] ?>" class="rounded border-slate-300 text-pink-500 category-checkbox">
                                        <span><?= htmlspecialchars($cat['nombre_categoria']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block font-bold text-slate-700 text-xs mb-1">Precio</label>
                                <input type="number" step="0.01" name="precio" id="form-precio" value="300.00" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 text-xs mb-1">Stock Actual</label>
                                <input type="number" name="cantidad_disponible" id="form-cantidad" value="0" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs">
                            </div>
                        </div>
                        <div class="pt-1 bg-pink-50/50 p-3 rounded-xl border border-pink-100">
                            <label class="flex items-center space-x-2 cursor-pointer">
                                <input type="checkbox" name="visible" id="form-visible" value="Sí" checked class="rounded border-slate-300 text-pink-500 w-4 h-4">
                                <span class="font-bold text-xs text-pink-900">Visible en la página web (Catálogo público)</span>
                            </label>
                        </div>
                        <div class="flex gap-2 pt-2">
                            <button type="submit" class="flex-1 py-3 bg-pink-500 hover:bg-pink-600 text-white font-bold rounded-xl text-xs uppercase">Guardar</button>
                            <button type="button" onclick="limpiarFormulario()" class="px-4 py-3 bg-slate-100 text-slate-600 font-bold rounded-xl text-xs">Cancelar</button>
                        </div>
                    </form>
                </div>
                <div class="bg-gradient-to-br from-purple-900 to-indigo-900 p-6 rounded-2xl shadow-sm text-white space-y-3">
                    <h3 class="font-bold text-sm flex items-center gap-2"><i class="fa-solid fa-bolt text-pink-400"></i> Formato Flash</h3>
                    <button onclick="abrirModalFlash()" class="w-full py-2.5 bg-pink-600 hover:bg-pink-700 text-white font-bold rounded-xl text-xs uppercase transition shadow-md">Abrir Formato</button>
                </div>
            </div>

            <div class="lg:col-span-2 bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-4">
                    <h2 class="text-lg font-bold text-[#6a0973]"><i class="fa-solid fa-boxes-stacked text-pink-600"></i> Inventario Actual</h2>
                    <div class="w-full sm:w-72">
                        <input type="text" id="buscador-inventario" onkeyup="filtrarInventario()" placeholder="🔍 Buscar producto, código..." class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs focus:ring-2 focus:ring-pink-500 focus:outline-none bg-slate-50">
                    </div>
                </div>

                <div class="overflow-x-auto max-h-[650px] overflow-y-auto">
                    <table id="tabla-inventario" class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600">
                                <th class="p-2">Img</th>
                                <th class="p-2">Producto / Códigos</th>
                                <th class="p-2">Precio</th>
                                <th class="p-2">Stock</th>
                                <th class="p-2 text-center">Web</th>
                                <th class="p-2">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php 
                            if($resultado_productos) $resultado_productos->data_seek(0);
                            if ($resultado_productos): while ($row = $resultado_productos->fetch_assoc()): 
                            ?>
                            <tr class="hover:bg-slate-50">
                                <td class="p-2"><img src="<?= htmlspecialchars($row['img']) ?>" class="w-10 h-10 object-cover rounded-lg border" onerror="this.style.display='none'"></td>
                                <td class="p-2">
                                    <span class="font-bold text-slate-900 block"><?= htmlspecialchars($row['nombre']) ?></span>
                                    <span class="text-[10px] text-slate-400 block">Int: <?= htmlspecialchars($row['codigo_interno'] ?? 'N/D') ?> | Barres: <?= htmlspecialchars($row['codigo_barras'] ?? 'N/D') ?></span>
                                </td>
                                <td class="p-2 font-bold text-slate-800">$<?= number_format($row['precio'], 2) ?></td>
                                <td class="p-2 font-bold">
                                    <span class="<?= $row['cantidad_disponible'] > 0 ? 'text-emerald-600' : 'text-red-600' ?>"><?= $row['cantidad_disponible'] ?> pzas</span>
                                </td>
                                <td class="p-2 text-center">
                                    <?php if((int)($row['visible'] ?? 1) === 1): ?>
                                        <span class="px-2 py-0.5 bg-emerald-100 text-emerald-700 rounded text-[10px] font-bold">Sí</span>
                                    <?php else: ?>
                                        <span class="px-2 py-0.5 bg-red-100 text-red-700 rounded text-[10px] font-bold">No</span>
                                    <?php endif; ?>
                                </td>
                                <td class="p-2 space-x-2">
                                    <button onclick='editarProducto(<?= json_encode($row, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-blue-600" title="Editar"><i class="fa-solid fa-pen-to-square"></i></button>
                                    <?php if ($rol_usuario === 'superadmin'): ?>
                                        <form method="POST" action="guardar_producto.php" class="inline" onsubmit="return confirm('¿Eliminar producto?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                            <input type="hidden" name="eliminar" value="<?= (int)$row['id'] ?>">
                                            <button type="submit" class="text-red-600" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- PESTAÑA 3: MATERIALES -->
        <?php if (in_array($rol_usuario, ['superadmin', 'admin', 'inventario'])): ?>
        <div id="tab-content-materiales" class="tab-content hidden grid grid-cols-1 lg:grid-cols-3 gap-8 pt-2">
            <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200 h-fit">
                <h2 id="titulo-form-material" class="text-lg font-bold text-[#6a0973] mb-4"><i class="fa-solid fa-plus-circle text-pink-600"></i> Registrar Material</h2>
                <form action="guardar_material.php" method="POST" class="space-y-4 text-sm">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="guardar_material" value="1">
                    <input type="hidden" name="id" id="mat-form-id">
                    
                    <div>
                        <div class="flex justify-between items-center mb-1">
                            <label class="block font-bold text-slate-700 text-xs">Clasificación / Categoría *</label>
                            <button type="button" onclick="abrirModalNuevaCategoria()" class="text-[11px] font-bold text-pink-600 hover:text-pink-700 flex items-center gap-1">
                                <i class="fa-solid fa-circle-plus"></i> Nueva Categoría
                            </button>
                        </div>
                        <select name="categoria_id" id="mat-form-categoria" required class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white text-xs">
                            <option value="">-- Selecciona categoría --</option>
                            <?php 
                            $res_cat = $conexion->query("SELECT * FROM categorias_materiales WHERE deleted_at IS NULL ORDER BY nombre ASC");
                            if($res_cat) {
                                while($cat = $res_cat->fetch_assoc()):
                            ?>
                                    <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['nombre']) ?></option>
                            <?php 
                                endwhile; 
                            }
                            ?>
                        </select>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Nombre del Material / Variante *</label>
                        <input type="text" name="nombre_material" id="mat-form-nombre" placeholder="Ej. Pintura Roja / Papel Kraft" required class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs">
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Nivel de Stock *</label>
                        <select name="nivel_stock" id="mat-form-stock" required class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white text-xs font-bold">
                            <option value="optimo" class="text-emerald-600">Óptimo</option>
                            <option value="medio" class="text-blue-600">Medio</option>
                            <option value="critico" class="text-amber-600">Crítico</option>
                            <option value="agotado" class="text-red-600">Agotado</option>
                        </select>
                    </div>

                    <div class="space-y-2 border border-slate-100 p-3 rounded-xl bg-slate-50">
                        <label class="flex items-center space-x-2 cursor-pointer">
                            <input type="checkbox" name="comprar" id="mat-form-comprar" value="1" class="rounded border-slate-300 text-pink-500 w-4 h-4">
                            <span class="font-bold text-xs text-slate-700">Indicar "Comprar"</span>
                        </label>
                        <label class="flex items-center space-x-2 cursor-pointer">
                            <input type="checkbox" name="urgente" id="mat-form-urgente" value="1" class="rounded border-slate-300 text-red-500 w-4 h-4">
                            <span class="font-bold text-xs text-red-600">⚠️ Enfatizar como URGENTE</span>
                        </label>
                    </div>

                    <div class="flex gap-2 pt-2">
                        <button type="submit" class="flex-1 py-3 bg-pink-500 hover:bg-pink-600 text-white font-bold rounded-xl text-xs uppercase shadow-sm">Guardar Material</button>
                        <button type="button" onclick="limpiarFormMaterial()" class="px-4 py-3 bg-slate-100 text-slate-600 font-bold rounded-xl text-xs">Cancelar</button>
                    </div>
                </form>
            </div>

            <div class="lg:col-span-2 bg-white p-6 rounded-2xl shadow-sm border border-slate-200 print-container">
                <div class="hidden print:flex items-center justify-between border-b-2 border-pink-600 pb-4 mb-4">
                    <div class="flex items-center gap-3">
                        <img src="https://www.pinatasbolita.com/Logo%20Pi%C3%B1atas%20Bolita_A.png" alt="Piñatas Bolita" class="w-14 h-14 object-contain">
                        <div>
                            <h2 class="text-xl font-black text-slate-900 tracking-wide">Piñatas Bolita</h2>
                            <p class="text-xs text-slate-500 font-semibold">Reporte de Control de Materiales de Producción</p>
                        </div>
                    </div>
                    <div class="text-right text-xs text-slate-500">
                        <p><strong>Emisión:</strong> <?= date('d/m/Y') ?></p>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 mb-4 no-print">
                    <h2 class="text-lg font-bold text-[#6a0973]"><i class="fa-solid fa-cubes-stacked text-pink-600"></i> Inventario de Materiales</h2>
                    <div class="flex items-center gap-2">
                        <input type="text" id="buscador-materiales" onkeyup="filtrarMateriales()" placeholder="🔍 Buscar material o categoría..." class="border border-slate-200 rounded-xl px-3 py-1.5 text-xs focus:ring-2 focus:ring-pink-500 focus:outline-none bg-slate-50 w-56">
                        <?php if (file_exists(__DIR__ . '/reporte_compras_urgentes.php')): ?>
                        <a href="reporte_compras_urgentes.php" target="_blank" class="px-3 py-1.5 bg-purple-600 hover:bg-purple-700 text-white font-bold text-xs rounded-xl transition shadow-sm flex items-center gap-1.5" title="Ver Compras y Urgencias">
                            <i class="fa-solid fa-file-invoice"></i> Compras y Urgencias
                        </a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="overflow-x-auto max-h-[600px] print:max-h-none overflow-y-auto">
                    <table id="tabla-materiales" class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50 print:bg-slate-100 border-b border-slate-200 text-slate-600">
                                <th class="p-2.5">Clasificación</th>
                                <th class="p-2.5">Material / Variante</th>
                                <th class="p-2.5 text-center">Nivel Stock</th>
                                <th class="p-2.5 text-center">Estatus Compra / Urgencia</th>
                                <th class="p-2.5 text-center no-print">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php 
                            $res_mat = $conexion->query("
                                SELECT m.*, c.nombre as nombre_categoria 
                                FROM inventario_materiales m 
                                JOIN categorias_materiales c ON m.categoria_id = c.id 
                                WHERE m.deleted_at IS NULL AND c.deleted_at IS NULL
                                ORDER BY c.nombre ASC, m.nombre_material ASC
                            ");
                            if ($res_mat && $res_mat->num_rows > 0):
                                while($mat = $res_mat->fetch_assoc()):
                                    $badge_stock_map = ['optimo'=>'bg-emerald-100 text-emerald-700','medio'=>'bg-blue-100 text-blue-700','critico'=>'bg-amber-100 text-amber-700','agotado'=>'bg-red-100 text-red-700'];
                                    $badge_stock = $badge_stock_map[$mat['nivel_stock']] ?? 'bg-slate-100 text-slate-700';
                            ?>
                                    <tr class="hover:bg-slate-50">
                                        <td class="p-2.5 font-bold text-slate-700"><?= htmlspecialchars($mat['nombre_categoria']) ?></td>
                                        <td class="p-2.5 font-bold text-slate-900"><?= htmlspecialchars($mat['nombre_material']) ?></td>
                                        <td class="p-2.5 text-center">
                                            <span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold uppercase <?= $badge_stock ?>">
                                                <?= ucfirst($mat['nivel_stock']) ?>
                                            </span>
                                        </td>
                                        <td class="p-2.5 text-center space-x-1">
                                            <?php if($mat['comprar'] == 1): ?>
                                                <span class="px-2 py-0.5 bg-purple-100 text-purple-700 rounded text-[10px] font-bold">Comprar</span>
                                            <?php endif; ?>
                                            <?php if($mat['urgente'] == 1): ?>
                                                <span class="px-2 py-0.5 bg-red-600 text-white rounded text-[10px] font-black animate-pulse">URGENTE</span>
                                            <?php endif; ?>
                                            <?php if($mat['comprar'] == 0 && $mat['urgente'] == 0): ?>
                                                <span class="text-slate-400 text-[10px]">Normal</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="p-2.5 text-center no-print space-x-2">
                                            <button onclick='editarMaterial(<?= json_encode($mat, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-blue-600 hover:text-blue-800" title="Editar"><i class="fa-solid fa-pen-to-square"></i></button>
                                            <?php if ($rol_usuario === 'superadmin'): ?>
                                                <form method="POST" action="guardar_material.php" class="inline" onsubmit="return confirm('¿Estás seguro de eliminar este material?');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                                    <input type="hidden" name="eliminar" value="<?= (int)$mat['id'] ?>">
                                                    <button type="submit" class="text-red-600 hover:text-red-800" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile;
                            else:
                            ?>
                                <tr>
                                    <td colspan="5" class="p-6 text-center text-slate-400">No hay materiales de producción registrados.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- PESTAÑA 4: CLIENTES -->
        <?php if (in_array($rol_usuario, ['superadmin', 'admin'])): ?>
        <div id="tab-content-clientes" class="tab-content hidden grid grid-cols-1 lg:grid-cols-3 gap-8 pt-2">
            <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200 h-fit">
                <h2 id="titulo-form-cliente" class="text-lg font-bold text-[#6a0973] mb-4"><i class="fa-solid fa-user-plus text-pink-600"></i> Registrar Cliente</h2>
                <form action="guardar_cliente.php" method="POST" class="space-y-3 text-sm">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="id_cliente" id="form-cliente-id">
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Nombre del Negocio *</label>
                        <input type="text" name="nombre_negocio" id="form-cliente-negocio" required class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Teléfono (10 dígitos) *</label>
                        <input type="tel" name="telefono" id="form-cliente-telefono" required maxlength="10" pattern="[0-9]{10}" placeholder="Ej. 5512345678" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs font-medium">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Persona de Contacto</label>
                        <input type="text" name="contacto" id="form-cliente-contacto" placeholder="Nombre del responsable" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Dirección</label>
                        <textarea name="direccion" id="form-cliente-direccion" rows="2" placeholder="Calle, número, colonia, ciudad..." class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs"></textarea>
                    </div>
                    <div class="flex gap-2 pt-2">
                        <button type="submit" class="flex-1 py-3 bg-purple-600 hover:bg-purple-700 text-white font-bold rounded-xl text-xs uppercase shadow-sm">Guardar</button>
                        <button type="button" onclick="limpiarFormularioCliente()" class="px-4 py-3 bg-slate-100 text-slate-600 font-bold rounded-xl text-xs">Cancelar</button>
                    </div>
                </form>
            </div>
            
            <div class="lg:col-span-2 bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
                <div class="flex justify-between items-center mb-4 border-b pb-3">
                    <h2 class="text-lg font-bold text-[#6a0973]"><i class="fa-solid fa-address-book text-pink-600"></i> Detalle de Clientes</h2>
                    <span class="bg-purple-100 text-purple-700 text-xs font-extrabold px-3 py-1 rounded-full">
                        Total de Clientes: <?= $total_clientes_num ?>
                    </span>
                </div>

                <div class="space-y-2 max-h-[550px] overflow-y-auto pr-2">
                    <?php 
                    if ($resultado_tabla_clientes) {
                        $resultado_tabla_clientes->data_seek(0);
                        while ($cli = $resultado_tabla_clientes->fetch_assoc()): 
                        ?>
                            <div class="border border-slate-200 rounded-xl overflow-hidden bg-white shadow-sm">
                                <div class="bg-slate-50 px-4 py-2.5 flex justify-between items-center">
                                    <div>
                                        <span class="font-bold text-slate-900 text-xs"><?= htmlspecialchars($cli['nombre_negocio']) ?></span>
                                        <span class="text-[11px] text-slate-500 block">Tel: <?= htmlspecialchars($cli['telefono'] ?? 'N/D') ?> | Contacto: <strong><?= htmlspecialchars($cli['contacto'] ?? 'N/D') ?></strong></span>
                                    </div>
                                    <div class="flex gap-2">
                                        <button onclick='editarCliente(<?= json_encode($cli, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="px-2.5 py-1 bg-white text-blue-600 hover:bg-blue-600 hover:text-white rounded-lg border border-blue-200 text-[11px] font-bold shadow-sm transition"><i class="fa-solid fa-pen"></i> Editar</button>
                                    </div>
                                </div>
                            </div>
                        <?php endwhile; 
                    } ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- PESTAÑA 5: EMPLEADOS -->
        <?php if ($rol_usuario === 'superadmin'): ?>
        <div id="tab-content-empleados" class="tab-content hidden grid grid-cols-1 lg:grid-cols-3 gap-8 pt-2">
            <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200 h-fit">
                <h2 id="titulo-form-empleado" class="text-lg font-bold text-[#6a0973] mb-4"><i class="fa-solid fa-id-badge text-pink-600"></i> Registrar Empleado</h2>
                <form action="guardar_empleado.php" method="POST" class="space-y-3 text-xs">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="id_empleado" id="form-empleado-id">
                    
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Nombre(s) *</label>
                            <input type="text" name="nombre" id="form-emp-nombre" required class="w-full border border-slate-200 rounded-xl px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Ap. Paterno *</label>
                            <input type="text" name="apellido_paterno" id="form-emp-appaterno" required class="w-full border border-slate-200 rounded-xl px-3 py-2">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Ap. Materno</label>
                            <input type="text" name="apellido_materno" id="form-emp-apmaterno" class="w-full border border-slate-200 rounded-xl px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Fecha Nacimiento</label>
                            <input type="date" name="fecha_nacimiento" id="form-emp-fnac" class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Fecha Ingreso</label>
                            <input type="date" name="fecha_ingreso" id="form-emp-fingreso" class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Fecha Salida</label>
                            <input type="date" name="fecha_salida" id="form-emp-fsalida" class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Posición Inicial</label>
                            <input type="text" name="posicion_inicial" id="form-emp-posini" placeholder="Ej. Armador" class="w-full border border-slate-200 rounded-xl px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Posición Actual</label>
                            <input type="text" name="posicion_actual" id="form-emp-posact" placeholder="Ej. Supervisor" class="w-full border border-slate-200 rounded-xl px-3 py-2">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Salario ($)</label>
                            <input type="number" step="0.01" name="salario" id="form-emp-salario" value="0.00" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-bold text-emerald-700">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">No. Seguro Social</label>
                            <input type="text" name="numero_seguro" id="form-emp-nss" placeholder="NSS" class="w-full border border-slate-200 rounded-xl px-3 py-2">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">RFC</label>
                            <input type="text" name="rfc" id="form-emp-rfc" placeholder="RFC" class="w-full border border-slate-200 rounded-xl px-3 py-2 uppercase">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">CURP</label>
                            <input type="text" name="curp" id="form-emp-curp" placeholder="CURP" class="w-full border border-slate-200 rounded-xl px-3 py-2 uppercase">
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Documentos Soporte (URL o Enlace)</label>
                        <input type="text" name="documentos_soporte" id="form-emp-docs" placeholder="Link de archivos / carpeta" class="w-full border border-slate-200 rounded-xl px-3 py-2">
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Comentarios</label>
                        <textarea name="comentarios" id="form-emp-comentarios" rows="2" placeholder="Notas adicionales..." class="w-full border border-slate-200 rounded-xl px-3 py-2"></textarea>
                    </div>

                    <div class="flex gap-2 pt-2">
                        <button type="submit" class="flex-1 py-3 bg-pink-600 hover:bg-pink-700 text-white font-bold rounded-xl uppercase">Guardar Empleado</button>
                        <button type="button" onclick="limpiarFormularioEmpleado()" class="px-4 py-3 bg-slate-100 font-bold rounded-xl">Cancelar</button>
                    </div>
                </form>
            </div>

            <div class="lg:col-span-2 bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
                <div class="flex justify-between items-center mb-4 border-b pb-3">
                    <h2 class="text-lg font-bold text-[#6a0973]"><i class="fa-solid fa-id-badge text-pink-600"></i> Directorio de Empleados</h2>
                    <span class="bg-pink-100 text-pink-700 text-xs font-extrabold px-3 py-1 rounded-full">
                        Total Empleados: <?= $resultado_empleados ? $resultado_empleados->num_rows : 0 ?>
                    </span>
                </div>

                <div class="overflow-x-auto max-h-[600px] overflow-y-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600">
                                <th class="p-2.5">Nombre Completo</th>
                                <th class="p-2.5">Posición Actual</th>
                                <th class="p-2.5 text-center">Ingreso</th>
                                <th class="p-2.5 text-right">Salario</th>
                                <th class="p-2.5 text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if ($resultado_empleados && $resultado_empleados->num_rows > 0): ?>
                                <?php while ($emp = $resultado_empleados->fetch_assoc()): ?>
                                    <tr class="hover:bg-slate-50">
                                        <td class="p-2.5 font-bold text-slate-900">
                                            <?= htmlspecialchars($emp['apellido_paterno'] . ' ' . $emp['apellido_materno'] . ', ' . $emp['nombre']) ?>
                                            <span class="block text-[10px] text-slate-400 font-normal">RFC: <?= htmlspecialchars($emp['rfc'] ?: 'N/D') ?></span>
                                        </td>
                                        <td class="p-2.5 font-semibold text-purple-700"><?= htmlspecialchars($emp['posicion_actual'] ?: 'N/D') ?></td>
                                        <td class="p-2.5 text-center text-slate-600"><?= $emp['fecha_ingreso'] ? date('d/m/Y', strtotime($emp['fecha_ingreso'])) : 'N/D' ?></td>
                                        <td class="p-2.5 text-right font-extrabold text-emerald-600">$<?= number_format($emp['salario'], 2) ?></td>
                                        <td class="p-2.5 text-center space-x-2">
                                            <button onclick='editarEmpleado(<?= json_encode($emp, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-blue-600 hover:text-blue-800" title="Editar"><i class="fa-solid fa-pen-to-square"></i></button>
                                            <form method="POST" action="guardar_empleado.php" class="inline" onsubmit="return confirm('¿Estás seguro de eliminar este empleado?');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                                <input type="hidden" name="eliminar" value="<?= (int)$emp['id'] ?>">
                                                <button type="submit" class="text-red-600 hover:text-red-800" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="p-6 text-center text-slate-400">No hay empleados registrados.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- PESTAÑA 6: USUARIOS -->
        <?php if ($rol_usuario === 'superadmin'): ?>
        <div id="tab-content-usuarios" class="tab-content hidden grid grid-cols-1 lg:grid-cols-3 gap-8 pt-2">
            <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200 h-fit">
                <h2 id="titulo-form-usuario" class="text-lg font-bold text-[#6a0973] mb-4"><i class="fa-solid fa-user-plus text-pink-600"></i> Registrar Usuario</h2>
                <form action="guardar_usuario.php" method="POST" class="space-y-4 text-sm" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="id_usuario" id="form-usuario-id">
                    <input type="text" style="display:none" autocomplete="false">
                    <input type="password" style="display:none" autocomplete="false">

                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Nombre Completo *</label>
                        <input type="text" name="nombre" id="form-usuario-nombre" required class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Correo Electrónico (Login) *</label>
                        <input type="email" name="email" id="form-usuario-email" required autocomplete="new-password" class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Contraseña</label>
                        <input type="password" name="password" id="form-usuario-password" autocomplete="new-password" placeholder="Dejar en blanco para no cambiarla" class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-700 text-xs mb-1">Permisos / Rol</label>
                            <select name="rol" id="form-usuario-rol" required class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white focus:outline-none">
                                <option value="armador">Armador (Básico)</option>
                                <option value="inventario">Inventario</option>
                                <option value="admin">Administrador</option>
                                <option value="superadmin">Superadmin</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 text-xs mb-1">Estatus</label>
                            <select name="activo" id="form-usuario-activo" required class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white focus:outline-none">
                                <option value="1">Activo</option>
                                <option value="0">Suspendido</option>
                            </select>
                        </div>
                    </div>
                    <div class="flex gap-2 pt-2">
                        <button type="submit" class="flex-1 py-3 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl text-xs uppercase shadow-sm">Guardar</button>
                        <button type="button" onclick="limpiarFormularioUsuario()" class="px-4 py-3 bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold rounded-xl text-xs">Cancelar</button>
                    </div>
                </form>
            </div>
            
            <div class="lg:col-span-2 bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
                <h2 class="text-lg font-bold text-[#6a0973] mb-4"><i class="fa-solid fa-users text-pink-600"></i> Usuarios del Sistema</h2>
                <div class="overflow-x-auto max-h-[550px] overflow-y-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600">
                                <th class="p-3">Nombre</th>
                                <th class="p-3">Email de Acceso</th>
                                <th class="p-3 text-center">Rol</th>
                                <th class="p-3 text-center">Estatus</th>
                                <th class="p-3 text-center">Modificar</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if ($resultado_usuarios): while ($usr = $resultado_usuarios->fetch_assoc()): ?>
                            <tr class="hover:bg-slate-50">
                                <td class="p-3 font-bold text-slate-800"><?= htmlspecialchars($usr['nombre']) ?></td>
                                <td class="p-3 text-slate-600"><?= htmlspecialchars($usr['email']) ?></td>
                                <td class="p-3 text-center">
                                    <span class="px-2 py-1 bg-slate-100 rounded text-[10px] font-bold uppercase border border-slate-200 text-slate-600">
                                        <?= $usr['rol'] ?>
                                    </span>
                                </td>
                                <td class="p-3 text-center">
                                    <?php if($usr['activo'] == 1): ?>
                                        <span class="px-2 py-1 bg-emerald-100 text-emerald-700 rounded text-[10px] font-bold uppercase">Activo</span>
                                    <?php else: ?>
                                        <span class="px-2 py-1 bg-red-100 text-red-700 rounded text-[10px] font-bold uppercase">Suspendido</span>
                                    <?php endif; ?>
                                </td>
                                <td class="p-3 text-center">
                                    <button onclick='editarUsuario(<?= json_encode($usr, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="w-8 h-8 inline-flex items-center justify-center bg-white text-blue-600 hover:bg-blue-600 hover:text-white rounded-lg border border-blue-200 shadow-sm transition" title="Editar Usuario">
                                        <i class="fa-solid fa-pen text-[10px]"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

    </main>

    <!-- MODALES -->
    <div id="modal-nueva-categoria" class="fixed inset-0 bg-slate-900/60 items-center justify-center p-4 z-50 hidden">
        <div class="bg-white rounded-2xl p-6 max-w-sm w-full shadow-2xl space-y-4">
            <div class="flex justify-between items-center border-b pb-3">
                <h3 class="text-sm font-bold text-[#6a0973]"><i class="fa-solid fa-circle-plus text-pink-600"></i> Nueva Categoría</h3>
                <button onclick="cerrarModalNuevaCategoria()" class="text-slate-400 font-bold"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form action="admin_inventario.php#materiales" method="POST" class="space-y-3 text-xs">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="registrar_categoria_material" value="1">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nombre de la Categoría</label>
                    <input type="text" name="nombre_categoria_material" required placeholder="Nombre de categoría" class="w-full border border-slate-300 rounded-xl px-3 py-2 font-medium">
                </div>
                <div class="flex gap-2 pt-2">
                    <button type="submit" class="flex-1 py-2.5 bg-pink-600 hover:bg-pink-700 text-white font-bold rounded-xl uppercase">Registrar</button>
                    <button type="button" onclick="cerrarModalNuevaCategoria()" class="px-4 py-2.5 bg-slate-100 font-bold rounded-xl">Cancelar</button>
                </div>
            </form>
        </div>
    </div>

    <div id="modal-flash" class="fixed inset-0 bg-slate-900/60 items-center justify-center p-4 z-50 hidden">
        <div class="bg-white rounded-2xl p-6 max-w-2xl w-full shadow-2xl space-y-4 max-h-[90vh] flex flex-col">
            <div class="flex justify-between items-center border-b pb-3">
                <h3 class="text-base font-bold text-[#6a0973]"><i class="fa-solid fa-bolt text-pink-600"></i> Actualización Flash</h3>
                <button onclick="cerrarModalFlash()" class="text-slate-400 font-bold"><i class="fa-solid fa-xmark"></i></button>
            </div>

            <!-- NUEVO: Buscador de productos -->
            <div class="flex items-center gap-3">
                <div class="relative flex-1">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400 pointer-events-none">
                        <i class="fa-solid fa-magnifying-glass text-xs"></i>
                    </span>
                    <input type="text" id="buscador-flash" oninput="filtrarFlash()" placeholder="Buscar por nombre, código interno o código de barras..." class="w-full pl-9 pr-9 py-2 border border-slate-200 rounded-xl text-xs bg-slate-50 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    <button type="button" onclick="limpiarBuscadorFlash()" id="btn-limpiar-flash" class="hidden absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-slate-700">
                        <i class="fa-solid fa-circle-xmark text-xs"></i>
                    </button>
                </div>
                <span id="contador-flash" class="text-[11px] font-bold text-slate-500 whitespace-nowrap shrink-0"></span>
            </div>

            <form action="admin_inventario.php" method="POST" class="space-y-4 flex-1 flex flex-col overflow-hidden">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="actualizar_masivo_flash" value="1">
                <div class="overflow-y-auto flex-1 max-h-[400px]">
                    <table class="w-full text-left border-collapse text-xs">
                        <tbody class="divide-y divide-slate-100">
                            <?php 
                            $res_flash = $conexion->query("SELECT id, nombre, codigo_interno, codigo_barras, cantidad_disponible FROM productos WHERE deleted_at IS NULL ORDER BY nombre ASC");
                            if ($res_flash) {
                                while ($f = $res_flash->fetch_assoc()): 
                                    $texto_busqueda_flash = strtolower($f['nombre'] . ' ' . ($f['codigo_interno'] ?? '') . ' ' . ($f['codigo_barras'] ?? ''));
                                ?>
                                <tr class="item-flash hover:bg-slate-50" data-busqueda="<?= htmlspecialchars($texto_busqueda_flash) ?>">
                                    <td class="p-2 font-bold text-slate-900">
                                        <?= htmlspecialchars($f['nombre']) ?>
                                        <?php if (!empty($f['codigo_interno']) || !empty($f['codigo_barras'])): ?>
                                            <span class="block text-[10px] text-slate-400 font-normal">
                                                <?= !empty($f['codigo_interno']) ? 'Int: '.htmlspecialchars($f['codigo_interno']) : '' ?>
                                                <?= (!empty($f['codigo_interno']) && !empty($f['codigo_barras'])) ? ' | ' : '' ?>
                                                <?= !empty($f['codigo_barras']) ? 'Barras: '.htmlspecialchars($f['codigo_barras']) : '' ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-2 text-right">
                                        <input type="number" name="stocks[<?= $f['id'] ?>]" min="0" value="<?= $f['cantidad_disponible'] ?>" class="w-24 text-center border-2 border-slate-300 rounded-xl py-1 font-bold text-pink-600">
                                    </td>
                                </tr>
                            <?php 
                                endwhile; 
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
                <div class="flex gap-2 pt-2 border-t">
                    <button type="submit" class="flex-1 py-3 bg-pink-600 text-white font-bold rounded-xl text-xs shadow-md">Guardar Todo</button>
                    <button type="button" onclick="cerrarModalFlash()" class="px-5 py-3 bg-slate-100 font-bold rounded-xl text-xs">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
    
    <div id="modal-modificar-cantidad" class="fixed inset-0 bg-slate-900/50 items-center justify-center p-4 z-50 hidden">
        <div class="bg-white rounded-2xl p-6 max-w-md w-full shadow-xl space-y-4">
            <h3 class="text-base font-bold text-[#6a0973]"><i class="fa-solid fa-pen-to-square"></i> Ajustar Piezas</h3>
            <form action="modificar_producto_folio.php" method="POST" class="space-y-3 text-xs">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="folio_modificar" id="input-folio-cantidad">
                <input type="hidden" name="producto_modificar" id="input-producto-cantidad">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nueva Cantidad Final</label>
                    <input type="number" name="nueva_cantidad" id="input-nueva-cantidad" min="0" required class="w-full border border-slate-300 rounded-xl px-3 py-2 font-bold text-center text-lg text-blue-700">
                </div>
                <div class="flex gap-2 pt-4">
                    <button type="submit" class="flex-1 py-3 bg-blue-600 text-white font-bold rounded-xl uppercase">Guardar Cambios</button>
                    <button type="button" onclick="cerrarModalModificarCantidad()" class="px-5 py-3 bg-slate-100 font-bold rounded-xl">Cancelar</button>
                </div>
            </form>
        </div>
    </div>

    <div id="modal-agregar-producto" class="fixed inset-0 bg-slate-900/50 items-center justify-center p-4 z-50 hidden">
        <div class="bg-white rounded-2xl p-6 max-w-md w-full shadow-xl space-y-4">
            <h3 class="text-base font-bold text-[#6a0973]"><i class="fa-solid fa-plus text-pink-600"></i> Agregar Producto a Folio</h3>
            <form action="agregar_producto_folio.php" method="POST" class="space-y-3 text-xs">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="folio" id="input-folio-agregar">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Seleccionar Producto</label>
                    <select name="producto_id" required class="w-full border border-slate-300 rounded-xl px-3 py-2 bg-white">
                        <option value="">-- Elige un producto --</option>
                        <?php 
                        $res_prod_modal = $conexion->query("SELECT id, nombre, cantidad_disponible FROM productos WHERE deleted_at IS NULL ORDER BY nombre ASC");
                        if ($res_prod_modal) {
                            while($pm = $res_prod_modal->fetch_assoc()):
                            ?>
                                <option value="<?= $pm['id'] ?>"><?= htmlspecialchars($pm['nombre']) ?> (Stock: <?= $pm['cantidad_disponible'] ?>)</option>
                            <?php 
                            endwhile; 
                        }
                        ?>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Cantidad</label>
                    <input type="number" name="cantidad" min="1" value="1" required class="w-full border border-slate-300 rounded-xl px-3 py-2 font-bold text-center">
                </div>
                <div class="flex gap-2 pt-2">
                    <button type="submit" class="flex-1 py-2.5 bg-pink-600 text-white font-bold rounded-xl uppercase">Agregar</button>
                    <button type="button" onclick="cerrarModalAgregarProducto()" class="px-4 py-2.5 bg-slate-100 font-bold rounded-xl">Cancelar</button>
                </div>
            </form>
        </div>
    </div>

    <div id="modal-precio-global" class="fixed inset-0 bg-slate-900/50 items-center justify-center p-4 z-50 hidden">
        <div class="bg-white rounded-2xl p-6 max-w-md w-full shadow-xl space-y-4">
            <h3 class="text-base font-bold text-[#6a0973]"><i class="fa-solid fa-tags text-emerald-600"></i> Actualizar Precio Unitario del Folio</h3>
            <form action="actualizar_precio_venta.php" method="POST" class="space-y-3 text-xs">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="folio" id="input-folio-precio">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nuevo Precio Unitario ($)</label>
                    <input type="number" step="0.01" name="nuevo_precio" id="input-nuevo-precio" required class="w-full border border-slate-300 rounded-xl px-3 py-2 font-bold text-center text-lg text-emerald-700">
                </div>
                <div class="flex gap-2 pt-4">
                    <button type="submit" class="flex-1 py-3 bg-emerald-600 text-white font-bold rounded-xl uppercase">Guardar y Recalcular Total</button>
                    <button type="button" onclick="cerrarModalPrecioGlobal()" class="px-5 py-3 bg-slate-100 font-bold rounded-xl">Cancelar</button>
                </div>
            </form>
        </div>
    </div>

    <!-- SCRIPTS -->
    <script>
        const rolUsuario = "<?= $rol_usuario ?>";
        
        function cambiarTab(tabName) {
            document.querySelectorAll('.tab-content').forEach(el => el.classList.add('hidden'));
            document.querySelectorAll('button[id^="btn-tab-"]').forEach(btn => {
                btn.className = "px-4 py-2 bg-white text-slate-700 hover:bg-slate-100 font-bold text-xs rounded-xl border border-slate-200 transition flex items-center gap-2";
            });
            
            const content = document.getElementById('tab-content-' + tabName);
            const btn = document.getElementById('btn-tab-' + tabName);
            
            if(content) content.classList.remove('hidden');
            if(btn) btn.className = "px-4 py-2 bg-pink-600 text-white font-bold text-xs rounded-xl shadow-sm transition flex items-center gap-2";

            localStorage.setItem('activeTab', tabName);
        }

        function filtrarProductosPedido() {
            const input = document.getElementById('buscador-modal-pedido').value.toLowerCase();
            const items = document.querySelectorAll('#lista-productos-pedido .item-producto-pedido');
            items.forEach(item => {
                const busqueda = item.getAttribute('data-busqueda') || '';
                item.style.display = busqueda.includes(input) ? '' : 'none';
            });
        }

        function filtrarInventario() {
            const input = document.getElementById('buscador-inventario').value.toLowerCase();
            const filas = document.querySelectorAll('#tabla-inventario tbody tr');
            filas.forEach(fila => {
                fila.style.display = fila.textContent.toLowerCase().includes(input) ? '' : 'none';
            });
        }

        function filtrarMateriales() {
            const input = document.getElementById('buscador-materiales').value.toLowerCase();
            const filas = document.querySelectorAll('#tabla-materiales tbody tr');
            filas.forEach(fila => {
                fila.style.display = fila.textContent.toLowerCase().includes(input) ? '' : 'none';
            });
        }

        function filtrarHistorialDetallado() {
            const input = document.getElementById('buscador-historial').value.toLowerCase();
            const tarjetas = document.querySelectorAll('.item-historial-venta');
            tarjetas.forEach(card => {
                const data = card.getAttribute('data-busqueda') || '';
                card.style.display = data.includes(input) ? '' : 'none';
            });
        }

        window.addEventListener('DOMContentLoaded', () => {
            if (rolUsuario === 'armador') return;
            const activeTab = localStorage.getItem('activeTab');
            const tabInicial = document.querySelector('.tab-content:not(.hidden)');
            
            if (activeTab && document.getElementById('btn-tab-' + activeTab)) {
                cambiarTab(activeTab);
            } else if (tabInicial) {
                const idTab = tabInicial.id.replace('tab-content-', '');
                const btn = document.getElementById('btn-tab-' + idTab);
                if (btn) {
                    btn.className = "px-4 py-2 bg-pink-600 text-white font-bold text-xs rounded-xl shadow-sm transition flex items-center gap-2";
                }
            }
        });

        // Funciones Usuarios
        function editarUsuario(usr) {
            cambiarTab('usuarios');
            document.getElementById('titulo-form-usuario').innerHTML = '<i class="fa-solid fa-user-pen text-pink-600"></i> Editar Usuario ID: ' + usr.id;
            document.getElementById('form-usuario-id').value = usr.id;
            document.getElementById('form-usuario-nombre').value = usr.nombre;
            document.getElementById('form-usuario-email').value = usr.email;
            document.getElementById('form-usuario-password').value = '';
            document.getElementById('form-usuario-password').placeholder = 'Dejar en blanco para mantener la actual';
            document.getElementById('form-usuario-rol').value = usr.rol;
            document.getElementById('form-usuario-activo').value = usr.activo;
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function limpiarFormularioUsuario() {
            document.getElementById('titulo-form-usuario').innerHTML = '<i class="fa-solid fa-user-plus text-pink-600"></i> Registrar Usuario';
            document.getElementById('form-usuario-id').value = '';
            document.getElementById('form-usuario-password').placeholder = 'Dejar en blanco para no cambiarla';
            document.querySelector('form[action="guardar_usuario.php"]').reset();
        }

        // Funciones Empleados
        function editarEmpleado(emp) {
            cambiarTab('empleados');
            document.getElementById('titulo-form-empleado').innerHTML = '<i class="fa-solid fa-user-pen text-pink-600"></i> Editar Empleado ID: ' + emp.id;
            document.getElementById('form-empleado-id').value = emp.id;
            document.getElementById('form-emp-nombre').value = emp.nombre || '';
            document.getElementById('form-emp-appaterno').value = emp.apellido_paterno || '';
            document.getElementById('form-emp-apmaterno').value = emp.apellido_materno || '';
            document.getElementById('form-emp-fnac').value = emp.fecha_nacimiento || '';
            document.getElementById('form-emp-fingreso').value = emp.fecha_ingreso || '';
            document.getElementById('form-emp-fsalida').value = emp.fecha_salida || '';
            document.getElementById('form-emp-posini').value = emp.posicion_inicial || '';
            document.getElementById('form-emp-posact').value = emp.posicion_actual || '';
            document.getElementById('form-emp-salario').value = emp.salario || '0.00';
            document.getElementById('form-emp-nss').value = emp.numero_seguro || '';
            document.getElementById('form-emp-rfc').value = emp.rfc || '';
            document.getElementById('form-emp-curp').value = emp.curp || '';
            document.getElementById('form-emp-docs').value = emp.documentos_soporte || '';
            document.getElementById('form-emp-comentarios').value = emp.comentarios || '';
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function limpiarFormularioEmpleado() {
            document.getElementById('titulo-form-empleado').innerHTML = '<i class="fa-solid fa-id-badge text-pink-600"></i> Registrar Empleado';
            document.getElementById('form-empleado-id').value = '';
            document.querySelector('form[action="guardar_empleado.php"]').reset();
        }

        // Funciones Clientes
        function editarCliente(cli) {
            cambiarTab('clientes');
            document.getElementById('titulo-form-cliente').innerHTML = '<i class="fa-solid fa-user-pen text-pink-600"></i> Editar Cliente ID: ' + cli.id;
            document.getElementById('form-cliente-id').value = cli.id;
            document.getElementById('form-cliente-negocio').value = cli.nombre_negocio;
            document.getElementById('form-cliente-telefono').value = cli.telefono || '';
            document.getElementById('form-cliente-contacto').value = cli.contacto || '';
            document.getElementById('form-cliente-direccion').value = cli.direccion || '';
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function limpiarFormularioCliente() {
            document.getElementById('titulo-form-cliente').innerHTML = '<i class="fa-solid fa-user-plus text-pink-600"></i> Registrar Cliente';
            document.getElementById('form-cliente-id').value = '';
            document.querySelector('form[action="guardar_cliente.php"]').reset();
        }

        // Funciones Productos
        function editarProducto(prod) {
            cambiarTab('inventario');
            document.getElementById('titulo-form').innerHTML = '<i class="fa-solid fa-pen-to-square text-pink-600"></i> Editar Producto ID: ' + prod.id;
            document.getElementById('form-id').value = prod.id;
            document.getElementById('form-nombre').value = prod.nombre;
            document.getElementById('form-codigo-barras').value = prod.codigo_barras || '';
            document.getElementById('form-codigo-interno').value = prod.codigo_interno || '';
            document.getElementById('form-codigo-comercial').value = prod.codigo_comercial || '';
            document.getElementById('form-img').value = prod.img || '';
            document.getElementById('form-desc').value = prod.desc || 'Piñata ideal para ti para tu fiesta o evento.';
            document.getElementById('form-precio').value = prod.precio;
            document.getElementById('form-cantidad').value = prod.cantidad_disponible;
            document.getElementById('form-visible').checked = (parseInt(prod.visible) === 1);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function limpiarFormulario() {
            document.getElementById('titulo-form').innerHTML = '<i class="fa-solid fa-plus-circle text-pink-600"></i> Agregar o Actualizar Producto';
            document.getElementById('form-id').value = '';
            document.getElementById('form-img').value = '';
            document.getElementById('form-desc').value = 'Piñata ideal para ti para tu fiesta o evento.';
            document.getElementById('form-visible').checked = true;
            document.querySelector('form[action="guardar_producto.php"]').reset();
            document.querySelectorAll('.category-checkbox').forEach(cb => cb.checked = false);
        }

        // Funciones Materiales
        function editarMaterial(mat) {
            cambiarTab('materiales');
            document.getElementById('titulo-form-material').innerHTML = '<i class="fa-solid fa-pen-to-square text-pink-600"></i> Editar Material ID: ' + mat.id;
            document.getElementById('mat-form-id').value = mat.id;
            document.getElementById('mat-form-categoria').value = mat.categoria_id;
            document.getElementById('mat-form-nombre').value = mat.nombre_material;
            document.getElementById('mat-form-stock').value = mat.nivel_stock;
            document.getElementById('mat-form-comprar').checked = (mat.comprar == 1);
            document.getElementById('mat-form-urgente').checked = (mat.urgente == 1);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function limpiarFormMaterial() {
            document.getElementById('titulo-form-material').innerHTML = '<i class="fa-solid fa-plus-circle text-pink-600"></i> Registrar Material';
            document.getElementById('mat-form-id').value = '';
            document.getElementById('mat-form-categoria').value = '';
            document.getElementById('mat-form-nombre').value = '';
            document.getElementById('mat-form-stock').value = 'optimo';
            document.getElementById('mat-form-comprar').checked = false;
            document.getElementById('mat-form-urgente').checked = false;
        }

        function abrirModalNuevaCategoria() {
            document.getElementById('modal-nueva-categoria').classList.remove('hidden');
            document.getElementById('modal-nueva-categoria').classList.add('flex');
        }
        function cerrarModalNuevaCategoria() {
            document.getElementById('modal-nueva-categoria').classList.add('hidden');
            document.getElementById('modal-nueva-categoria').classList.remove('flex');
        }

        function abrirModalFlash() {
            document.getElementById('modal-flash').classList.remove('hidden');
            document.getElementById('modal-flash').classList.add('flex');
            limpiarBuscadorFlash();
            // Poner el foco en el buscador (con un pequeño delay por la transición del modal)
            setTimeout(() => {
                const inp = document.getElementById('buscador-flash');
                if (inp) inp.focus();
            }, 100);
        }

        function cerrarModalFlash() {
            document.getElementById('modal-flash').classList.add('hidden');
            document.getElementById('modal-flash').classList.remove('flex');
            limpiarBuscadorFlash();
        }

        function filtrarFlash() {
            const input = document.getElementById('buscador-flash');
            if (!input) return;

            const termino = input.value.toLowerCase().trim();
            const filas = document.querySelectorAll('#modal-flash .item-flash');
            const btnLimpiar = document.getElementById('btn-limpiar-flash');
            const contador = document.getElementById('contador-flash');
            let visibles = 0;

            filas.forEach(fila => {
                const busqueda = fila.getAttribute('data-busqueda') || '';
                const coincide = termino === '' || busqueda.includes(termino);
                fila.style.display = coincide ? '' : 'none';
                if (coincide) visibles++;
            });

            // Mostrar/ocultar botón limpiar
            if (termino === '') {
                btnLimpiar.classList.add('hidden');
                contador.textContent = '';
            } else {
                btnLimpiar.classList.remove('hidden');
                contador.textContent = visibles + ' de ' + filas.length;
            }
        }

        function limpiarBuscadorFlash() {
            const input = document.getElementById('buscador-flash');
            if (input) input.value = '';
            filtrarFlash();
        }
        function abrirModalModificarCantidad(folio, idProducto, nombreProducto, cantidadActual) {
            document.getElementById('input-folio-cantidad').value = folio;
            document.getElementById('input-producto-cantidad').value = idProducto;
            document.getElementById('input-nueva-cantidad').value = cantidadActual;
            document.getElementById('modal-modificar-cantidad').classList.remove('hidden');
            document.getElementById('modal-modificar-cantidad').classList.add('flex');
        }
        function cerrarModalModificarCantidad() {
            document.getElementById('modal-modificar-cantidad').classList.add('hidden');
            document.getElementById('modal-modificar-cantidad').classList.remove('flex');
        }

        function abrirModalAgregarProducto(folio) {
            document.getElementById('input-folio-agregar').value = folio;
            document.getElementById('modal-agregar-producto').classList.remove('hidden');
            document.getElementById('modal-agregar-producto').classList.add('flex');
        }
        function cerrarModalAgregarProducto() {
            document.getElementById('modal-agregar-producto').classList.add('hidden');
            document.getElementById('modal-agregar-producto').classList.remove('flex');
        }
        function abrirModalPrecioGlobal(folio, precioActual) {
            document.getElementById('input-folio-precio').value = folio;
            document.getElementById('input-nuevo-precio').value = '';
            document.getElementById('modal-precio-global').classList.remove('hidden');
            document.getElementById('modal-precio-global').classList.add('flex');
        }
        function cerrarModalPrecioGlobal() {
            document.getElementById('modal-precio-global').classList.add('hidden');
            document.getElementById('modal-precio-global').classList.remove('flex');
        }

        // ============================================================
        // FIX LECTOR DE CÓDIGOS DE BARRAS
        // Los lectores envían Enter al final. Interceptarlo para que
        // no dispare el submit del formulario. Bonus: si tras escanear
        // queda 1 solo resultado en el Flash, mover el foco a su input
        // de cantidad para escribir la cantidad directamente.
        // ============================================================
        ['buscador-flash', 'buscador-inventario', 'buscador-modal-pedido', 'buscador-materiales', 'buscador-historial']
            .forEach(id => {
                const el = document.getElementById(id);
                if (!el) return;
                el.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();

                        // Solo en el modal Flash: si hay 1 resultado visible,
                        // pasar el foco a su input de cantidad
                        if (id === 'buscador-flash') {
                            const visibles = Array.from(document.querySelectorAll('#modal-flash .item-flash'))
                                .filter(f => f.style.display !== 'none');
                            if (visibles.length === 1) {
                                const inputCantidad = visibles[0].querySelector('input[type="number"]');
                                if (inputCantidad) {
                                    inputCantidad.focus();
                                    inputCantidad.select();
                                }
                            }
                        }
                    }
                });
            });

    </script>
</body>
</html>
<?php $conexion->close(); ?>