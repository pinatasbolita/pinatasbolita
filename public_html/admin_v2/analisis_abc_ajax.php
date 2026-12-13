<?php
/**
 * Análisis ABC — Backend
 * Sesión 24, 23 oct 2026
 *
 * Calcula el stock mínimo requerido y la acción sugerida (producir N bases)
 * para cada producto, según su segmento (A/B/C/cero) y ritmo de ventas.
 *
 * Detección de picos atípicos (flexible):
 *   - Por defecto: activada, factor IQR 1.0
 *   - Se puede ajustar con ?factor_iqr=1.5 (más permisivo) o 0.8 (más estricto)
 *   - Se puede desactivar con ?detectar_picos=0
 *
 * Solo hace SELECT. NUNCA INSERT, UPDATE ni DELETE.
 */

require_once __DIR__ . '/../conexion.php';
header('Content-Type: application/json; charset=utf-8');

// ─── 1. Parámetros ───────────────────────────────────────────────
$periodo        = isset($_GET['periodo'])        ? (int)$_GET['periodo']        : 90;
$dias_cobertura = isset($_GET['dias_cobertura']) ? (int)$_GET['dias_cobertura'] : 15;
$factor_a       = isset($_GET['factor_a'])       ? (float)$_GET['factor_a']     : 1.5;
$factor_b       = isset($_GET['factor_b'])       ? (float)$_GET['factor_b']     : 1.2;
$factor_c       = isset($_GET['factor_c'])       ? (float)$_GET['factor_c']     : 1.0;
$base_a         = isset($_GET['base_a'])         ? (int)$_GET['base_a']         : 10;
$base_b         = isset($_GET['base_b'])         ? (int)$_GET['base_b']         : 5;
$base_c         = isset($_GET['base_c'])         ? (int)$_GET['base_c']         : 3;
$corte_a        = isset($_GET['corte_a'])        ? (float)$_GET['corte_a']      : 20;
$corte_b        = isset($_GET['corte_b'])        ? (float)$_GET['corte_b']      : 30;

// Detección de picos
$detectar_picos         = isset($_GET['detectar_picos'])         ? (int)$_GET['detectar_picos']         : 1;
$factor_iqr             = isset($_GET['factor_iqr'])             ? (float)$_GET['factor_iqr']           : 1.0;
$excluir_cliente_id     = isset($_GET['excluir_cliente_id'])     ? (int)$_GET['excluir_cliente_id']     : 17;
$excluir_temporada      = isset($_GET['excluir_temporada'])      ? (int)$_GET['excluir_temporada']      : 1;
$excluir_pedidos_grandes = isset($_GET['excluir_pedidos_grandes']) ? (int)$_GET['excluir_pedidos_grandes'] : 0;
$umbral_fijo            = isset($_GET['umbral_fijo'])            ? (int)$_GET['umbral_fijo']            : 20;

$desde = $_GET['desde'] ?? '';
$hasta = $_GET['hasta'] ?? '';

// Validaciones mínimas
if ($periodo < 1)        $periodo = 90;
if ($dias_cobertura < 1) $dias_cobertura = 15;
if ($base_a < 1)         $base_a = 10;
if ($base_b < 1)         $base_b = 5;
if ($base_c < 1)         $base_c = 3;
if ($factor_iqr < 0)     $factor_iqr = 0;
if ($factor_iqr > 5)     $factor_iqr = 5;
if ($umbral_fijo < 1)    $umbral_fijo = 20;

// ─── 2. Filtro de fechas para la query ──────────────────────────
$filtro_join = '';
$params = [];
$tipos  = '';

if (!empty($desde) && !empty($hasta)) {
    $filtro_join = ' AND v.fecha_venta BETWEEN ? AND ? ';
    $tipos = 'ss';
    $params[] = $desde;
    $params[] = $hasta;
} elseif (!empty($desde)) {
    $filtro_join = ' AND v.fecha_venta >= ? ';
    $tipos = 's';
    $params[] = $desde;
} elseif (!empty($hasta)) {
    $filtro_join = ' AND v.fecha_venta <= ? ';
    $tipos = 's';
    $params[] = $hasta;
} else {
    $filtro_join = ' AND v.fecha_venta >= DATE_SUB(NOW(), INTERVAL ? DAY) ';
    $tipos = 'i';
    $params[] = $periodo;
}

// ─── 3. Query de ventas por folio (para detectar picos) ─────────
$sql_folios = "
    SELECT
        p.id AS producto_id,
        p.nombre AS producto_nombre,
        v.id AS venta_id,
        v.folio_venta,
        v.cliente_id,
        c.nombre_negocio AS cliente_nombre,
        vd.cantidad AS piezas_en_folio,
        v.fecha_venta
    FROM productos p
    INNER JOIN ventas_detalle vd ON p.id = vd.producto_id
    INNER JOIN ventas v ON vd.venta_id = v.id {$filtro_join}
    LEFT JOIN clientes c ON v.cliente_id = c.id
    WHERE p.deleted_at IS NULL AND p.nombre NOT LIKE '%Especial%' AND p.bajo_pedido = 0"
    . ($excluir_temporada ? " AND NOT EXISTS (SELECT 1 FROM producto_categoria pc WHERE pc.producto_id = p.id AND pc.categoria_id IN (3, 4, 5))" : "") . "
";

// Filtro opcional por cliente a excluir
$filtro_cliente = '';
if ($excluir_cliente_id > 0) {
    $filtro_cliente = ' AND (v.cliente_id IS NULL OR v.cliente_id != ?) ';
    $tipos_folios = $tipos . 'i';
    $params_folios = array_merge($params, [$excluir_cliente_id]);
} else {
    $tipos_folios = $tipos;
    $params_folios = $params;
}

$sql_folios .= $filtro_cliente . " ORDER BY p.id, vd.cantidad ASC";

$stmt_folios = $conexion->prepare($sql_folios);
if (!$stmt_folios) {
    http_response_code(500);
    echo json_encode(['error' => 'Error al preparar query de folios: ' . $conexion->error]);
    exit;
}
if (!empty($params_folios)) {
    $stmt_folios->bind_param($tipos_folios, ...$params_folios);
}
$stmt_folios->execute();
$res_folios = $stmt_folios->get_result();

// Agrupar folios por producto
$folios_por_producto = [];
$todos_folios = [];
while ($row = $res_folios->fetch_assoc()) {
    $pid = (int)$row['producto_id'];
    $folios_por_producto[$pid][] = $row;
    $todos_folios[] = $row;
}
$stmt_folios->close();

// ─── 4. Detectar picos y calcular ventas "limpias" por producto ─
$productos_data = [];
$pedidos_atipicos_excluidos = [];
$umbrales_por_producto = [];

foreach ($folios_por_producto as $pid => $folios) {
    $nombre_producto = $folios[0]['producto_nombre'];

    // Extraer cantidades por folio
    $cantidades = array_map(function($f) { return (int)$f['piezas_en_folio']; }, $folios);
    sort($cantidades);

    $n = count($cantidades);
    $umbral = 0;

    if ($detectar_picos && $n >= 4) {
        // Calcular Q1 y Q3
        $q1_idx = (int)floor($n * 0.25);
        $q3_idx = (int)floor($n * 0.75);
        if ($q1_idx >= $n) $q1_idx = $n - 1;
        if ($q3_idx >= $n) $q3_idx = $n - 1;
        $q1 = $cantidades[$q1_idx];
        $q3 = $cantidades[$q3_idx];
        $iqr = $q3 - $q1;
        $umbral = $q3 + ($factor_iqr * $iqr);
        if ($umbral < 1) $umbral = 1;
        $umbrales_por_producto[$nombre_producto] = round($umbral, 2);
    }

    // Filtrar folios que superen el umbral (si la detección está activa)
    $ventas_limpias = 0;
    foreach ($folios as $folio) {
        $piezas = (int)$folio['piezas_en_folio'];
        $es_pico = false;
        if ($detectar_picos && $umbral > 0 && $piezas > $umbral) {
            $es_pico = true;
        }
        if ($excluir_pedidos_grandes && $piezas > $umbral_fijo) {
            $es_pico = true;
        }

        if ($es_pico) {
            $pedidos_atipicos_excluidos[] = [
                'producto'      => $nombre_producto,
                'folio'         => $folio['folio_venta'],
                'cliente'       => $folio['cliente_nombre'],
                'cliente_id'    => (int)$folio['cliente_id'],
                'piezas'        => $piezas,
                'umbral'        => round($umbral, 2),
                'fecha'         => $folio['fecha_venta']
            ];
        } else {
            $ventas_limpias += $piezas;
        }
    }

    $productos_data[] = [
        'id'              => $pid,
        'nombre'          => $nombre_producto,
        'ventas_limpias'  => $ventas_limpias,
        'umbral'          => round($umbral, 2)
    ];
}

// ─── 5. Obtener stock actual de los productos ───────────────────
$sql_stock = "SELECT id, nombre, cantidad_disponible FROM productos WHERE deleted_at IS NULL";
$res_stock = $conexion->query($sql_stock);
$stock_por_producto = [];
while ($row = $res_stock->fetch_assoc()) {
    $stock_por_producto[(int)$row['id']] = [
        'nombre' => $row['nombre'],
        'stock'  => (int)$row['cantidad_disponible']
    ];
}

// ─── 5b. Obtener piezas actualmente en producción (Pendiente / En Proceso) ───
$en_prod_por_producto = [];
$res_prod = $conexion->query("
    SELECT producto_id, COALESCE(SUM(cantidad), 0) AS en_produccion
    FROM produccion_asignaciones
    WHERE deleted_at IS NULL AND estatus IN ('Pendiente', 'En Proceso')
    GROUP BY producto_id
");
if ($res_prod) {
    while ($rp = $res_prod->fetch_assoc()) {
        $en_prod_por_producto[(int)$rp['producto_id']] = (int)$rp['en_produccion'];
    }
}

// ─── 5c. Obtener piezas comprometidas en pedidos pendientes/parciales ───
$pendientes_por_producto = [];
$sql_pend = "
    SELECT pd.producto_id, COALESCE(SUM(pd.cantidad_pendiente), 0) AS pendientes
    FROM pedido_detalle pd
    INNER JOIN pedidos pe ON pe.id = pd.pedido_id
    WHERE pe.deleted_at IS NULL
      AND pe.estado IN ('pendiente', 'parcial')
      AND pd.cantidad_pendiente > 0
";
if ($excluir_cliente_id > 0) {
    $sql_pend .= " AND (pe.cliente_id IS NULL OR pe.cliente_id != " . (int)$excluir_cliente_id . ")";
}
$sql_pend .= " GROUP BY pd.producto_id";
$res_pend = $conexion->query($sql_pend);
if ($res_pend) {
    while ($rpd = $res_pend->fetch_assoc()) {
        $pendientes_por_producto[(int)$rpd['producto_id']] = (int)$rpd['pendientes'];
    }
}

// ─── 6. Clasificar en A/B/C/cero y calcular stock mínimo ────────
$total_vendido = 0;
foreach ($productos_data as $p) {
    $total_vendido += $p['ventas_limpias'];
}

usort($productos_data, function($a, $b) {
    return $b['ventas_limpias'] - $a['ventas_limpias'];
});

$acumulado = 0;
$resultado = [];

foreach ($productos_data as $p) {
    $vendidas = (int)$p['ventas_limpias'];
    $stock_data = $stock_por_producto[$p['id']] ?? ['stock' => 0];
    $stock = $stock_data['stock'];

    $segmento = 'cero';
    if ($vendidas > 0 && $total_vendido > 0) {
        $acumulado += $vendidas;
        $porcentaje_acumulado = ($acumulado / $total_vendido) * 100;

        if ($porcentaje_acumulado <= ($corte_a + $corte_b)) {
            $porcentaje_antes = (($acumulado - $vendidas) / $total_vendido) * 100;
            if ($porcentaje_antes < $corte_a) {
                $segmento = 'A';
            } else {
                $segmento = 'B';
            }
        } else {
            $segmento = 'C';
        }
    }

    switch ($segmento) {
        case 'A': $factor = $factor_a; $base = $base_a; break;
        case 'B': $factor = $factor_b; $base = $base_b; break;
        case 'C': $factor = $factor_c; $base = $base_c; break;
        default:  $factor = 0; $base = 0; break;
    }

    $ventas_diarias = $periodo > 0 ? ($vendidas / $periodo) : 0;
    $demanda_proyectada = $ventas_diarias * $dias_cobertura;
    $stock_minimo_req   = (int)ceil($demanda_proyectada * $factor);
    $en_produccion      = $en_prod_por_producto[$p['id']] ?? 0;
    $pedidos_pendientes = $pendientes_por_producto[$p['id']] ?? 0;
    $faltante = round(($stock_minimo_req + $pedidos_pendientes) - ($stock + $en_produccion), 2);

    $accion = '';
    $bases_necesarias = 0;
    $cantidad_a_producir = 0;

    if ($segmento === 'cero') {
        $accion = 'Bajo pedido';
    } elseif ($faltante <= 0) {
        $accion = 'Stock suficiente';
    } else {
        $bases_necesarias = (int)ceil($faltante / $base);
        $cantidad_a_producir = $bases_necesarias * $base;
        $accion = 'Producir ' . $bases_necesarias . ' base(s) de ' . $base . ' (' . $cantidad_a_producir . ' piezas)';
    }

    $resultado[] = [
        'id'                  => (int)$p['id'],
        'nombre'              => $p['nombre'],
        'segmento'            => $segmento,
        'piezas_vendidas'     => $vendidas,
        'ventas_diarias'      => round($ventas_diarias, 4),
        'stock_actual'        => $stock,
        'en_produccion'       => $en_produccion,
        'pedidos_pendientes'  => $pedidos_pendientes,
        'stock_minimo_req'    => $stock_minimo_req,
        'faltante'            => $faltante,
        'base_produccion'     => $base,
        'bases_necesarias'    => $bases_necesarias,
        'cantidad_a_producir' => $cantidad_a_producir,
        'accion'              => $accion,
        'umbral_pico'         => $p['umbral']
    ];
}

// ─── 7. Resumen ─────────────────────────────────────────────────
$resumen = [
    'total_productos'         => count($resultado),
    'total_vendido'           => $total_vendido,
    'segmento_a'              => 0,
    'segmento_b'              => 0,
    'segmento_c'              => 0,
    'segmento_cero'           => 0,
    'total_a_producir'        => 0,
    'productos_con_faltante'  => 0,
    'pedidos_atipicos_count'  => count($pedidos_atipicos_excluidos),
    'pedidos_atipicos_piezas' => array_sum(array_column($pedidos_atipicos_excluidos, 'piezas'))
];

foreach ($resultado as $r) {
    switch ($r['segmento']) {
        case 'A': $resumen['segmento_a']++; break;
        case 'B': $resumen['segmento_b']++; break;
        case 'C': $resumen['segmento_c']++; break;
        default:  $resumen['segmento_cero']++; break;
    }
    if ($r['faltante'] > 0) {
        $resumen['productos_con_faltante']++;
        $resumen['total_a_producir'] += $r['cantidad_a_producir'];
    }
}

// ─── 8. Respuesta ───────────────────────────────────────────────
echo json_encode([
    'ok'         => true,
    'parametros' => [
        'periodo'                 => $periodo,
        'dias_cobertura'          => $dias_cobertura,
        'factor_a'                => $factor_a,
        'factor_b'                => round($factor_b, 2),
        'factor_c'                => $factor_c,
        'base_a'                  => $base_a,
        'base_b'                  => $base_b,
        'base_c'                  => $base_c,
        'corte_a'                 => $corte_a,
        'corte_b'                 => $corte_b,
        'detectar_picos'          => $detectar_picos,
        'factor_iqr'              => $factor_iqr,
        'excluir_cliente_id'      => $excluir_cliente_id,
        'excluir_temporada'       => $excluir_temporada,
        'excluir_pedidos_grandes' => $excluir_pedidos_grandes,
        'umbral_fijo'             => $umbral_fijo
    ],
    'resumen'    => $resumen,
    'productos'  => $resultado,
    'pedidos_atipicos_excluidos' => $pedidos_atipicos_excluidos,
    'umbrales_por_producto'      => $umbrales_por_producto
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);