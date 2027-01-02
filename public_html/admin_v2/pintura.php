<?php
$cn = $conexion ?? $conn ?? $mysqli ?? null;
if (!$cn) {
    echo '<div class="p-4 bg-red-50 text-red-700 rounded-lg font-bold">Error: sin conexión a la base de datos.</div>';
    return;
}

function litrosPorUnidadPintura($unidad, $precio = 0.0) {
    $u = strtolower(trim((string)$unidad));
    if ($u === 'cubeta') return 19.0;
    if ($u === 'galon' || $u === 'galón') return ($precio >= 2000) ? 19.0 : 4.0;
    if ($u === 'litro') return 1.0;
    return 0.0;
}

/**
 * Calcula litros y costo estimado por 1 base usando:
 * - Área real con tapa inferior: Carita 14.1%, Cabeza 56.8% (70.9% sin carita), Cono 29.1%
 * - Berelinte 1 mano = 60 ml/base (0.060 L); Amarillo y Blanco (2 manos) = 100 ml/base (0.100 L)
 */
function obtenerPrecioLitroPintura($historial, $fecha) {
    foreach ($historial as $h) {
        if ($h["vigente_desde"] <= $fecha) return (float)$h["precio_litro"];
    }
    return !empty($historial) ? (float)end($historial)["precio_litro"] : 153.75;
}

function calcularConsumoPinturaBase($z, $catalogo, $litros_1mano = 0.060, $litros_2manos = 0.100, $precio_litro_override = null) {
    $res = ['litros' => 0.0, 'costo' => 0.0, 'colores' => []];
    if (!$z) return $res;

    $pesos = [];
    if (($z['tipo_pintado'] ?? '') === 'completa') {
        $cid = (int)($z['color_base_id'] ?? 0);
        if ($cid > 0) $pesos[$cid] = 1.0;
    } else {
        $carita = (int)($z['carita_id'] ?? 0);
        $p_cab  = ($carita > 0) ? 0.568 : 0.709;
        if ($carita > 0) {
            $pesos[$carita] = ($pesos[$carita] ?? 0.0) + 0.141;
        }
        $pelos = array_values(array_filter([(int)($z['pelo1_id'] ?? 0), (int)($z['pelo2_id'] ?? 0)]));
        if (!empty($pelos)) {
            $pp = $p_cab / count($pelos);
            foreach ($pelos as $cid) $pesos[$cid] = ($pesos[$cid] ?? 0.0) + $pp;
        }
        $conos = array_values(array_filter([(int)($z['cono1_id'] ?? 0), (int)($z['cono2_id'] ?? 0)]));
        if (!empty($conos)) {
            $pc = 0.291 / count($conos);
            foreach ($conos as $cid) $pesos[$cid] = ($pesos[$cid] ?? 0.0) + $pc;
        }
    }

    foreach ($pesos as $cid => $peso) {
        $nom_l = strtolower($catalogo[$cid]['nombre'] ?? '');
        $es_2m = ((bool)preg_match('/amarill|blanc|naranj|verde\s*lim/iu', $nom_l));
        $lit_c = ($es_2m ? $litros_2manos : $litros_1mano) * $peso;
        $pl    = ($precio_litro_override !== null) ? (float)$precio_litro_override : ($catalogo[$cid]['precio_litro'] ?? 0.0);
        $cos_c = $lit_c * $pl;
        $res['litros'] += $lit_c;
        $res['costo']  += $cos_c;
        $res['colores'][$cid] = ['litros' => $lit_c, 'costo' => $cos_c, 'dos_manos' => $es_2m];
    }
    return $res;
}

function badgePinturaHtml($mat_id, $catalogo) {
    $id = (int)$mat_id;
    if ($id <= 0 || !isset($catalogo[$id])) {
        return '<span class="text-xs text-slate-400">No aplica</span>';
    }
    $nom = $catalogo[$id]['nombre'];
    $n = strtolower($nom);
    $bg = '#e2e8f0'; $fg = '#0f172a';
    if (strpos($n, 'negr') !== false)           { $bg = '#111827'; $fg = '#ffffff'; }
    elseif (strpos($n, 'blanc') !== false)      { $bg = '#ffffff'; $fg = '#0f172a'; }
    elseif (strpos($n, 'roj') !== false)        { $bg = '#dc2626'; $fg = '#ffffff'; }
    elseif (strpos($n, 'azul cielo') !== false) { $bg = '#38bdf8'; $fg = '#0f172a'; }
    elseif (strpos($n, 'azul') !== false)       { $bg = '#2563eb'; $fg = '#ffffff'; }
    elseif (strpos($n, 'amarill') !== false)    { $bg = '#facc15'; $fg = '#0f172a'; }
    elseif (strpos($n, 'carne') !== false)      { $bg = '#fdba74'; $fg = '#0f172a'; }
    elseif (strpos($n, 'fiusha') !== false)     { $bg = '#d90d98'; $fg = '#ffffff'; }
    elseif (strpos($n, 'rosa') !== false)       { $bg = '#f472b6'; $fg = '#ffffff'; }
    elseif (strpos($n, 'morad') !== false)      { $bg = '#7e22ce'; $fg = '#ffffff'; }
    elseif (strpos($n, 'lila') !== false)       { $bg = '#c084fc'; $fg = '#ffffff'; }
    elseif (strpos($n, 'menta') !== false)      { $bg = '#34d399'; $fg = '#0f172a'; }
    elseif (strpos($n, 'verde') !== false || strpos($n, 'vede') !== false) { $bg = '#16a34a'; $fg = '#ffffff'; }
    elseif (strpos($n, 'naranj') !== false)     { $bg = '#f97316'; $fg = '#ffffff'; }
    elseif (strpos($n, 'cafe') !== false)       { $bg = '#78350f'; $fg = '#ffffff'; }
    elseif (strpos($n, 'camell') !== false)     { $bg = '#d97706'; $fg = '#ffffff'; }
    elseif (strpos($n, 'gris') !== false)       { $bg = '#64748b'; $fg = '#ffffff'; }
    $tag_2m = ((bool)preg_match('/amarill|blanc|naranj|verde\s*lim/iu', $n)) ? ' <span class="opacity-75 text-[9px]">(2m)</span>' : '';
    return '<span style="background-color:'.$bg.';color:'.$fg.';border:1px solid rgba(15,23,42,.15);" class="inline-block px-2 py-0.5 rounded text-[11px] font-bold whitespace-nowrap">'.htmlspecialchars($nom).$tag_2m.'</span>';
}

function jsAttrPintura($val) {
    return htmlspecialchars(json_encode($val, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
}

$tab = $_GET['tab'] ?? 'hoja';
if (!in_array($tab, ['hoja', 'catalogo', 'produccion'], true)) $tab = 'hoja';

$FECHA_INICIO_REG = '2027-01-04';
$ts_inicio_reg    = strtotime($FECHA_INICIO_REG);
$ts_lunes_hoy     = strtotime('monday this week');
$offset_min       = (int)round(($ts_inicio_reg - $ts_lunes_hoy) / 604800);
$offset_default   = max(0, $offset_min);
$offset_sem       = isset($_GET['sem']) ? max($offset_min, (int)$_GET['sem']) : $offset_default;
$ts_lunes         = strtotime('monday this week ' . ($offset_sem >= 0 ? "+{$offset_sem}" : $offset_sem) . ' weeks');
$ts_domingo       = strtotime('+6 days', $ts_lunes);
$puede_anterior   = ($offset_sem > $offset_min);

$semana_inicio = date('Y-m-d', $ts_lunes);
$semana_fin    = date('Y-m-d', $ts_domingo);
$meses   = ['01'=>'Ene','02'=>'Feb','03'=>'Mar','04'=>'Abr','05'=>'May','06'=>'Jun','07'=>'Jul','08'=>'Ago','09'=>'Sep','10'=>'Oct','11'=>'Nov','12'=>'Dic'];
$dias_es = [1=>'Lunes',2=>'Martes',3=>'Miércoles',4=>'Jueves',5=>'Viernes',6=>'Sábado',7=>'Domingo'];
$rango_label = date('d', $ts_lunes).' '.$meses[date('m', $ts_lunes)].' al '.date('d', $ts_domingo).' '.$meses[date('m', $ts_domingo)].' '.date('Y', $ts_domingo);

$dias_normal   = ['lunes'=>'Lunes','martes'=>'Martes','miercoles'=>'Miércoles','jueves'=>'Jueves','viernes'=>'Viernes'];
$dias_extra    = ['sabado'=>'Sábado','domingo'=>'Domingo'];
$metas_diarias = ['Gabriela' => 60, 'Guadalupe' => 60];
$empleados     = array_keys($metas_diarias);

$mensaje_ok  = '';
$mensaje_err = '';

$catalogo_pinturas = [];
$rP = $cn->query(
    "SELECT m.id, m.nombre_material, m.unidad, COALESCE(m.precio_ultimo, 0) AS precio_ultimo
     FROM inventario_materiales m
     LEFT JOIN categorias_materiales c ON c.id = m.categoria_id
     WHERE m.deleted_at IS NULL AND LOWER(c.nombre) LIKE '%pint%'
     ORDER BY m.nombre_material ASC"
);
if ($rP) {
    while ($w = $rP->fetch_assoc()) {
        $lit = litrosPorUnidadPintura($w['unidad'], (float)$w['precio_ultimo']);
        $pl  = ($lit > 0 && (float)$w['precio_ultimo'] > 0) ? ((float)$w['precio_ultimo'] / $lit) : 0.0;
        $catalogo_pinturas[(int)$w['id']] = [
            'id'           => (int)$w['id'],
            'nombre'       => $w['nombre_material'],
            'unidad'       => $w['unidad'],
            'precio'       => (float)$w['precio_ultimo'],
            'litros_u'     => $lit,
            'precio_litro' => $pl
        ];
    }
}

// POST 0: Guardar pintora asignada por día y personaje
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['guardar_pintora_dia'])) {
    $f_asig = $_POST['fecha_asig'] ?? '';
    $p_asig = (int)($_POST['producto_id'] ?? 0);
    $pint   = trim((string)($_POST['pintora'] ?? ''));
    if (!in_array($pint, ['Gabriela', 'Guadalupe'], true)) $pint = null;
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_asig) && $p_asig > 0) {
        $stA = $cn->prepare("INSERT INTO pintura_asignaciones_dia (fecha, producto_id, pintora) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE pintora=VALUES(pintora)");
        $stA->bind_param('sis', $f_asig, $p_asig, $pint);
        if ($stA->execute()) $mensaje_ok = 'Asignación de pintora actualizada.';
        else $mensaje_err = 'Error al asignar pintora: ' . $stA->error;
        $stA->close();$tsA=strtotime($f_asig);$dow=(int)date("N",$tsA);$dmap=[1=>"lunes",2=>"martes",3=>"miercoles",4=>"jueves",5=>"viernes",6=>"sabado",7=>"domingo"];$colD=$dmap[$dow];$semA=date("Y-m-d",strtotime("-".($dow-1)." days",$tsA));$tipA=($dow<=5)?"normal":"extra";$totP=["Gabriela"=>0,"Guadalupe"=>0];$stS=$cn->prepare("SELECT pad.pintora,COALESCE(SUM(pa.cantidad),0) AS tot FROM pintura_asignaciones_dia pad INNER JOIN produccion_asignaciones pa ON DATE(pa.fecha_asignacion)=pad.fecha AND pa.producto_id=pad.producto_id WHERE pad.fecha=? GROUP BY pad.pintora");$stS->bind_param("s",$f_asig);$stS->execute();$rS=$stS->get_result();while($wS=$rS->fetch_assoc())if(isset($totP[$wS["pintora"]]))$totP[$wS["pintora"]]=(int)$wS["tot"];$stS->close();foreach($totP as $emP=>$valP){$stU=$cn->prepare("INSERT INTO pintura_produccion (semana_inicio,empleado,tipo_turno,$colD) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE $colD=VALUES($colD)");$stU->bind_param("sssi",$semA,$emP,$tipA,$valP);$stU->execute();$stU->close();}
    }
}

// POST 1: Guardar configuración de colores de un personaje
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['guardar_zonas_pintura'])) {
    $pid    = (int)($_POST['producto_id'] ?? 0);
    $tipo   = (($_POST['tipo_pintado'] ?? 'zonas') === 'completa') ? 'completa' : 'zonas';
    $c_base = ($tipo === 'completa' && (int)($_POST['color_base_id'] ?? 0) > 0) ? (int)$_POST['color_base_id'] : null;
    $carita = ($tipo === 'zonas' && (int)($_POST['carita_id'] ?? 0) > 0) ? (int)$_POST['carita_id'] : null;
    $pelo1  = ($tipo === 'zonas' && (int)($_POST['pelo1_id'] ?? 0) > 0) ? (int)$_POST['pelo1_id'] : null;
    $pelo2  = ($tipo === 'zonas' && (int)($_POST['pelo2_id'] ?? 0) > 0) ? (int)$_POST['pelo2_id'] : null;
    $cono1  = ($tipo === 'zonas' && (int)($_POST['cono1_id'] ?? 0) > 0) ? (int)$_POST['cono1_id'] : null;
    $cono2  = ($tipo === 'zonas' && (int)($_POST['cono2_id'] ?? 0) > 0) ? (int)$_POST['cono2_id'] : null;
    $notas  = trim((string)($_POST['notas'] ?? ''));

    if ($pid > 0) {
        $st = $cn->prepare(
            "INSERT INTO producto_pintura_zonas
                (producto_id, tipo_pintado, color_base_id, carita_id, pelo1_id, pelo2_id, cono1_id, cono2_id, notas)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                tipo_pintado=VALUES(tipo_pintado), color_base_id=VALUES(color_base_id),
                carita_id=VALUES(carita_id), pelo1_id=VALUES(pelo1_id), pelo2_id=VALUES(pelo2_id),
                cono1_id=VALUES(cono1_id), cono2_id=VALUES(cono2_id), notas=VALUES(notas)"
        );
        $st->bind_param('isiiiiiis', $pid, $tipo, $c_base, $carita, $pelo1, $pelo2, $cono1, $cono2, $notas);
        if ($st->execute()) $mensaje_ok = 'Colores de pintura del personaje guardados correctamente.';
        else $mensaje_err = 'Error al guardar: ' . $st->error;
        $st->close();
    }
}

// POST: Guardar nuevo precio promedio por galón (sin alterar históricos)
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["guardar_precio_galon"])) {
    $pg = (float)($_POST["precio_galon"] ?? 0);
    $lg = (float)($_POST["litros_galon"] ?? 4.0);
    $vd = trim($_POST["vigente_desde"] ?? date("Y-m-d"));
    $nt = trim($_POST["nota_precio"] ?? "");
    if ($pg <= 0 || $lg <= 0 || !preg_match("/^\d{4}-\d{2}-\d{2}$/", $vd)) {
        $mensaje_err = "Verifica el precio, litros del galón y fecha de vigencia.";
    } else {
        $pl_calc = round($pg / $lg, 4);
        $stP = $cn->prepare("INSERT INTO pintura_precios_historial (precio_galon, litros_galon, precio_litro, vigente_desde, nota) VALUES (?, ?, ?, ?, ?)");
        $stP->bind_param("dddss", $pg, $lg, $pl_calc, $vd, $nt);
        if ($stP->execute()) {
            $mensaje_ok = "Precio actualizado: $" . number_format($pg, 2) . " / " . number_format($lg, 2) . " L ($" . number_format($pl_calc, 2) . "/L) vigente desde $vd.";
        } else {
            $mensaje_err = "Error al guardar precio: " . $stP->error;
        }
        $stP->close();
    }
}

$historial_precios_pintura = [];
$rHistP = $cn->query("SELECT id, precio_galon, litros_galon, precio_litro, vigente_desde, nota FROM pintura_precios_historial ORDER BY vigente_desde DESC, id DESC");
if ($rHistP) {
    while ($hp = $rHistP->fetch_assoc()) $historial_precios_pintura[] = $hp;
}
$precio_actual_galon = !empty($historial_precios_pintura) ? (float)$historial_precios_pintura[0]["precio_galon"] : 615.00;
$precio_actual_litro = obtenerPrecioLitroPintura($historial_precios_pintura, date("Y-m-d"));

// POST 2: Guardar Producción Semanal (Gabriela y Guadalupe)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['guardar_pintura_prod'])) {
    $tab = 'produccion';
    $sem_post = $_POST['semana_inicio'] ?? $semana_inicio;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sem_post) || $sem_post < $FECHA_INICIO_REG) {
        $mensaje_err = 'Semana inválida para registro.';
    } else {
        $cn->begin_transaction();
        try {
            $stmtP = $cn->prepare(
                "INSERT INTO pintura_produccion
                    (semana_inicio, empleado, tipo_turno, lunes, martes, miercoles, jueves, viernes, sabado, domingo)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    lunes=VALUES(lunes), martes=VALUES(martes), miercoles=VALUES(miercoles),
                    jueves=VALUES(jueves), viernes=VALUES(viernes), sabado=VALUES(sabado), domingo=VALUES(domingo)"
            );
            $tipo = 'normal';
            foreach ($empleados as $emp) {
                $lu = max(0,(int)($_POST['prod']['normal'][$emp]['lunes'] ?? 0));
                $ma = max(0,(int)($_POST['prod']['normal'][$emp]['martes'] ?? 0));
                $mi = max(0,(int)($_POST['prod']['normal'][$emp]['miercoles'] ?? 0));
                $ju = max(0,(int)($_POST['prod']['normal'][$emp]['jueves'] ?? 0));
                $vi = max(0,(int)($_POST['prod']['normal'][$emp]['viernes'] ?? 0));
                $sa = 0; $do = 0;
                $stmtP->bind_param('sssiiiiiii', $sem_post, $emp, $tipo, $lu, $ma, $mi, $ju, $vi, $sa, $do);
                if (!$stmtP->execute()) throw new Exception($stmtP->error);
            }
            $tipo = 'extra';
            foreach ($empleados as $emp) {
                $lu = 0; $ma = 0; $mi = 0; $ju = 0; $vi = 0;
                $sa = max(0,(int)($_POST['prod']['extra'][$emp]['sabado'] ?? 0));
                $do = max(0,(int)($_POST['prod']['extra'][$emp]['domingo'] ?? 0));
                $stmtP->bind_param('sssiiiiiii', $sem_post, $emp, $tipo, $lu, $ma, $mi, $ju, $vi, $sa, $do);
                if (!$stmtP->execute()) throw new Exception($stmtP->error);
            }
            $stmtP->close();
            $cn->commit();
            $mensaje_ok = 'Producción semanal de Pintura guardada correctamente.';
        } catch (Exception $e) {
            $cn->rollback();
            $mensaje_err = 'Error al guardar: ' . $e->getMessage();
        }
    }
}

$asig_pintora = [];
$rAP = $cn->query("SELECT fecha, producto_id, pintora FROM pintura_asignaciones_dia");
if ($rAP) {
    while ($w = $rAP->fetch_assoc()) {
        $asig_pintora[$w['fecha'].'_'.(int)$w['producto_id']] = (string)($w['pintora'] ?? '');
    }
}

$zonas_map = [];
$rZ = $cn->query("SELECT * FROM producto_pintura_zonas");
if ($rZ) { while ($w = $rZ->fetch_assoc()) $zonas_map[(int)$w['producto_id']] = $w; }

$tab_activo_style   = 'style="background-color:#6a0973;color:#ffffff;"';
$tab_inactivo_class = 'bg-slate-100 text-slate-700 hover:bg-slate-200';
?>
<div class="space-y-5">
    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
        <div>
            <h2 class="text-xl font-extrabold" style="color:#6a0973;">Pintura</h2>
            <p class="text-xs text-slate-500">Berelinte: 1 mano (60 ml/base) &middot; Amarillo, Blanco, Naranja y Verde Limón: 2 manos (100 ml/base) &middot; Áreas: Carita 14.1%, Cabeza 56.8%, Cono 29.1%.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="index.php?modulo=pintura&tab=hoja&sem=<?= $offset_sem ?>" <?= $tab === "hoja" ? $tab_activo_style : "" ?> class="px-4 py-2 rounded-lg text-sm font-bold <?= $tab === "hoja" ? "" : $tab_inactivo_class ?>">Producción Semanal</a>
            <a href="index.php?modulo=pintura&tab=produccion&sem=<?= $offset_sem ?>" <?= $tab === "produccion" ? $tab_activo_style : "" ?> class="px-4 py-2 rounded-lg text-sm font-bold <?= $tab === "produccion" ? "" : $tab_inactivo_class ?>">Producción Diaria</a>
            <a href="index.php?modulo=pintura&tab=catalogo&sem=<?= $offset_sem ?>" <?= $tab === "catalogo" ? $tab_activo_style : "" ?> class="px-4 py-2 rounded-lg text-sm font-bold <?= $tab === "catalogo" ? "" : $tab_inactivo_class ?>">Catálogo</a>
            <button type="button" onclick="document.getElementById('modalPrecioGalon').classList.remove('hidden')" class="px-3 py-2 rounded-lg text-sm font-bold border border-emerald-300 bg-emerald-50 text-emerald-800 hover:bg-emerald-100">Galón: $<?= number_format($precio_actual_galon, 0) ?></button>
        </div>
    </div>

    <?php if ($mensaje_ok): ?><div class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold"><?= htmlspecialchars($mensaje_ok) ?></div><?php endif; ?>
    <?php if ($mensaje_err): ?><div class="p-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm font-bold"><?= htmlspecialchars($mensaje_err) ?></div><?php endif; ?>

<?php if ($tab === 'hoja'):
    $por_dia = []; $total_sem_pzas = 0; $litros_est_sem = 0.0; $costo_est_sem = 0.0; $consumo_colores = [];
    $stH = $cn->prepare(
        "SELECT DATE(pa.fecha_asignacion) AS dia, pa.producto_id, pr.nombre AS producto_nombre, pr.img AS producto_img, SUM(pa.cantidad) AS cantidad
         FROM produccion_asignaciones pa
         INNER JOIN productos pr ON pr.id = pa.producto_id
         WHERE DATE(pa.fecha_asignacion) BETWEEN ? AND ?
         GROUP BY DATE(pa.fecha_asignacion), pa.producto_id, pr.nombre, pr.img
         ORDER BY dia ASC, pr.nombre ASC"
    );
    $stH->bind_param('ss', $semana_inicio, $semana_fin);
    $stH->execute();
    $resH = $stH->get_result();
    while ($rw = $resH->fetch_assoc()) {
        $pid = (int)$rw['producto_id']; $cant = (int)$rw['cantidad']; $z = $zonas_map[$pid] ?? null;
        $total_sem_pzas += $cant;
        $calc = calcularConsumoPinturaBase($z, $catalogo_pinturas, 0.060, 0.100, obtenerPrecioLitroPintura($historial_precios_pintura, $rw['dia']));
        $lit_lote   = $calc['litros'] * $cant;
        $costo_lote = $calc['costo'] * $cant;
        $litros_est_sem += $lit_lote;
        $costo_est_sem  += $costo_lote;
        foreach ($calc['colores'] as $cid => $cc) {
            if (!isset($consumo_colores[$cid])) $consumo_colores[$cid] = ['litros' => 0.0, 'monto' => 0.0, 'pzas' => 0];
            $consumo_colores[$cid]['litros'] += ($cc['litros'] * $cant);
            $consumo_colores[$cid]['monto']  += ($cc['costo'] * $cant);
            $consumo_colores[$cid]['pzas']   += $cant;
        }
        $por_dia[$rw['dia']][] = [
            'producto_id' => $pid,
            'nombre'      => $rw['producto_nombre'],
            'img'         => (string)($rw['producto_img'] ?? ''),
            'cantidad'    => $cant,
            'zona'        => $z,
            'costo_u'     => $calc['costo'],
            'costo_lote'  => $costo_lote,
            'litros_lote' => $lit_lote
        ];
    }
    $stH->close();
    $costo_prom_base = ($total_sem_pzas > 0 && $costo_est_sem > 0) ? ($costo_est_sem / $total_sem_pzas) : 0.0;
?>
    <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <?php if ($puede_anterior): ?><a href="index.php?modulo=pintura&tab=hoja&sem=<?= $offset_sem - 1 ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-sm font-bold text-slate-700">&larr; Anterior</a><?php else: ?><span class="px-3 py-1.5 rounded-lg bg-slate-50 text-sm font-bold text-slate-300 cursor-not-allowed">&larr; Anterior</span><?php endif; ?>
                <span class="text-base font-extrabold text-slate-900">Semana del <?= htmlspecialchars($rango_label) ?></span>
                <a href="index.php?modulo=pintura&tab=hoja&sem=<?= $offset_sem + 1 ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-sm font-bold text-slate-700">Siguiente &rarr;</a>
                <a href="index.php?modulo=pintura&tab=hoja&sem=<?= $offset_default ?>" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-700">Hoy</a>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs font-extrabold">
                <span class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-800">Total semana: <?= number_format($total_sem_pzas) ?> pzas</span>
                <span class="px-3 py-1.5 rounded-lg bg-purple-50" style="color:#6a0973;"><?= number_format($litros_est_sem, 2) ?> L est.</span>
                <span class="px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-700">$<?= number_format($costo_est_sem, 2) ?> MXN<?php if ($costo_prom_base > 0): ?> ($<?= number_format($costo_prom_base, 2) ?>/u)<?php endif; ?></span>
            </div>
        </div>

        <?php if (empty($por_dia)): ?>
            <div class="p-6 text-center text-sm text-slate-500 bg-slate-50 rounded-lg border border-dashed border-slate-300">No hay producción asignada en esta semana.</div>
        <?php else: foreach ($por_dia as $dia_str => $items):
            $ts_d = strtotime($dia_str); $nom_d = $dias_es[(int)date('N', $ts_d)] ?? '';
            $tot_d = 0; $tot_gab = 0; $tot_gua = 0; $tot_costo_d = 0.0; $tot_lit_d = 0.0;
        ?>
        <div class="space-y-2">
            <h3 class="text-sm font-extrabold text-slate-900"><?= $nom_d ?> <span class="font-normal text-slate-400">(<?= date('d/m/Y', $ts_d) ?>)</span></h3>
            <div class="overflow-x-auto border border-slate-200 rounded-xl">
                <table class="w-full text-xs border-collapse whitespace-nowrap">
                    <thead>
                        <tr class="bg-slate-200 text-slate-800 font-bold text-center border-b border-slate-300">
                            <th colspan="3" class="py-1.5 px-2 border-r border-slate-300">Producción</th>
                            <th class="py-1.5 px-2 border-r border-slate-300">Tipo</th>
                            <th colspan="3" class="py-1.5 px-2 border-r border-slate-300">Cabeza (Esfera)</th>
                            <th colspan="2" class="py-1.5 px-2 border-r border-slate-300">Cono (Cuerpo)</th>
                            <th class="py-1.5 px-2 border-r border-slate-300">Costo Est.</th>
                            <th class="py-1.5 px-2 text-left">Notas</th>
                        </tr>
                        <tr class="bg-slate-50 text-slate-700 font-bold border-b border-slate-300">
                            <th class="py-2 px-2 text-left font-bold">Personaje</th>
                            <th class="py-2 px-2 text-center font-bold w-16">Cant.</th>
                            <th class="py-2 px-2 text-center font-bold w-32">Pintora</th>
                            <th class="py-2 px-2 text-center font-bold border-l border-slate-200">Base</th>
                            <th class="py-2 px-2 text-center font-bold border-l border-slate-200">Carita</th>
                            <th class="py-2 px-2 text-center font-bold">Cabeza Pelo</th>
                            <th class="py-2 px-2 text-center font-bold">Cabeza Gorro</th>
                            <th class="py-2 px-2 text-center font-bold border-l border-slate-200">Cono Color 1</th>
                            <th class="py-2 px-2 text-center font-bold">Cono Color 2</th>
                            <th class="py-2 px-2 text-right font-bold border-l border-slate-200">Base / Lote</th>
                            <th class="py-2 px-2 text-left font-bold border-l border-slate-200">Detalle</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <?php foreach ($items as $it):
                            $tot_d       += $it['cantidad'];
                            $tot_costo_d += $it['costo_lote'];
                            $tot_lit_d   += $it['litros_lote'];
                            $z = $it['zona'];
                            $p_sel = $asig_pintora[$dia_str.'_'.(int)$it['producto_id']] ?? '';
                            if ($p_sel === 'Gabriela') $tot_gab += (int)$it['cantidad'];
                            elseif ($p_sel === 'Guadalupe') $tot_gua += (int)$it['cantidad'];
                            $sel_style = $p_sel === 'Gabriela'
                                ? 'background-color:#f3e8ff;color:#6a0973;border-color:#c084fc;'
                                : ($p_sel === 'Guadalupe' ? 'background-color:#cffafe;color:#155e75;border-color:#67e8f9;' : 'background-color:#ffffff;color:#475569;border-color:#cbd5e1;');
                        ?>
                        <tr class="hover:bg-purple-50/40 cursor-pointer" title="Clic para configurar colores de pintura"
                            onclick="abrirModalPintura(<?= (int)$it['producto_id'] ?>, <?= jsAttrPintura($it['nombre']) ?>, <?= jsAttrPintura($it['img']) ?>, <?= jsAttrPintura($z) ?>)">
                            <td class="py-1.5 px-2 font-bold text-slate-900">
                                <div class="flex items-center gap-2">
                                    <?php if (!empty($it['img'])): ?><img src="<?= htmlspecialchars($it['img']) ?>" alt="" class="w-8 h-8 rounded object-cover border border-slate-200 shrink-0 bg-white"><?php endif; ?>
                                    <span class="underline decoration-dotted decoration-slate-400"><?= htmlspecialchars($it['nombre']) ?></span>
                                </div>
                            </td>
                            <td class="py-1.5 px-2 text-center font-extrabold text-slate-900"><?= (int)$it['cantidad'] ?></td>
                            <td class="py-1.5 px-2 text-center" onclick="event.stopPropagation()">
                                <form method="POST" action="index.php?modulo=pintura&tab=hoja&sem=<?= $offset_sem ?>">
                                    <input type="hidden" name="guardar_pintora_dia" value="1">
                                    <input type="hidden" name="fecha_asig" value="<?= htmlspecialchars($dia_str) ?>">
                                    <input type="hidden" name="producto_id" value="<?= (int)$it['producto_id'] ?>">
                                    <select name="pintora" onchange="this.form.submit()" style="<?= $sel_style ?>" class="text-xs font-bold rounded-md border px-2 py-1 cursor-pointer focus:outline-none">
                                        <option value="">Sin asignar</option>
                                        <option value="Gabriela" <?= $p_sel === 'Gabriela' ? 'selected' : '' ?>>Gabriela</option>
                                        <option value="Guadalupe" <?= $p_sel === 'Guadalupe' ? 'selected' : '' ?>>Guadalupe</option>
                                    </select>
                                </form>
                            </td>
                            <?php if (!$z): ?>
                                <td colspan="8" class="py-1.5 px-3 text-xs text-amber-700 bg-amber-50/40 font-semibold border-l border-slate-200">Sin configurar — haz clic para asignar colores</td>
                            <?php elseif ($z['tipo_pintado'] === 'completa'): ?>
                                <td class="py-1.5 px-2 text-center border-l border-slate-200"><?= badgePinturaHtml($z['color_base_id'], $catalogo_pinturas) ?></td>
                                <td colspan="5" class="py-1.5 px-2 text-center text-xs text-slate-500 border-l border-slate-200">Base completa (1 solo color)</td>
                                <td class="py-1.5 px-2 text-right border-l border-slate-200 whitespace-nowrap">
                                    <div class="text-xs font-extrabold text-emerald-700">$<?= number_format($it['costo_lote'], 2) ?></div>
                                    <div class="text-[10px] text-slate-500">$<?= number_format($it['costo_u'], 2) ?> / u</div>
                                </td>
                                <td class="py-1.5 px-2 text-xs text-slate-600 border-l border-slate-200"><?= htmlspecialchars($z['notas'] ?? '') ?></td>
                            <?php else: ?>
                                <td class="py-1.5 px-2 text-center text-xs font-bold text-slate-500 border-l border-slate-200">Por zonas</td>
                                <td class="py-1.5 px-2 text-center border-l border-slate-200"><?= badgePinturaHtml($z['carita_id'], $catalogo_pinturas) ?></td>
                                <td class="py-1.5 px-2 text-center"><?= badgePinturaHtml($z['pelo1_id'], $catalogo_pinturas) ?></td>
                                <td class="py-1.5 px-2 text-center"><?= badgePinturaHtml($z['pelo2_id'], $catalogo_pinturas) ?></td>
                                <td class="py-1.5 px-2 text-center border-l border-slate-200"><?= badgePinturaHtml($z['cono1_id'], $catalogo_pinturas) ?></td>
                                <td class="py-1.5 px-2 text-center"><?= badgePinturaHtml($z['cono2_id'], $catalogo_pinturas) ?></td>
                                <td class="py-1.5 px-2 text-right border-l border-slate-200 whitespace-nowrap">
                                    <div class="text-xs font-extrabold text-emerald-700">$<?= number_format($it['costo_lote'], 2) ?></div>
                                    <div class="text-[10px] text-slate-500">$<?= number_format($it['costo_u'], 2) ?> / u</div>
                                </td>
                                <td class="py-1.5 px-2 text-xs text-slate-600 border-l border-slate-200"><?= htmlspecialchars($z['notas'] ?? '') ?></td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="bg-slate-50 font-extrabold text-slate-900 border-t border-slate-200">
                            <td class="py-2 px-2">Total <?= $nom_d ?></td>
                            <td class="py-2 px-2 text-center"><?= number_format($tot_d) ?></td>
                            <td colspan="7" class="py-2 px-3 text-xs font-bold text-slate-600">
                                Gabriela: <span style="color:#6a0973;"><?= number_format($tot_gab) ?></span>
                                &middot; Guadalupe: <span class="text-cyan-800"><?= number_format($tot_gua) ?></span>
                                <span class="font-normal text-slate-400 ml-2">(Haz clic en cualquier fila para configurar colores)</span>
                            </td>
                            <td class="py-2 px-2 text-right text-xs font-extrabold text-emerald-700 border-l border-slate-200 whitespace-nowrap">$<?= number_format($tot_costo_d, 2) ?></td>
                            <td class="py-2 px-2 text-xs font-bold text-slate-500 border-l border-slate-200 whitespace-nowrap"><?= number_format($tot_lit_d, 2) ?> L</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
        <?php endforeach; endif; ?>

        <?php if (!empty($consumo_colores)): ?>
        <div class="pt-2">
            <h3 class="text-xs font-extrabold text-slate-700 uppercase mb-2">Consumo Estimado por Color (Semana)</h3>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($consumo_colores as $cid => $cc): ?>
                <div class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-xs">
                    <?= badgePinturaHtml($cid, $catalogo_pinturas) ?>
                    <span class="font-extrabold text-slate-800"><?= number_format($cc['litros'], 2) ?> L</span>
                    <span class="text-slate-500">($<?= number_format($cc['monto'], 2) ?>)</span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

<?php elseif ($tab === 'catalogo'):
    $prods = [];
    $rPr = $cn->query("SELECT id, nombre, img FROM productos ORDER BY nombre ASC");
    if ($rPr) { while ($w = $rPr->fetch_assoc()) $prods[] = $w; }
?>
    <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <input type="text" id="buscarCatPintura" oninput="filtrarCatPintura()" placeholder="Buscar personaje..." class="w-72 py-2 px-3 border border-slate-300 rounded-lg text-sm font-semibold focus:outline-none">
            <span class="text-xs font-bold text-slate-500">Configurados: <?= count($zonas_map) ?> / <?= count($prods) ?></span>
        </div>
        <div class="overflow-x-auto border border-slate-200 rounded-xl">
            <table class="w-full text-xs border-collapse whitespace-nowrap">
                <thead>
                    <tr class="bg-slate-100 text-slate-700 text-xs uppercase border-b border-slate-200">
                        <th class="py-2.5 px-3 text-left font-extrabold">Personaje</th>
                        <th class="py-2.5 px-2 text-center font-extrabold">Tipo / Base</th>
                        <th class="py-2.5 px-2 text-center font-extrabold">Carita</th>
                        <th class="py-2.5 px-2 text-center font-extrabold">Cabeza</th>
                        <th class="py-2.5 px-2 text-center font-extrabold">Cono</th>
                        <th class="py-2.5 px-2 text-right font-extrabold">Costo / Base</th>
                        <th class="py-2.5 px-3 text-center font-extrabold">Acción</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <?php foreach ($prods as $pc):
                        $pid = (int)$pc['id']; $z = $zonas_map[$pid] ?? null;
                        $calc_p = calcularConsumoPinturaBase($z, $catalogo_pinturas, 0.060, 0.100, $precio_actual_litro);
                    ?>
                    <tr class="hover:bg-slate-50 fila-cat-pint" data-pid="<?= $pid ?>" data-estado="<?= $z ? 'configurado' : 'pendiente' ?>" data-nombre="<?= htmlspecialchars(strtolower($pc['nombre'])) ?>">
                        <td class="py-2 px-3 font-bold text-slate-900">
                            <div class="flex items-center gap-2">
                                <?php if (!empty($pc['img'])): ?><img src="<?= htmlspecialchars($pc['img']) ?>" alt="" class="w-8 h-8 rounded object-cover border border-slate-200 shrink-0 bg-white"><?php endif; ?>
                                <span><?= htmlspecialchars($pc['nombre']) ?></span>
                            </div>
                        </td>
                        <td class="py-2 px-2 text-center"><?= !$z ? '<span class="text-xs text-slate-400">Pendiente</span>' : ($z['tipo_pintado']==='completa' ? badgePinturaHtml($z['color_base_id'], $catalogo_pinturas) : '<span class="text-xs font-bold text-slate-600">Por zonas</span>') ?></td>
                        <td class="py-2 px-2 text-center"><?= ($z && $z['tipo_pintado']==='zonas') ? badgePinturaHtml($z['carita_id'], $catalogo_pinturas) : '—' ?></td>
                        <td class="py-2 px-2 text-center space-x-1"><?= ($z && $z['tipo_pintado']==='zonas') ? (badgePinturaHtml($z['pelo1_id'], $catalogo_pinturas) . (!empty($z['pelo2_id']) ? ' '.badgePinturaHtml($z['pelo2_id'], $catalogo_pinturas) : '')) : '—' ?></td>
                        <td class="py-2 px-2 text-center space-x-1"><?= ($z && $z['tipo_pintado']==='zonas') ? (badgePinturaHtml($z['cono1_id'], $catalogo_pinturas) . (!empty($z['cono2_id']) ? ' '.badgePinturaHtml($z['cono2_id'], $catalogo_pinturas) : '')) : '—' ?></td>
                        <td class="py-2 px-2 text-right whitespace-nowrap">
                            <?php if ($z && $calc_p['litros'] > 0): ?>
                                <div class="text-xs font-extrabold text-emerald-700">$<?= number_format($calc_p['costo'], 2) ?></div>
                                <div class="text-[10px] text-slate-500"><?= number_format($calc_p['litros'] * 1000, 0) ?> ml</div>
                            <?php else: ?>
                                <span class="text-xs text-slate-400">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-2 px-3 text-center">
                            <button type="button" onclick="abrirModalPintura(<?= $pid ?>, <?= jsAttrPintura($pc['nombre']) ?>, <?= jsAttrPintura((string)($pc['img'] ?? '')) ?>, <?= jsAttrPintura($z) ?>)" style="background-color:#6a0973;color:#ffffff;" class="px-3 py-1 rounded-lg text-xs font-bold hover:opacity-90 cursor-pointer">Configurar</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <script>
window._filtroEstadoPintura = 'todos';
function setFiltroEstadoPintura(est){
    window._filtroEstadoPintura = est;
    document.querySelectorAll('.btn-filtro-pint').forEach(b => {
        const activo = b.getAttribute('data-filtro') === est;
        b.style.backgroundColor = activo ? '#6a0973' : '';
        b.style.color = activo ? '#ffffff' : '';
        b.classList.toggle('text-slate-600', !activo);
    });
    filtrarCatPintura();
}
function filtrarCatPintura(){
    const q = (document.getElementById('buscarCatPintura').value || '').toLowerCase().trim();
    const est = window._filtroEstadoPintura || 'todos';
    document.querySelectorAll('.fila-cat-pint').forEach(tr => {
        const matchTexto = !q || (tr.getAttribute('data-nombre') || '').indexOf(q) !== -1;
        const matchEst = (est === 'todos') || (tr.getAttribute('data-estado') === est);
        tr.style.display = (matchTexto && matchEst) ? '' : 'none';
    });
}
</script>

<?php else:
    $datos_prod = ['normal'=>[],'extra'=>[]];
    $st = $cn->prepare("SELECT empleado, tipo_turno, lunes, martes, miercoles, jueves, viernes, sabado, domingo FROM pintura_produccion WHERE semana_inicio = ?");
    $st->bind_param('s', $semana_inicio); $st->execute();
    $rs = $st->get_result(); while ($r = $rs->fetch_assoc()) $datos_prod[$r['tipo_turno']][$r['empleado']] = $r;
    $st->close();

    $total_normal = 0; $total_extra = 0;
    foreach ($empleados as $emp) {
        foreach (array_keys($dias_normal) as $d) $total_normal += (int)($datos_prod['normal'][$emp][$d] ?? 0);
        foreach (array_keys($dias_extra) as $d)  $total_extra  += (int)($datos_prod['extra'][$emp][$d] ?? 0);
    }
    $total_bases = $total_normal + $total_extra;

    $objetivo_montaje = 0;
    $stM = $cn->prepare("SELECT COALESCE(SUM(lunes+martes+miercoles+jueves+viernes+sabado+domingo),0) AS tot FROM montaje_bases_produccion WHERE semana_inicio = ?");
    $stM->bind_param('s', $semana_inicio); $stM->execute();
    if ($rw = $stM->get_result()->fetch_assoc()) $objetivo_montaje = (int)$rw['tot'];
    $stM->close();

    $total_monto_sem = 0.0; $total_litros_sem = 0.0;
    $stC = $cn->prepare(
        "SELECT COALESCE(c.unidad, m.unidad) AS unidad, COALESCE(c.precio_unitario, m.precio_ultimo) AS pu, SUM(c.cantidad) AS cant, SUM(c.subtotal) AS monto
         FROM material_compras c
         JOIN inventario_materiales m ON m.id = c.material_id
         LEFT JOIN categorias_materiales cat ON cat.id = m.categoria_id
         WHERE c.deleted_at IS NULL AND (LOWER(cat.nombre) LIKE '%pint%' OR LOWER(m.nombre_material) LIKE '%brocha%')
           AND DATE(c.fecha_compra) BETWEEN ? AND ?
         GROUP BY unidad, pu"
    );
    $stC->bind_param('ss', $semana_inicio, $semana_fin); $stC->execute();
    $resC = $stC->get_result();
    while ($rc = $resC->fetch_assoc()) {
        $total_litros_sem += ((float)$rc['cant'] * litrosPorUnidadPintura($rc['unidad'], (float)$rc['pu']));
        $total_monto_sem  += (float)$rc['monto'];
    }
    $stC->close();
    $rend_sem   = ($total_litros_sem > 0 && $total_bases > 0) ? ($total_bases / $total_litros_sem) : 0.0;
    $costo_base = ($total_bases > 0) ? ($total_monto_sem / $total_bases) : 0.0;
?>
    <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs font-bold text-slate-500 uppercase">Bases Pintadas</div>
            <div class="text-2xl font-extrabold text-slate-900 mt-1"><?= number_format($total_bases) ?></div>
            <div class="text-xs text-slate-500">Objetivo Montaje: <b><?= number_format($objetivo_montaje) ?></b></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs font-bold text-slate-500 uppercase">Rendimiento Semanal</div>
            <div class="text-2xl font-extrabold mt-1" style="color:#6a0973;"><?= number_format($rend_sem, 1) ?> <span class="text-xs">bases/L</span></div>
            <div class="text-xs text-slate-500">Compras semana: <b><?= number_format($total_litros_sem, 1) ?> L</b></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs font-bold text-slate-500 uppercase">Costo Real / Base</div>
            <div class="text-2xl font-extrabold text-emerald-700 mt-1">$<?= number_format($costo_base, 2) ?></div>
            <div class="text-xs text-slate-500">Gasto semana: <b>$<?= number_format($total_monto_sem, 2) ?></b></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4 flex items-center justify-center">
            <button type="submit" form="formPinturaProd" style="background-color:#6a0973;color:#ffffff;" class="w-full py-3 px-4 rounded-lg text-sm font-extrabold hover:opacity-90 cursor-pointer">Guardar Semana</button>
        </div>
    </div>

    <form id="formPinturaProd" method="POST" action="index.php?modulo=pintura&tab=produccion&sem=<?= $offset_sem ?>" class="bg-white rounded-xl border border-slate-200 p-4 space-y-4">
        <input type="hidden" name="guardar_pintura_prod" value="1">
        <input type="hidden" name="semana_inicio" value="<?= htmlspecialchars($semana_inicio) ?>">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-sm font-extrabold uppercase" style="color:#6a0973;">Producción Semanal — Gabriela y Guadalupe (60 bases/día c/u)</h3>
            <div class="flex items-center gap-2">
                <?php if ($puede_anterior): ?><a href="index.php?modulo=pintura&tab=produccion&sem=<?= $offset_sem - 1 ?>" class="px-3 py-1 rounded bg-slate-100 text-xs font-bold text-slate-700">&larr; Anterior</a><?php endif; ?>
                <span class="text-xs font-extrabold text-slate-700"><?= htmlspecialchars($rango_label) ?></span>
                <a href="index.php?modulo=pintura&tab=produccion&sem=<?= $offset_sem + 1 ?>" class="px-3 py-1 rounded bg-slate-100 text-xs font-bold text-slate-700">Siguiente &rarr;</a>
            </div>
        </div>
        <div class="overflow-x-auto border border-slate-300 rounded-lg">
                <table class="w-full text-xs border-collapse whitespace-nowrap">
                <thead>
                    <tr class="bg-slate-100 text-slate-700 text-xs uppercase border-b border-slate-200">
                        <th class="py-2 px-3 text-left font-extrabold">Empleado</th>
                        <?php foreach ($dias_normal as $dk => $lbl): ?>
                        <th class="py-2 px-2 text-center font-extrabold">
                            <div><?= $lbl ?></div>
                            <button type="button" onclick="llenarDiaPint('<?= $dk ?>')" style="background-color:#09cddb;color:#0f172a;" class="mt-1 px-2 py-0.5 rounded text-[10px] font-extrabold cursor-pointer">Llenar</button>
                        </th>
                        <?php endforeach; ?>
                        <th class="py-2 px-2 text-center font-extrabold bg-amber-50 text-amber-900">Sábado (Ext)</th>
                        <th class="py-2 px-2 text-center font-extrabold bg-amber-50 text-amber-900">Domingo (Ext)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <?php foreach ($empleados as $emp): ?>
                    <tr>
                        <td class="py-2 px-3 font-bold text-slate-900"><?= htmlspecialchars($emp) ?></td>
                        <?php foreach (array_keys($dias_normal) as $d): $v = (int)($datos_prod['normal'][$emp][$d] ?? 0); ?>
                        <td class="py-1.5 px-1 text-center"><input type="number" min="0" data-dia-p="<?= $d ?>" name="prod[normal][<?= htmlspecialchars($emp) ?>][<?= $d ?>]" value="<?= $v > 0 ? $v : '' ?>" placeholder="0" class="inp-p-norm w-20 text-center py-1 px-2 border border-slate-300 rounded text-sm font-semibold"></td>
                        <?php endforeach; ?>
                        <?php foreach (array_keys($dias_extra) as $d): $v = (int)($datos_prod['extra'][$emp][$d] ?? 0); ?>
                        <td class="py-1.5 px-1 text-center bg-amber-50/30"><input type="number" min="0" name="prod[extra][<?= htmlspecialchars($emp) ?>][<?= $d ?>]" value="<?= $v > 0 ? $v : '' ?>" placeholder="0" class="w-20 text-center py-1 px-2 border border-slate-300 rounded text-sm font-semibold"></td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </form>
    <script>function llenarDiaPint(d){document.querySelectorAll('.inp-p-norm[data-dia-p="'+d+'"]').forEach(i=>{if(!i.value||parseInt(i.value,10)===0)i.value=60;});}</script>
<?php endif; ?>
</div>

<div id="modalPintura" class="fixed inset-0 z-50 hidden bg-slate-900/50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-xl w-full p-5 shadow-xl space-y-4">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <div class="flex items-center gap-3">
                <img id="mpImg" src="" alt="" class="w-12 h-12 rounded-lg object-cover border border-slate-200 hidden bg-white">
                <h3 id="mpTitulo" class="text-lg font-extrabold" style="color:#6a0973;">Configurar Pintura</h3>
            </div>
            <button type="button" onclick="cerrarModalPintura()" class="text-slate-400 hover:text-slate-700 text-xl font-bold cursor-pointer">&times;</button>
        </div>
        <form id="formModalPintura" method="POST" action="index.php?modulo=pintura&tab=<?= htmlspecialchars($tab) ?>&sem=<?= $offset_sem ?>" onsubmit="return guardarModalPinturaAjax(event)" class="space-y-4">
            <input type="hidden" name="guardar_zonas_pintura" value="1">
            <input type="hidden" name="producto_id" id="mpProdId" value="0">
            <div>
                <label class="block text-xs font-extrabold text-slate-700 uppercase mb-1">Tipo de pintado</label>
                <select name="tipo_pintado" id="mpTipo" onchange="toggleZonasModal()" class="w-full py-2 px-3 border border-slate-300 rounded-lg text-sm font-bold">
                    <option value="zonas">Por zonas (Carita, Cabeza y Cono)</option>
                    <option value="completa">Base completa (1 solo color)</option>
                </select>
            </div>
            <div id="mpBoxCompleta" class="hidden">
                <label class="block text-xs font-extrabold text-slate-700 uppercase mb-1">Color único de la base</label>
                <select name="color_base_id" id="mpColorBase" class="w-full py-2 px-3 border border-slate-300 rounded-lg text-sm font-semibold">
                    <option value="0">— Seleccionar color —</option>
                    <?php foreach ($catalogo_pinturas as $cp): ?><option value="<?= $cp['id'] ?>"><?= htmlspecialchars($cp['nombre']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div id="mpBoxZonas" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <?php
                $campos_z = [
                    'carita_id' => ['Carita', 'mpCarita'],
                    'pelo1_id'  => ['Cabeza Pelo', 'mpPelo1'],
                    'pelo2_id'  => ['Cabeza Gorro', 'mpPelo2'],
                    'cono1_id'  => ['Cono Color 1', 'mpCono1'],
                    'cono2_id'  => ['Cono Color 2', 'mpCono2']
                ];
                foreach ($campos_z as $cname => $meta): ?>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1"><?= $meta[0] ?></label>
                    <select name="<?= $cname ?>" id="<?= $meta[1] ?>" class="w-full py-2 px-2.5 border border-slate-300 rounded-lg text-sm font-semibold">
                        <option value="0">— No aplica —</option>
                        <?php foreach ($catalogo_pinturas as $cp): ?><option value="<?= $cp['id'] ?>"><?= htmlspecialchars($cp['nombre']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <?php endforeach; ?>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Notas / Detalle (opcional)</label>
                <input type="text" name="notas" id="mpNotas" placeholder="Ej. Cinturón negro, franja blanca..." class="w-full py-2 px-3 border border-slate-300 rounded-lg text-sm">
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                <button type="button" onclick="cerrarModalPintura()" class="px-4 py-2 rounded-lg bg-slate-100 text-slate-700 text-sm font-bold cursor-pointer">Cancelar</button>
                <button type="submit" id="mpBtnGuardar" style="background-color:#6a0973;color:#ffffff;" class="px-5 py-2 rounded-lg text-sm font-extrabold hover:opacity-90 cursor-pointer">Guardar Colores</button>
            </div>
        </form>
    </div>
</div>
<script>
function toggleZonasModal(){
    const esComp = document.getElementById('mpTipo').value === 'completa';
    document.getElementById('mpBoxCompleta').classList.toggle('hidden', !esComp);
    document.getElementById('mpBoxZonas').classList.toggle('hidden', esComp);
}
function abrirModalPintura(pid, nombre, imgUrl, z){
    document.getElementById('mpProdId').value = pid;
    document.getElementById('mpTitulo').textContent = nombre;
    const imgEl = document.getElementById('mpImg');
    if (imgUrl) { imgEl.src = imgUrl; imgEl.classList.remove('hidden'); } else { imgEl.src = ''; imgEl.classList.add('hidden'); }
    document.getElementById('mpTipo').value      = (z && z.tipo_pintado) ? z.tipo_pintado : 'zonas';
    document.getElementById('mpColorBase').value = (z && z.color_base_id) ? z.color_base_id : 0;
    document.getElementById('mpCarita').value    = (z && z.carita_id) ? z.carita_id : 0;
    document.getElementById('mpPelo1').value     = (z && z.pelo1_id) ? z.pelo1_id : 0;
    document.getElementById('mpPelo2').value     = (z && z.pelo2_id) ? z.pelo2_id : 0;
    document.getElementById('mpCono1').value     = (z && z.cono1_id) ? z.cono1_id : 0;
    document.getElementById('mpCono2').value     = (z && z.cono2_id) ? z.cono2_id : 0;
    document.getElementById('mpNotas').value     = (z && z.notas) ? z.notas : '';
    toggleZonasModal();
    document.getElementById('modalPintura').classList.remove('hidden');
}
function cerrarModalPintura(){ document.getElementById('modalPintura').classList.add('hidden'); }
function mostrarToastPintura(msg, esError){
    let t = document.getElementById('toastPinturaCat');
    if (!t) {
        t = document.createElement('div');
        t.id = 'toastPinturaCat';
        t.className = 'fixed bottom-5 right-5 z-50 px-4 py-2.5 rounded-xl text-sm font-bold shadow-lg transition-opacity';
        document.body.appendChild(t);
    }
    t.style.backgroundColor = esError ? '#dc2626' : '#059669';
    t.style.color = '#ffffff';
    t.textContent = msg;
    t.style.opacity = '1';
    clearTimeout(window._toastPintTimer);
    window._toastPintTimer = setTimeout(() => { t.style.opacity = '0'; }, 2400);
}
async function guardarModalPinturaAjax(e){
    if (!document.getElementById('buscarCatPintura')) return true;
    e.preventDefault();
    const form = e.target;
    const btn = document.getElementById('mpBtnGuardar');
    const pid = document.getElementById('mpProdId').value;
    const txtOrig = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Guardando...';
    try {
        const res = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin'
        });
        if (res.url && res.url.indexOf('login_admin') !== -1) {
            window.location.href = res.url;
            return false;
        }
        const html = await res.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const nuevaFila = doc.querySelector('tr.fila-cat-pint[data-pid="' + pid + '"]');
        const filaActual = document.querySelector('tr.fila-cat-pint[data-pid="' + pid + '"]');
        if (nuevaFila && filaActual) {
            filaActual.replaceWith(nuevaFila);
        }
        const nuevoCont = doc.getElementById('contadorCatPintura');
        const contActual = document.getElementById('contadorCatPintura');
        if (nuevoCont && contActual) {
            contActual.textContent = nuevoCont.textContent;
        }
        filtrarCatPintura();
        cerrarModalPintura();
        mostrarToastPintura('Colores guardados correctamente.', false);
    } catch (err) {
        mostrarToastPintura('Error de conexión al guardar.', true);
    } finally {
        btn.disabled = false;
        btn.textContent = txtOrig;
    }
    return false;
}
</script>
<!-- Modal Precio por Galón (Historial por fecha) -->
<div id="modalPrecioGalon" class="hidden fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl max-w-lg w-full p-5 space-y-4">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <div>
                <h3 class="text-lg font-extrabold" style="color:#6a0973;">Precio Promedio por Galón</h3>
                <p class="text-xs text-slate-500">Vigente hoy: <strong>$<?= number_format($precio_actual_galon, 2) ?></strong> ($<?= number_format($precio_actual_litro, 2) ?> / L). Los cambios no alteran fechas pasadas.</p>
            </div>
            <button type="button" onclick="document.getElementById('modalPrecioGalon').classList.add('hidden')" class="text-slate-400 hover:text-slate-700 text-xl font-bold">&times;</button>
        </div>
        <form method="POST" action="index.php?modulo=pintura&tab=<?= htmlspecialchars($tab) ?>&sem=<?= $offset_sem ?>" class="space-y-3">
            <input type="hidden" name="guardar_precio_galon" value="1">
            <div class="grid grid-cols-3 gap-2">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Precio Galón ($)</label>
                    <input type="number" step="0.01" min="1" name="precio_galon" value="<?= number_format($precio_actual_galon, 2, ".", "") ?>" required class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Litros</label>
                    <input type="number" step="0.001" min="0.5" name="litros_galon" value="4.000" required class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Vigente desde</label>
                    <input type="date" name="vigente_desde" value="<?= date("Y-m-d") ?>" required class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-sm">
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Nota (opcional)</label>
                <input type="text" name="nota_precio" placeholder="Ej. Ajuste proveedor / compra galón" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-sm">
            </div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="document.getElementById('modalPrecioGalon').classList.add('hidden')" class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold">Cancelar</button>
                <button type="submit" class="px-4 py-1.5 rounded-lg text-white text-xs font-bold" style="background-color:#6a0973;">Guardar Nuevo Precio</button>
            </div>
        </form>
        <div class="border-t border-slate-200 pt-3">
            <h4 class="text-xs font-extrabold text-slate-600 uppercase mb-2">Historial de precios</h4>
            <div class="max-h-40 overflow-y-auto border border-slate-200 rounded-lg">
                <table class="w-full text-xs">
                    <thead class="bg-slate-100 text-slate-700 font-bold">
                        <tr>
                            <th class="py-1.5 px-2 text-left">Vigente desde</th>
                            <th class="py-1.5 px-2 text-right">Galón</th>
                            <th class="py-1.5 px-2 text-right">$/Litro</th>
                            <th class="py-1.5 px-2 text-left">Nota</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($historial_precios_pintura as $hp): ?>
                        <tr>
                            <td class="py-1.5 px-2 font-bold"><?= htmlspecialchars($hp["vigente_desde"]) ?></td>
                            <td class="py-1.5 px-2 text-right">$<?= number_format((float)$hp["precio_galon"], 2) ?></td>
                            <td class="py-1.5 px-2 text-right text-emerald-700 font-bold">$<?= number_format((float)$hp["precio_litro"], 2) ?></td>
                            <td class="py-1.5 px-2 text-slate-500"><?= htmlspecialchars($hp["nota"] ?? "") ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
