<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: login_admin.php");
    exit();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$rol_usuario = strtolower($_SESSION['admin_rol'] ?? 'armador');
$nombre_usuario = $_SESSION['admin_nombre'] ?? 'Usuario';
$usuario_id_sesion = intval($_SESSION['admin_id'] ?? 0);

require_once 'conexion.php';
require_once 'auditoria.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

function validarCsrf(): bool {
    return isset($_POST['csrf_token'], $_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}

$mensaje_flash = '';

// ============================================================
// PROCESAR NUEVA ASIGNACIÓN
// ============================================================
if ($rol_usuario !== 'armador' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['asignar_produccion'])) {
    if (!validarCsrf()) { http_response_code(403); die('Token CSRF inválido o expirado.'); }

    $usuario_id  = intval($_POST['usuario_id'] ?? 0);
    $producto_id = intval($_POST['producto_id'] ?? 0);
    $cantidad    = intval($_POST['cantidad'] ?? 0);
    $prioridad   = trim($_POST['prioridad'] ?? 'Normal');

    if ($usuario_id > 0 && $producto_id > 0 && $cantidad > 0) {
        $stmt_ins = $conexion->prepare("
            INSERT INTO produccion_asignaciones 
                (usuario_id, producto_id, cantidad, prioridad, estatus, fecha_asignacion) 
            VALUES (?, ?, ?, ?, 'Pendiente', NOW())
        ");
        $stmt_ins->bind_param("iiis", $usuario_id, $producto_id, $cantidad, $prioridad);
        $stmt_ins->execute();
        $nueva_asignacion_id = $stmt_ins->insert_id;
        $stmt_ins->close();

        // AUDITORÍA
        registrar_auditoria($conexion, 'produccion_asignaciones', $nueva_asignacion_id, 'INSERT', null, [
            'usuario_id'  => $usuario_id,
            'producto_id' => $producto_id,
            'cantidad'    => $cantidad,
            'prioridad'   => $prioridad,
            'estatus'     => 'Pendiente',
        ]);

        $mensaje_flash = "¡Asignación de producción registrada con éxito!";
    } else {
        $mensaje_flash = "Por favor completa todos los campos requeridos correctamente.";
    }
}

// ============================================================
// PROCESAR CAMBIO DE ESTATUS
// ============================================================
if ($rol_usuario !== 'armador' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['actualizar_estatus'])) {
    if (!validarCsrf()) { http_response_code(403); die('Token CSRF inválido o expirado.'); }

    $asig_id       = intval($_POST['asignacion_id'] ?? 0);
    $nuevo_estatus = trim($_POST['nuevo_estatus'] ?? 'Pendiente');

    if ($asig_id > 0) {
        $conexion->begin_transaction();
        try {
            $stmt_check = $conexion->prepare("SELECT producto_id, cantidad, estatus FROM produccion_asignaciones WHERE id = ? FOR UPDATE");
            $stmt_check->bind_param("i", $asig_id);
            $stmt_check->execute();
            $row_tarea = $stmt_check->get_result()->fetch_assoc();
            $stmt_check->close();

            if (!$row_tarea) {
                $conexion->rollback();
                $mensaje_flash = "⚠️ La asignación no existe.";
            } else {
                $prod_id          = intval($row_tarea['producto_id']);
                $cant_producir    = intval($row_tarea['cantidad']);
                $estatus_anterior = strtolower($row_tarea['estatus']);

            if ($estatus_anterior === 'completado') {
                $conexion->rollback();
                $mensaje_flash = "⚠️ Esta producción ya fue completada y no se puede modificar su estatus.";
            } else {
                if (strtolower($nuevo_estatus) === 'completado') {
                    $stmt_up = $conexion->prepare("UPDATE produccion_asignaciones SET estatus = ?, fecha_fin = NOW() WHERE id = ?");
                } else {
                    $stmt_up = $conexion->prepare("UPDATE produccion_asignaciones SET estatus = ?, fecha_fin = NULL WHERE id = ?");
                }
                $stmt_up->bind_param("si", $nuevo_estatus, $asig_id);
                $stmt_up->execute();
                $stmt_up->close();

                if (strtolower($nuevo_estatus) === 'completado') {
                    $stmt_stock = $conexion->prepare("UPDATE productos SET cantidad_disponible = cantidad_disponible + ? WHERE id = ?");
                    $stmt_stock->bind_param("ii", $cant_producir, $prod_id);
                    $stmt_stock->execute();
                    $stmt_stock->close();
                    $mensaje_flash = "¡Estatus completado, fecha registrada y $cant_producir piezas sumadas al inventario con éxito!";
                } else {
                    $mensaje_flash = "¡Estatus actualizado correctamente!";
                }

                // AUDITORÍA
                registrar_auditoria($conexion, 'produccion_asignaciones', $asig_id, 'UPDATE',
                    ['estatus' => $row_tarea['estatus']],
                    [
                        'estatus' => $nuevo_estatus,
                        'piezas_sumar_al_stock' => strtolower($nuevo_estatus) === 'completado' ? $cant_producir : 0
                    ]
                );

                $conexion->commit();
            }
            }
        } catch (Exception $e) {
            $conexion->rollback();
            error_log('Error al actualizar estatus: ' . $e->getMessage());
            $mensaje_flash = "Error al actualizar el estatus.";
        }
    }
}

// ============================================================
// PROCESAR MODIFICACIÓN
// ============================================================
if ($rol_usuario !== 'armador' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['modificar_asignacion'])) {
    if (!validarCsrf()) { http_response_code(403); die('Token CSRF inválido o expirado.'); }

    $asig_id          = intval($_POST['asignacion_id'] ?? 0);
    $nuevo_usuario_id = intval($_POST['nuevo_usuario_id'] ?? 0);
    $nueva_cantidad   = intval($_POST['nueva_cantidad'] ?? 0);

    if ($asig_id > 0 && $nuevo_usuario_id > 0 && $nueva_cantidad > 0) {
        $stmt_ck = $conexion->prepare("SELECT estatus FROM produccion_asignaciones WHERE id = ?");
        $stmt_ck->bind_param("i", $asig_id);
        $stmt_ck->execute();
        $row_ck = $stmt_ck->get_result()->fetch_assoc();
        $stmt_ck->close();

        if ($row_ck && strtolower($row_ck['estatus']) === 'completado') {
            $mensaje_flash = "⚠️ No se puede modificar una asignación ya completada.";
        } else {
            // Capturar datos antes
            $stmt_antes = $conexion->prepare("SELECT usuario_id, cantidad FROM produccion_asignaciones WHERE id = ?");
            $stmt_antes->bind_param("i", $asig_id);
            $stmt_antes->execute();
            $datos_antes = $stmt_antes->get_result()->fetch_assoc();
            $stmt_antes->close();

            $stmt_mod = $conexion->prepare("UPDATE produccion_asignaciones SET usuario_id = ?, cantidad = ? WHERE id = ?");
            $stmt_mod->bind_param("iii", $nuevo_usuario_id, $nueva_cantidad, $asig_id);
            $stmt_mod->execute();
            $stmt_mod->close();

            // AUDITORÍA
            registrar_auditoria($conexion, 'produccion_asignaciones', $asig_id, 'UPDATE',
                $datos_antes,
                ['usuario_id' => $nuevo_usuario_id, 'cantidad' => $nueva_cantidad]
            );

            $mensaje_flash = "¡Asignación modificada con éxito!";
        }
    }
}

// ============================================================
// PROCESAR ELIMINACIÓN
// ============================================================
if ($rol_usuario !== 'armador' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_asignacion'])) {
    if (!validarCsrf()) { http_response_code(403); die('Token CSRF inválido o expirado.'); }

    $del_id = intval($_POST['eliminar_asignacion']);
    if ($del_id > 0) {
        // Capturar antes de eliminar
        $stmt_antes = $conexion->prepare("SELECT usuario_id, producto_id, cantidad, prioridad, estatus FROM produccion_asignaciones WHERE id = ?");
        $stmt_antes->bind_param("i", $del_id);
        $stmt_antes->execute();
        $datos_antes = $stmt_antes->get_result()->fetch_assoc();
        $stmt_antes->close();

        if ($datos_antes) {
            $stmt_del = $conexion->prepare("DELETE FROM produccion_asignaciones WHERE id = ?");
            $stmt_del->bind_param("i", $del_id);
            $stmt_del->execute();
            $stmt_del->close();

            // AUDITORÍA
            registrar_auditoria($conexion, 'produccion_asignaciones', $del_id, 'DELETE', $datos_antes, null);

            $mensaje_flash = "¡Registro eliminado totalmente de la base de datos!";
        }
    }
}

// ============================================================
// CONSULTAS
// ============================================================
$filtro_fec_inicio = $_GET['fec_inicio'] ?? '';
$filtro_fec_fin    = $_GET['fec_fin'] ?? '';

$armadores          = $conexion->query("SELECT id, nombre as usuario FROM usuarios WHERE LOWER(rol) = 'armador' AND deleted_at IS NULL ORDER BY nombre ASC");
$productos_catalogo = $conexion->query("SELECT id, nombre, cantidad_disponible FROM productos WHERE deleted_at IS NULL ORDER BY nombre ASC");
$productos_cero     = $conexion->query("SELECT id, nombre, cantidad_disponible FROM productos WHERE cantidad_disponible = 0 AND deleted_at IS NULL ORDER BY nombre ASC");
$productos_critico  = $conexion->query("SELECT id, nombre, cantidad_disponible FROM productos WHERE cantidad_disponible BETWEEN 1 AND 3 AND deleted_at IS NULL ORDER BY cantidad_disponible ASC, nombre ASC");

if ($rol_usuario === 'armador') {
    $sql = "
        SELECT pa.*, p.nombre AS nombre_producto, u.nombre AS nombre_armador 
        FROM produccion_asignaciones pa 
        JOIN productos p ON pa.producto_id = p.id 
        JOIN usuarios u ON pa.usuario_id = u.id 
        WHERE pa.usuario_id = ?
    ";
    $params = [$usuario_id_sesion];
    $types = "i";

    if (!empty($filtro_fec_inicio)) { $sql .= " AND DATE(pa.fecha_asignacion) >= ?"; $params[] = $filtro_fec_inicio; $types .= "s"; }
    if (!empty($filtro_fec_fin))    { $sql .= " AND DATE(pa.fecha_asignacion) <= ?"; $params[] = $filtro_fec_fin;    $types .= "s"; }

    $sql .= " ORDER BY FIELD(pa.estatus, 'Pendiente', 'Completado') ASC, p.nombre ASC";

    $stmt_asig = $conexion->prepare($sql);
    $stmt_asig->bind_param($types, ...$params);
    $stmt_asig->execute();
    $asignaciones = $stmt_asig->get_result();
} else {
    $sql = "
        SELECT pa.*, p.nombre AS nombre_producto, u.nombre AS nombre_armador 
        FROM produccion_asignaciones pa 
        JOIN productos p ON pa.producto_id = p.id 
        JOIN usuarios u ON pa.usuario_id = u.id 
        WHERE 1=1
    ";
    $params = [];
    $types = "";

    if (!empty($filtro_fec_inicio)) { $sql .= " AND DATE(pa.fecha_asignacion) >= ?"; $params[] = $filtro_fec_inicio; $types .= "s"; }
    if (!empty($filtro_fec_fin))    { $sql .= " AND DATE(pa.fecha_asignacion) <= ?"; $params[] = $filtro_fec_fin;    $types .= "s"; }

    $sql .= " ORDER BY u.nombre ASC, FIELD(pa.estatus, 'Pendiente', 'Completado') ASC, p.nombre ASC";

    if (!empty($params)) {
        $stmt_asig = $conexion->prepare($sql);
        $stmt_asig->bind_param($types, ...$params);
        $stmt_asig->execute();
        $asignaciones = $stmt_asig->get_result();
        $stmt_asig->close();
    } else {
        $asignaciones = $conexion->query($sql);
    }
}

// ============================================================
// AGRUPAR ASIGNACIONES POR ARMADOR
// Cada armador tiene sus pendientes y sus completados separados.
// ============================================================
$grupos_armadores = [];
$gran_total = [
    'modelos_comp' => 0, 'pzas_comp' => 0,
    'modelos_pend' => 0, 'pzas_pend' => 0,
];

if ($asignaciones && $asignaciones->num_rows > 0) {
    while ($row = $asignaciones->fetch_assoc()) {
        $nombre = $row['nombre_armador'];
        if (!isset($grupos_armadores[$nombre])) {
            $grupos_armadores[$nombre] = ['pendientes' => [], 'completados' => []];
        }
        $es_comp = (strtolower($row['estatus']) === 'completado');
        if ($es_comp) {
            $grupos_armadores[$nombre]['completados'][] = $row;
            $gran_total['modelos_comp']++;
            $gran_total['pzas_comp'] += intval($row['cantidad']);
        } else {
            $grupos_armadores[$nombre]['pendientes'][] = $row;
            $gran_total['modelos_pend']++;
            $gran_total['pzas_pend'] += intval($row['cantidad']);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Producción | Piñatas Bolita</title>
    <link rel="stylesheet" href="css/tailwind.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Poppins', sans-serif; background: #f8fafc; }
        @media print {
            @page { 
                size: letter; 
                margin: 8mm 6mm; 
            }
            
            /* Reset total de html/body */
            html, body {
                background: white !important;
                font-size: 10px !important;
                color: #0f172a;
                margin: 0 !important;
                padding: 0 !important;
                height: auto !important;
                min-height: 0 !important;
            }
            
            /* Ocultar todo lo que no se imprime */
            header, .no-print, .no-print * { 
                display: none !important; 
            }
            
            /* Mostrar el encabezado de impresión */
            .print\:block {
                display: block !important;
            }
            
            /* ═══════════════════════════════════════════════════════ */
            /* RESETEO DE TODA LA ESTRUCTURA WEB PARA IMPRESIÓN       */
            /* Elimina paddings, margins, gaps y space-y             */
            /* ═══════════════════════════════════════════════════════ */
            
            main {
                display: block !important;
                padding: 0 !important;
                margin: 0 !important;
                max-width: 100% !important;
                width: 100% !important;
            }
            
            /* Anular "space-y-8" del main */
            main > * {
                margin-top: 0 !important;
                margin-bottom: 0 !important;
            }
            main > * + * {
                margin-top: 0 !important;
            }
            
            /* Anular el grid de 3 columnas → block */
            main .grid {
                display: block !important;
                grid-template-columns: none !important;
                gap: 0 !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            
            /* Anular col-span y anchos de grid */
            main .grid > * {
                grid-column: auto !important;
                width: 100% !important;
                max-width: 100% !important;
            }
            
            /* Anular space-y-4 y space-y-6 de contenedores internos */
            .space-y-4 > * + * {
                margin-top: 4px !important;
            }
            .space-y-6 > * + * {
                margin-top: 6px !important;
            }
            .space-y-3 > * + * {
                margin-top: 0 !important;
            }
            
            /* Anular paddings de contenedores blancos (los del header del buscador) */
            .bg-white.p-6 {
                padding: 0 !important;
                background: transparent !important;
                border: none !important;
                box-shadow: none !important;
            }
            
            /* El título de la sección "Tareas de Producción Asignadas" */
            .bg-white.p-6 h2 {
                font-size: 12px !important;
                color: #0f172a !important;
                padding-bottom: 3px !important;
                border-bottom: 1px solid #cbd5e1 !important;
                margin-bottom: 4px !important;
            }
            
            /* ═══════════════════════════════════════════════════════ */
            /* CARDS POR ARMADOR                                       */
            /* ═══════════════════════════════════════════════════════ */
            
            .card-armador {
                page-break-inside: auto !important;
                break-inside: auto !important;
                box-shadow: none !important;
                border: 1px solid #94a3b8 !important;
                margin-bottom: 6px !important;
                border-radius: 4px !important;
                overflow: hidden !important;
            }
            
            /* Header de la card: gradiente conservado */
            .card-armador > div:first-child {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                padding: 5px 10px !important;
                page-break-after: avoid !important;
                break-after: avoid !important;
            }
            .card-armador > div:first-child h3 {
                font-size: 11px !important;
            }
            .card-armador > div:first-child span {
                font-size: 9px !important;
                padding: 1px 6px !important;
            }
            
            /* Secciones internas (pendientes / completados) */
            .seccion-tareas {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
            
            /* Header de cada sección */
            .seccion-tareas > div:first-child {
                padding: 3px 10px !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .seccion-tareas > div:first-child span {
                font-size: 9px !important;
            }
            
            /* Footer de cada sección (subtotales) */
            .seccion-tareas > div:last-child {
                padding: 2px 10px !important;
            }
            .seccion-tareas > div:last-child span {
                font-size: 9px !important;
            }
            
            /* ═══════════════════════════════════════════════════════ */
            /* TABLAS                                                  */
            /* ═══════════════════════════════════════════════════════ */
            
            table {
                width: 100% !important;
                border-collapse: collapse !important;
            }
            
            th, td {
                padding: 2px 8px !important;
                font-size: 9.5px !important;
                line-height: 1.3 !important;
            }
            
            thead tr {
                background: #f1f5f9 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            th {
                font-size: 8.5px !important;
                text-transform: uppercase;
                letter-spacing: 0.3px;
            }
            
            .item-tarea {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
            
            /* Badges de prioridad en las filas */
            .item-tarea span[class*="rounded"] {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                padding: 1px 5px !important;
                font-size: 8px !important;
            }
            
            /* ═══════════════════════════════════════════════════════ */
            /* GRAN TOTAL                                              */
            /* ═══════════════════════════════════════════════════════ */
            
            .fila-gran-total {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
                margin-top: 6px !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .fila-gran-total h3 {
                font-size: 11px !important;
                padding: 4px 10px !important;
            }
            .fila-gran-total .text-2xl {
                font-size: 16px !important;
            }
            .fila-gran-total .p-5 {
                padding: 8px !important;
            }
        }
    </style>
</head>
<body class="text-slate-800">
    
    <header class="bg-white shadow-sm border-b border-slate-200 sticky top-0 z-50 no-print">
        <div class="max-w-7xl mx-auto px-4 py-3 flex justify-between items-center">
            <div class="flex items-center gap-3">
                <h1 class="text-xl font-black text-transparent bg-clip-text bg-gradient-to-r from-pink-600 to-purple-600 flex items-center gap-2">
                    <i class="fa-solid fa-hammer text-pink-600"></i> Piñatas Bolita - <?= ($rol_usuario === 'armador') ? 'Consulta de Fabricación (' . htmlspecialchars($nombre_usuario) . ')' : 'Producción' ?>
                </h1>
            </div>
            <div class="flex items-center gap-4">
                <a href="<?= ($rol_usuario === 'armador') ? 'logout.php' : 'admin_inventario.php' ?>" class="text-sm font-bold text-slate-600 hover:text-pink-600 transition flex items-center gap-1.5">
                    <i class="fa-solid fa-<?= ($rol_usuario === 'armador') ? 'right-from-bracket' : 'arrow-left' ?>"></i> <?= ($rol_usuario === 'armador') ? 'Cerrar Sesión' : 'Volver al Panel' ?>
                </a>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 py-8 space-y-8">
        
        <!-- ENCABEZADO DE IMPRESIÓN (solo visible al imprimir) -->
        <div class="hidden print:block mb-2 pb-1 border-b border-slate-300">
            <div class="flex items-center justify-between gap-4">
                <!-- Logo + Nombre empresa -->
                <div class="flex items-center gap-2">
                    <img src="https://www.pinatasbolita.com/Logo%20Pi%C3%B1atas%20Bolita_A.png" alt="Piñatas Bolita" class="w-10 h-10 object-contain">
                    <div class="leading-tight">
                        <h1 class="text-[13px] font-black text-slate-900 tracking-wide">Piñatas Bolita</h1>
                        <p class="text-[9px] text-slate-500 font-semibold">www.pinatasbolita.com</p>
                    </div>
                </div>

                <!-- Título del reporte -->
                <div class="text-center flex-1">
                    <h2 class="text-[13px] font-black text-pink-700 uppercase tracking-wider">Reporte de Producción</h2>
                    <p class="text-[9px] text-slate-600 font-semibold">Tareas asignadas por armador</p>
                    <?php if ($rol_usuario === 'armador'): ?>
                        <p class="text-[9px] text-slate-500">Armador: <strong><?= htmlspecialchars($nombre_usuario) ?></strong></p>
                    <?php endif; ?>
                </div>

                <!-- Periodo + Emisión -->
                <div class="text-right text-[9px] text-slate-500 leading-tight">
                    <p><strong class="text-slate-700">Emisión:</strong> <?= date('d/m/Y H:i') ?></p>
                    <p>
                        <strong class="text-slate-700">Periodo:</strong>
                        <?= !empty($filtro_fec_inicio) ? date('d/m/Y', strtotime($filtro_fec_inicio)) : 'Inicio' ?>
                        →
                        <?= !empty($filtro_fec_fin) ? date('d/m/Y', strtotime($filtro_fec_fin)) : 'Hoy' ?>
                    </p>
                </div>
            </div>
        </div>

        <?php if (!empty($mensaje_flash)): ?>
            <div class="bg-emerald-100 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-2xl text-sm font-bold flex items-center gap-2 no-print">
                <i class="fa-solid fa-check-circle"></i> <?= $mensaje_flash ?>
            </div>
        <?php endif; ?>

        <!-- FILTRO DE FECHAS (izquierda: imprimir, derecha: filtros) -->
        <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200 no-print flex flex-col sm:flex-row justify-between items-center gap-4">
            <div>
                <button onclick="window.print()" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-xl shadow-sm transition flex items-center gap-1.5">
                    <i class="fa-solid fa-print"></i> Imprimir Reporte
                </button>
            </div>
            <form method="GET" action="asignar_produccion.php" class="flex flex-wrap items-end gap-3 text-xs w-full sm:w-auto justify-end">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Desde (Fecha Asignación):</label>
                    <input type="date" name="fec_inicio" value="<?= htmlspecialchars($filtro_fec_inicio) ?>" class="border rounded-xl px-3 py-2 bg-white">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Hasta (Fecha Asignación):</label>
                    <input type="date" name="fec_fin" value="<?= htmlspecialchars($filtro_fec_fin) ?>" class="border rounded-xl px-3 py-2 bg-white">
                </div>
                <div class="flex items-center gap-2">
                    <button type="submit" class="bg-pink-600 hover:bg-pink-700 text-white font-bold py-2 px-4 rounded-xl shadow-sm">Filtrar</button>
                    <a href="asignar_produccion.php" class="bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold py-2 px-3 rounded-xl text-center">Limpiar</a>
                </div>
            </form>
        </div>

        <div class="grid grid-cols-1 <?= ($rol_usuario === 'armador') ? 'lg:grid-cols-1 max-w-4xl mx-auto' : 'lg:grid-cols-3' ?> gap-8">
            
            <?php if ($rol_usuario !== 'armador'): ?>
            <!-- FORMULARIO DE ASIGNACIÓN -->
            <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200 h-fit space-y-4 no-print">
                <h2 class="text-lg font-bold text-[#6a0973] border-b pb-3"><i class="fa-solid fa-list-check text-pink-600"></i> Nueva Asignación</h2>
                <form action="asignar_produccion.php" method="POST" class="space-y-4 text-sm">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="asignar_produccion" value="1">
                    
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Seleccionar Origen del Producto *</label>
                        <select id="origen_selector" onchange="actualizarListaProductos()" class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white text-xs font-semibold mb-2">
                            <option value="cero">Stock en Cero (Agotados)</option>
                            <option value="critico">Stock Crítico (1 a 3 pzas)</option>
                            <option value="catalogo">Alta Rotación (Catálogo General)</option>
                        </select>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Producto / Piñata *</label>
                        <select name="producto_id" id="producto_id" required class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white text-xs font-semibold">
                            <option value="">-- Elige un producto --</option>
                        </select>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Armador Responsable *</label>
                        <select name="usuario_id" required class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white text-xs font-semibold">
                            <option value="">-- Selecciona un armador --</option>
                            <?php 
                            if ($armadores) {
                                $armadores->data_seek(0);
                                while($arm = $armadores->fetch_assoc()): 
                            ?>
                                <option value="<?= $arm['id'] ?>"><?= htmlspecialchars($arm['usuario']) ?></option>
                            <?php 
                                endwhile; 
                            }
                            ?>
                        </select>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Cantidad a Producir *</label>
                        <input type="number" name="cantidad" min="1" value="5" required class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-pink-600">
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Prioridad</label>
                        <select name="prioridad" class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white text-xs font-semibold">
                            <option value="Normal">Normal</option>
                            <option value="Urgente">Urgente</option>
                        </select>
                    </div>

                    <button type="submit" class="w-full py-3 bg-gradient-to-r from-purple-600 to-indigo-600 hover:from-purple-700 hover:to-indigo-700 text-white font-bold rounded-xl text-xs uppercase shadow-md transition">
                        <i class="fa-solid fa-paper-plane mr-1"></i> Asignar Tarea
                    </button>
                </form>
            </div>
            <?php endif; ?>

            <!-- PANEL DE TAREAS AGRUPADAS POR ARMADOR -->
            <div class="<?= ($rol_usuario === 'armador') ? 'w-full' : 'lg:col-span-2' ?> space-y-4">
                
                <!-- Encabezado con buscador -->
                <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200 space-y-3 print:bg-transparent print:border-none print:shadow-none print:p-0 print:space-y-0">
                    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 border-b pb-3 print:pb-1 print:border-slate-300">
                        <h2 class="text-lg font-bold text-[#6a0973] print:text-sm print:text-slate-800"><i class="fa-solid fa-hammer text-pink-600"></i> <?= ($rol_usuario === 'armador') ? 'Productos Asignados para Fabricar' : 'Tareas de Producción Asignadas' ?></h2>

                        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full sm:w-auto no-print">
                            <?php if (!empty($filtro_fec_inicio) || !empty($filtro_fec_fin)): ?>
                                <span class="text-xs font-semibold text-purple-700 bg-purple-50 px-2.5 py-1 rounded-lg whitespace-nowrap text-center">Periodo: <?= $filtro_fec_inicio ?: 'Inicio' ?> al <?= $filtro_fec_fin ?: 'Hoy' ?></span>
                            <?php endif; ?>

                            <div class="relative w-full sm:w-72">
                                <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400 pointer-events-none">
                                    <i class="fa-solid fa-magnifying-glass text-xs"></i>
                                </span>
                                <input type="text" id="buscador-tareas" oninput="filtrarTareas()" placeholder="<?= ($rol_usuario === 'armador') ? 'Buscar producto...' : 'Buscar armador, producto o estatus...' ?>" class="w-full pl-9 pr-9 py-2 border border-slate-200 rounded-xl text-xs bg-slate-50 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                                <button type="button" onclick="limpiarBuscadorTareas()" id="btn-limpiar-tareas" class="hidden absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-slate-700">
                                    <i class="fa-solid fa-circle-xmark text-xs"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div id="contador-tareas" class="hidden text-[11px] font-bold text-pink-700 bg-pink-50 border border-pink-100 px-3 py-1.5 rounded-lg no-print"></div>
                </div>
                <!-- TARJETAS POR ARMADOR -->
                <?php if (!empty($grupos_armadores)): ?>
                    <div class="space-y-6">
                        <?php foreach ($grupos_armadores as $nombre_armador => $datos): 
                            $pendientes = $datos['pendientes'];
                            $completados = $datos['completados'];
                            
                            $total_pzas_pend = array_sum(array_column($pendientes, 'cantidad'));
                            $total_pzas_comp = array_sum(array_column($completados, 'cantidad'));
                            $num_pend = count($pendientes);
                            $num_comp = count($completados);
                        ?>
                            <div class="card-armador bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden" data-armador="<?= htmlspecialchars($nombre_armador) ?>">
                                
                                <!-- Header de la card -->
                                <div class="bg-gradient-to-r from-[#6a0973] to-[#D90D98] px-5 py-3 flex justify-between items-center text-white">
                                    <h3 class="text-base font-bold flex items-center gap-2">
                                        <i class="fa-solid fa-user-hard-hat text-white/80"></i>
                                        <?= ($rol_usuario === 'armador') ? 'Mis Productos' : 'Armador: ' . htmlspecialchars($nombre_armador) ?>
                                    </h3>
                                    <div class="flex items-center gap-2 text-[11px] font-bold">
                                        <?php if ($num_comp > 0): ?>
                                            <span class="bg-emerald-500/90 px-2.5 py-1 rounded-full flex items-center gap-1">
                                                <i class="fa-solid fa-check text-[9px]"></i> <?= $num_comp ?>
                                            </span>
                                        <?php endif; ?>
                                        <?php if ($num_pend > 0): ?>
                                            <span class="bg-amber-500/90 px-2.5 py-1 rounded-full flex items-center gap-1">
                                                <i class="fa-solid fa-hourglass-half text-[9px]"></i> <?= $num_pend ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- SECCIÓN 1: PENDIENTES / EN PROCESO -->
                                <?php if ($num_pend > 0): ?>
                                    <div class="seccion-tareas seccion-pendientes" data-armador="<?= htmlspecialchars($nombre_armador) ?>">
                                        <div class="bg-amber-50 border-y border-amber-100 px-5 py-2 flex justify-between items-center">
                                            <span class="text-[11px] font-extrabold uppercase text-amber-900 tracking-wide">
                                                <i class="fa-solid fa-hourglass-half mr-1"></i> Pendientes / En Proceso
                                            </span>
                                            <span class="text-[11px] font-bold text-amber-800"><?= $num_pend ?> modelo<?= $num_pend === 1 ? '' : 's' ?></span>
                                        </div>
                                        <div class="overflow-x-auto">
                                            <table class="w-full text-left border-collapse text-xs">
                                                <thead>
                                                    <tr class="text-slate-500 border-b border-slate-100">
                                                        <th class="px-5 py-2">Producto</th>
                                                        <th class="px-5 py-2 text-center">Piezas</th>
                                                        <th class="px-5 py-2 text-center">Prioridad</th>
                                                        <th class="px-5 py-2">Asignado</th>
                                                        <?php if ($rol_usuario !== 'armador'): ?>
                                                            <th class="px-5 py-2 text-center no-print">Modificar</th>
                                                            <th class="px-5 py-2 text-center no-print">Estatus</th>
                                                            <th class="px-5 py-2 text-center no-print">Eliminar</th>
                                                        <?php endif; ?>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-slate-50">
                                                    <?php foreach ($pendientes as $row): 
                                                        $texto_busqueda_tarea = strtolower($row['nombre_armador'] . ' ' . $row['nombre_producto'] . ' ' . $row['estatus'] . ' ' . $row['prioridad']);
                                                        $badge_prioridad = (strtolower($row['prioridad']) === 'urgente') 
                                                            ? 'bg-red-100 text-red-700 border border-red-200' 
                                                            : 'bg-slate-100 text-slate-600 border border-slate-200';
                                                    ?>
                                                        <tr class="hover:bg-amber-50/40 item-tarea" data-busqueda="<?= htmlspecialchars($texto_busqueda_tarea) ?>">
                                                            <td class="px-5 py-2.5 font-bold text-slate-900"><?= htmlspecialchars($row['nombre_producto']) ?></td>
                                                            <td class="px-5 py-2.5 text-center font-extrabold text-pink-600"><?= $row['cantidad'] ?></td>
                                                            <td class="px-5 py-2.5 text-center">
                                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold <?= $badge_prioridad ?>">
                                                                    <?= htmlspecialchars($row['prioridad']) ?>
                                                                </span>
                                                            </td>
                                                            <td class="px-5 py-2.5 text-slate-500 text-[11px]">
                                                                <?= !empty($row['fecha_asignacion']) ? date('d/m/y H:i', strtotime($row['fecha_asignacion'])) : 'N/D' ?>
                                                            </td>
                                                            <?php if ($rol_usuario !== 'armador'): ?>
                                                                <td class="px-5 py-2.5 text-center no-print">
                                                                    <button onclick="abrirModalModificar(<?= $row['id'] ?>, <?= $row['usuario_id'] ?>, <?= $row['cantidad'] ?>)" class="w-7 h-7 inline-flex items-center justify-center bg-blue-50 text-blue-600 hover:bg-blue-600 hover:text-white rounded-lg border border-blue-200 shadow-sm transition" title="Modificar">
                                                                        <i class="fa-solid fa-pen text-[10px]"></i>
                                                                    </button>
                                                                </td>
                                                                <td class="px-5 py-2.5 text-center no-print">
                                                                    <form action="asignar_produccion.php" method="POST" class="inline-flex items-center">
                                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                                                        <input type="hidden" name="actualizar_estatus" value="1">
                                                                        <input type="hidden" name="asignacion_id" value="<?= $row['id'] ?>">
                                                                        <select name="nuevo_estatus" onchange="this.form.submit()" class="border border-slate-300 rounded-md p-1 bg-white text-[10px] font-bold">
                                                                            <option value="Pendiente" selected>Pendiente</option>
                                                                            <option value="Completado">Completado</option>
                                                                        </select>
                                                                    </form>
                                                                </td>
                                                                <td class="px-5 py-2.5 text-center no-print">
                                                                    <form action="asignar_produccion.php" method="POST" class="inline" onsubmit="return confirm('⚠️ ¿Eliminar esta asignación?');">
                                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                                                        <input type="hidden" name="eliminar_asignacion" value="<?= (int)$row['id'] ?>">
                                                                        <button type="submit" class="w-7 h-7 inline-flex items-center justify-center bg-red-50 text-red-600 hover:bg-red-600 hover:text-white rounded-lg border border-red-200 shadow-sm transition" title="Eliminar">
                                                                            <i class="fa-solid fa-trash text-[10px]"></i>
                                                                        </button>
                                                                    </form>
                                                                </td>
                                                            <?php endif; ?>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                        <div class="bg-amber-50/50 px-5 py-2 border-t border-amber-100 text-right">
                                            <span class="text-[11px] font-bold text-amber-900">
                                                Subtotal pendientes: <?= $num_pend ?> modelo<?= $num_pend === 1 ? '' : 's' ?> / <?= $total_pzas_pend ?> piezas
                                            </span>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <!-- SECCIÓN 2: COMPLETADOS -->
                                <?php if ($num_comp > 0): ?>
                                    <div class="seccion-tareas seccion-completados" data-armador="<?= htmlspecialchars($nombre_armador) ?>">
                                        <div class="bg-emerald-50 border-y border-emerald-100 px-5 py-2 flex justify-between items-center">
                                            <span class="text-[11px] font-extrabold uppercase text-emerald-900 tracking-wide">
                                                <i class="fa-solid fa-circle-check mr-1"></i> Completados
                                            </span>
                                            <span class="text-[11px] font-bold text-emerald-800"><?= $num_comp ?> modelo<?= $num_comp === 1 ? '' : 's' ?></span>
                                        </div>
                                        <div class="overflow-x-auto">
                                            <table class="w-full text-left border-collapse text-xs">
                                                <thead>
                                                    <tr class="text-slate-500 border-b border-slate-100">
                                                        <th class="px-5 py-2">Producto</th>
                                                        <th class="px-5 py-2 text-center">Piezas</th>
                                                        <th class="px-5 py-2 text-center">Prioridad</th>
                                                        <th class="px-5 py-2">Concluido</th>
                                                        <?php if ($rol_usuario !== 'armador'): ?>
                                                            <th class="px-5 py-2 text-center no-print">Estatus</th>
                                                        <?php endif; ?>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-slate-50">
                                                    <?php foreach ($completados as $row): 
                                                        $texto_busqueda_tarea = strtolower($row['nombre_armador'] . ' ' . $row['nombre_producto'] . ' ' . $row['estatus'] . ' ' . $row['prioridad']);
                                                        $badge_prioridad = (strtolower($row['prioridad']) === 'urgente') 
                                                            ? 'bg-red-100 text-red-700 border border-red-200' 
                                                            : 'bg-slate-100 text-slate-600 border border-slate-200';
                                                    ?>
                                                        <tr class="hover:bg-emerald-50/40 item-tarea opacity-90" data-busqueda="<?= htmlspecialchars($texto_busqueda_tarea) ?>">
                                                            <td class="px-5 py-2.5 font-semibold text-slate-700"><?= htmlspecialchars($row['nombre_producto']) ?></td>
                                                            <td class="px-5 py-2.5 text-center font-bold text-emerald-700"><?= $row['cantidad'] ?></td>
                                                            <td class="px-5 py-2.5 text-center">
                                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold <?= $badge_prioridad ?>">
                                                                    <?= htmlspecialchars($row['prioridad']) ?>
                                                                </span>
                                                            </td>
                                                            <td class="px-5 py-2.5 text-emerald-700 text-[11px] font-semibold">
                                                                <?php if (!empty($row['fecha_fin'])): ?>
                                                                    <i class="fa-solid fa-check-circle text-[10px] mr-1"></i>
                                                                    <?= date('d/m/y H:i', strtotime($row['fecha_fin'])) ?>
                                                                <?php else: ?>
                                                                    N/D
                                                                <?php endif; ?>
                                                            </td>
                                                            <?php if ($rol_usuario !== 'armador'): ?>
                                                                <td class="px-5 py-2.5 text-center no-print">
                                                                    <span class="px-2.5 py-1 bg-emerald-50 text-emerald-700 rounded border border-emerald-200 text-[10px] font-bold uppercase inline-flex items-center gap-1">
                                                                        <i class="fa-solid fa-lock text-[9px]"></i> Bloqueado
                                                                    </span>
                                                                </td>
                                                            <?php endif; ?>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                        <div class="bg-emerald-50/50 px-5 py-2 border-t border-emerald-100 text-right">
                                            <span class="text-[11px] font-bold text-emerald-900">
                                                Subtotal completados: <?= $num_comp ?> modelo<?= $num_comp === 1 ? '' : 's' ?> / <?= $total_pzas_comp ?> piezas
                                            </span>
                                        </div>
                                    </div>
                                <?php endif; ?>

                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- GRAN TOTAL GENERAL -->
                    <?php if ($rol_usuario !== 'armador'): ?>
                        <div class="bg-white rounded-2xl shadow-sm border-2 border-slate-300 overflow-hidden fila-gran-total">
                            <div class="bg-slate-800 px-5 py-3">
                                <h3 class="text-sm font-black uppercase tracking-wider text-white flex items-center gap-2">
                                    <i class="fa-solid fa-chart-simple"></i> Gran Total General
                                </h3>
                            </div>
                            <div class="grid grid-cols-2 gap-0 divide-x divide-slate-200">
                                <div class="p-5 bg-emerald-50/40 text-center">
                                    <div class="text-[10px] uppercase font-black text-emerald-700 mb-1">✓ Completados</div>
                                    <div class="text-2xl font-extrabold text-emerald-700"><?= $gran_total['pzas_comp'] ?></div>
                                    <div class="text-[11px] font-semibold text-emerald-600 mt-0.5">piezas en <?= $gran_total['modelos_comp'] ?> modelo<?= $gran_total['modelos_comp'] === 1 ? '' : 's' ?></div>
                                </div>
                                <div class="p-5 bg-amber-50/40 text-center">
                                    <div class="text-[10px] uppercase font-black text-amber-700 mb-1">⏳ Pendientes / En Proceso</div>
                                    <div class="text-2xl font-extrabold text-amber-700"><?= $gran_total['pzas_pend'] ?></div>
                                    <div class="text-[11px] font-semibold text-amber-600 mt-0.5">piezas en <?= $gran_total['modelos_pend'] ?> modelo<?= $gran_total['modelos_pend'] === 1 ? '' : 's' ?></div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                <?php else: ?>
                    <div class="bg-white p-8 rounded-2xl shadow-sm border border-slate-200 text-center text-slate-400 font-medium">
                        <i class="fa-solid fa-inbox text-3xl mb-2 text-slate-300"></i>
                        <p>No hay registros de producción para este periodo.</p>
                    </div>
                <?php endif; ?>
            </div>

        </div>

    </main>

    <?php if ($rol_usuario !== 'armador'): ?>
    <div id="modal-modificar" class="fixed inset-0 bg-slate-900/50 items-center justify-center p-4 z-50 hidden">
        <div class="bg-white rounded-2xl p-6 max-w-md w-full shadow-xl space-y-4">
            <h3 class="text-base font-bold text-[#6a0973]"><i class="fa-solid fa-pen text-pink-600 mr-1"></i> Modificar Asignación</h3>
            <form action="asignar_produccion.php" method="POST" class="space-y-3 text-xs">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="modificar_asignacion" value="1">
                <input type="hidden" name="asignacion_id" id="modal_asignacion_id">
                
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Armador Responsable</label>
                    <select name="nuevo_usuario_id" id="modal_usuario_id" required class="w-full border border-slate-300 rounded-xl px-3 py-2 bg-white font-semibold">
                        <?php 
                        if ($armadores) {
                            $armadores->data_seek(0);
                            while($arm = $armadores->fetch_assoc()): 
                        ?>
                            <option value="<?= $arm['id'] ?>"><?= htmlspecialchars($arm['usuario']) ?></option>
                        <?php 
                            endwhile; 
                        }
                        ?>
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Cantidad a Producir</label>
                    <input type="number" name="nueva_cantidad" id="modal_cantidad" min="1" required class="w-full border border-slate-300 rounded-xl px-3 py-2 font-bold text-center text-lg text-pink-600">
                </div>

                <div class="flex gap-2 pt-4">
                    <button type="submit" class="flex-1 py-3 bg-pink-600 hover:bg-pink-700 text-white font-bold rounded-xl uppercase">Guardar Cambios</button>
                    <button type="button" onclick="cerrarModalModificar()" class="px-5 py-3 bg-slate-100 font-bold rounded-xl">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <script>
        <?php if ($rol_usuario !== 'armador'): ?>
        const productosCero = [
            <?php if($productos_cero) while($p = $productos_cero->fetch_assoc()): ?>
                {id: "<?= $p['id'] ?>", nombre: "<?= htmlspecialchars($p['nombre'], ENT_QUOTES) ?> (Stock: 0)"},
            <?php endwhile; ?>
        ];

        const productosCritico = [
            <?php if($productos_critico) while($p = $productos_critico->fetch_assoc()): ?>
                {id: "<?= $p['id'] ?>", nombre: "<?= htmlspecialchars($p['nombre'], ENT_QUOTES) ?> (Stock: <?= $p['cantidad_disponible'] ?>)"},
            <?php endwhile; ?>
        ];

        const productosCatalogo = [
            <?php if($productos_catalogo) while($p = $productos_catalogo->fetch_assoc()): ?>
                {id: "<?= $p['id'] ?>", nombre: "<?= htmlspecialchars($p['nombre'], ENT_QUOTES) ?> (Stock: <?= $p['cantidad_disponible'] ?>)"},
            <?php endwhile; ?>
        ];

        function actualizarListaProductos() {
            const origen = document.getElementById('origen_selector').value;
            const selectProducto = document.getElementById('producto_id');
            selectProducto.innerHTML = '<option value="">-- Elige un producto --</option>';

            let lista = productosCero;
            if (origen === 'critico') lista = productosCritico;
            if (origen === 'catalogo') lista = productosCatalogo;

            lista.forEach(prod => {
                const opt = document.createElement('option');
                opt.value = prod.id;
                opt.textContent = prod.nombre;
                selectProducto.appendChild(opt);
            });
        }

        function abrirModalModificar(asignacionId, usuarioId, cantidad) {
            document.getElementById('modal_asignacion_id').value = asignacionId;
            document.getElementById('modal_usuario_id').value = usuarioId;
            document.getElementById('modal_cantidad').value = cantidad;
            
            const modal = document.getElementById('modal-modificar');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function cerrarModalModificar() {
            const modal = document.getElementById('modal-modificar');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        window.onload = function() {
            actualizarListaProductos();
        };
        <?php endif; ?>

        // ============================================================
        // BUSCADOR DE TAREAS
        // ============================================================
        function filtrarTareas() {
            const input = document.getElementById('buscador-tareas');
            if (!input) return;

            const termino = input.value.toLowerCase().trim();
            const filas = document.querySelectorAll('.item-tarea');
            const contador = document.getElementById('contador-tareas');
            const btnLimpiar = document.getElementById('btn-limpiar-tareas');

            let visibles = 0;
            const armadoresConFilas = new Set();

            filas.forEach(fila => {
                const busqueda = fila.getAttribute('data-busqueda') || '';
                const coincide = termino === '' || busqueda.includes(termino);
                fila.style.display = coincide ? '' : 'none';
                if (coincide) {
                    visibles++;
                    const card = fila.closest('.card-armador');
                    if (card) armadoresConFilas.add(card.dataset.armador);
                }
            });

            // Ocultar secciones sin filas visibles
            document.querySelectorAll('.seccion-tareas').forEach(seccion => {
                const filasVisibles = Array.from(seccion.querySelectorAll('.item-tarea'))
                    .filter(f => f.style.display !== 'none');
                seccion.style.display = filasVisibles.length > 0 ? '' : 'none';
            });

            // Ocultar cards de armadores sin filas visibles
            document.querySelectorAll('.card-armador').forEach(card => {
                const arm = card.dataset.armador;
                card.style.display = (termino === '' || armadoresConFilas.has(arm)) ? '' : 'none';
            });

            // Ocultar gran total si hay filtro
            document.querySelectorAll('.fila-gran-total').forEach(fila => {
                fila.style.display = termino === '' ? '' : 'none';
            });

            // Contador
            if (termino === '') {
                btnLimpiar.classList.add('hidden');
                contador.classList.add('hidden');
            } else {
                btnLimpiar.classList.remove('hidden');
                contador.classList.remove('hidden');
                contador.textContent = visibles + ' tarea' + (visibles === 1 ? '' : 's') + ' encontrada' + (visibles === 1 ? '' : 's');
            }
        }

        function limpiarBuscadorTareas() {
            const input = document.getElementById('buscador-tareas');
            if (input) input.value = '';
            filtrarTareas();
        }

        // Anti-Enter de lector
        const buscadorTar = document.getElementById('buscador-tareas');
        if (buscadorTar) {
            buscadorTar.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') e.preventDefault();
            });
        }
    </script>
</body>
</html>
<?php $conexion->close(); ?>