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
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: ../login_admin.php");
    exit();
}

require_once __DIR__ . '/../conexion.php';
date_default_timezone_set('America/Mexico_City');

$dem_buscar  = trim($_GET['dem_buscar'] ?? '');
$dem_estado  = trim($_GET['dem_estado'] ?? '');
$dem_mercado = trim($_GET['dem_mercado'] ?? '');
if (!in_array($dem_estado, ['', 'faltante', 'produccion', 'cubierto'], true)) { $dem_estado = ''; }
if (!in_array($dem_mercado, ['', 'local', 'foraneo'], true)) { $dem_mercado = ''; }

$where_mercado = $dem_mercado !== ''
    ? "AND COALESCE(c.tipo_demanda, 'local') = '" . $conexion->real_escape_string($dem_mercado) . "'"
    : "";

$sql_dem = "
    SELECT
        pr.id AS producto_id,
        pr.nombre AS producto_nombre,
        pr.codigo_interno,
        pr.cantidad_disponible AS stock_actual,
        SUM(pd.cantidad_pendiente) AS demanda_pedidos,
        COUNT(DISTINCT pd.pedido_id) AS num_pedidos,
        GROUP_CONCAT(
            CONCAT(
                COALESCE(NULLIF(TRIM(c.nombre_negocio), ''), NULLIF(TRIM(c.contacto), ''), CONCAT('Cliente #', p.cliente_id)),
                '::', pd.cantidad_pendiente,
                '::', COALESCE(c.tipo_demanda, 'local')
            )
            ORDER BY c.nombre_negocio ASC SEPARATOR '||'
        ) AS clientes_raw,
        COALESCE((
            SELECT SUM(pa.cantidad)
            FROM produccion_asignaciones pa
            WHERE pa.producto_id = pr.id
              AND pa.estatus IN ('Pendiente', 'En Proceso')
              AND pa.deleted_at IS NULL
        ), 0) AS en_produccion
    FROM pedido_detalle pd
    JOIN pedidos p ON pd.pedido_id = p.id
    LEFT JOIN clientes c ON p.cliente_id = c.id
    JOIN productos pr ON pd.producto_id = pr.id
    WHERE p.estado IN ('pendiente', 'parcial')
      AND p.deleted_at IS NULL
      AND pd.cantidad_pendiente > 0
      $where_mercado
    GROUP BY pr.id, pr.nombre, pr.codigo_interno, pr.cantidad_disponible
    HAVING demanda_pedidos > 0
    ORDER BY pr.nombre ASC
";

$r_dem = $conexion->query($sql_dem);
$filas = [];
$tot_dem = 0; $tot_loc = 0; $tot_exp = 0;
$tot_stk = 0; $tot_prod = 0; $tot_falt = 0; $tot_falt_loc = 0; $tot_falt_exp = 0;

if ($r_dem) {
    while ($d = $r_dem->fetch_assoc()) {
        $dem_p   = max(0, intval($d['demanda_pedidos']));
        $stock_a = max(0, intval($d['stock_actual']));
        $en_pr   = max(0, intval($d['en_produccion']));
        $falt_n  = max(0, $dem_p - $stock_a - $en_pr);

        if ($dem_estado === 'faltante' && $falt_n <= 0) continue;
        if ($dem_estado === 'produccion' && !($falt_n <= 0 && $stock_a < $dem_p)) continue;
        if ($dem_estado === 'cubierto' && $stock_a < $dem_p) continue;
        if ($dem_buscar !== '') {
            $q = mb_strtolower($dem_buscar, 'UTF-8');
            $n = mb_strtolower((string)$d['producto_nombre'], 'UTF-8');
            $c = mb_strtolower((string)$d['codigo_interno'], 'UTF-8');
            if (mb_strpos($n, $q) === false && mb_strpos($c, $q) === false) continue;
        }

        $clientes_map = [];
        $clientes_tipo = [];
        $dem_loc = 0; $dem_exp = 0;
        if (!empty($d['clientes_raw'])) {
            foreach (explode('||', $d['clientes_raw']) as $par_c) {
                $partes_c = explode('::', $par_c, 3);
                $nom_c  = trim($partes_c[0] ?? '');
                $pzas_c = intval($partes_c[1] ?? 0);
                $tipo_c = trim($partes_c[2] ?? 'local');
                if ($nom_c !== '' && $pzas_c > 0) {
                    $clientes_map[$nom_c] = ($clientes_map[$nom_c] ?? 0) + $pzas_c;
                    $clientes_tipo[$nom_c] = $tipo_c;
                    if ($tipo_c === 'foraneo') { $dem_exp += $pzas_c; } else { $dem_loc += $pzas_c; }
                }
            }
            uksort($clientes_map, 'strcasecmp');
        }

        $disp_tot = $stock_a + $en_pr;
        $falt_loc = max(0, $dem_loc - $disp_tot);
        $sobra_l  = max(0, $disp_tot - $dem_loc);
        $falt_exp = max(0, $dem_exp - $sobra_l);

        $d['demanda_pedidos'] = $dem_p;
        $d['stock_actual']    = $stock_a;
        $d['en_produccion']   = $en_pr;
        $d['faltante_neto']   = $falt_n;
        $d['demanda_local']   = $dem_loc;
        $d['demanda_foraneo'] = $dem_exp;
        $d['falt_loc']        = $falt_loc;
        $d['falt_exp']        = $falt_exp;
        $d['clientes_lista']  = $clientes_map;
        $d['clientes_tipo']   = $clientes_tipo;
        $filas[] = $d;

        $tot_dem += $dem_p; $tot_loc += $dem_loc; $tot_exp += $dem_exp;
        $tot_stk += $stock_a; $tot_prod += $en_pr; $tot_falt += $falt_n;
        $tot_falt_loc += $falt_loc; $tot_falt_exp += $falt_exp;
    }
}

usort($filas, function ($a, $b) {
    return strcasecmp($a['producto_nombre'], $b['producto_nombre']);
});

$labels_estado  = ['' => 'Todos', 'faltante' => 'Con faltante', 'produccion' => 'En producción', 'cubierto' => 'Cubiertos'];
$labels_mercado = ['' => 'Todos', 'local' => 'Local', 'foraneo' => 'Exportación'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Demanda - Piñatas Bolita</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color: #1e293b; margin: 0; padding: 20px; background: #fff; font-size: 12px; }
        .no-print { display: flex; justify-content: flex-end; gap: 10px; margin-bottom: 16px; }
        .btn { padding: 8px 16px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #1e293b; font-weight: bold; cursor: pointer; font-size: 12px; }
        .btn-primary { background: #0f172a; color: #fff; border-color: #0f172a; }
        .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #D90D98; padding-bottom: 12px; margin-bottom: 14px; }
        .header-left { display: flex; align-items: center; gap: 12px; }
        .header-left img { height: 48px; width: auto; }
        .title { font-size: 18px; font-weight: bold; color: #6a0973; margin: 0; }
        .subtitle { font-size: 11px; color: #64748b; margin: 3px 0 0; }
        .meta { text-align: right; font-size: 11px; color: #475569; line-height: 1.5; }
        .summary { display: flex; flex-wrap: wrap; gap: 16px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 14px; margin-bottom: 14px; font-size: 12px; }
        .summary strong { color: #0f172a; }
        .c-mag { color: #D90D98 !important; }
        .c-sky { color: #0369a1 !important; }
        .c-grn { color: #059669 !important; }
        .c-ind { color: #4338ca !important; }
        .c-amb { color: #b45309 !important; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #f1f5f9; color: #334155; font-size: 10px; text-transform: uppercase; letter-spacing: 0.4px; padding: 8px 6px; border: 1px solid #cbd5e1; text-align: left; }
        td { padding: 7px 6px; border: 1px solid #e2e8f0; vertical-align: top; }
        tr { page-break-inside: avoid; }
        .tc { text-align: center; }
        .codigo { font-size: 10px; color: #64748b; margin-top: 2px; }
        .chip { display: inline-block; padding: 2px 6px; margin: 1px 3px 2px 0; border-radius: 4px; background: #f1f5f9; font-size: 11px; }
        .chip-exp { background: #e0f2fe; border: 1px solid #bae6fd; color: #0c4a6e; }
        .sub { font-size: 11px; color: #475569; margin-top: 3px; white-space: nowrap; }
        tfoot td { background: #f8fafc; font-weight: bold; border-top: 2px solid #94a3b8; }
        @media print {
            body { padding: 0; }
            .no-print { display: none !important; }
            @page { margin: 12mm; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <button class="btn" onclick="window.close()">Cerrar</button>
        <button class="btn btn-primary" onclick="window.print()">Imprimir / Guardar PDF</button>
    </div>

    <div class="header">
        <div class="header-left">
            <img src="https://www.pinatasbolita.com/Logo%20Pi%C3%B1atas%20Bolita_A.png" alt="Piñatas Bolita" onerror="this.style.display='none'">
            <div>
                <h1 class="title">Reporte de Demanda por Personaje</h1>
                <p class="subtitle">
                    Estado: <strong><?= htmlspecialchars($labels_estado[$dem_estado]) ?></strong> ·
                    Mercado: <strong><?= htmlspecialchars($labels_mercado[$dem_mercado]) ?></strong>
                    <?php if ($dem_buscar !== ''): ?> · Búsqueda: <strong>"<?= htmlspecialchars($dem_buscar) ?>"</strong><?php endif; ?>
                </p>
            </div>
        </div>
        <div class="meta">
            <div><strong>Fecha:</strong> <?= date('d/m/Y H:i') ?></div>
            <div><strong>Personajes:</strong> <?= number_format(count($filas)) ?></div>
        </div>
    </div>

    <div class="summary">
        <span>Demanda: <strong class="c-mag"><?= number_format($tot_dem) ?> pzas</strong>
            <?php if ($dem_mercado === '' && $tot_exp > 0): ?>
                (Local: <strong><?= number_format($tot_loc) ?></strong> · Exp: <strong class="c-sky"><?= number_format($tot_exp) ?></strong>)
            <?php endif; ?>
        </span>
        <span>Stock: <strong class="c-grn"><?= number_format($tot_stk) ?> pzas</strong></span>
        <span>En producción: <strong class="c-ind"><?= number_format($tot_prod) ?> pzas</strong></span>
        <span>Faltante neto: <strong class="c-amb"><?= number_format($tot_falt) ?> pzas</strong>
            <?php if ($dem_mercado === '' && $tot_falt_exp > 0): ?>
                (Local: <strong><?= number_format($tot_falt_loc) ?></strong> · Exp: <strong class="c-sky"><?= number_format($tot_falt_exp) ?></strong>)
            <?php endif; ?>
        </span>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 18%;">Personaje / Modelo</th>
                <th class="tc" style="width: 8%;">Pedidos</th>
                <th style="width: 30%;">Clientes</th>
                <th class="tc" style="width: 13%;">Demanda</th>
                <th class="tc" style="width: 8%;">Stock</th>
                <th class="tc" style="width: 9%;">En Prod.</th>
                <th class="tc" style="width: 14%;">Faltante Neto</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($filas)): ?>
                <tr><td colspan="7" class="tc" style="padding: 20px; color: #64748b;">No hay registros para los filtros seleccionados.</td></tr>
            <?php else: ?>
                <?php foreach ($filas as $df): ?>
                <tr>
                    <td>
                        <strong><?= htmlspecialchars($df['producto_nombre']) ?></strong>
                        <?php if (!empty($df['codigo_interno'])): ?>
                            <div class="codigo"><?= htmlspecialchars($df['codigo_interno']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="tc"><?= intval($df['num_pedidos']) ?></td>
                    <td>
                        <?php foreach ($df['clientes_lista'] as $c_nom => $c_pzas):
                            $es_exp = (($df['clientes_tipo'][$c_nom] ?? 'local') === 'foraneo'); ?>
                            <span class="chip <?= $es_exp ? 'chip-exp' : '' ?>">
                                <?= $es_exp ? '[EXP] ' : '' ?><?= htmlspecialchars($c_nom) ?> <strong>(<?= number_format($c_pzas) ?>)</strong>
                            </span>
                        <?php endforeach; ?>
                    </td>
                    <td class="tc">
                        <strong class="c-mag"><?= number_format($df['demanda_pedidos']) ?> pzas</strong>
                        <?php if ($df['demanda_foraneo'] > 0): ?>
                            <div class="sub">Local: <strong><?= number_format($df['demanda_local']) ?></strong> · Exp: <strong class="c-sky"><?= number_format($df['demanda_foraneo']) ?></strong></div>
                        <?php endif; ?>
                    </td>
                    <td class="tc"><strong><?= number_format($df['stock_actual']) ?></strong></td>
                    <td class="tc"><?= $df['en_produccion'] > 0 ? '<strong class="c-ind">' . number_format($df['en_produccion']) . ' pzas</strong>' : '—' ?></td>
                    <td class="tc">
                        <?php if ($df['faltante_neto'] > 0): ?>
                            <strong class="c-amb">Faltan <?= number_format($df['faltante_neto']) ?> pzas</strong>
                            <?php if ($df['falt_exp'] > 0): ?>
                                <div class="sub">Local: <strong><?= number_format($df['falt_loc']) ?></strong> · Exp: <strong class="c-sky"><?= number_format($df['falt_exp']) ?></strong></div>
                            <?php endif; ?>
                        <?php elseif ($df['stock_actual'] >= $df['demanda_pedidos']): ?>
                            <strong class="c-grn">Cubierto</strong>
                        <?php else: ?>
                            <strong class="c-ind">En producción</strong>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
        <?php if (!empty($filas)): ?>
        <tfoot>
            <tr>
                <td colspan="3" style="text-align: right;">TOTALES (<?= number_format(count($filas)) ?> personajes):</td>
                <td class="tc c-mag"><?= number_format($tot_dem) ?> pzas</td>
                <td class="tc c-grn"><?= number_format($tot_stk) ?></td>
                <td class="tc c-ind"><?= number_format($tot_prod) ?> pzas</td>
                <td class="tc c-amb"><?= number_format($tot_falt) ?> pzas</td>
            </tr>
        </tfoot>
        <?php endif; ?>
    </table>
</body>
</html>
