<?php
$modulo = 'reportes';
require_once __DIR__ . '/includes/guard.php';
/**
 * Reporte ABC — Versión imprimible / PDF
 * Sesión 24, 23 oct 2026
 *
 * Recibe los mismos parámetros que el modal y genera una página limpia
 * para imprimir o guardar como PDF desde el navegador.
 */

require_once __DIR__ . '/../conexion.php';

// ─── 1. Parámetros (mismos que el modal) ────────────────────────
$periodo        = isset($_GET['periodo'])        ? (int)$_GET['periodo']        : 90;
$dias_cobertura = isset($_GET['dias_cobertura']) ? (int)$_GET['dias_cobertura'] : 15;
$excluir_grandes = isset($_GET['excluir_pedidos_grandes']) ? (int)$_GET['excluir_pedidos_grandes'] : 0;
$umbral_fijo    = isset($_GET['umbral_fijo'])    ? (int)$_GET['umbral_fijo']    : 20;
$detectar_picos = isset($_GET['detectar_picos']) ? (int)$_GET['detectar_picos'] : 1;
$factor_iqr     = isset($_GET['factor_iqr'])     ? (float)$_GET['factor_iqr']   : 1.0;
$excluir_cliente_id = isset($_GET['excluir_cliente_id']) ? (int)$_GET['excluir_cliente_id'] : 17;
$excluir_temporada  = isset($_GET['excluir_temporada'])  ? (int)$_GET['excluir_temporada']  : 1;
$solo_faltante      = isset($_GET['solo_faltante'])      ? (int)$_GET['solo_faltante']      : 0;

// ─── 2. Hacer la misma consulta que el backend ──────────────────
// (Llamamos al backend por HTTP y consumimos su JSON)
$params = http_build_query([
    'periodo' => $periodo,
    'dias_cobertura' => $dias_cobertura,
    'excluir_pedidos_grandes' => $excluir_grandes,
    'umbral_fijo' => $umbral_fijo,
    'detectar_picos' => $detectar_picos,
    'factor_iqr' => $factor_iqr,
    'excluir_cliente_id' => $excluir_cliente_id,
    'excluir_temporada' => $excluir_temporada
]);

$url = 'http://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . '/analisis_abc_ajax.php?' . $params;
$json = @file_get_contents($url);
if ($json === false) {
    die('Error al generar el reporte. Intenta de nuevo.');
}
$data = json_decode($json, true);
if (!$data || !$data['ok']) {
    die('Error en el reporte: ' . ($data['error'] ?? 'Desconocido'));
}

$resumen = $data['resumen'];
$productos = $data['productos'];
$pedidos_excluidos = $data['pedidos_atipicos_excluidos'] ?? [];
$fecha = date('d/m/Y H:i');

// ─── Descarga directa en CSV si se solicita ?format=csv ─────────
if (isset($_GET['format']) && $_GET['format'] === 'csv') {
    $filename = 'analisis_abc_' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo "\xEF\xBB\xBF";

    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'Producto',
        'Segmento',
        'Piezas Vendidas',
        'Periodo (dias)',
        'Bodega',
        'En Produccion',
        'Pedidos Pendientes',
        'Stock Minimo',
        'Faltante',
        'Piezas a Producir',
        'Accion Sugerida'
    ]);

    foreach ($productos as $p) {
        if ($solo_faltante && $p['faltante'] <= 0 && $p['segmento'] !== 'cero') {
            continue;
        }
        fputcsv($out, [
            $p['nombre'],
            $p['segmento'],
            (int)$p['piezas_vendidas'],
            (int)$periodo,
            (int)$p['stock_actual'],
            (int)($p['en_produccion'] ?? 0),
            (int)($p['pedidos_pendientes'] ?? 0),
            (int)$p['stock_minimo_req'],
            (float)$p['faltante'],
            (int)($p['cantidad_a_producir'] ?? 0),
            $p['accion']
        ]);
    }
    fclose($out);
    exit;
}

$segmentoLabel = [
    'A' => 'Vacas Sagradas',
    'B' => 'Atención',
    'C' => 'Cola',
    'cero' => 'Sin ventas'
];
$segmentoColor = [
    'A' => '#10b981',
    'B' => '#f59e0b',
    'C' => '#f97316',
    'cero' => '#94a3b8'
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte ABC — Piñatas Bolita</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            color: #1e293b;
            background: #f8fafc;
            padding: 20px;
            font-size: 12px;
        }
        .container {
            max-width: 1100px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 3px solid #ec4899;
            padding-bottom: 15px;
            margin-bottom: 20px;
        }
        .header h1 { font-size: 22px; color: #0f172a; margin-bottom: 4px; }
        .header .subtitle { color: #ec4899; font-weight: bold; font-size: 12px; }
        .header .meta { text-align: right; font-size: 11px; color: #64748b; }
        .header .meta strong { color: #0f172a; }

        .summary {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin-bottom: 20px;
        }
        .summary .card {
            background: #f1f5f9;
            padding: 12px;
            border-radius: 6px;
            border-left: 3px solid #64748b;
        }
        .summary .card .label {
            font-size: 10px;
            text-transform: uppercase;
            color: #64748b;
            font-weight: bold;
            letter-spacing: 0.5px;
        }
        .summary .card .value {
            font-size: 20px;
            font-weight: 900;
            color: #0f172a;
            margin-top: 4px;
        }
        .summary .card.a { border-left-color: #10b981; }
        .summary .card.b { border-left-color: #f59e0b; }
        .summary .card.pink { border-left-color: #ec4899; }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
        }
        table thead th {
            background: #0f172a;
            color: white;
            padding: 10px 8px;
            text-align: left;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        table thead th.center { text-align: center; }
        table tbody td {
            padding: 8px;
            border-bottom: 1px solid #e2e8f0;
        }
        table tbody td.center { text-align: center; }
        table tbody tr:nth-child(even) { background: #f8fafc; }

        .badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 10px;
            font-weight: bold;
            color: white;
        }
        .accion-pink { color: #ec4899; font-weight: bold; }
        .accion-green { color: #10b981; font-weight: bold; }
        .accion-slate { color: #64748b; }

        .legend {
            margin-top: 20px;
            padding: 15px;
            background: #f1f5f9;
            border-radius: 6px;
            font-size: 11px;
        }
        .legend h3 {
            font-size: 12px;
            color: #0f172a;
            margin-bottom: 8px;
        }
        .legend .row {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            margin-bottom: 6px;
        }

        .excluidos {
            margin-top: 20px;
            padding: 12px;
            background: #fef3c7;
            border-left: 3px solid #f59e0b;
            border-radius: 6px;
            font-size: 11px;
        }
        .excluidos h3 { color: #92400e; margin-bottom: 8px; font-size: 12px; }
        .excluidos ul { padding-left: 20px; }
        .excluidos li { margin-bottom: 3px; }

        .footer {
            margin-top: 30px;
            padding-top: 15px;
            border-top: 1px solid #e2e8f0;
            text-align: center;
            font-size: 10px;
            color: #94a3b8;
        }

        .no-print {
            text-align: center;
            margin: 20px 0;
        }
        .no-print { display: flex; justify-content: center; gap: 10px; }
        .btn-close {
            display: inline-block;
            padding: 12px 24px;
            background: #1e293b;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-weight: bold;
            font-size: 13px;
            cursor: pointer;
            border: none;
        }
        .btn-csv {
            display: inline-block;
            padding: 12px 24px;
            background: #059669;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-weight: bold;
            font-size: 13px;
            cursor: pointer;
            border: none;
        }
        .btn-print {
            display: inline-block;
            padding: 12px 24px;
            background: #ec4899;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-weight: bold;
            font-size: 13px;
            cursor: pointer;
            border: none;
        }
        @media print {
            body { background: white; padding: 0; margin: 0; font-size: 12px; }
            .container { box-shadow: none; padding: 10px; max-width: 100%; width: 100%; }
            .no-print { display: none !important; }
            .header { border-bottom: 2px solid #ec4899; margin-bottom: 10px; padding-bottom: 10px; }
            h1 { font-size: 20px !important; }
            table { width: 100% !important; font-size: 10px !important; }
            th, td { padding: 4px 2px !important; }
            .summary { gap: 5px; margin-bottom: 10px; }
            .summary .card { padding: 8px; }
            .summary .card .value { font-size: 16px !important; }
            @page { size: landscape; margin: 10mm; }
        }
    </style>
</head>
<body>

<div class="no-print">
    <button class="btn-print" onclick="window.print()">
        🖨️ Imprimir o guardar como PDF
    </button>
    <button class="btn-csv" onclick="window.location.href = window.location.pathname + window.location.search + (window.location.search ? '&' : '?') + 'format=csv';">
        📥 Exportar CSV
    </button>
    <button class="btn-close" onclick="window.close(); if(!window.closed) window.history.back();">
        ✕ Cerrar
    </button>
</div>

<div class="container">

    <div class="header" style="align-items:center; gap:16px;">
        <div style="display:flex; align-items:flex-start; gap:14px; flex:1; min-width:0;">
            <img src="../logo-pinatas-bolita-final.png" alt="Piñatas Bolita" style="height:52px; width:auto; object-fit:contain; flex-shrink:0; margin-top:2px;">
            <div style="min-width:0;">
                <h1>Reporte de Análisis ABC</h1>
                <div class="subtitle">Sugerencia de producción — Piñatas Bolita</div>
            <p class="text-xs text-slate-500 mt-2"><strong>¿Qué es el Análisis ABC?</strong> Clasifica los productos según su rotación de ventas: <strong>A</strong> (Productos Estrella, alta rotación), <strong>B</strong> (Rotación Media) y <strong>C</strong> (Cola, baja rotación), para asegurar que el inventario cubra la demanda.</p>
            </div>
        </div>
        <div class="meta">
            <strong>Generado:</strong> <?= $fecha ?><br>
            <strong>Periodo de venta:</strong> <?= $periodo ?> días<br>
            <strong>Días de cobertura:</strong> <?= $dias_cobertura ?><br>
            <strong>Pedidos grandes:</strong> <?= $excluir_grandes ? 'Excluidos (>' . $umbral_fijo . ' piezas)' : 'Incluidos' ?><br>
            <strong>Temporada:</strong> <?= $excluir_temporada ? 'Excluida (Navidad, Halloween, Patrias)' : 'Incluida' ?><br>
            <strong>Vista:</strong> <?= $solo_faltante ? 'Solo con faltante' : 'ABC completo (incluye stock suficiente)' ?><br>
            <strong>Exportación:</strong> <?= $excluir_cliente_id === 17 ? 'M&amp;B Master excluido en ventas (sí suma en pendientes)' : ($excluir_cliente_id > 0 ? 'Cliente #' . $excluir_cliente_id . ' excluido' : 'Todos incluidos') ?>
        </div>
    </div>

    <div class="summary">
        <div class="card">
            <div class="label">Productos Analizados</div>
            <div class="value"><?= $resumen['total_productos'] ?></div>
        </div>
        <div class="card a">
            <div class="label">Productos Estrella (A)</div>
            <div class="value" style="color:#10b981;"><?= $resumen['segmento_a'] ?></div>
        </div>
        <div class="card b">
            <div class="label">Productos de Rotación Media (B)</div>
            <div class="value" style="color:#f59e0b;"><?= $resumen['segmento_b'] ?></div>
        </div>
        <div class="card pink">
            <div class="label">Piezas Sugeridas a Producir</div>
            <div class="value" style="color:#ec4899;"><?= $resumen['total_a_producir'] ?></div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Producto</th>
                <th class="center">Ritmo de venta</th>
                <th class="center">Bodega</th>
                <th class="center">En prod.</th>
                <th class="center">Pend. pedidos</th>
                <th class="center">Stock mínimo</th>
                <th>Acción sugerida</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($productos as $p): ?>
                <?php if ($solo_faltante && $p['faltante'] <= 0 && $p['segmento'] !== 'cero') continue; ?>
                <tr>
                    <td>
                        <strong><?= htmlspecialchars($p['nombre']) ?></strong>
                        <span class="badge" style="background:<?= $segmentoColor[$p['segmento']] ?? '#94a3b8' ?>;">
                            <?= $p['segmento'] ?>
                        </span>
                    </td>
                    <td class="center"><?= $p['piezas_vendidas'] ?> / <?= $periodo ?> días</td>
                    <td class="center"><?= (int)$p['stock_actual'] ?></td>
                    <td class="center"><?= (int)($p['en_produccion'] ?? 0) ?></td>
                    <td class="center"><?= (int)($p['pedidos_pendientes'] ?? 0) ?></td>
                    <td class="center"><strong><?= $p['stock_minimo_req'] ?></strong></td>
                    <td>
                        <?php if ($p['segmento'] === 'cero'): ?>
                            <span class="accion-slate">Bajo pedido</span>
                        <?php elseif ($p['faltante'] <= 0): ?>
                            <span class="accion-green">Stock suficiente</span>
                        <?php else: ?>
                            <span class="accion-pink">
                                Producir <?= $p['cantidad_a_producir'] ?> piezas
                                (<?= $p['bases_necesarias'] ?> base<?= $p['bases_necesarias'] > 1 ? 's' : '' ?> de <?= $p['base_produccion'] ?>)
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="legend">
        <h3>¿Qué significa cada segmento?</h3>
        <div class="row">
            <span class="badge" style="background:#10b981;">A</span>
            <span><strong>Vacas Sagradas:</strong> alta rotación. Nunca deben faltar. Lotes de 10 (factor 1.5).</span>
        </div>
        <div class="row">
            <span class="badge" style="background:#f59e0b;">B</span>
            <span><strong>Atención:</strong> rotación media. Lotes de 5 (factor 1.2).</span>
        </div>
        <div class="row">
            <span class="badge" style="background:#f97316;">C</span>
            <span><strong>Cola:</strong> baja rotación. Lotes de 3 (factor 1.0).</span>
        </div>
        <div class="row">
            <span class="badge" style="background:#94a3b8;">Cero</span>
            <span><strong>Sin ventas:</strong> no se venden en el periodo. Se producen <strong>bajo pedido</strong>.</span>
        </div>
    </div>

    <?php if (!empty($pedidos_excluidos)): ?>
        <div class="excluidos">
            <p><strong>Nota:</strong> Se excluyeron <strong><?= count($pedidos_excluidos) ?></strong> pedido(s) atípico(s) del análisis (total: <strong><?= array_sum(array_column($pedidos_excluidos, 'piezas')) ?></strong> piezas) para evitar distorsiones en el cálculo de stock mínimo.</p>
        </div>
    <?php endif; ?>

    <div class="footer">
        Piñatas Bolita · Reporte generado automáticamente · <?= $fecha ?>
    </div>

</div>

</body>
</html>