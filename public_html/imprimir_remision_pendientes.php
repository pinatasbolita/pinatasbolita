<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';
if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: login_admin.php");
    exit();
}

require_once 'conexion.php';

$folio = trim($_GET['folio'] ?? '');
if (empty($folio)) die("Folio no especificado.");

// Buscar el pedido
$stmt = $conexion->prepare("
    SELECT p.*, c.nombre_negocio, c.nombre_responsable, c.telefono
    FROM pedidos p
    LEFT JOIN clientes c ON p.cliente_id = c.id
    WHERE p.folio_pedido = ?
");
$stmt->bind_param("s", $folio);
$stmt->execute();
$pedido = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pedido) die("El pedido con folio " . htmlspecialchars($folio) . " no fue encontrado.");

$pedido_id = $pedido['id'];
$nombre_cliente = $pedido['nombre_negocio'] ?? 'Mostrador';
if (!empty($pedido['nombre_responsable'])) $nombre_cliente .= ' (' . $pedido['nombre_responsable'] . ')';

// Detalles
$stmt_det = $conexion->prepare("
    SELECT d.*, pr.nombre
    FROM pedido_detalle d
    JOIN productos pr ON d.producto_id = pr.id
    WHERE d.pedido_id = ?
    ORDER BY pr.nombre ASC
");
$stmt_det->bind_param("i", $pedido_id);
$stmt_det->execute();
$detalles = $stmt_det->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_det->close();

$entregados = array_filter($detalles, fn($d) => $d['cantidad_entregada'] > 0);
$pendientes = array_filter($detalles, fn($d) => $d['cantidad_pendiente'] > 0);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Remisión con Pendientes - Piñatas Bolita</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: white; }
        }
    </style>
</head>
<body class="bg-gray-100 p-4 md:p-8 font-sans text-gray-800">
    <div class="max-w-3xl mx-auto mb-4 no-print flex justify-between">
        <a href="admin_v2/?modulo=pedidos" class="text-pink-600 hover:text-pink-800 font-bold"><i class="fas fa-arrow-left mr-2"></i>Regresar a Pedidos</a>
        <button onclick="window.print()" class="bg-pink-600 text-white px-4 py-2 rounded shadow hover:bg-pink-700 font-bold"><i class="fas fa-print mr-2"></i>Imprimir Nota</button>
    </div>

    <div class="max-w-3xl mx-auto bg-white p-8 rounded shadow-sm">
        <!-- Encabezado -->
        <div class="flex justify-between items-start mb-8 border-b pb-4">
            <div>
                <h1 class="text-2xl font-bold text-pink-600">Piñatas Bolita</h1>
                <p class="text-sm text-gray-500">Piñatas Artesanales Mexicanas</p>
                <p class="text-sm text-gray-500">www.pinatasbolita.com</p>
            </div>
            <div class="text-right">
                <div class="inline-block bg-pink-100 text-pink-800 font-bold px-3 py-1 rounded mb-2 text-sm">NOTA DE REMISIÓN</div>
                <p class="text-sm"><strong>Folio:</strong> <?= htmlspecialchars($pedido['folio_pedido']) ?></p>
                <p class="text-sm"><strong>Fecha pedido:</strong> <?= date('d/m/Y H:i', strtotime($pedido['fecha_pedido'])) ?></p>
                <p class="text-sm text-gray-500 text-xs">Impresión: <?= date('d/m/Y H:i') ?></p>
            </div>
        </div>

        <!-- Cliente -->
        <div class="bg-gray-50 p-4 rounded mb-6 border border-gray-200">
            <p class="text-sm"><strong>Distribuidor/Cliente:</strong> <?= htmlspecialchars($nombre_cliente) ?></p>
        </div>

        <!-- Entregado Hoy -->
        <?php if (!empty($entregados)): ?>
        <h2 class="font-bold text-lg mb-2 text-gray-800"><i class="fas fa-check-circle text-green-500 mr-2"></i>Entregado Hoy</h2>
        <table class="w-full text-left text-sm mb-6">
            <thead class="bg-gray-100 border-b">
                <tr>
                    <th class="p-2 w-16 text-center">Cant.</th>
                    <th class="p-2">Producto</th>
                    <th class="p-2 text-right">Precio</th>
                    <th class="p-2 text-right">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $total_entregado = 0;
                foreach ($entregados as $e): 
                    $subtotal = $e['cantidad_entregada'] * $e['precio_unitario'];
                    $total_entregado += $subtotal;
                ?>
                <tr class="border-b border-gray-100">
                    <td class="p-2 text-center font-bold text-pink-600"><?= $e['cantidad_entregada'] ?></td>
                    <td class="p-2 uppercase"><?= htmlspecialchars($e['nombre']) ?></td>
                    <td class="p-2 text-right text-gray-500">$<?= number_format($e['precio_unitario'], 2) ?></td>
                    <td class="p-2 text-right font-bold">$<?= number_format($subtotal, 2) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="p-2 text-right font-bold">TOTAL ENTREGADO HOY:</td>
                    <td class="p-2 text-right font-bold text-green-600">$<?= number_format($total_entregado, 2) ?></td>
                </tr>
            </tfoot>
        </table>
        <?php endif; ?>

        <!-- Pendientes -->
        <?php if (!empty($pendientes)): ?>
        <div class="mt-8 border-t-2 border-dashed border-gray-300 pt-6">
            <h2 class="font-bold text-lg mb-2 text-gray-800"><i class="fas fa-tools text-orange-500 mr-2"></i>Pendiente de Entrega (En Producción)</h2>
            <table class="w-full text-left text-sm mb-4">
                <thead class="bg-orange-50 border-b border-orange-200">
                    <tr>
                        <th class="p-2 w-16 text-center text-orange-800">Cant.</th>
                        <th class="p-2 text-orange-800">Producto</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $total_pendiente = 0;
                    foreach ($pendientes as $p): 
                        $total_pendiente += $p['cantidad_pendiente'];
                    ?>
                    <tr class="border-b border-gray-100 bg-orange-50/30">
                        <td class="p-2 text-center font-bold text-orange-600"><?= $p['cantidad_pendiente'] ?></td>
                        <td class="p-2 uppercase text-gray-700"><?= htmlspecialchars($p['nombre']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="2" class="p-2 text-right font-bold text-orange-700">TOTAL PENDIENTE: <?= $total_pendiente ?> pza(s)</td>
                    </tr>
                </tfoot>
            </table>
            
            <div class="bg-orange-100 border-l-4 border-orange-500 text-orange-800 p-4 rounded text-sm italic">
                <i class="fas fa-info-circle mr-2"></i>
                Tu pedido de las piñatas que no se surtieron está en producción y se entregará en un plazo aproximado de 3 a 5 días hábiles.
            </div>
        </div>
        <?php endif; ?>

        <div class="text-xs text-gray-500 mt-8 border-t pt-4 text-center">
            Mercancía revisada y entregada en buenas condiciones.
        </div>
    </div>
</body>
</html>
