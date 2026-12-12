<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';
if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: login_admin.php");
    exit();
}

// Conexión centralizada
require_once 'conexion.php';

$query = "SELECT * FROM productos WHERE cantidad_disponible BETWEEN 1 AND 3 AND deleted_at IS NULL ORDER BY cantidad_disponible ASC, nombre ASC";
$resultado = $conexion->query($query);
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <title>Reporte: Stock Crítico | Piñatas Bolita</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Poppins', sans-serif; background: #f8fafc; }
        @media print {
            @page { size: letter; margin: 10mm 8mm; }
            .no-print { display: none !important; }
            body { background: #fff; font-size: 12px; }
            .print-container { box-shadow: none !important; border: none !important; padding: 0 !important; margin: 0 !important; max-width: 100% !important; }
            table { width: 100%; border-collapse: collapse; }
            th { background-color: #f1f5f9 !important; -webkit-print-color-adjust: exact; color-adjust: exact; }
        }
    </style>
</head>
<body class="text-slate-800 p-4 sm:p-8">
    <div class="max-w-4xl mx-auto bg-white p-6 sm:p-8 rounded-2xl shadow-sm border border-slate-200 print-container">
        
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 border-b-2 border-amber-200 pb-4 mb-6">
            <div class="flex items-center gap-3">
                <img src="https://www.pinatasbolita.com/Logo%20Pi%C3%B1atas%20Bolita_A.png" alt="Piñatas Bolita" class="w-14 h-14 object-contain">
                <div>
                    <h1 class="text-xl font-black text-[#D90D98] tracking-wide">Piñatas Bolita</h1>
                    <p class="text-[11px] text-slate-500 font-semibold">Piñatas Artesanales Mexicanas</p>
                    <p class="text-[10px] text-slate-400">www.pinatasbolita.com</p>
                </div>
            </div>
            <div class="text-center sm:text-right">
                <span class="inline-block bg-amber-50 border border-amber-200 text-amber-800 px-3 py-1 rounded-lg font-bold text-xs uppercase tracking-wide">
                    <i class="fa-solid fa-circle-exclamation mr-1"></i> Stock Crítico
                </span>
                <p class="text-[11px] text-slate-500 mt-1">Modelos con 1 a 3 piezas (riesgo de desabasto)</p>
                <p class="text-[10px] text-slate-400 mt-0.5">Emisión: <?= date('d/m/Y H:i') ?></p>
            </div>
        </div>

        <div class="mb-4 flex justify-between items-center">
            <span class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-1.5 rounded-lg font-bold text-sm">
                Modelos en riesgo: <?= $resultado->num_rows ?>
            </span>
            <div class="no-print flex gap-2">
                <button onclick="window.print()" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-xl text-xs uppercase transition shadow-sm flex items-center gap-2"><i class="fa-solid fa-print"></i> Imprimir</button>
                <a href="admin_inventario.php" class="px-4 py-2 bg-slate-100 text-slate-700 font-bold rounded-xl text-xs uppercase border border-slate-300 hover:bg-slate-200 transition">Volver</a>
            </div>
        </div>

        <div class="overflow-x-auto border border-slate-200 rounded-xl">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-slate-100 border-b-2 border-slate-200 text-slate-700">
                        <th class="p-3 w-16 text-center font-bold">#</th>
                        <th class="p-3 font-bold">Producto / Piñata</th>
                        <th class="p-3 text-center font-bold w-32">Stock Físico</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if ($resultado->num_rows > 0): $i=1; ?>
                        <?php while ($row = $resultado->fetch_assoc()): ?>
                            <tr class="hover:bg-slate-50 print:break-inside-avoid">
                                <td class="p-3 text-center text-slate-400 font-medium"><?= $i++ ?></td>
                                <td class="p-3 font-bold text-slate-800 uppercase text-xs tracking-wide"><?= htmlspecialchars($row['nombre']) ?></td>
                                <td class="p-3 text-center font-extrabold text-amber-600"><?= $row['cantidad_disponible'] ?> pzas</td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="3" class="p-8 text-center text-slate-500 font-bold bg-slate-50">No tienes productos en nivel crítico actualmente.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>
<?php $conexion->close(); ?>