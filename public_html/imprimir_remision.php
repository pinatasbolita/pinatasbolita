<?php
session_start();

// Detectar desde dónde vino el usuario
$volver_v2 = (($_GET['volver'] ?? '') === 'admin_v2');
$url_volver = $volver_v2 ? 'admin_v2/?modulo=ventas' : 'admin_inventario.php';

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: login_admin.php");
    exit();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once 'conexion.php';

// ============================================================
// HELPER: formatea moneda sin decimales innecesarios
// ============================================================
function formatoMoneda($valor) {
    $v = floatval($valor);
    if (abs($v - round($v)) < 0.001) {
        return number_format($v, 0, '.', ',');
    }
    return number_format($v, 2, '.', ',');
}

$folio = trim($_GET['folio'] ?? '');
if (empty($folio)) {
    die("Folio no especificado.");
}

try {
    $stmt = $conexion->prepare("
        SELECT v.*, c.nombre_negocio, c.nombre_responsable, c.telefono, c.email 
        FROM ventas v 
        LEFT JOIN clientes c ON v.cliente_id = c.id 
        WHERE v.folio_venta = ?
    ");
    $stmt->bind_param("s", $folio);
    $stmt->execute();
    $resultado = $stmt->get_result();

    if ($v = $resultado->fetch_assoc()) {
        $venta_id = intval($v['id']);
        $nombre_cliente_completo = $v['nombre_negocio'] ?? 'Mostrador';
        if (!empty($v['nombre_responsable'])) {
            $nombre_cliente_completo .= ' (' . $v['nombre_responsable'] . ')';
        }
    } else {
        die("La venta con folio " . htmlspecialchars($folio) . " no fue encontrada.");
    }
    $stmt->close();

    $stmt_det = $conexion->prepare("
        SELECT vd.*, p.nombre 
        FROM ventas_detalle vd 
        JOIN productos p ON vd.producto_id = p.id 
        WHERE vd.venta_id = ? 
        ORDER BY p.nombre ASC
    ");
    $stmt_det->bind_param("i", $venta_id);
    $stmt_det->execute();
    $res_det = $stmt_det->get_result();

} catch (Exception $e) {
    error_log('Error en imprimir_remision: ' . $e->getMessage());
    die("Error al generar la remisión. Inténtalo más tarde.");
}

date_default_timezone_set('America/Mexico_City');
$fecha_impresion = date('d/m/Y H:i');
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <title>Nota de Remisión - <?= htmlspecialchars($v['folio_venta']) ?></title>
    <link rel="stylesheet" href="css/tailwind.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Poppins', sans-serif; background: #fff; color: #1e293b; }
        
        @media print {
            @page { 
                size: letter; 
                margin: 6mm 10mm; 
            }
            body { 
                background: #fff; 
                print-color-adjust: exact; 
                -webkit-print-color-adjust: exact; 
            }
            .no-print { display: none !important; }
            .print-container { 
                box-shadow: none !important; 
                border: none !important; 
                margin: 0 !important; 
                padding: 0 !important; 
                width: 100% !important; 
                max-width: 100% !important; 
            }
            /* Forzar layout horizontal del encabezado al imprimir */
            .print-container > div:first-of-type {
                flex-direction: row !important;
                justify-content: space-between !important;
                align-items: center !important;
            }
            .print-container > div:first-of-type > div:first-of-type {
                align-items: flex-start !important;
                text-align: left !important;
                width: auto !important;
            }
            .print-container > div:first-of-type > div:last-of-type {
                width: auto !important;
            }
        }

        @media (max-width: 640px) {
            .print-container > div:first-of-type {
                flex-direction: row !important;
                justify-content: space-between !important;
                align-items: center !important;
            }
            .print-container > div:first-of-type > div:first-of-type {
                align-items: flex-start !important;
                text-align: left !important;
                width: auto !important;
            }
            .print-container > div:first-of-type > div:last-of-type {
                width: auto !important;
            }
        }
    </style>
</head>
<body class="p-2 sm:p-4 flex flex-col items-center min-h-screen">

    <!-- BARRA DE ACCIÓN (Se oculta al imprimir) -->
    <div class="no-print mb-4 flex gap-4 w-full max-w-2xl justify-between items-center bg-slate-100 p-3 rounded-2xl border border-slate-200">
        <a href="<?= htmlspecialchars($url_volver) ?>" class="px-4 py-1 bg-white border border-slate-300 text-slate-700 font-bold rounded-xl text-sm hover:bg-slate-50 transition shadow-sm">
            ← Regresar al Panel
        </a>
        <button onclick="window.print()" class="px-6 py-1 bg-[#D90D98] hover:bg-pink-700 text-white font-bold rounded-xl text-sm uppercase tracking-wider transition shadow-md flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
            Imprimir Nota
        </button>
    </div>

    <!-- NOTA DE REMISIÓN -->
    <div class="print-container w-full max-w-2xl bg-white border border-slate-200 rounded-3xl p-4 sm:p-5 shadow-lg space-y-2">
        
        <!-- ENCABEZADO CON LOGO Y TEXTOS -->
        <div class="flex flex-col sm:flex-row justify-between items-center sm:items-center border-b border-slate-200 pb-2 gap-2">
            
            <div class="flex flex-col items-center sm:items-start text-center sm:text-left w-full sm:w-auto leading-tight">
                <img src="https://pinatasbolita.com/Logo Piñatas Bolita Final.jpg" alt="Piñatas Bolita Logo" class="w-20 h-20 object-contain rounded-xl border border-slate-200 bg-white shadow-sm mb-1">
                <h1 class="text-[15px] font-bold text-[#D90D98] tracking-tight">Piñatas Artesanales Mexicanas</h1>
                <p class="text-[11px] text-slate-500 font-semibold">www.pinatasbolita.com</p>
            </div>

            <div class="text-center shrink-0 w-full sm:w-auto flex flex-col items-center leading-tight">
                <span class="inline-block bg-pink-50 text-[#D90D98] font-extrabold px-3 py-0.5 rounded-xl text-[11px] uppercase tracking-wider mb-1">
                    Nota de Remisión
                </span>
                <div class="text-[13px] font-bold text-slate-800">Folio: <?= htmlspecialchars($v['folio_venta']) ?></div>
                <div class="text-[11px] text-slate-500">Fecha de venta: <?= date('d/m/Y H:i', strtotime($v['fecha_venta'])) ?></div>
                <div class="text-[11px] text-slate-400">Impresión: <?= $fecha_impresion ?></div>
            </div>
        </div>

        <!-- DATOS DEL DISTRIBUIDOR -->
        <div class="bg-slate-50 rounded-xl p-2.5 border border-slate-100 flex justify-between items-center">
            <div>
                <span class="text-[13px] font-bold text-[#D90D98] tracking-tight">Distribuidor/Cliente: </span>
                <span class="text-[13px] font-bold text-slate-800 tracking-tight"><?= htmlspecialchars($nombre_cliente_completo) ?></span>
            </div>
        </div>

        <!-- TABLA DE PRODUCTOS -->
        <div>
            <table class="w-full text-left border-collapse text-[13px]">
                <thead>
                    <tr class="border-b-2 border-slate-200 text-slate-600 text-[11px]">
                        <th class="py-1 px-1 font-bold w-16 text-center">Cant.</th>
                        <th class="py-1 px-1 font-bold">Producto/Piñata</th>
                        <th class="py-1 px-1 font-bold text-right w-24">Precio</th>
                        <th class="py-1 px-1 font-bold text-right w-24">Subtotal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 leading-tight">
                    <?php while ($item = $res_det->fetch_assoc()): ?>
                        <tr>
                            <td class="py-0.5 px-1 font-bold text-pink-600 text-center text-[13px]"><?= intval($item['cantidad']) ?></td>
                            <td class="py-0.5 px-1 font-semibold text-slate-800 uppercase text-[13px]"><?= htmlspecialchars($item['nombre']) ?></td>
                            <td class="py-0.5 px-1 text-right text-slate-600 text-[13px]">$<?= formatoMoneda($item['precio_unitario']) ?></td>
                            <td class="py-0.5 px-1 text-right font-bold text-slate-800 text-[13px]">$<?= formatoMoneda($item['subtotal']) ?></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>

        <!-- PIE DE PÁGINA / TOTALES -->
        <div class="border-t border-slate-200 pt-1 flex justify-between items-end mt-1">
            <div class="text-[11px] text-slate-500 font-medium leading-tight">
                <p class="text-amber-700 font-bold mb-1">
                    <i class="fa-solid fa-file-invoice"></i>
                    Si requiere factura, se deberá agregar el IVA correspondiente.
                </p>
                <p>¡Gracias por su preferencia!</p>
                <p>Mercancía revisada y entregada en buenas condiciones.</p>
            </div>
            <div class="w-64 space-y-1">
                <div class="flex justify-between text-slate-600 text-[13px] px-2">
                    <span>Total de Piezas:</span>
                    <span class="font-bold text-slate-800"><?= $v['total_piezas'] ?> pzas</span>
                </div>
                <div class="flex justify-between items-center bg-slate-50 p-2 rounded-xl border border-slate-200">
                    <span class="font-bold text-slate-700 uppercase tracking-wider text-[11px]">Total a Pagar:</span>
                    <span class="font-extrabold text-emerald-600 text-[15px]">$<?= formatoMoneda($v['precio_de_venta']) ?></span>
                </div>
                <div class="text-right text-[10px] text-slate-500 italic px-2">
                    * Precios sin IVA
                </div>
            </div>
        </div>

        <!-- FIRMAS -->
        <div class="pt-4 mt-2 grid grid-cols-2 gap-12 text-center text-[11px] text-slate-500 font-medium">
            <div class="border-t-2 border-slate-300 pt-1">Entregado Nombre/Firma(Piñatas Bolita)</div>
            <div class="border-t-2 border-slate-300 pt-1">Recibió de Conformidad Nombre/Firma (Cliente/Distribuidor)</div>
        </div>

    </div>

</body>
</html>
<?php 
$stmt_det->close();
$conexion->close(); 
?>