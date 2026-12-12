<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';
if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: login_admin.php");
    exit();
}

// Conexión centralizada
require_once 'conexion.php';

// Procesar la actualización masiva si se envía el formulario
$mensaje = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['actualizar_masivo'])) {
    if (isset($_POST['stocks']) && is_array($_POST['stocks'])) {
        $conexion->begin_transaction();
        try {
            $stmt = $conexion->prepare("UPDATE productos SET cantidad_disponible = ? WHERE id = ?");
            foreach ($_POST['stocks'] as $prod_id => $nueva_cantidad) {
                $p_id = intval($prod_id);
                $n_cant = max(0, intval($nueva_cantidad));
                $stmt->bind_param("ii", $n_cant, $p_id);
                $stmt->execute();
            }
            $stmt->close();
            $conexion->commit();
            $mensaje = "¡Inventario actualizado de forma exitosa!";
        } catch (Exception $e) {
            $conexion->rollback();
            error_log('Error en actualizacion_flash_stock: ' . $e->getMessage());
            $mensaje = "Error al actualizar el inventario. No se aplicó ningún cambio.";
        }
    }
}

// Consultar todos los productos activos ordenados alfabéticamente
$resultado = $conexion->query("SELECT id, nombre, img, cantidad_disponible FROM productos WHERE deleted_at IS NULL ORDER BY nombre ASC");
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Actualización Masiva de Stock | Piñatas Bolita</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>body { font-family: 'Poppins', sans-serif; background: #f8fafc; }</style>
</head>
<body class="text-slate-800 p-6">
    <div class="max-w-4xl mx-auto space-y-6">
        
        <div class="flex justify-between items-center bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
            <div>
                <h1 class="text-xl font-bold text-[#6a0973]"><i class="fa-solid fa-bolt text-pink-600 mr-2"></i> Formato Flash de Inventario</h1>
                <p class="text-xs text-slate-500 mt-1">Modifica las cantidades directamente y guarda todo con el botón inferior.</p>
            </div>
            <a href="admin_inventario.php" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition">← Volver al Panel</a>
        </div>

        <?php if (!empty($mensaje)): ?>
            <div class="bg-emerald-100 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-sm font-bold flex items-center gap-2">
                <i class="fa-solid fa-check-circle"></i> <?= $mensaje ?>
            </div>
        <?php endif; ?>

        <form action="actualizacion_flash_stock.php" method="POST" class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200 space-y-6">
            <input type="hidden" name="actualizar_masivo" value="1">
            
            <div class="overflow-x-auto max-h-[500px] overflow-y-auto pr-2">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 sticky top-0">
                            <th class="p-3">Personaje / Imagen</th>
                            <th class="p-3">Nombre de la Piñata</th>
                            <th class="p-3 text-center">Cantidad Disponible (Stock)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php while ($row = $resultado->fetch_assoc()): ?>
                            <tr class="hover:bg-slate-50">
                                <td class="p-3">
                                    <img src="<?= htmlspecialchars($row['img']) ?>" class="w-12 h-12 object-cover rounded-xl border border-slate-200 shadow-sm">
                                </td>
                                <td class="p-3 font-bold text-slate-900 text-sm">
                                    <?= htmlspecialchars($row['nombre']) ?>
                                </td>
                                <td class="p-3 text-center">
                                    <input type="number" name="stocks[<?= $row['id'] ?>]" min="0" value="<?= $row['cantidad_disponible'] ?>" class="w-28 text-center border-2 border-slate-300 rounded-xl py-2 font-bold text-base text-pink-600 focus:border-pink-500 focus:outline-none">
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

            <button type="submit" class="w-full py-4 bg-gradient-to-r from-pink-500 to-purple-600 hover:from-pink-600 hover:to-purple-700 text-white font-bold rounded-xl shadow-lg transition text-sm uppercase tracking-wider">
                <i class="fa-solid fa-floppy-disk mr-2"></i> Guardar Todo el Inventario Masivamente
            </button>
        </form>
    </div>
</body>
</html>
<?php $conexion->close(); ?>