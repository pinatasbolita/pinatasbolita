<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/admin_v2/includes/session_init.php';

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: login_admin.php");
    exit();
}

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
if ($rol_usuario === 'armador') {
    die("Acceso denegado.");
}

require_once 'conexion.php';

// Filtros de periodo
$filtro_inicio = $_GET['fecha_inicio'] ?? '';
$filtro_fin = $_GET['fecha_fin'] ?? '';

$sql = "SELECT 
            COALESCE(u.nombre, CONCAT('Usuario #', t.usuario_id)) AS nombre_armador,
            t.estatus AS estado,
            COALESCE(p.nombre, CONCAT('Producto ID: ', t.producto_id)) AS nombre_producto,
            COUNT(t.id) AS total_asignaciones,
            SUM(t.cantidad) AS total_piezas
        FROM produccion_asignaciones t
        LEFT JOIN usuarios u ON t.usuario_id = u.id
        LEFT JOIN productos p ON t.producto_id = p.id
        WHERE 1=1";

$params = [];
$types = "";

if (!empty($filtro_inicio)) {
    $sql .= " AND DATE(t.fecha_asignacion) >= ?";
    $params[] = $filtro_inicio;
    $types .= "s";
}
if (!empty($filtro_fin)) {
    $sql .= " AND DATE(t.fecha_asignacion) <= ?";
    $params[] = $filtro_fin;
    $types .= "s";
}

$sql .= " GROUP BY t.usuario_id, t.estatus, t.producto_id ORDER BY nombre_armador ASC, t.estatus ASC";

$resultado = null;
if (!empty($params)) {
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $stmt->close();
} else {
    $resultado = $conexion->query($sql);
}

// Organizar datos agrupados por armador separando métricas de completados y pendientes
$armadores_data = [];
$gran_total_modelos_comp = 0;
$gran_total_pzas_comp = 0;
$gran_total_modelos_pend = 0;
$gran_total_pzas_pend = 0;

if ($resultado && $resultado->num_rows > 0) {
    while ($row = $resultado->fetch_assoc()) {
        $nombre = $row['nombre_armador'];
        if (!isset($armadores_data[$nombre])) {
            $armadores_data[$nombre] = [
                'filas' => [],
                'modelos_comp' => 0,
                'pzas_comp' => 0,
                'modelos_pend' => 0,
                'pzas_pend' => 0
            ];
        }
        $armadores_data[$nombre]['filas'][] = $row;
        
        $estatus_lower = strtolower(trim($row['estado']));
        $cant_modelos = intval($row['total_asignaciones']);
        $cant_pzas = intval($row['total_piezas']);

        if (str_contains($estatus_lower, 'completado')) {
            $armadores_data[$nombre]['modelos_comp'] += $cant_modelos;
            $armadores_data[$nombre]['pzas_comp'] += $cant_pzas;
            $gran_total_modelos_comp += $cant_modelos;
            $gran_total_pzas_comp += $cant_pzas;
        } else {
            $armadores_data[$nombre]['modelos_pend'] += $cant_modelos;
            $armadores_data[$nombre]['pzas_pend'] += $cant_pzas;
            $gran_total_modelos_pend += $cant_modelos;
            $gran_total_pzas_pend += $cant_pzas;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte de Tareas de Producción | Piñatas Bolita</title>
    <link rel="stylesheet" href="css/tailwind.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Poppins', sans-serif; background: #f8fafc; }
        @media print {
            body { background: white !important; }
            .no-print { display: none !important; }
            .print-container { box-shadow: none !important; border: none !important; width: 100% !important; margin: 0 !important; padding: 0 !important; }
            @page { size: landscape; margin: 1cm; }
        }
    </style>
</head>
<body class="text-slate-800 p-6">
    <div class="max-w-6xl mx-auto space-y-6 print-container">
        
        <!-- Controles de Filtro e Impresión (No se imprimen) -->
        <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200 flex flex-col sm:flex-row justify-between items-center gap-4 no-print">
            <form method="GET" class="flex flex-wrap items-center gap-3 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Desde:</label>
                    <input type="date" name="fecha_inicio" value="<?= htmlspecialchars($filtro_inicio) ?>" class="border rounded-xl px-3 py-2 bg-white">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Hasta:</label>
                    <input type="date" name="fecha_fin" value="<?= htmlspecialchars($filtro_fin) ?>" class="border rounded-xl px-3 py-2 bg-white">
                </div>
                <div class="flex items-end gap-2 pt-5">
                    <button type="submit" class="bg-pink-600 hover:bg-pink-700 text-white font-bold py-2 px-4 rounded-xl shadow-sm">Filtrar</button>
                    <a href="reporte_tareas_produccion.php" class="bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold py-2 px-3 rounded-xl text-center">Ver Todo</a>
                </div>
            </form>
            <div class="flex items-center gap-2 pt-4 sm:pt-0">
                <button onclick="window.print()" class="px-4 py-2.5 bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs rounded-xl shadow-sm transition flex items-center gap-2">
                    <i class="fa-solid fa-print"></i> Imprimir Reporte
                </button>
                <a href="admin_inventario.php" class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition">
                    ← Volver al Panel
                </a>
            </div>
        </div>

        <!-- Encabezado del Reporte con Logotipo -->
        <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between border-b-2 border-pink-600 pb-4 mb-6">
                <div class="flex items-center gap-3">
                    <img src="https://www.pinatasbolita.com/Logo%20Pi%C3%B1atas%20Bolita_A.png" alt="Piñatas Bolita" class="w-14 h-14 object-contain">
                    <div>
                        <h1 class="text-xl font-black text-slate-900 tracking-wide">Piñatas Bolita</h1>
                        <p class="text-xs text-slate-500 font-semibold">Reporte de Tareas de Producción con Subtotales Separados por Armador</p>
                    </div>
                </div>
                <div class="text-right text-xs text-slate-500">
                    <p><strong>Emisión:</strong> <?= date('d/m/Y') ?></p>
                    <p><strong>Periodo:</strong> <?= !empty($filtro_inicio)?$filtro_inicio:'Inicio' ?> al <?= !empty($filtro_fin)?$filtro_fin:'Hoy' ?></p>
                </div>
            </div>

            <!-- Tabla de Datos -->
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-600">
                            <th class="p-3">Armador (Usuario)</th>
                            <th class="p-3 text-center">Estatus</th>
                            <th class="p-3">Producto Asignado</th>
                            <th class="p-3 text-center">Cantidad / Lote</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (!empty($armadores_data)): ?>
                            <?php foreach ($armadores_data as $nombre_armador => $datos): ?>
                                <!-- Filas de detalle del armador -->
                                <?php foreach ($datos['filas'] as $row): 
                                    $estado_lower = strtolower(trim($row['estado']));
                                    $badge_map = [
                                        'completado' => 'bg-emerald-100 text-emerald-800',
                                        'en proceso' => 'bg-blue-100 text-blue-800',
                                    ];
                                    $badge_class = $badge_map[$estado_lower] ?? 'bg-amber-100 text-amber-800';
                                ?>
                                    <tr class="hover:bg-slate-50">
                                        <td class="p-3 font-bold text-slate-900"><?= htmlspecialchars($nombre_armador) ?></td>
                                        <td class="p-3 text-center">
                                            <span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold uppercase <?= $badge_class ?>">
                                                <?= htmlspecialchars($row['estado']) ?>
                                            </span>
                                        </td>
                                        <td class="p-3 font-medium text-slate-700"><?= htmlspecialchars($row['nombre_producto']) ?></td>
                                        <td class="p-3 text-center font-bold text-pink-600"><?= $row['total_piezas'] ?> pzas (<?= $row['total_asignaciones'] ?> mod)</td>
                                    </tr>
                                <?php endforeach; ?>

                                <!-- Fila de Subtotal por Armador Separada -->
                                <tr class="bg-indigo-50/70 font-bold text-slate-800 border-t border-indigo-100">
                                    <td colspan="2" class="p-3 text-right text-indigo-900">Subtotal de <?= htmlspecialchars($nombre_armador) ?>:</td>
                                    <td colspan="2" class="p-3">
                                        <div class="grid grid-cols-2 gap-2 text-xs">
                                            <div class="bg-emerald-100/60 text-emerald-900 p-2 rounded-lg border border-emerald-200">
                                                <span class="block font-black text-[10px] uppercase">Completados:</span>
                                                ✓ Modelos: <strong><?= $datos['modelos_comp'] ?></strong> | Piezas: <strong><?= $datos['pzas_comp'] ?> pzas</strong>
                                            </div>
                                            <div class="bg-amber-100/60 text-amber-900 p-2 rounded-lg border border-amber-200">
                                                <span class="block font-black text-[10px] uppercase">Pendientes / En Proceso:</span>
                                                ⏳ Modelos: <strong><?= $datos['modelos_pend'] ?></strong> | Piezas: <strong><?= $datos['pzas_pend'] ?> pzas</strong>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                            <!-- Gran Total General Separado -->
                            <tr class="bg-slate-200 font-black text-slate-900 border-t-2 border-slate-400">
                                <td colspan="2" class="p-3 text-right uppercase tracking-wider">Gran Total General:</td>
                                <td colspan="2" class="p-3">
                                    <div class="grid grid-cols-2 gap-2 text-xs">
                                        <div class="bg-emerald-200 text-emerald-950 p-2 rounded-lg border border-emerald-300">
                                            <span class="block font-black text-[10px] uppercase">Total Completados:</span>
                                            ✓ Modelos: <strong><?= $gran_total_modelos_comp ?></strong> | Piezas: <strong><?= $gran_total_pzas_comp ?> pzas</strong>
                                        </div>
                                        <div class="bg-amber-200 text-amber-950 p-2 rounded-lg border border-amber-300">
                                            <span class="block font-black text-[10px] uppercase">Total Pendientes / En Proceso:</span>
                                            ⏳ Modelos: <strong><?= $gran_total_modelos_pend ?></strong> | Piezas: <strong><?= $gran_total_pzas_pend ?> pzas</strong>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="p-8 text-center text-slate-400">No se encontraron tareas de producción registradas para este periodo.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
<?php $conexion->close(); ?>