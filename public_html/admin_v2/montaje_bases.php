<?php
$cn = $conexion ?? $conn ?? $mysqli ?? null;
if (!$cn) {
    echo '<div class="p-4 bg-red-50 text-red-700 rounded-lg font-bold">Error: sin conexión a la base de datos.</div>';
    return;
}

// Fecha de arranque oficial: Lunes 4 de enero de 2027
$FECHA_INICIO_REG = '2027-01-04';
$COSTO_UNIT_CONO  = 11.9016; // 1 base = 1 piñata potencial = 1 cono
$ALERTA_MIN_CONOS = 500;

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
$meses = [
    '01'=>'Ene','02'=>'Feb','03'=>'Mar','04'=>'Abr','05'=>'May','06'=>'Jun',
    '07'=>'Jul','08'=>'Ago','09'=>'Sep','10'=>'Oct','11'=>'Nov','12'=>'Dic'
];
$rango_label = date('d', $ts_lunes) . ' ' . $meses[date('m', $ts_lunes)]
             . ' al ' . date('d', $ts_domingo) . ' ' . $meses[date('m', $ts_domingo)]
             . ' ' . date('Y', $ts_domingo);

$dias_normal = [
    'lunes'     => 'Lunes',
    'martes'    => 'Martes',
    'miercoles' => 'Miércoles',
    'jueves'    => 'Jueves',
    'viernes'   => 'Viernes',
];
$dias_extra = [
    'sabado'  => 'Sábado',
    'domingo' => 'Domingo',
];

$empleados = ['Teresa', 'Elvia'];

$mensaje_ok  = '';
$mensaje_err = '';

// Guardado transaccional
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['guardar_montaje'])) {
    $sem_post = $_POST['semana_inicio'] ?? $semana_inicio;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sem_post) || $sem_post < $FECHA_INICIO_REG) {
        $mensaje_err = 'Semana inválida para registro.';
    } else {
        $cn->begin_transaction();
        try {
            $stmtP = $cn->prepare(
                "INSERT INTO montaje_bases_produccion
                    (semana_inicio, empleado, tipo_turno, lunes, martes, miercoles, jueves, viernes, sabado, domingo)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    lunes=VALUES(lunes), martes=VALUES(martes), miercoles=VALUES(miercoles),
                    jueves=VALUES(jueves), viernes=VALUES(viernes), sabado=VALUES(sabado), domingo=VALUES(domingo)"
            );
            if (!$stmtP) {
                throw new Exception('Error preparando consulta: ' . $cn->error);
            }

            // Turno Normal (estrictamente Lun-Vie)
            $tipo = 'normal';
            foreach ($empleados as $emp) {
                $lu = max(0, (int)($_POST['prod']['normal'][$emp]['lunes'] ?? 0));
                $ma = max(0, (int)($_POST['prod']['normal'][$emp]['martes'] ?? 0));
                $mi = max(0, (int)($_POST['prod']['normal'][$emp]['miercoles'] ?? 0));
                $ju = max(0, (int)($_POST['prod']['normal'][$emp]['jueves'] ?? 0));
                $vi = max(0, (int)($_POST['prod']['normal'][$emp]['viernes'] ?? 0));
                $sa = 0;
                $do = 0;
                $stmtP->bind_param('sssiiiiiii', $sem_post, $emp, $tipo, $lu, $ma, $mi, $ju, $vi, $sa, $do);
                if (!$stmtP->execute()) {
                    throw new Exception($stmtP->error);
                }
            }

            // Tiempo Extra / Acuerdo Especial (estrictamente Sáb-Dom)
            $tipo = 'extra';
            foreach ($empleados as $emp) {
                $lu = 0;
                $ma = 0;
                $mi = 0;
                $ju = 0;
                $vi = 0;
                $sa = max(0, (int)($_POST['prod']['extra'][$emp]['sabado'] ?? 0));
                $do = max(0, (int)($_POST['prod']['extra'][$emp]['domingo'] ?? 0));
                $stmtP->bind_param('sssiiiiiii', $sem_post, $emp, $tipo, $lu, $ma, $mi, $ju, $vi, $sa, $do);
                if (!$stmtP->execute()) {
                    throw new Exception($stmtP->error);
                }
            }
            $stmtP->close();

            $cn->commit();
            $mensaje_ok = 'Registro semanal de Montaje de Bases guardado correctamente.';
        } catch (Exception $e) {
            $cn->rollback();
            $mensaje_err = 'Error al guardar: ' . $e->getMessage();
        }
    }
}

// 1. Leer producción de Montaje de Bases de la semana
$datos_prod = ['normal' => [], 'extra' => []];
$stmt = $cn->prepare("SELECT empleado, tipo_turno, lunes, martes, miercoles, jueves, viernes, sabado, domingo FROM montaje_bases_produccion WHERE semana_inicio = ?");
$stmt->bind_param('s', $semana_inicio);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $datos_prod[$r['tipo_turno']][$r['empleado']] = $r;
}
$stmt->close();

// Totales de producción de esta semana
$tot_normal_dia = array_fill_keys(array_keys($dias_normal), 0);
$tot_extra_dia  = array_fill_keys(array_keys($dias_extra), 0);
$total_normal   = 0;
$total_extra    = 0;

foreach ($empleados as $emp) {
    foreach (array_keys($dias_normal) as $d) {
        $v = (int)($datos_prod['normal'][$emp][$d] ?? 0);
        $tot_normal_dia[$d] += $v;
        $total_normal += $v;
    }
    foreach (array_keys($dias_extra) as $d) {
        $v = (int)($datos_prod['extra'][$emp][$d] ?? 0);
        $tot_extra_dia[$d] += $v;
        $total_extra += $v;
    }
}
$total_bases = $total_normal + $total_extra;

// 2. Stock acumulado de Conos (Compras desde 2027-01-04 menos Bases montadas acumuladas)
$conos_comprados_acum = 0;
$stmtC = $cn->prepare(
    "SELECT COALESCE(SUM(cantidad), 0) AS tot
     FROM material_compras
     WHERE deleted_at IS NULL
       AND material_id = 5
       AND DATE(fecha_compra) >= ?"
);
$stmtC->bind_param('s', $FECHA_INICIO_REG);
$stmtC->execute();
if ($rc = $stmtC->get_result()->fetch_assoc()) {
    $conos_comprados_acum = (int)round((float)$rc['tot']);
}
$stmtC->close();

$bases_otras_semanas = 0;
$stmtB = $cn->prepare(
    "SELECT COALESCE(SUM(lunes + martes + miercoles + jueves + viernes + sabado + domingo), 0) AS tot
     FROM montaje_bases_produccion
     WHERE semana_inicio >= ? AND semana_inicio <> ?"
);
$stmtB->bind_param('ss', $FECHA_INICIO_REG, $semana_inicio);
$stmtB->execute();
if ($rb = $stmtB->get_result()->fetch_assoc()) {
    $bases_otras_semanas = (int)$rb['tot'];
}
$stmtB->close();

$conos_disponibles = $conos_comprados_acum - ($bases_otras_semanas + $total_bases);
$stock_alerta      = ($conos_disponibles <= $ALERTA_MIN_CONOS);
$semanas_restantes = $conos_disponibles > 0 ? round($conos_disponibles / 430, 1) : 0;

// 3. Leer Objetivo de la semana (total de bolitas producidas en Empapelado)
$objetivo_empapelado = 0;
$stmt = $cn->prepare(
    "SELECT COALESCE(SUM(lunes + martes + miercoles + jueves + viernes + sabado + domingo), 0) AS tot
     FROM empapelado_produccion
     WHERE semana_inicio = ?"
);
$stmt->bind_param('s', $semana_inicio);
$stmt->execute();
$res = $stmt->get_result();
if ($row = $res->fetch_assoc()) {
    $objetivo_empapelado = (int)$row['tot'];
}
$stmt->close();

$dif_objetivo = $total_bases - $objetivo_empapelado;

// 4. Leer saldos iniciales / arrastres de montaje_bases_materiales
$saldos_ini_mb = [];
$stmtS = $cn->prepare("SELECT material_id, monto FROM montaje_bases_materiales WHERE semana_inicio = ?");
if ($stmtS) {
    $stmtS->bind_param('s', $semana_inicio);
    $stmtS->execute();
    $resS = $stmtS->get_result();
    while ($rs = $resS->fetch_assoc()) {
        $saldos_ini_mb[(int)$rs['material_id']] = (float)$rs['monto'];
    }
    $stmtS->close();
}

// 5. Leer compras de Conos (5), Cinta Conos (3), Tiras Papel (132), Rafia y Grapas
$materiales_montaje = [];
$stmt = $cn->prepare(
    "SELECT m.id, m.nombre_material, m.unidad,
            COALESCE(SUM(CASE WHEN c.deleted_at IS NULL AND DATE(c.fecha_compra) BETWEEN ? AND ? THEN c.cantidad ELSE 0 END), 0) AS tot_cant,
            COALESCE(SUM(CASE WHEN c.deleted_at IS NULL AND DATE(c.fecha_compra) BETWEEN ? AND ? THEN c.subtotal ELSE 0 END), 0) AS tot_monto
     FROM inventario_materiales m
     LEFT JOIN material_compras c ON c.material_id = m.id
     WHERE m.deleted_at IS NULL
       AND (m.id IN (3, 5, 132) OR LOWER(m.nombre_material) LIKE '%rafia%' OR LOWER(m.nombre_material) LIKE 'grapa%')
     GROUP BY m.id, m.nombre_material, m.unidad
     ORDER BY m.nombre_material ASC"
);
$stmt->bind_param('ssss', $semana_inicio, $semana_fin, $semana_inicio, $semana_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $mid = (int)$r['id'];
    if ($mid === 5) {
        $materiales_montaje[] = [
            'id'          => $mid,
            'nombre'      => $r['nombre_material'],
            'unidad'      => 'base',
            'es_unitario' => true,
            'costo_unit'  => $COSTO_UNIT_CONO,
            'cantidad'    => (float)$total_bases,
            'saldo_ini'   => 0.0,
            'monto'       => round($total_bases * $COSTO_UNIT_CONO, 2),
        ];
    } else {
        $ini = $saldos_ini_mb[$mid] ?? 0.0;
        $materiales_montaje[] = [
            'id'          => $mid,
            'nombre'      => $r['nombre_material'],
            'unidad'      => $r['unidad'],
            'es_unitario' => false,
            'costo_unit'  => 0.0,
            'cantidad'    => (float)$r['tot_cant'],
            'saldo_ini'   => $ini,
            'monto'       => (float)$r['tot_monto'] + $ini,
        ];
    }
}
$stmt->close();

$total_material = 0.0;
foreach ($materiales_montaje as $mc) {
    $total_material += $mc['monto'];
}
$costo_por_base = $total_bases > 0 ? ($total_material / $total_bases) : 0.0;
?>

<div class="space-y-5">
    <!-- Encabezado y Navegación Semanal -->
    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-xl font-extrabold text-[#6a0973]">Montaje de Bases</h2>
            <p class="text-xs text-slate-500">Armado de conos y montaje de bolitas (Teresa y Elvia) &middot; 1 base = 1 piñata potencial (Cono $<?= number_format($COSTO_UNIT_CONO, 4) ?>)</p>
        </div>
        <div class="flex items-center gap-2">
            <?php if ($puede_anterior): ?>
                <a href="index.php?modulo=montaje_bases&sem=<?= $offset_sem - 1 ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-sm font-bold text-slate-700">&larr; Anterior</a>
            <?php else: ?>
                <span class="px-3 py-1.5 rounded-lg bg-slate-50 text-sm font-bold text-slate-300 cursor-not-allowed">&larr; Anterior</span>
            <?php endif; ?>
            <span class="px-3 py-1.5 rounded-lg bg-purple-50 text-[#6a0973] text-sm font-extrabold border border-purple-200">
                Semana del <?= htmlspecialchars($rango_label) ?>
            </span>
            <a href="index.php?modulo=montaje_bases&sem=<?= $offset_sem + 1 ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-sm font-bold text-slate-700">Siguiente &rarr;</a>
        </div>
    </div>

    <?php if ($mensaje_ok): ?>
        <div class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold">
            <?= htmlspecialchars($mensaje_ok) ?>
        </div>
    <?php endif; ?>
    <?php if ($mensaje_err): ?>
        <div class="p-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm font-bold">
            <?= htmlspecialchars($mensaje_err) ?>
        </div>
    <?php endif; ?>

    <!-- Tarjetas Resumen -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs font-bold text-slate-500 uppercase">Bases Montadas</div>
            <div id="kpi-total-bases" class="text-2xl font-extrabold text-slate-900 mt-1"><?= number_format($total_bases) ?></div>
            <div class="text-xs text-slate-500 mt-0.5">Normal: <b id="kpi-total-normal"><?= number_format($total_normal) ?></b> &middot; Extra: <b id="kpi-total-extra"><?= number_format($total_extra) ?></b></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs font-bold text-slate-500 uppercase">Objetivo (Empapelado)</div>
            <div class="text-2xl font-extrabold text-[#6a0973] mt-1"><?= number_format($objetivo_empapelado) ?></div>
            <?php
                $dif_cls = $dif_objetivo >= 0 ? 'text-emerald-700' : 'text-rose-600';
                $dif_lbl = $dif_objetivo >= 0 ? ('+' . number_format($dif_objetivo) . ' sobre objetivo') : (number_format(abs($dif_objetivo)) . ' pendientes');
            ?>
            <div id="kpi-dif-objetivo" class="text-xs font-bold mt-0.5 <?= $dif_cls ?>"><?= $dif_lbl ?></div>
        </div>
        <div id="card-stock-conos" class="rounded-xl border p-4 <?= $stock_alerta ? 'bg-rose-50 border-rose-200' : 'bg-white border-slate-200' ?>">
            <div class="text-xs font-bold uppercase <?= $stock_alerta ? 'text-rose-700' : 'text-slate-500' ?>">Stock de Conos</div>
            <div id="kpi-stock-conos" class="text-2xl font-extrabold mt-1 <?= $stock_alerta ? 'text-rose-700' : 'text-emerald-700' ?>"><?= number_format($conos_disponibles) ?></div>
            <div id="kpi-stock-nota" class="text-xs font-bold mt-0.5 <?= $stock_alerta ? 'text-rose-600' : 'text-slate-500' ?>">
                <?php if ($conos_comprados_acum === 0): ?>
                    Pendiente registrar lote (2,000)
                <?php elseif ($stock_alerta): ?>
                    Pedir nuevo lote (2,000)
                <?php else: ?>
                    ~<?= $semanas_restantes ?> sem. de alcance
                <?php endif; ?>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs font-bold text-slate-500 uppercase">Costo Material / Base</div>
            <div id="kpi-costo-base" class="text-2xl font-extrabold text-emerald-700 mt-1">$<?= number_format($costo_por_base, 2) ?></div>
            <div class="text-xs text-slate-500 mt-0.5">Material semana: <b id="kpi-mat-semana">$<?= number_format($total_material, 2) ?></b></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4 flex items-center justify-center">
            <button type="submit" form="formMontaje" style="background-color:#6a0973;color:#ffffff;" class="w-full py-3 px-4 rounded-lg text-sm font-extrabold hover:opacity-90 cursor-pointer shadow-sm">
                Guardar Semana
            </button>
        </div>
    </div>

    <form id="formMontaje" method="POST" action="index.php?modulo=montaje_bases&sem=<?= $offset_sem ?>" class="space-y-5">
        <input type="hidden" name="guardar_montaje" value="1">
        <input type="hidden" name="semana_inicio" value="<?= htmlspecialchars($semana_inicio) ?>">

        <!-- Tabla 1: Turno Normal (Lunes a Viernes) -->
        <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
            <div class="px-4 py-3 bg-slate-50 border-b border-slate-200">
                <h3 class="text-sm font-extrabold text-slate-800 uppercase">Montaje de Bases &mdash; Turno Normal (Lunes a Viernes)</h3>
                <span class="text-xs font-bold text-slate-500">Registro individual de bases montadas por día</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm border-collapse">
                    <thead>
                        <tr class="bg-slate-100 text-slate-700 text-xs uppercase border-b border-slate-200">
                            <th class="py-2.5 px-3 text-left font-extrabold w-44">Empleado</th>
                            <?php foreach ($dias_normal as $lbl): ?>
                                <th class="py-2.5 px-2 text-center font-extrabold"><?= $lbl ?></th>
                            <?php endforeach; ?>
                            <th class="py-2.5 px-3 text-center font-extrabold bg-purple-50 text-[#6a0973]">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <?php foreach ($empleados as $emp):
                            $fila_tot = 0;
                        ?>
                        <tr class="hover:bg-slate-50 fila-mb-normal">
                            <td class="py-2 px-3 font-bold text-slate-900"><?= htmlspecialchars($emp) ?></td>
                            <?php foreach (array_keys($dias_normal) as $d):
                                $val = (int)($datos_prod['normal'][$emp][$d] ?? 0);
                                $fila_tot += $val;
                            ?>
                            <td class="py-1.5 px-1.5 text-center">
                                <input type="number" min="0" data-dia="<?= $d ?>" oninput="recalcularMontaje()" name="prod[normal][<?= htmlspecialchars($emp) ?>][<?= $d ?>]" value="<?= $val > 0 ? $val : '' ?>" placeholder="0" class="input-mb-normal w-20 text-center py-1 px-2 border border-slate-300 rounded-md text-sm font-semibold focus:outline-none focus:border-[#6a0973]">
                            </td>
                            <?php endforeach; ?>
                            <td class="py-2 px-3 text-center font-extrabold text-[#6a0973] bg-purple-50/60 tot-fila-mb-normal"><?= number_format($fila_tot) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="bg-slate-100 font-extrabold text-slate-900 border-t-2 border-slate-300">
                            <td class="py-2.5 px-3">Total Normal</td>
                            <?php foreach (array_keys($dias_normal) as $d): ?>
                                <td id="tot-mb-normal-<?= $d ?>" class="py-2.5 px-2 text-center"><?= number_format($tot_normal_dia[$d]) ?></td>
                            <?php endforeach; ?>
                            <td id="tot-mb-normal-sem" class="py-2.5 px-3 text-center bg-purple-100 text-[#6a0973]"><?= number_format($total_normal) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Fila inferior: Tiempo Extra (Sáb-Dom) + Materiales de Montaje -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-start">
            <!-- Tabla 2: Tiempo Extra / Acuerdo Especial (Sábado y Domingo) -->
            <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div class="px-4 py-3 bg-amber-50 border-b border-amber-200">
                    <h3 class="text-sm font-extrabold text-amber-900 uppercase">Tiempo Extra / Acuerdo Especial (Sábado y Domingo)</h3>
                    <span class="text-xs font-bold text-amber-700">Teresa y Elvia</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm border-collapse">
                        <thead>
                            <tr class="bg-slate-100 text-slate-700 text-xs uppercase border-b border-slate-200">
                                <th class="py-2.5 px-3 text-left font-extrabold">Empleado</th>
                                <th class="py-2.5 px-2 text-center font-extrabold bg-amber-100/70 text-amber-900">Sábado</th>
                                <th class="py-2.5 px-2 text-center font-extrabold bg-amber-100/70 text-amber-900">Domingo</th>
                                <th class="py-2.5 px-3 text-center font-extrabold bg-amber-50 text-amber-900">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <?php foreach ($empleados as $emp):
                                $fila_tot = 0;
                            ?>
                            <tr class="hover:bg-slate-50 fila-mb-extra">
                                <td class="py-2 px-3 font-bold text-slate-900"><?= htmlspecialchars($emp) ?></td>
                                <?php foreach (array_keys($dias_extra) as $d):
                                    $val = (int)($datos_prod['extra'][$emp][$d] ?? 0);
                                    $fila_tot += $val;
                                ?>
                                <td class="py-1.5 px-2 text-center bg-amber-50/30">
                                    <input type="number" min="0" data-dia-extra="<?= $d ?>" oninput="recalcularMontaje()" name="prod[extra][<?= htmlspecialchars($emp) ?>][<?= $d ?>]" value="<?= $val > 0 ? $val : '' ?>" placeholder="0" class="input-mb-extra w-20 text-center py-1 px-2 border border-slate-300 rounded-md text-sm font-semibold focus:outline-none focus:border-amber-600">
                                </td>
                                <?php endforeach; ?>
                                <td class="py-2 px-3 text-center font-extrabold text-amber-900 bg-amber-50/60 tot-fila-mb-extra"><?= number_format($fila_tot) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr class="bg-slate-100 font-extrabold text-slate-900 border-t-2 border-slate-300">
                                <td class="py-2.5 px-3">Total Extra</td>
                                <td id="tot-mb-extra-sabado" class="py-2.5 px-2 text-center"><?= number_format($tot_extra_dia['sabado']) ?></td>
                                <td id="tot-mb-extra-domingo" class="py-2.5 px-2 text-center"><?= number_format($tot_extra_dia['domingo']) ?></td>
                                <td id="tot-mb-extra-sem" class="py-2.5 px-3 text-center bg-amber-100 text-amber-900"><?= number_format($total_extra) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- Tabla 3: Material Registrado (Conos por unidad + Compras/Saldos) -->
            <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-800 uppercase">Material Registrado (Montaje)</h3>
                        <span class="text-xs font-bold text-slate-500">Conos ($11.9016/base) + Cinta Conos, Rafia, Tiras Papel, Grapas y Engrapadoras</span>
                    </div>
                    <a href="index.php?modulo=compras" class="px-3 py-1.5 rounded-lg bg-slate-200 hover:bg-slate-300 text-xs font-extrabold text-slate-800">
                        Ir a Compras &rarr;
                    </a>
                </div>
                <table class="w-full text-sm border-collapse">
                    <thead>
                        <tr class="bg-slate-100 text-slate-700 text-xs uppercase border-b border-slate-200">
                            <th class="py-2.5 px-4 text-left font-extrabold">Material</th>
                            <th class="py-2.5 px-3 text-center font-extrabold">Cant.</th>
                            <th class="py-2.5 px-4 text-right font-extrabold">Monto ($ MXN)</th>
                            <th class="py-2.5 px-4 text-right font-extrabold">Costo / Base</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <?php foreach ($materiales_montaje as $mc):
                            $unit = $mc['es_unitario']
                                ? ($total_bases > 0 ? $mc['costo_unit'] : 0)
                                : ($total_bases > 0 ? ($mc['monto'] / $total_bases) : 0);
                        ?>
                        <tr class="fila-mb-mat"
                            <?php if ($mc['es_unitario']): ?>
                                data-unitario="<?= number_format($mc['costo_unit'], 4, '.', '') ?>"
                            <?php else: ?>
                                data-monto="<?= number_format($mc['monto'], 2, '.', '') ?>"
                            <?php endif; ?>>
                            <td class="py-2.5 px-4 font-bold text-slate-900">
                                <?= htmlspecialchars($mc['nombre']) ?>
                                <?php if ($mc['es_unitario']): ?>
                                    <div class="text-[11px] font-semibold text-emerald-700">Auto: $<?= number_format($mc['costo_unit'], 4) ?> / base</div>
                                <?php elseif (($mc['saldo_ini'] ?? 0) > 0): ?>
                                    <div class="text-[11px] font-semibold text-purple-700">Incl. saldo inicial: $<?= number_format($mc['saldo_ini'], 2) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="py-2.5 px-3 text-center text-slate-600 font-semibold cant-mb-mat">
                                <?= $mc['cantidad'] > 0 ? rtrim(rtrim(number_format($mc['cantidad'], 2), '0'), '.') : '0' ?>
                            </td>
                            <td class="py-2.5 px-4 text-right font-bold text-slate-900 monto-mb-mat">$<?= number_format($mc['monto'], 2) ?></td>
                            <td class="py-2.5 px-4 text-right font-bold text-slate-700 unit-mb-mat">$<?= number_format($unit, 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="bg-purple-50 font-extrabold text-[#6a0973] border-t-2 border-purple-200">
                            <td class="py-2.5 px-4" colspan="2">Total Material</td>
                            <td id="foot-mb-total-mat" class="py-2.5 px-4 text-right">$<?= number_format($total_material, 2) ?></td>
                            <td id="foot-mb-costo-base" class="py-2.5 px-4 text-right">$<?= number_format($costo_por_base, 2) ?> / base</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div>
            <button type="submit" style="background-color:#6a0973;color:#ffffff;" class="px-6 py-2.5 rounded-lg text-sm font-extrabold hover:opacity-90 cursor-pointer shadow-sm">
                Guardar Semana
            </button>
        </div>
    </form>
</div>

<script>
const OBJETIVO_EMPAPELADO  = <?= (int)$objetivo_empapelado ?>;
const CONOS_COMPRADOS_ACUM = <?= (int)$conos_comprados_acum ?>;
const BASES_OTRAS_SEMANAS  = <?= (int)$bases_otras_semanas ?>;
const ALERTA_MIN_CONOS     = <?= (int)$ALERTA_MIN_CONOS ?>;

function fmtNumMB(n) {
    return n.toLocaleString('en-US');
}
function fmtMoneyMB(n) {
    return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function recalcularMontaje() {
    const diasNormal = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes'];
    const totDiaN = { lunes: 0, martes: 0, miercoles: 0, jueves: 0, viernes: 0 };
    let totalNormal = 0;

    document.querySelectorAll('.fila-mb-normal').forEach(function(tr) {
        let suma = 0;
        tr.querySelectorAll('.input-mb-normal').forEach(function(inp) {
            const v = Math.max(0, parseInt(inp.value, 10) || 0);
            const d = inp.getAttribute('data-dia');
            suma += v;
            totDiaN[d] += v;
        });
        totalNormal += suma;
        tr.querySelector('.tot-fila-mb-normal').textContent = fmtNumMB(suma);
    });

    diasNormal.forEach(function(d) {
        document.getElementById('tot-mb-normal-' + d).textContent = fmtNumMB(totDiaN[d]);
    });
    document.getElementById('tot-mb-normal-sem').textContent = fmtNumMB(totalNormal);

    const totDiaE = { sabado: 0, domingo: 0 };
    let totalExtra = 0;
    document.querySelectorAll('.fila-mb-extra').forEach(function(tr) {
        let suma = 0;
        tr.querySelectorAll('.input-mb-extra').forEach(function(inp) {
            const v = Math.max(0, parseInt(inp.value, 10) || 0);
            const d = inp.getAttribute('data-dia-extra');
            suma += v;
            totDiaE[d] += v;
        });
        totalExtra += suma;
        tr.querySelector('.tot-fila-mb-extra').textContent = fmtNumMB(suma);
    });
    document.getElementById('tot-mb-extra-sabado').textContent = fmtNumMB(totDiaE.sabado);
    document.getElementById('tot-mb-extra-domingo').textContent = fmtNumMB(totDiaE.domingo);
    document.getElementById('tot-mb-extra-sem').textContent = fmtNumMB(totalExtra);

    const totalBases = totalNormal + totalExtra;
    const dif = totalBases - OBJETIVO_EMPAPELADO;
    const difEl = document.getElementById('kpi-dif-objetivo');
    difEl.textContent = dif >= 0 ? ('+' + fmtNumMB(dif) + ' sobre objetivo') : (fmtNumMB(Math.abs(dif)) + ' pendientes');
    difEl.className = 'text-xs font-bold mt-0.5 ' + (dif >= 0 ? 'text-emerald-700' : 'text-rose-600');

    // Stock de conos en vivo
    const conosDisp = CONOS_COMPRADOS_ACUM - (BASES_OTRAS_SEMANAS + totalBases);
    const alerta = conosDisp <= ALERTA_MIN_CONOS;
    const cardStock = document.getElementById('card-stock-conos');
    const kpiStock  = document.getElementById('kpi-stock-conos');
    const notaStock = document.getElementById('kpi-stock-nota');

    cardStock.className = 'rounded-xl border p-4 ' + (alerta ? 'bg-rose-50 border-rose-200' : 'bg-white border-slate-200');
    kpiStock.className  = 'text-2xl font-extrabold mt-1 ' + (alerta ? 'text-rose-700' : 'text-emerald-700');
    kpiStock.textContent = fmtNumMB(conosDisp);

    if (CONOS_COMPRADOS_ACUM === 0) {
        notaStock.className = 'text-xs font-bold mt-0.5 text-rose-600';
        notaStock.textContent = 'Pendiente registrar lote (2,000)';
    } else if (alerta) {
        notaStock.className = 'text-xs font-bold mt-0.5 text-rose-600';
        notaStock.textContent = 'Pedir nuevo lote (2,000)';
    } else {
        const sems = (conosDisp / 430).toFixed(1);
        notaStock.className = 'text-xs font-bold mt-0.5 text-slate-500';
        notaStock.textContent = '~' + sems + ' sem. de alcance';
    }

    // Costos de material
    let totalMat = 0;
    document.querySelectorAll('.fila-mb-mat').forEach(function(tr) {
        if (tr.hasAttribute('data-unitario')) {
            const u = parseFloat(tr.getAttribute('data-unitario')) || 0;
            const m = totalBases * u;
            totalMat += m;
            tr.querySelector('.cant-mb-mat').textContent = fmtNumMB(totalBases);
            tr.querySelector('.monto-mb-mat').textContent = fmtMoneyMB(m);
            tr.querySelector('.unit-mb-mat').textContent = totalBases > 0 ? fmtMoneyMB(u) : '$0.00';
        } else {
            const m = parseFloat(tr.getAttribute('data-monto')) || 0;
            totalMat += m;
            const unit = totalBases > 0 ? (m / totalBases) : 0;
            tr.querySelector('.unit-mb-mat').textContent = fmtMoneyMB(unit);
        }
    });
    const costoBase = totalBases > 0 ? (totalMat / totalBases) : 0;

    document.getElementById('kpi-total-bases').textContent = fmtNumMB(totalBases);
    document.getElementById('kpi-total-normal').textContent = fmtNumMB(totalNormal);
    document.getElementById('kpi-total-extra').textContent = fmtNumMB(totalExtra);
    document.getElementById('kpi-mat-semana').textContent = fmtMoneyMB(totalMat);
    document.getElementById('foot-mb-total-mat').textContent = fmtMoneyMB(totalMat);
    document.getElementById('kpi-costo-base').textContent = fmtMoneyMB(costoBase);
    document.getElementById('foot-mb-costo-base').textContent = fmtMoneyMB(costoBase) + ' / base';
}
</script>
