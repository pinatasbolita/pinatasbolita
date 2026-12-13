<?php
ini_set('session.gc_maxlifetime', '28800');
ini_set('session.save_path', '/home/pinatasb/tmp_sessions');
session_set_cookie_params([
    'lifetime' => 28800,
    'path'     => '/',
    'domain'   => '',
    'secure'   => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);
require_once __DIR__ . '/admin_v2/includes/session_init.php';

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
$formato = trim($_GET['formato'] ?? 'carta');
if (!in_array($formato, ['carta', 'ticket'], true)) $formato = 'carta';
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <link href="https://fonts.googleapis.com/css2?family=Roboto+Mono:wght@400;700&display=swap" rel="stylesheet">
    <meta charset="UTF-8">
    <title>Nota de Remisión - <?= htmlspecialchars($v['folio_venta']) ?></title>
    <link rel="stylesheet" href="css/tailwind.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: "Poppins", sans-serif; background: #fff; color: #1e293b; }

        /* ═══ FORMATO CARTA (Restaurado) ═══ */
        @page {
            size: letter;
            margin: 6mm 10mm;
        }
@media print {
    .no-print { display: none !important; }
}

        @media print {
            body { 
                background: #fff; 
                print-color-adjust: exact; 
                -webkit-print-color-adjust: exact; 
            }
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
        /* ═══ FORMATO TICKET 58mm ═══ */
        /* ─── FORMATO TICKET 58mm (CORREGIDO) ─── */
        body.ticket-mode {
            font-family: Arial, Helvetica, sans-serif;
            font-weight: bold;
            width: 58mm;
            max-width: 58mm;
            margin: 0 auto;
            padding: 0;
            background: #fff;
            color: #000;
            font-size: 12px;
            line-height: 1.2;
        }
        body.ticket-mode .ticket-container {
            width: 54mm;
            padding: 1mm 2mm;
            margin: 0 auto;
        }
        body.ticket-mode .ticket-center { text-align: center; }
        body.ticket-mode .ticket-right { text-align: right; }
        body.ticket-mode .ticket-title { font-size: 14px; font-weight: bold; }
        body.ticket-mode .ticket-sub { font-size: 11px; }
        body.ticket-mode .ticket-hr {
            border: none;
            border-top: 1px dashed #000;
            margin: 2mm 0;
        }
        body.ticket-mode table {
            width: 100%; table-layout: fixed;
            border-collapse: collapse;
            font-size: 12px;
        }
        body.ticket-mode th {
            text-align: left;
            font-size: 11px;
            border-bottom: 1px solid #000;
            padding: 1mm 0;
        }
        body.ticket-mode td {
            padding: 0.5mm 0; word-wrap: break-word; overflow: hidden;
            vertical-align: top;
        }
        body.ticket-mode .ticket-total {
            font-size: 13px;
            font-weight: bold;
        }
        @page {
            size: 58mm auto;
            margin: 0;
        }
            }
        }
    
        @media print {
            body.ticket-mode {
                width: 58mm !important;
                max-width: 58mm !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            body.ticket-mode .ticket-container {
                width: 54mm !important;
                padding: 1mm 2mm !important;
                margin: 0 auto !important;
            }
            body.ticket-mode .no-print,
            body.ticket-mode .ticket-container .no-print,
            body.ticket-mode .ticket-container > .no-print {
                display: none !important;
                visibility: hidden !important;
                height: 0 !important;
                overflow: hidden !important;
            }
            @page {
                size: 58mm auto;
                margin: 0;
            }
            /* Forzar ocultamiento del botón de imprimir */
            body.ticket-mode .ticket-container > .no-print,
            body.ticket-mode .ticket-container .no-print {
                display: none !important;
                visibility: hidden !important;
                height: 0 !important;
                width: 0 !important;
                overflow: hidden !important;
                margin: 0 !important;
                padding: 0 !important;
            }
        }
</style>
</head>
<body class="<?= $formato === 'ticket' ? 'ticket-mode' : 'p-2 sm:p-4 flex flex-col items-center min-h-screen' ?>">
    <?php if ($formato === 'ticket'): ?>
    <!-- ═══ FORMATO TICKET 58mm ═══ -->
    
    <!-- BARRA DE ACCIÓN PARA TICKET (Se oculta al imprimir) -->
    <div class="no-print" style="text-align: center; margin-bottom: 15px; padding: 10px; background: #f1f5f9; border-radius: 8px; width: 100%; max-width: 58mm; box-sizing: border-box;">
        <button onclick="window.print()" style="padding: 8px 16px; background: #D90D98; color: white; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 12px; width: 100%; margin-bottom: 5px;">
            🖨️ Imprimir Ticket
        </button>
        <a href="<?= htmlspecialchars($url_volver) ?>" style="display: block; padding: 8px 16px; background: #e2e8f0; color: #333; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: bold; width: 100%; box-sizing: border-box; text-align: center;">
            ← Regresar
        </a>
    </div>

    <div class="ticket-container">


        <!-- Header -->
        <div class="ticket-center">
            <img src="https://pinatasbolita.com/Logo%20Icono%20PB.png" alt="Piñatas Bolita" style="width: 18mm; max-width: 18mm; height: auto; display: block; margin: 0 auto 1mm auto; filter: grayscale(100%) contrast(1.5);">
            <div class="ticket-title">PIÑATAS BOLITA</div>
            <div class="ticket-sub">Piñatas Artesanales Mexicanas</div>
            <div class="ticket-sub">www.pinatasbolita.com</div>
        </div>

        <hr class="ticket-hr">

        <!-- Info venta -->
        <div>
            <div><b>Folio:</b> <?= htmlspecialchars($v['folio_venta']) ?></div>
            <div><b>Fecha:</b> <?= date('d/m/Y H:i', strtotime($v['fecha_venta'])) ?></div>
            <div><b>Impresión:</b> <?= $fecha_impresion ?></div>
        </div>

        <hr class="ticket-hr">

        <!-- Cliente -->
        <div>
            <div><b>Cliente:</b></div>
            <div><?= htmlspecialchars($nombre_cliente_completo) ?></div>
        </div>

        <hr class="ticket-hr">

        <!-- Productos -->
        <table>
            <thead>
                <tr>
                    <th style="width: 8mm;">Cant</th>
                    <th>Producto</th>
                    <th style="width: 15mm; text-align: right;">Subtot</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $res_det->data_seek(0);
                while ($item = $res_det->fetch_assoc()): ?>
                    <tr>
                        <td><?= intval($item['cantidad']) ?></td>
                        <td><?= htmlspecialchars(mb_strimwidth($item['nombre'], 0, 14, '…')) ?></td>
                        <td style="text-align: right;">$<?= formatoMoneda($item['subtotal']) ?></td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>

        <hr class="ticket-hr">

        <!-- Totales -->
        <div>
            <div style="display: flex; justify-content: space-between;">
                <span>Total piezas:</span>
                <span><b><?= $v['total_piezas'] ?></b></span>
            </div>
            <div style="display: flex; justify-content: space-between; margin-top: 1mm;" class="ticket-total">
                <span>TOTAL:</span>
                <span>$<?= formatoMoneda($v['precio_de_venta']) ?></span>
            </div>
        </div>

        <hr class="ticket-hr">

        <!-- Nota -->
        <div class="ticket-sub ticket-center">
            Si requiere factura, se deberá<br>
            agregar el IVA correspondiente.
        </div>
        <div class="ticket-sub ticket-center" style="margin-top: 2mm;">
            ¡Gracias por su preferencia!
        </div>

        <hr class="ticket-hr">

        <!-- Firmas -->
        <div class="ticket-sub" style="margin-top: 4mm;">
            <div style="display: flex; justify-content: space-between;">
                <div style="width: 45%; border-top: 1px solid #000; text-align: center; padding-top: 1mm;">Entregó</div>
                <div style="width: 45%; border-top: 1px solid #000; text-align: center; padding-top: 1mm;">Recibió</div>
            </div>
        </div>

        <div class="ticket-sub ticket-center" style="margin-top: 3mm;">
            Mercancía revisada y entregada<br>en buenas condiciones.
        </div>

        <br>
        <div class="ticket-center">
            
        </div>

    </div>

    <?php else: ?>
    <!-- BARRA DE ACCIÓN (Se oculta al imprimir) -->
    <div class="no-print mb-4 flex gap-4 w-full max-w-2xl justify-between items-center bg-slate-100 p-3 rounded-2xl border border-slate-200">
        <button type="button" onclick="window.close(); setTimeout(function(){ if (!window.closed) { window.location.href = '<?= htmlspecialchars($url_volver, ENT_QUOTES) ?>'; } }, 150);" class="px-4 py-1 bg-white border border-slate-300 text-slate-700 font-bold rounded-xl text-sm hover:bg-slate-50 transition shadow-sm cursor-pointer">
            ✕ Cerrar
        </button>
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
                <img src="https://pinatasbolita.com/logo-pinatas-bolita-final.jpg" alt="Piñatas Bolita Logo" class="w-20 h-20 object-contain rounded-xl border border-slate-200 bg-white shadow-sm mb-1">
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
            <div class="border-t-2 border-slate-300 pt-1">Entregado Nombre/Firma (Piñatas Bolita)</div>
            <div class="border-t-2 border-slate-300 pt-1">Recibió de Conformidad Nombre/Firma (Cliente/Distribuidor)</div>
        </div>

    </div>

<?php endif; ?>

</body>
</html>
<?php 
$stmt_det->close();
$conexion->close(); 
