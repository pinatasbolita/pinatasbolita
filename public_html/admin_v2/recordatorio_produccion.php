<?php
// Recordatorio diario inteligente de cierre de tareas de producción (solo admins)
$_rol_rec = strtolower(trim($rol_usuario ?? ($_SESSION['rol'] ?? '')));
if ($_rol_rec !== '' && $_rol_rec !== 'armador' && isset($conexion) && $conexion instanceof mysqli) {
    $_rec_tareas = 0;
    $_rec_piezas = 0;
    $_res_rec = $conexion->query(
        "SELECT COUNT(*) AS tareas, COALESCE(SUM(cantidad), 0) AS piezas
         FROM produccion_asignaciones
         WHERE estatus = 'Pendiente' AND DATE(fecha_asignacion) <= CURDATE()"
    );
    if ($_res_rec && ($_row_rec = $_res_rec->fetch_assoc())) {
        $_rec_tareas = intval($_row_rec['tareas']);
        $_rec_piezas = intval($_row_rec['piezas']);
    }

    if ($_rec_tareas > 0):
        $_en_detallada = (($_GET['modulo'] ?? '') === 'produccion' && ($_GET['vista'] ?? '') === 'detallada');
?>
<div class="bg-amber-50 border border-amber-300 rounded-2xl p-4 mb-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-sm">
    <div class="flex items-start gap-3">
        <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 text-white" style="background-color:#c7990f;">
            <i class="fa-solid fa-bell text-sm"></i>
        </div>
        <div class="text-sm text-amber-950 leading-snug">
            <div class="font-black text-xs uppercase tracking-wider mb-0.5" style="color:#6a0973;">Recordatorio diario · Inventario al día</div>
            Hay <strong><?= number_format($_rec_tareas) ?> <?= $_rec_tareas === 1 ? 'tarea' : 'tareas' ?></strong>
            (<strong><?= number_format($_rec_piezas) ?> piezas</strong>) de armadores de hoy o días anteriores sin marcar como completadas.
            Márcalas en cuanto se terminen para mantener el inventario actualizado.
        </div>
    </div>
    <?php if (!$_en_detallada): ?>
    <a href="index.php?modulo=produccion&vista=detallada" class="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl text-xs font-bold text-white whitespace-nowrap shadow-sm hover:opacity-90 transition shrink-0" style="background-color:#6a0973;">
        Revisar pendientes <i class="fa-solid fa-arrow-right text-[10px]"></i>
    </a>
    <?php endif; ?>
</div>
<?php
    endif;
}
