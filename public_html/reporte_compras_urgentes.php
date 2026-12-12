<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';
if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: login_admin.php");
    exit();
}

// Conexión centralizada
require_once 'conexion.php';

$sql_compras = "
    SELECT m.*, c.nombre as nombre_categoria 
    FROM inventario_materiales m 
    JOIN categorias_materiales c ON m.categoria_id = c.id 
    WHERE (m.comprar = 1 OR m.urgente = 1)
      AND m.deleted_at IS NULL
      AND c.deleted_at IS NULL
    ORDER BY c.nombre ASC, m.nombre_material ASC
";
$resultado = $conexion->query($sql_compras);
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte de Compras y Urgencias | Piñatas Bolita</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Poppins', sans-serif; background: white; }
        @media print {
            .no-print { display: none !important; }
            body { padding: 0 !important; }
        }
    </style>
</head>
<body class="text-slate-800 p-4 max-w-5xl mx-auto">
    
    <div class="flex justify-between items-center border-b-2 border-pink-600 pb-3 mb-4">
        <div class="flex items-center gap-3">
            <img src="https://www.pinatasbolita.com/Logo%20Pi%C3%B1atas%20Bolita_A.png" alt="Piñatas Bolita" class="w-12 h-12 object-contain">
            <div>
                <h1 class="text-xl font-black text-slate-900">Piñatas Bolita</h1>
                <p class="text-[11px] text-slate-500 font-semibold uppercase tracking-wider">Reporte de Insumos a Comprar y Materiales Urgentes</p>
            </div>
        </div>
        <div class="text-right text-xs text-slate-500">
            <p><strong>Fecha de Emisión:</strong> <?= date('d/m/Y') ?></p>
            <div class="mt-1.5 no-print space-x-2">
                <button onclick="window.print()" class="px-3 py-1.5 bg-slate-800 hover:bg-slate-900 text-white font-bold rounded-lg shadow transition text-xs">
                    <i class="fa-solid fa-print mr-1"></i> Imprimir / PDF
                </button>
                <a href="admin_inventario.php" class="px-3 py-1.5 bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold rounded-lg transition text-xs">
                    Regresar
                </a>
            </div>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
            <thead>
                <tr class="bg-slate-100 border-b border-slate-300 text-slate-700">
                    <th class="py-1.5 px-3">Clasificación / Categoría</th>
                    <th class="py-1.5 px-3">Material / Variante</th>
                    <th class="py-1.5 px-3 text-center">Nivel de Stock</th>
                    <th class="py-1.5 px-3 text-center">Estatus Requerido</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                <?php if ($resultado && $resultado->num_rows > 0): ?>
                    <?php while ($row = $resultado->fetch_assoc()): 
                        $badge_stock_map = ['optimo'=>'bg-emerald-100 text-emerald-800','medio'=>'bg-blue-100 text-blue-800','critico'=>'bg-amber-100 text-amber-800','agotado'=>'bg-red-100 text-red-800'];
                        $badge_stock = $badge_stock_map[$row['nivel_stock']] ?? 'bg-slate-100 text-slate-800';
                    ?>
                        <tr class="hover:bg-slate-50 <?= $row['urgente'] == 1 ? 'bg-red-50/40' : '' ?>">
                            <td class="py-1 px-3 font-bold text-slate-700"><?= htmlspecialchars($row['nombre_categoria']) ?></td>
                            <td class="py-1 px-3 font-bold text-slate-900"><?= htmlspecialchars($row['nombre_material']) ?></td>
                            <td class="py-1 px-3 text-center">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase <?= $badge_stock ?>">
                                    <?= ucfirst($row['nivel_stock']) ?>
                                </span>
                            </td>
                            <td class="py-1 px-3 text-center space-x-1">
                                <?php if($row['comprar'] == 1): ?>
                                    <span class="px-1.5 py-0.5 bg-purple-100 text-purple-700 rounded text-[10px] font-bold">Comprar</span>
                                <?php endif; ?>
                                <?php if($row['urgente'] == 1): ?>
                                    <span class="px-1.5 py-0.5 bg-red-600 text-white rounded text-[10px] font-black">URGENTE</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4" class="p-6 text-center text-slate-400 text-sm font-semibold">
                            🎉 ¡Excelente noticia! No hay materiales marcados para comprar o con estatus urgente en este momento.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</body>
</html>
<?php $conexion->close(); ?>