<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';
if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: login_admin.php");
    exit();
}

// Conexión centralizada (sin credenciales hardcodeadas)
require_once 'conexion.php';

$asignaciones = $conexion->query("
    SELECT pa.*, p.nombre AS nombre_producto, u.nombre AS nombre_armador 
    FROM produccion_asignaciones pa 
    JOIN productos p ON pa.producto_id = p.id 
    JOIN usuarios u ON pa.usuario_id = u.id 
    ORDER BY u.nombre ASC, p.nombre ASC
");
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <title>Reporte: Tareas de Producción Asignadas | Piñatas Bolita</title>
    <link rel="stylesheet" href="css/tailwind.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Poppins', sans-serif; background: #f8fafc; }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff; font-size: 12px; }
            .print-container { box-shadow: none !important; border: none !important; padding: 0 !important; margin: 0 !important; max-width: 100% !important; }
            table { width: 100%; border-collapse: collapse; }
            th { background-color: #f1f5f9 !important; -webkit-print-color-adjust: exact; color-adjust: exact; }
            .resumen-impresion { border: 1px solid #cbd5e1; border-radius: 8px; page-break-inside: avoid; }
        }
    </style>
</head>
<body class="text-slate-800 p-4 sm:p-8">
    <div class="max-w-4xl mx-auto bg-white p-6 sm:p-8 rounded-2xl shadow-sm border border-slate-200 print-container">
        
        <!-- Encabezado del Reporte -->
        <div class="flex justify-between items-start border-b-2 border-slate-200 pb-4 mb-6">
            <div>
                <div class="hidden print:block font-extrabold text-xl text-[#D90D98] mb-2">PIÑATAS BOLITA</div>
                <h1 class="text-2xl font-bold text-purple-700 flex items-center gap-2"><i class="fa-solid fa-hammer no-print"></i> Reporte: Tareas de Producción Asignadas</h1>
                <p class="text-slate-500 text-sm mt-1">Listado detallado de tareas ordenadas por armador y producto.</p>
                <p class="text-xs text-slate-400 mt-1">Fecha de emisión: <?= date('d/m/Y H:i') ?></p>
            </div>
            <div class="no-print flex gap-2">
                <button onclick="window.print()" class="px-5 py-2 bg-purple-600 hover:bg-purple-700 text-white font-bold rounded-xl text-xs uppercase transition shadow-sm flex items-center gap-2"><i class="fa-solid fa-print"></i> Imprimir</button>
                <a href="asignar_produccion.php" class="px-5 py-2 bg-slate-100 text-slate-700 font-bold rounded-xl text-xs uppercase border border-slate-300 hover:bg-slate-200 transition">Volver</a>
            </div>
        </div>

        <!-- Tabla de Asignaciones con Subtotales Detallados -->
        <div class="overflow-x-auto border border-slate-200 rounded-xl mb-8">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-100 border-b-2 border-slate-200 text-slate-700">
                        <th class="p-3 font-bold">Armador</th>
                        <th class="p-3 font-bold">Producto</th>
                        <th class="p-3 text-center font-bold">Cant.</th>
                        <th class="p-3 text-center font-bold">Prioridad</th>
                        <th class="p-3 text-center font-bold">Estatus</th>
                        <th class="p-3 font-bold">Fecha Asignación</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php 
                    if ($asignaciones && $asignaciones->num_rows > 0): 
                        $todas_asignaciones = [];
                        while($row = $asignaciones->fetch_assoc()) {
                            $todas_asignaciones[] = $row;
                        }

                        $armador_actual = null;
                        $subtotal_modelos = 0;
                        $subtotal_piezas = 0;
                        $subtotal_completados = 0;
                        $subtotal_pendientes = 0;

                        $total_general_modelos = count($todas_asignaciones);
                        $total_general_piezas = 0;
                        $total_general_completados = 0;
                        $total_general_pendientes = 0;

                        foreach($todas_asignaciones as $index => $row):
                            $nombre_arm = $row['nombre_armador'];
                            $cantidad_pzas = intval($row['cantidad']);
                            $es_completado = (strtolower($row['estatus']) === 'completado');

                            $total_general_piezas += $cantidad_pzas;
                            if ($es_completado) {
                                $total_general_completados++;
                            } else {
                                $total_general_pendientes++;
                            }

                            if ($armador_actual !== null && $armador_actual !== $nombre_arm) {
                    ?>
                                <tr class="bg-indigo-50/80 font-bold text-slate-800 border-t border-b border-indigo-200 print:break-inside-avoid">
                                    <td colspan="2" class="p-3 text-right text-indigo-900 uppercase">Subtotal <?= htmlspecialchars($armador_actual) ?>:</td>
                                    <td class="p-3 text-center text-pink-600 font-extrabold"><?= $subtotal_piezas ?> pzas</td>
                                    <td colspan="3" class="p-3 text-left text-slate-600 font-semibold">(<?= $subtotal_modelos ?> modelos: <span class="text-emerald-700"><?= $subtotal_completados ?> completados</span>, <span class="text-amber-700"><?= $subtotal_pendientes ?> pendientes</span>)</td>
                                </tr>
                    <?php
                                $subtotal_modelos = 0;
                                $subtotal_piezas = 0;
                                $subtotal_completados = 0;
                                $subtotal_pendientes = 0;
                            }

                            $armador_actual = $nombre_arm;
                            $subtotal_modelos++;
                            $subtotal_piezas += $cantidad_pzas;
                            if ($es_completado) {
                                $subtotal_completados++;
                            } else {
                                $subtotal_pendientes++;
                            }

                            $badge = $es_completado ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800';
                    ?>
                            <tr class="hover:bg-slate-50 print:break-inside-avoid">
                                <td class="p-3 font-bold text-slate-700"><?= htmlspecialchars($row['nombre_armador']) ?></td>
                                <td class="p-3 font-bold text-slate-900"><?= htmlspecialchars($row['nombre_producto']) ?></td>
                                <td class="p-3 text-center font-extrabold text-pink-600"><?= $row['cantidad'] ?></td>
                                <td class="p-3 text-center font-semibold"><?= $row['prioridad'] ?></td>
                                <td class="p-3 text-center">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase <?= $badge ?>">
                                        <?= ucfirst($row['estatus']) ?>
                                    </span>
                                </td>
                                <td class="p-3 text-slate-500"><?= $row['fecha_asignacion'] ?></td>
                            </tr>
                        <?php endforeach; ?>

                        <!-- Subtotal del último armador -->
                        <tr class="bg-indigo-50/80 font-bold text-slate-800 border-t border-b border-indigo-200 print:break-inside-avoid">
                            <td colspan="2" class="p-3 text-right text-indigo-900 uppercase">Subtotal <?= htmlspecialchars($armador_actual) ?>:</td>
                            <td class="p-3 text-center text-pink-600 font-extrabold"><?= $subtotal_piezas ?> pzas</td>
                            <td colspan="3" class="p-3 text-left text-slate-600 font-semibold">(<?= $subtotal_modelos ?> modelos: <span class="text-emerald-700"><?= $subtotal_completados ?> completados</span>, <span class="text-amber-700"><?= $subtotal_pendientes ?> pendientes</span>)</td>
                        </tr>

                        <!-- Gran Total General -->
                        <tr class="bg-slate-200 border-t-2 border-slate-400 font-black text-slate-900 print:break-inside-avoid">
                            <td colspan="2" class="p-3 text-right uppercase tracking-wider text-slate-900">Gran Total General:</td>
                            <td class="p-3 text-center text-pink-700"><?= $total_general_piezas ?> pzas</td>
                            <td colspan="3" class="p-3 text-left text-slate-800">(<?= $total_general_modelos ?> asignaciones: <span class="text-emerald-800"><?= $total_general_completados ?> completados</span>, <span class="text-amber-800"><?= $total_general_pendientes ?> pendientes</span>)</td>
                        </tr>

                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="p-8 text-center text-slate-500 font-bold bg-slate-50">No hay tareas de producción asignadas actualmente.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div>
</body>
</html>
<?php $conexion->close(); ?>