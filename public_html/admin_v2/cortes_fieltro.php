<?php
// Módulo: Cortes y Fieltro — Hoja Semanal estilo Excel
if (!isset($conexion)) {
    require_once __DIR__ . '/../conexion.php';
}

$PRECIO_ROLLO_DEFAULT = 600.00;
$METROS_POR_ROLLO     = 50.00;
$mensaje_ok = '';
$mensaje_err = '';

// --- ACCIONES POST ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_cortes'])) {
    $accion = $_POST['accion_cortes'];

    if ($accion === 'guardar_plantillas' && isset($_POST['plantillas']) && is_array($_POST['plantillas'])) {
        $st = $conexion->prepare("UPDATE cortes_plantillas SET cm_lote_5 = ?, cm_lote_10 = ?, notas = ? WHERE id = ?");
        foreach ($_POST['plantillas'] as $pid => $datos) {
            $id_int = (int)$pid;
            $cm5    = max(0, (float)($datos['cm_lote_5'] ?? 0));
            $cm10   = max(0, (float)($datos['cm_lote_10'] ?? 0));
            $notas  = trim((string)($datos['notas'] ?? ''));
            $st->bind_param("ddsi", $cm5, $cm10, $notas, $id_int);
            $st->execute();
        }
        $mensaje_ok = 'Medidas del láser guardadas.';
    }

    if ($accion === 'guardar_receta') {
        $producto_id = (int)($_POST['producto_id'] ?? 0);
        $piezas      = $_POST['piezas'] ?? [];
        $otras       = $_POST['otras'] ?? [];

        if ($producto_id > 0) {
            $conexion->begin_transaction();
            try {
                // 1. Guardar Manos y Pies
                $del = $conexion->prepare("DELETE FROM producto_cortes_fieltro WHERE producto_id = ?");
                $del->bind_param("i", $producto_id);
                $del->execute();

                $ins = $conexion->prepare("INSERT INTO producto_cortes_fieltro (producto_id, plantilla_id, material_id) VALUES (?, ?, ?)");
                foreach ($piezas as $plantilla_id => $material_id) {
                    $pl_id  = (int)$plantilla_id;
                    $mat_id = (int)$material_id;
                    if ($pl_id > 0 && $mat_id > 0) {
                        $ins->bind_param("iii", $producto_id, $pl_id, $mat_id);
                        $ins->execute();
                    }
                }

                // 2. Guardar Otras Piezas (hasta 2)
                $del2 = $conexion->prepare("DELETE FROM producto_otras_piezas WHERE producto_id = ?");
                $del2->bind_param("i", $producto_id);
                $del2->execute();

                $ins2 = $conexion->prepare("INSERT INTO producto_otras_piezas (producto_id, orden, nombre_pieza, material_tipo, color_texto, material_id) VALUES (?, ?, ?, ?, ?, ?)");
                for ($ord = 1; $ord <= 2; $ord++) {
                    $np = trim((string)($otras[$ord]['nombre_pieza'] ?? ''));
                    $mt = trim((string)($otras[$ord]['material_tipo'] ?? 'Fieltro'));
                    $ct = trim((string)($otras[$ord]['color_texto'] ?? ''));
                    $mid = !empty($otras[$ord]['material_id']) ? (int)$otras[$ord]['material_id'] : null;
                    if ($np !== '') {
                        $ins2->bind_param("iisssi", $producto_id, $ord, $np, $mt, $ct, $mid);
                        $ins2->execute();
                    }
                }

                $conexion->commit();
                $mensaje_ok = 'Configuración del personaje guardada.';
            } catch (Exception $e) {
                $conexion->rollback();
                $mensaje_err = 'Error al guardar: ' . $e->getMessage();
            }
        }
    }
}

$tab = $_GET['tab'] ?? 'hoja';
if (!in_array($tab, ['hoja', 'catalogo', 'plantillas'], true)) {
    $tab = 'hoja';
}

// --- CARGAR PLANTILLAS ---
$plantillas = [];
$plantillas_por_parte = ['pies' => [], 'manos' => []];
$res_pl = $conexion->query("SELECT * FROM cortes_plantillas WHERE activo = 1 ORDER BY id ASC");
if ($res_pl) {
    while ($row = $res_pl->fetch_assoc()) {
        $plantillas[(int)$row['id']] = $row;
        $plantillas_por_parte[$row['parte']][$row['esquema']][] = $row;
    }
}

// --- CARGAR MATERIALES: FIELTRO (7) Y TELAS (9) ---
$materiales = [];
$res_m = $conexion->query("SELECT id, categoria_id, nombre_material, cantidad_estimada, unidad, precio_ultimo, nivel_stock
                           FROM inventario_materiales
                           WHERE categoria_id IN (7, 9) AND deleted_at IS NULL
                           ORDER BY categoria_id ASC, nombre_material ASC");
if ($res_m) {
    while ($row = $res_m->fetch_assoc()) {
        $cat = (int)$row['categoria_id'];
        $row['tipo_label'] = ($cat === 7) ? 'Fieltro' : 'Tela';
        $precio = ($row['precio_ultimo'] !== null && (float)$row['precio_ultimo'] > 0) ? (float)$row['precio_ultimo'] : $PRECIO_ROLLO_DEFAULT;
        if ($cat === 9 && strtolower((string)$row['unidad']) === 'metro') {
            $row['precio_metro'] = $precio;
        } else {
            $row['precio_metro'] = $precio / $METROS_POR_ROLLO;
        }
        $materiales[(int)$row['id']] = $row;
    }
}

// --- CARGAR RECETAS (MANOS/PIES) Y OTRAS PIEZAS ---
$recetas_por_prod = [];
$res_rec = $conexion->query("SELECT producto_id, plantilla_id, material_id FROM producto_cortes_fieltro");
if ($res_rec) {
    while ($row = $res_rec->fetch_assoc()) {
        $recetas_por_prod[(int)$row['producto_id']][(int)$row['plantilla_id']] = (int)$row['material_id'];
    }
}

$otras_por_prod = [];
$res_ot = $conexion->query("SELECT producto_id, orden, nombre_pieza, material_tipo, color_texto, material_id FROM producto_otras_piezas ORDER BY orden ASC");
if ($res_ot) {
    while ($row = $res_ot->fetch_assoc()) {
        $otras_por_prod[(int)$row['producto_id']][(int)$row['orden']] = $row;
    }
}

function pb_badge_color($nombre) {
    $txt = trim((string)$nombre);
    if ($txt === '' || $txt === '—' || stripos($txt, 'no aplica') !== false) {
        return '<span class="text-slate-400">' . htmlspecialchars($txt) . '</span>';
    }
    $n = mb_strtolower($txt, 'UTF-8');
    $mapa = [
        'amarillo canario' => ['#FACC15', '#1E293B'],
        'amarillo'         => ['#FACC15', '#1E293B'],
        'amarilo mango'    => ['#F59E0B', '#1E293B'],
        'amarillo mango'   => ['#F59E0B', '#1E293B'],
        'azul cielo'       => ['#7DD3FC', '#0F172A'],
        'azul pocoyo'      => ['#0284C7', '#FFFFFF'],
        'azul rey'         => ['#1D4ED8', '#FFFFFF'],
        'blanco'           => ['#FFFFFF', '#1E293B'],
        'blanca'           => ['#FFFFFF', '#1E293B'],
        'cafe'             => ['#78350F', '#FFFFFF'],
        'café'             => ['#78350F', '#FFFFFF'],
        'camello'          => ['#D2A679', '#1E293B'],
        'carne'            => ['#FDBA8C', '#1E293B'],
        'fiusha'           => ['#D90D98', '#FFFFFF'],
        'gris'             => ['#94A3B8', '#FFFFFF'],
        'lila'             => ['#C084FC', '#1E293B'],
        'menta'            => ['#6EE7B7', '#064E3B'],
        'morado'           => ['#6A0973', '#FFFFFF'],
        'morada'           => ['#6A0973', '#FFFFFF'],
        'naranja'          => ['#F97316', '#FFFFFF'],
        'negro'            => ['#111827', '#FFFFFF'],
        'negra'            => ['#111827', '#FFFFFF'],
        'rojo'             => ['#DC2626', '#FFFFFF'],
        'roja'             => ['#DC2626', '#FFFFFF'],
        'tela mimi roja'   => ['#DC2626', '#FFFFFF'],
        'rosa'             => ['#F472B6', '#FFFFFF'],
        'tela mimi rosa'   => ['#F472B6', '#FFFFFF'],
        'verde bandera'    => ['#15803D', '#FFFFFF'],
        'verde limon'      => ['#84CC16', '#1E293B'],
        'verde limón'      => ['#84CC16', '#1E293B'],
    ];

    $bg = '#E2E8F0';
    $fg = '#1E293B';
    if (isset($mapa[$n])) {
        [$bg, $fg] = $mapa[$n];
    } else {
        foreach ($mapa as $k => $par) {
            if (strpos($n, $k) !== false) {
                [$bg, $fg] = $par;
                break;
            }
        }
    }
    $borde = ($bg === '#FFFFFF') ? 'border border-slate-300' : '';
    return '<span class="inline-block px-2 py-0.5 rounded font-bold text-[11px] leading-tight ' . $borde . '" style="background-color:' . $bg . ';color:' . $fg . ';">' . htmlspecialchars($txt) . '</span>';
}
function pb_calcular_cm_lote($cantidad, $cm5, $cm10) {
    $cantidad = (int)$cantidad;
    if ($cantidad <= 0 || ($cm5 <= 0 && $cm10 <= 0)) return 0.0;
    $lotes10 = (int)floor($cantidad / 10);
    $resto   = $cantidad % 10;
    $cm_10_eff = ($cm10 > 0) ? $cm10 : ($cm5 * 2);
    $total = $lotes10 * $cm_10_eff;
    if ($resto > 0) {
        $lotes5_resto = (int)ceil($resto / 5);
        $total += $lotes5_resto * $cm5;
    }
    return $total;
}

// Formatea la fila estilo Excel para un producto
function pb_formato_excel_producto($pid, $recetas_por_prod, $otras_por_prod, $plantillas, $materiales) {
    $out = [
        'configurado' => false,
        'brazo_tipo'  => 'Sin configurar',
        'brazo_color' => '—',
        'mano_tipo'   => '—',
        'mano_color'  => '—',
        'pie_tipo'    => 'Sin configurar',
        'pie_color'   => '—',
        'punta_tipo'  => '—',
        'punta_color' => '—',
        'otra1_pieza' => 'No aplica', 'otra1_mat' => 'No aplica', 'otra1_color' => 'No aplica',
        'otra2_pieza' => 'No aplica', 'otra2_mat' => 'No aplica', 'otra2_color' => 'No aplica',
    ];

    if (!empty($recetas_por_prod[$pid])) {
        $out['configurado'] = true;
        $manos_items = [];
        $pies_items  = [];
        foreach ($recetas_por_prod[$pid] as $pl_id => $mat_id) {
            if (!isset($plantillas[$pl_id]) || !isset($materiales[$mat_id])) continue;
            $pl  = $plantillas[$pl_id];
            $mat = $materiales[$mat_id];
            $item = ['codigo' => $pl['codigo'], 'esquema' => $pl['esquema'], 'nombre' => $pl['nombre'], 'color' => $mat['nombre_material']];
            if ($pl['parte'] === 'manos') $manos_items[] = $item;
            else $pies_items[] = $item;
        }

        // Manos
        if (empty($manos_items)) {
            $out['brazo_tipo'] = 'No aplica'; $out['brazo_color'] = 'No aplica';
            $out['mano_tipo']  = 'No aplica'; $out['mano_color']  = 'No aplica';
        } elseif (count($manos_items) === 1) {
            $out['brazo_tipo']  = '(No aplica - Es completo)';
            $out['brazo_color'] = 'No aplica';
            $out['mano_tipo']   = $manos_items[0]['nombre'];
            $out['mano_color']  = $manos_items[0]['color'];
        } else {
            // Bicolor: primero brazo, segundo punta/mano
            $out['brazo_tipo']  = $manos_items[0]['nombre'];
            $out['brazo_color'] = $manos_items[0]['color'];
            $out['mano_tipo']   = $manos_items[1]['nombre'];
            $out['mano_color']  = $manos_items[1]['color'];
        }

        // Pies
        if (empty($pies_items)) {
            $out['pie_tipo']   = 'No aplica'; $out['pie_color']   = 'No aplica';
            $out['punta_tipo'] = 'No aplica'; $out['punta_color'] = 'No aplica';
        } elseif (count($pies_items) === 1) {
            $out['pie_tipo']    = 'Completo';
            $out['pie_color']   = $pies_items[0]['color'];
            $out['punta_tipo']  = '(No aplica - Es completo)';
            $out['punta_color'] = 'No aplica';
        } else {
            $out['pie_tipo']    = $pies_items[0]['nombre'];
            $out['pie_color']   = $pies_items[0]['color'];
            $out['punta_tipo']  = $pies_items[1]['nombre'];
            $out['punta_color'] = $pies_items[1]['color'];
        }
    }

    // Otras piezas
    if (!empty($otras_por_prod[$pid])) {
        $out['configurado'] = true;
        foreach ([1, 2] as $ord) {
            if (!empty($otras_por_prod[$pid][$ord])) {
                $op = $otras_por_prod[$pid][$ord];
                $out["otra{$ord}_pieza"] = $op['nombre_pieza'];
                $out["otra{$ord}_mat"]   = $op['material_tipo'];
                $out["otra{$ord}_color"] = $op['color_texto'] !== '' ? $op['color_texto'] : '—';
            }
        }
    }
    return $out;
}

// --- DATOS PARA PESTAÑA 1: HOJA SEMANAL ---
$FECHA_INICIO_REG = '2027-01-04';
$ts_inicio_reg    = strtotime($FECHA_INICIO_REG);
$ts_lunes_hoy     = strtotime('monday this week');
$offset_min       = (int)round(($ts_inicio_reg - $ts_lunes_hoy) / 604800);
$offset_default   = max(0, $offset_min);
$offset_sem       = isset($_GET['sem']) ? max($offset_min, (int)$_GET['sem']) : $offset_default;
$ts_lunes         = strtotime('monday this week ' . ($offset_sem >= 0 ? "+{$offset_sem}" : $offset_sem) . ' weeks');
$ts_domingo       = strtotime('+6 days', $ts_lunes);
$puede_anterior   = ($offset_sem > $offset_min);
$fecha_ini  = date('Y-m-d', $ts_lunes);
$fecha_fin  = date('Y-m-d', $ts_domingo);

$meses_es = ['01'=>'Ene','02'=>'Feb','03'=>'Mar','04'=>'Abr','05'=>'May','06'=>'Jun','07'=>'Jul','08'=>'Ago','09'=>'Sep','10'=>'Oct','11'=>'Nov','12'=>'Dic'];
$dias_es  = [1=>'Lunes', 2=>'Martes', 3=>'Miércoles', 4=>'Jueves', 5=>'Viernes', 6=>'Sábado', 7=>'Domingo'];
$titulo_semana = 'Semana del ' . date('d', $ts_lunes) . ' ' . $meses_es[date('m', $ts_lunes)] . ' al ' . date('d', $ts_domingo) . ' ' . $meses_es[date('m', $ts_domingo)] . ' ' . date('Y', $ts_domingo);

$filas_por_dia = [];
$consumo_semanal = [];
$total_semana_pzas = 0;
$total_semana_metros = 0.0;
$total_semana_costo  = 0.0;

if ($tab === 'hoja') {
    $st_s = $conexion->prepare("
        SELECT DATE(pa.fecha_asignacion) AS dia, pa.producto_id, pr.nombre AS producto_nombre, pr.img AS producto_img, SUM(pa.cantidad) AS cantidad
        FROM produccion_asignaciones pa
        INNER JOIN productos pr ON pr.id = pa.producto_id
        WHERE pa.deleted_at IS NULL
          AND DATE(pa.fecha_asignacion) >= '2027-01-04'
          AND DATE(pa.fecha_asignacion) BETWEEN ? AND ?
        GROUP BY DATE(pa.fecha_asignacion), pa.producto_id, pr.nombre, pr.img
        ORDER BY dia ASC, pr.nombre ASC
    ");
    $st_s->bind_param("ss", $fecha_ini, $fecha_fin);
    $st_s->execute();
    $res_s = $st_s->get_result();

    $totales_prod_semana = [];
    while ($row = $res_s->fetch_assoc()) {
        $dia  = $row['dia'];
        $pid  = (int)$row['producto_id'];
        $cant = (int)$row['cantidad'];
        $total_semana_pzas += $cant;

        if (!isset($totales_prod_semana[$pid])) $totales_prod_semana[$pid] = 0;
        $totales_prod_semana[$pid] += $cant;

        $fmt = pb_formato_excel_producto($pid, $recetas_por_prod, $otras_por_prod, $plantillas, $materiales);
        $filas_por_dia[$dia][] = [
            'producto_id' => $pid,
            'nombre'      => $row['producto_nombre'],
            'img'         => (string)($row['producto_img'] ?? ''),
            'cantidad'    => $cant,
            'fmt'         => $fmt,
            'receta'      => $recetas_por_prod[$pid] ?? [],
            'otras'       => $otras_por_prod[$pid] ?? [],
        ];
    }

    // Consumo semanal por material/color
    foreach ($totales_prod_semana as $pid => $cant_sem) {
        if (empty($recetas_por_prod[$pid])) continue;
        foreach ($recetas_por_prod[$pid] as $pl_id => $mat_id) {
            if (!isset($plantillas[$pl_id]) || !isset($materiales[$mat_id])) continue;
            $pl  = $plantillas[$pl_id];
            $mat = $materiales[$mat_id];
            $cm  = pb_calcular_cm_lote($cant_sem, (float)$pl['cm_lote_5'], (float)$pl['cm_lote_10']);
            $m   = $cm / 100.0;
            $cos = $m * $mat['precio_metro'];

            if (!isset($consumo_semanal[$mat_id])) {
                $consumo_semanal[$mat_id] = [
                    'tipo'   => $mat['tipo_label'],
                    'nombre' => $mat['nombre_material'],
                    'metros' => 0.0,
                    'costo'  => 0.0,
                    'stock'  => (float)($mat['cantidad_estimada'] ?? 0),
                    'unidad' => $mat['unidad'],
                ];
            }
            $consumo_semanal[$mat_id]['metros'] += $m;
            $consumo_semanal[$mat_id]['costo']  += $cos;
            $total_semana_metros += $m;
            $total_semana_costo  += $cos;
        }
    }
    uasort($consumo_semanal, function($a, $b) { return $b['metros'] <=> $a['metros']; });
}

// --- DATOS PARA PESTAÑA 2: CATÁLOGO DE PERSONAJES ---
$productos_cat = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($tab === 'catalogo') {
    $res_c = $conexion->query("SELECT id, nombre, img FROM productos ORDER BY nombre ASC");
    if ($res_c) {
        while ($row = $res_c->fetch_assoc()) {
            if ($q !== '' && stripos($row['nombre'], $q) === false) continue;
            $pid = (int)$row['id'];
            $row['fmt']    = pb_formato_excel_producto($pid, $recetas_por_prod, $otras_por_prod, $plantillas, $materiales);
            $row['receta'] = $recetas_por_prod[$pid] ?? [];
            $row['otras']  = $otras_por_prod[$pid] ?? [];
            $productos_cat[] = $row;
        }
    }
}

$esquemas_labels = [
    'pies' => [
        'ninguno'  => 'No aplica',
        'un_color' => 'Completo (1 color)',
        'bicolor'  => 'Muslo + Pie Punta (2 colores)',
    ],
    'manos' => [
        'ninguno'        => 'No aplica',
        'un_color'       => 'Mano Completa (1 color)',
        'bicolor'        => 'Brazo + Mano Punta (2 colores)',
        'bicolor_guante' => 'Brazo Guante + Punta Guante',
        'angel'          => 'Mano de Ángel',
        'dinosaurio'     => 'Mano de Dinosaurio',
    ],
];
?>

<style>.bg-purple-800,.bg-purple-700{background-color:#6a0973!important;}.hover\:bg-purple-900:hover{background-color:#4c0653!important;}.bg-cyan-400,.bg-cyan-500{background-color:#09cddb!important;}</style>
<div class="space-y-5">
    <!-- Encabezado y pestañas -->
    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div>
            <h2 class="text-xl font-extrabold text-[#6a0973]">Cortes y Fieltro</h2>
            <p class="text-xs text-slate-500">Hoja semanal de corte por día (Manos, Pies y Otras Piezas) y consumo estimado.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="index.php?modulo=cortes_fieltro&tab=hoja&sem=<?= $offset_sem ?>" class="px-4 py-2 rounded-lg text-sm font-bold <?= $tab === 'hoja' ? 'bg-purple-800 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
                Hoja Semanal
            </a>
            <a href="index.php?modulo=cortes_fieltro&tab=catalogo" class="px-4 py-2 rounded-lg text-sm font-bold <?= $tab === 'catalogo' ? 'bg-purple-800 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
                Catálogo de Personajes
            </a>
            <a href="index.php?modulo=cortes_fieltro&tab=plantillas" class="px-4 py-2 rounded-lg text-sm font-bold <?= $tab === 'plantillas' ? 'bg-purple-800 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
                Medidas Láser (cm)
            </a>
        </div>
    </div>

    <?php if ($mensaje_ok): ?>
        <div class="bg-emerald-50 border border-emerald-300 text-emerald-900 px-4 py-2.5 rounded-lg text-sm font-bold"><?= htmlspecialchars($mensaje_ok) ?></div>
    <?php endif; ?>
    <?php if ($mensaje_err): ?>
        <div class="bg-rose-50 border border-rose-300 text-rose-900 px-4 py-2.5 rounded-lg text-sm font-bold"><?= htmlspecialchars($mensaje_err) ?></div>
    <?php endif; ?>

    <!-- ========================================================= -->
    <!-- PESTAÑA 1: HOJA SEMANAL ESTILO EXCEL                      -->
    <!-- ========================================================= -->
    <?php if ($tab === 'hoja'): ?>
        <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-5">
            <!-- Navegación de semana -->
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
                <div class="flex items-center gap-2">
                    <?php if ($puede_anterior): ?><a href="index.php?modulo=cortes_fieltro&tab=hoja&sem=<?= $offset_sem - 1 ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-sm font-bold text-slate-700">&larr; Anterior</a><?php else: ?><span class="px-3 py-1.5 rounded-lg bg-slate-50 text-sm font-bold text-slate-300 cursor-not-allowed">&larr; Anterior</span><?php endif; ?>
                    <h3 class="text-lg font-extrabold text-slate-900 px-2"><?= htmlspecialchars($titulo_semana) ?></h3>
                    <a href="index.php?modulo=cortes_fieltro&tab=hoja&sem=<?= $offset_sem + 1 ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-sm font-bold text-slate-700">Siguiente &rarr;</a>
                    <?php if ($offset_sem !== 0): ?>
                        <a href="index.php?modulo=cortes_fieltro&tab=hoja&sem=0" class="px-2.5 py-1.5 rounded-lg bg-cyan-400 text-slate-950 text-xs font-bold">Hoy</a>
                    <?php endif; ?>
                </div>
                <div class="flex gap-3 text-sm">
                    <span class="bg-slate-100 px-3 py-1.5 rounded-lg font-bold text-slate-700">Total semana: <?= $total_semana_pzas ?> pzas</span>
                    <span class="bg-purple-50 px-3 py-1.5 rounded-lg font-bold text-[#6a0973]"><?= number_format($total_semana_metros, 1) ?> m</span>
                    <span class="bg-emerald-50 px-3 py-1.5 rounded-lg font-bold text-emerald-700">$<?= number_format($total_semana_costo, 0) ?> MXN</span>
                </div>
            </div>

            <?php if (empty($filas_por_dia)): ?>
                <div class="text-center py-10 text-slate-400 text-sm">
                    No hay asignaciones de producción registradas en esta semana.
                </div>
            <?php else: ?>
                <?php foreach ($filas_por_dia as $dia_str => $items_dia):
                    $num_dia = (int)date('N', strtotime($dia_str));
                    $nombre_dia = $dias_es[$num_dia] ?? $dia_str;
                    $total_dia = 0;
                ?>
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <h4 class="text-base font-extrabold text-slate-900"><?= htmlspecialchars($nombre_dia) ?> <span class="text-xs font-normal text-slate-400">(<?= date('d/m/Y', strtotime($dia_str)) ?>)</span></h4>
                        </div>
                        <div class="overflow-x-auto border border-slate-300 rounded-lg">
                            <table class="w-full text-xs border-collapse whitespace-nowrap">
                                <thead>
                                    <tr class="bg-slate-200 text-slate-800 font-bold text-center border-b border-slate-300">
                                        <th colspan="2" class="py-1.5 px-2 border-r border-slate-300">Producción</th>
                                        <th colspan="4" class="py-1.5 px-2 border-r border-slate-300">Manos</th>
                                        <th colspan="4" class="py-1.5 px-2 border-r border-slate-300">Pies</th>
                                        <th colspan="6" class="py-1.5 px-2">Otras Piezas</th>
                                    </tr>
                                    <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-300">
                                        <th class="py-1.5 px-2 text-left">Personaje</th>
                                        <th class="py-1.5 px-2 text-center border-r border-slate-300">Cantidad</th>
                                        <th class="py-1.5 px-2 text-left">Brazo Tipo</th>
                                        <th class="py-1.5 px-2 text-left">Color</th>
                                        <th class="py-1.5 px-2 text-left">Mano Tipo</th>
                                        <th class="py-1.5 px-2 text-left border-r border-slate-300">Color</th>
                                        <th class="py-1.5 px-2 text-left">Pie Tipo</th>
                                        <th class="py-1.5 px-2 text-left">Color</th>
                                        <th class="py-1.5 px-2 text-left">Punta</th>
                                        <th class="py-1.5 px-2 text-left border-r border-slate-300">Color</th>
                                        <th class="py-1.5 px-2 text-left">Otra Pieza</th>
                                        <th class="py-1.5 px-2 text-left">Material</th>
                                        <th class="py-1.5 px-2 text-left">Color</th>
                                        <th class="py-1.5 px-2 text-left">Otra Pieza</th>
                                        <th class="py-1.5 px-2 text-left">Material</th>
                                        <th class="py-1.5 px-2 text-left">Color</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    <?php foreach ($items_dia as $it):
                                        $total_dia += $it['cantidad'];
                                        $f = $it['fmt'];
                                        $cls_row = $f['configurado'] ? 'hover:bg-purple-50/40' : 'bg-amber-50/70 hover:bg-amber-100/70';
                                    ?>
                                        <tr class="<?= $cls_row ?> cursor-pointer"
                                            title="Clic para editar este personaje"
                                            onclick='abrirModalReceta(<?= (int)$it["producto_id"] ?>, <?= json_encode($it["nombre"]) ?>, <?= json_encode($it["receta"]) ?>, <?= json_encode($it["otras"]) ?>, <?= json_encode($it["img"]) ?>)'>
                                            <td class="py-1.5 px-2 font-bold text-slate-900"><div class="flex items-center gap-2"><?php if (!empty($it['img'])): ?><img src="<?= htmlspecialchars($it['img']) ?>" alt="" class="w-8 h-8 rounded object-cover border border-slate-200 shrink-0 bg-white"><?php endif; ?><span class="underline decoration-dotted decoration-slate-400"><?= htmlspecialchars($it['nombre']) ?></span></div></td>
                                            <td class="py-1.5 px-2 text-center font-extrabold text-slate-900 border-r border-slate-300"><?= $it['cantidad'] ?></td>
                                            <td class="py-1.5 px-2 <?= $f['configurado'] ? 'text-slate-700' : 'text-amber-700 font-semibold' ?>"><?= htmlspecialchars($f['brazo_tipo']) ?></td>
                                            <td class="py-1.5 px-2"><?= pb_badge_color($f['brazo_color']) ?></td>
                                            <td class="py-1.5 px-2 text-slate-700"><?= htmlspecialchars($f['mano_tipo']) ?></td>
                                            <td class="py-1.5 px-2 border-r border-slate-300"><?= pb_badge_color($f['mano_color']) ?></td>
                                            <td class="py-1.5 px-2 <?= $f['configurado'] ? 'text-slate-700' : 'text-amber-700 font-semibold' ?>"><?= htmlspecialchars($f['pie_tipo']) ?></td>
                                            <td class="py-1.5 px-2"><?= pb_badge_color($f['pie_color']) ?></td>
                                            <td class="py-1.5 px-2 text-slate-700"><?= htmlspecialchars($f['punta_tipo']) ?></td>
                                            <td class="py-1.5 px-2 border-r border-slate-300"><?= pb_badge_color($f['punta_color']) ?></td>
                                            <td class="py-1.5 px-2 text-slate-600"><?= htmlspecialchars($f['otra1_pieza']) ?></td>
                                            <td class="py-1.5 px-2 text-slate-600"><?= htmlspecialchars($f['otra1_mat']) ?></td>
                                            <td class="py-1.5 px-2"><?= pb_badge_color($f['otra1_color']) ?></td>
                                            <td class="py-1.5 px-2 text-slate-600"><?= htmlspecialchars($f['otra2_pieza']) ?></td>
                                            <td class="py-1.5 px-2 text-slate-600"><?= htmlspecialchars($f['otra2_mat']) ?></td>
                                            <td class="py-1.5 px-2"><?= pb_badge_color($f['otra2_color']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="bg-slate-50 font-extrabold text-slate-900 border-t-2 border-slate-300">
                                        <td class="py-1.5 px-2">Total <?= htmlspecialchars($nombre_dia) ?></td>
                                        <td class="py-1.5 px-2 text-center border-r border-slate-300"><?= $total_dia ?></td>
                                        <td colspan="14" class="py-1.5 px-2 text-slate-400 font-normal text-[11px]">Haz clic en cualquier fila para configurar o cambiar colores.</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                <?php endforeach; ?>

                <!-- Resumen de consumo semanal -->
                <?php if (!empty($consumo_semanal)): ?>
                    <div class="pt-4 border-t border-slate-200">
                        <h4 class="text-base font-extrabold text-[#6a0973] mb-2">Resumen de Consumo de la Semana</h4>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm border-collapse">
                                <thead>
                                    <tr class="bg-slate-100 border-b border-slate-200 text-left text-xs uppercase text-slate-500">
                                        <th class="py-2 px-3">Material</th>
                                        <th class="py-2 px-3">Color</th>
                                        <th class="py-2 px-3 text-right">Metros necesarios</th>
                                        <th class="py-2 px-3 text-right">Costo estimado</th>
                                        <th class="py-2 px-3 text-right">Stock en bodega</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php foreach ($consumo_semanal as $cs): ?>
                                        <tr>
                                            <td class="py-2 px-3 text-xs font-bold uppercase text-slate-500"><?= htmlspecialchars($cs['tipo']) ?></td>
                                            <td class="py-2 px-3"><?= pb_badge_color($cs['nombre']) ?></td>
                                            <td class="py-2 px-3 text-right font-extrabold text-[#6a0973]"><?= number_format($cs['metros'], 2) ?> m</td>
                                            <td class="py-2 px-3 text-right font-bold text-emerald-700">$<?= number_format($cs['costo'], 2) ?></td>
                                            <td class="py-2 px-3 text-right text-slate-600"><?= number_format($cs['stock'], 1) ?> <?= htmlspecialchars((string)$cs['unidad']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

    <!-- ========================================================= -->
    <!-- PESTAÑA 2: CATÁLOGO DE PERSONAJES                         -->
    <!-- ========================================================= -->
    <?php elseif ($tab === 'catalogo'): ?>
        <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-4">
            <form method="GET" class="flex flex-wrap gap-2">
                <input type="hidden" name="modulo" value="cortes_fieltro">
                <input type="hidden" name="tab" value="catalogo">
                <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Buscar personaje..." class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm w-64">
                <button type="submit" class="px-4 py-1.5 rounded-lg bg-cyan-400 text-slate-950 font-bold text-sm">Buscar</button>
            </form>
            <div class="overflow-x-auto border border-slate-200 rounded-lg">
                <table class="w-full text-xs border-collapse whitespace-nowrap">
                    <thead>
                        <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-200">
                            <th class="py-2 px-2 text-left">Personaje</th>
                            <th class="py-2 px-2 text-left">Manos</th>
                            <th class="py-2 px-2 text-left">Pies</th>
                            <th class="py-2 px-2 text-left">Otras Piezas</th>
                            <th class="py-2 px-2 text-right">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($productos_cat as $pc): $f = $pc['fmt']; ?>
                            <tr class="hover:bg-slate-50">
                                <td class="py-2 px-2 font-bold text-slate-800"><div class="flex items-center gap-2"><?php if (!empty($pc['img'])): ?><img src="<?= htmlspecialchars($pc['img']) ?>" alt="" class="w-8 h-8 rounded object-cover border border-slate-200 shrink-0 bg-white"><?php endif; ?><span><?= htmlspecialchars($pc['nombre']) ?></span></div></td>
                                <td class="py-2 px-2 text-slate-600"><?= htmlspecialchars($f['brazo_tipo'] . ' (' . $f['brazo_color'] . ') / ' . $f['mano_tipo'] . ' (' . $f['mano_color'] . ')') ?></td>
                                <td class="py-2 px-2 text-slate-600"><?= htmlspecialchars($f['pie_tipo'] . ' (' . $f['pie_color'] . ') / ' . $f['punta_tipo'] . ' (' . $f['punta_color'] . ')') ?></td>
                                <td class="py-2 px-2 text-slate-500"><?= htmlspecialchars($f['otra1_pieza'] === 'No aplica' ? 'No aplica' : $f['otra1_pieza'] . ' - ' . $f['otra1_mat'] . ' ' . $f['otra1_color']) ?></td>
                                <td class="py-2 px-2 text-right">
                                    <button type="button"
                                        onclick='abrirModalReceta(<?= (int)$pc["id"] ?>, <?= json_encode($pc["nombre"]) ?>, <?= json_encode($pc["receta"]) ?>, <?= json_encode($pc["otras"]) ?>, <?= json_encode((string)($pc["img"] ?? "")) ?>)'
                                        class="px-3 py-1 rounded bg-purple-800 text-white font-bold text-xs">Editar</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <!-- ========================================================= -->
    <!-- PESTAÑA 3: MEDIDAS LÁSER (CM)                             -->
    <!-- ========================================================= -->
    <?php elseif ($tab === 'plantillas'): ?>
        <form method="POST" class="bg-white rounded-xl border border-slate-200 p-4 space-y-4">
            <input type="hidden" name="accion_cortes" value="guardar_plantillas">
            <div class="flex items-center justify-between">
                <h3 class="text-base font-extrabold text-slate-800">Medidas en cama láser (cm sobre rollo de 90 cm)</h3>
                <button type="submit" class="px-4 py-2 rounded-lg bg-purple-800 text-white text-sm font-bold">Guardar medidas</button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-left text-xs uppercase text-slate-500">
                            <th class="py-2 px-2">Pieza</th>
                            <th class="py-2 px-2 w-36">Lote 5 (cm)</th>
                            <th class="py-2 px-2 w-36">Lote 10 (cm)</th>
                            <th class="py-2 px-2">Notas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($plantillas as $pl): ?>
                            <tr>
                                <td class="py-2 px-2 font-bold text-slate-800"><?= htmlspecialchars($pl['nombre']) ?></td>
                                <td class="py-2 px-2"><input type="number" step="0.5" min="0" name="plantillas[<?= $pl['id'] ?>][cm_lote_5]" value="<?= htmlspecialchars($pl['cm_lote_5']) ?>" class="w-28 border border-slate-300 rounded px-2 py-1 text-right font-bold"></td>
                                <td class="py-2 px-2"><input type="number" step="0.5" min="0" name="plantillas[<?= $pl['id'] ?>][cm_lote_10]" value="<?= htmlspecialchars($pl['cm_lote_10']) ?>" class="w-28 border border-slate-300 rounded px-2 py-1 text-right font-bold"></td>
                                <td class="py-2 px-2"><input type="text" name="plantillas[<?= $pl['id'] ?>][notas]" value="<?= htmlspecialchars((string)$pl['notas']) ?>" class="w-full border border-slate-300 rounded px-2 py-1 text-sm"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </form>
    <?php endif; ?>
</div>

<!-- MODAL EDITAR PERSONAJE (MANOS + PIES + OTRAS PIEZAS) -->
<div id="modalReceta" class="fixed inset-0 bg-slate-900/60 hidden items-center justify-center z-50 p-4 overflow-y-auto">
    <div class="bg-white rounded-xl max-w-xl w-full p-5 shadow-2xl space-y-4 my-auto">
        <div class="flex items-center justify-between border-b border-slate-200 pb-2.5">
            <div class="flex items-center gap-3"><img id="modalRecetaImg" src="" alt="" class="w-12 h-12 rounded-lg object-cover border border-slate-200 hidden bg-white"><h3 class="text-lg font-extrabold text-[#6a0973]" id="modalRecetaTitulo">Configurar Personaje</h3></div>
            <button type="button" onclick="cerrarModalReceta()" class="text-slate-400 hover:text-slate-700 text-2xl font-bold leading-none">&times;</button>
        </div>
        <form method="POST" class="space-y-4">
            <input type="hidden" name="accion_cortes" value="guardar_receta">
            <input type="hidden" name="producto_id" id="modalProductoId" value="">

            <!-- Manos -->
            <div class="bg-slate-50 border border-slate-200 rounded-lg p-3 space-y-2">
                <label class="block text-xs font-extrabold uppercase text-[#6a0973]">Manos</label>
                <select id="selEsquemaManos" onchange="renderSelectoresParte('manos')" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-sm font-semibold bg-white">
                    <?php foreach ($esquemas_labels['manos'] as $k => $lbl): ?>
                        <option value="<?= $k ?>"><?= htmlspecialchars($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
                <div id="contenedorColoresManos" class="space-y-2"></div>
            </div>

            <!-- Pies -->
            <div class="bg-slate-50 border border-slate-200 rounded-lg p-3 space-y-2">
                <label class="block text-xs font-extrabold uppercase text-[#6a0973]">Pies</label>
                <select id="selEsquemaPies" onchange="renderSelectoresParte('pies')" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-sm font-semibold bg-white">
                    <?php foreach ($esquemas_labels['pies'] as $k => $lbl): ?>
                        <option value="<?= $k ?>"><?= htmlspecialchars($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
                <div id="contenedorColoresPies" class="space-y-2"></div>
            </div>

            <!-- Otras Piezas -->
            <div class="bg-slate-50 border border-slate-200 rounded-lg p-3 space-y-2">
                <label class="block text-xs font-extrabold uppercase text-slate-600">Otras Piezas (opcional, ej. Cabeza)</label>
                <?php for ($ord = 1; $ord <= 2; $ord++): ?>
                    <div class="grid grid-cols-3 gap-2">
                        <input type="text" name="otras[<?= $ord ?>][nombre_pieza]" id="otra_pieza_<?= $ord ?>" placeholder="Pieza <?= $ord ?> (ej. Cabeza)" class="border border-slate-300 rounded px-2 py-1 text-xs bg-white">
                        <select name="otras[<?= $ord ?>][material_tipo]" id="otra_mat_<?= $ord ?>" class="border border-slate-300 rounded px-2 py-1 text-xs bg-white">
                            <option value="Fieltro">Fieltro</option>
                            <option value="Tela">Tela</option>
                            <option value="Forro Cartera">Forro Cartera</option>
                            <option value="Tela Mimi Roja">Tela Mimi Roja</option>
                            <option value="Tela Mimi Rosa">Tela Mimi Rosa</option>
                            <option value="Fomi">Fomi</option>
                        </select>
                        <input type="text" name="otras[<?= $ord ?>][color_texto]" id="otra_color_<?= $ord ?>" placeholder="Color (ej. Fiusha)" class="border border-slate-300 rounded px-2 py-1 text-xs bg-white">
                    </div>
                <?php endfor; ?>
            </div>

            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="cerrarModalReceta()" class="px-4 py-2 rounded-lg bg-slate-100 text-slate-700 text-sm font-bold">Cancelar</button>
                <button type="submit" style="background-color:#6a0973;color:#ffffff;" class="px-5 py-2 rounded-lg text-sm font-bold hover:opacity-90 cursor-pointer shadow-sm">Guardar / Actualizar</button>
            </div>
        </form>
    </div>
</div>

<script>
const PLANTILLAS_POR_PARTE = <?= json_encode($plantillas_por_parte, JSON_UNESCAPED_UNICODE) ?>;
const PLANTILLAS_MAP = <?= json_encode($plantillas, JSON_UNESCAPED_UNICODE) ?>;
const MATERIALES_LISTA = <?= json_encode(array_values($materiales), JSON_UNESCAPED_UNICODE) ?>;
let recetaActual = {};

function renderSelectoresParte(parte) {
    const sel = document.getElementById(parte === 'pies' ? 'selEsquemaPies' : 'selEsquemaManos');
    const cont = document.getElementById(parte === 'pies' ? 'contenedorColoresPies' : 'contenedorColoresManos');
    const esq = sel.value;
    cont.innerHTML = '';
    if (esq === 'ninguno' || !PLANTILLAS_POR_PARTE[parte] || !PLANTILLAS_POR_PARTE[parte][esq]) return;

    PLANTILLAS_POR_PARTE[parte][esq].forEach(pl => {
        const valActual = recetaActual[pl.id] || '';
        let opts = '<option value="">-- Elegir color --</option>';
        let grupoActual = '';
        MATERIALES_LISTA.forEach(m => {
            if (m.tipo_label !== grupoActual) {
                if (grupoActual !== '') opts += '</optgroup>';
                grupoActual = m.tipo_label;
                opts += `<optgroup label="${grupoActual}">`;
            }
            const selected = String(m.id) === String(valActual) ? 'selected' : '';
            opts += `<option value="${m.id}" ${selected}>${m.nombre_material}</option>`;
        });
        if (grupoActual !== '') opts += '</optgroup>';

        const div = document.createElement('div');
        div.className = 'flex items-center gap-2';
        div.innerHTML = `<label class="text-xs font-bold text-slate-700 w-36 shrink-0">${pl.nombre}</label>
                         <select name="piezas[${pl.id}]" required class="flex-1 border border-slate-300 rounded px-2 py-1.5 text-xs font-semibold bg-white">${opts}</select>`;
        cont.appendChild(div);
    });
}

function abrirModalReceta(productoId, nombre, receta, otras, imgUrl) {
    recetaActual = receta || {};
    otras = otras || {};
    document.getElementById('modalProductoId').value = productoId;
    document.getElementById('modalRecetaTitulo').textContent = nombre;
    const imgEl = document.getElementById('modalRecetaImg');
    if (imgUrl) { imgEl.src = imgUrl; imgEl.classList.remove('hidden'); } else { imgEl.src = ''; imgEl.classList.add('hidden'); }

    let esqPies = 'un_color';
    let esqManos = 'un_color';
    if (Object.keys(recetaActual).length > 0) {
        esqPies = 'ninguno';
        esqManos = 'ninguno';
        Object.keys(recetaActual).forEach(plId => {
            const pl = PLANTILLAS_MAP[plId];
            if (pl) {
                if (pl.parte === 'pies') esqPies = pl.esquema;
                if (pl.parte === 'manos') esqManos = pl.esquema;
            }
        });
    }
    document.getElementById('selEsquemaPies').value = esqPies;
    document.getElementById('selEsquemaManos').value = esqManos;
    renderSelectoresParte('manos');
    renderSelectoresParte('pies');

    for (let ord = 1; ord <= 2; ord++) {
        const op = otras[ord] || {};
        document.getElementById('otra_pieza_' + ord).value = op.nombre_pieza || '';
        document.getElementById('otra_mat_' + ord).value   = op.material_tipo || 'Fieltro';
        document.getElementById('otra_color_' + ord).value = op.color_texto || '';
    }

    const m = document.getElementById('modalReceta');
    m.classList.remove('hidden');
    m.classList.add('flex');
}

function cerrarModalReceta() {
    const m = document.getElementById('modalReceta');
    m.classList.add('hidden');
    m.classList.remove('flex');
}
</script>
