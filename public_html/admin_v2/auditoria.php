<?php
require_once __DIR__ . '/includes/guard.php';
// Módulo Auditoría — admin_v2
// Espera: $conexion, $rol_usuario, $nombre_usuario, $modulo

if ($rol_usuario !== 'superadmin') {
    echo '<div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded-xl">Solo el superadmin puede ver el módulo de Auditoría.</div>';
    return;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// ─── Filtros ────────────────────────────────────────────────
$buscar      = trim($_GET['buscar'] ?? '');
$tabla_f     = trim($_GET['tabla'] ?? '');
$accion_f    = trim($_GET['accion'] ?? '');
$usuario_f   = trim($_GET['usuario'] ?? '');
$fecha_desde = trim($_GET['fecha_desde'] ?? '');
$fecha_hasta = trim($_GET['fecha_hasta'] ?? '');

// ─── Paginación ─────────────────────────────────────────────
$pagina     = max(1, intval($_GET['pagina'] ?? 1));
$por_pagina = 40;
$offset     = ($pagina - 1) * $por_pagina;

// ─── WHERE dinámico ─────────────────────────────────────────
$where  = ['1=1'];
$params = [];
$types  = '';

if ($buscar !== '') {
    $where[]  = "(usuario_nombre LIKE ? OR tabla LIKE ? OR registro_id = ? OR ip LIKE ?)";
    $like     = '%' . $buscar . '%';
    $rid      = intval($buscar);
    $params[] = $like; $params[] = $like; $params[] = $rid; $params[] = $like;
    $types   .= 'ssis';
}
if ($tabla_f !== '') {
    $where[]  = "tabla = ?";
    $params[] = $tabla_f;
    $types   .= 's';
}
if ($accion_f !== '' && in_array($accion_f, ['INSERT','UPDATE','DELETE','SOFT_DELETE','RESTORE'], true)) {
    $where[]  = "accion = ?";
    $params[] = $accion_f;
    $types   .= 's';
}
if ($usuario_f !== '') {
    $where[]  = "usuario_nombre = ?";
    $params[] = $usuario_f;
    $types   .= 's';
}
if ($fecha_desde !== '') {
    $where[]  = "DATE(fecha) >= ?";
    $params[] = $fecha_desde;
    $types   .= 's';
}
if ($fecha_hasta !== '') {
    $where[]  = "DATE(fecha) <= ?";
    $params[] = $fecha_hasta;
    $types   .= 's';
}

$where_sql = 'WHERE ' . implode(' AND ', $where);

// ─── Total ──────────────────────────────────────────────────
$total_eventos = 0;
$sql_total = "SELECT COUNT(*) AS total FROM audit_log $where_sql";
if ($params) {
    $stmt = $conexion->prepare($sql_total);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $total_eventos = intval($stmt->get_result()->fetch_assoc()['total']);
    $stmt->close();
} else {
    $r = $conexion->query($sql_total);
    $total_eventos = $r ? intval($r->fetch_assoc()['total']) : 0;
}

$total_paginas = max(1, (int)ceil($total_eventos / $por_pagina));
if ($pagina > $total_paginas) {
    $pagina = $total_paginas;
    $offset = ($pagina - 1) * $por_pagina;
}

// ─── Query principal ────────────────────────────────────────
$sql = "SELECT * FROM audit_log $where_sql ORDER BY fecha DESC, id DESC LIMIT ? OFFSET ?";
$params_data = $params;
$params_data[] = $por_pagina;
$params_data[] = $offset;
$types_data = $types . 'ii';

$stmt = $conexion->prepare($sql);
$stmt->bind_param($types_data, ...$params_data);
$stmt->execute();
$eventos = $stmt->get_result();
$stmt->close();

// ─── KPIs ───────────────────────────────────────────────────
$kpi = ['total' => 0, 'hoy' => 0, 'tablas' => 0, 'usuarios' => 0];
$r = $conexion->query("SELECT COUNT(*) AS n FROM audit_log");
if ($r) $kpi['total'] = intval($r->fetch_assoc()['n']);
$r = $conexion->query("SELECT COUNT(*) AS n FROM audit_log WHERE DATE(fecha) = CURDATE()");
if ($r) $kpi['hoy'] = intval($r->fetch_assoc()['n']);
$r = $conexion->query("SELECT COUNT(DISTINCT tabla) AS n FROM audit_log");
if ($r) $kpi['tablas'] = intval($r->fetch_assoc()['n']);
$r = $conexion->query("SELECT COUNT(DISTINCT usuario_id) AS n FROM audit_log WHERE usuario_id IS NOT NULL");
if ($r) $kpi['usuarios'] = intval($r->fetch_assoc()['n']);

// ─── Catálogos para filtros ─────────────────────────────────
$tablas_lista = [];
$r = $conexion->query("SELECT DISTINCT tabla FROM audit_log ORDER BY tabla ASC");
if ($r) { while ($row = $r->fetch_assoc()) $tablas_lista[] = $row['tabla']; }

$usuarios_lista = [];
$r = $conexion->query("SELECT DISTINCT usuario_nombre FROM audit_log WHERE usuario_nombre IS NOT NULL ORDER BY usuario_nombre ASC");
if ($r) { while ($row = $r->fetch_assoc()) $usuarios_lista[] = $row['usuario_nombre']; }

// ─── URL helper ─────────────────────────────────────────────
$query_base = array_filter([
    'modulo'      => 'auditoria',
    'buscar'      => $buscar,
    'tabla'       => $tabla_f,
    'accion'      => $accion_f,
    'usuario'     => $usuario_f,
    'fecha_desde' => $fecha_desde,
    'fecha_hasta' => $fecha_hasta,
], fn($v) => $v !== '' && $v !== null);

$url_pagina = function($n) use ($query_base) {
    $q = $query_base;
    $q['pagina'] = $n;
    return 'index.php?' . http_build_query($q);
};

$hay_filtros = ($buscar !== '' || $tabla_f !== '' || $accion_f !== '' || $usuario_f !== '' || $fecha_desde !== '' || $fecha_hasta !== '');

// ─── Helpers ────────────────────────────────────────────────
function accionBadge($accion) {
    $map = [
        'INSERT'      => ['bg-emerald-100 text-emerald-700', 'fa-plus-circle', 'Insert'],
        'UPDATE'      => ['bg-blue-100 text-blue-700',       'fa-pen',         'Update'],
        'DELETE'      => ['bg-red-100 text-red-700',         'fa-trash',       'Delete'],
        'SOFT_DELETE' => ['bg-amber-100 text-amber-700',     'fa-box-archive', 'Soft Delete'],
        'RESTORE'     => ['bg-purple-100 text-purple-700',   'fa-rotate-left', 'Restore'],
    ];
    return $map[$accion] ?? ['bg-slate-100 text-slate-600', 'fa-circle', $accion];
}

function tablaNombre($tabla) {
    $map = [
        'productos'                => 'Productos',
        'clientes'                 => 'Clientes',
        'empleados'                => 'Empleados',
        'ventas'                   => 'Ventas',
        'ventas_detalle'           => 'Ventas (detalle)',
        'inventario_materiales'    => 'Materiales',
        'material_compras'         => 'Compras',
        'proveedores'              => 'Proveedores',
        'categorias_materiales'    => 'Cat. Materiales',
        'categorias'               => 'Cat. Productos',
        'produccion_asignaciones'  => 'Producción',
        'usuarios'                 => 'Usuarios',
        'empleado_pagos'           => 'Pagos Empleados',
    ];
    return $map[$tabla] ?? ucfirst(str_replace('_', ' ', $tabla));
}

$exito = $_GET['exito'] ?? '';
?>

<!-- KPIs -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Total eventos</span>
            <i class="fa-solid fa-list-check text-pink-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format($kpi['total']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Hoy</span>
            <i class="fa-solid fa-calendar-day text-emerald-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-emerald-600 num"><?= number_format($kpi['hoy']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Tablas afectadas</span>
            <i class="fa-solid fa-table text-indigo-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-indigo-600 num"><?= number_format($kpi['tablas']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Usuarios activos</span>
            <i class="fa-solid fa-users text-amber-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-amber-600 num"><?= number_format($kpi['usuarios']) ?></div>
    </div>
</div>

<!-- Encabezado -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
    <div>
        <h2 class="text-xl font-black text-slate-900 flex items-center gap-2">
            <i class="fa-solid fa-history text-slate-500"></i>
            Auditoría
        </h2>
        <p class="text-xs text-slate-500 mt-0.5">
            <?= number_format($total_eventos) ?> evento<?= $total_eventos === 1 ? '' : 's' ?>
            <?= $hay_filtros ? ' (filtrado' . ($total_eventos === 1 ? '' : 's') . ')' : ' registrado' . ($total_eventos === 1 ? '' : 's') ?>
        </p>
    </div>
</div>

<!-- Filtros -->
<form method="GET" action="index.php" class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200 mb-5">
    <input type="hidden" name="modulo" value="auditoria">
    <input type="hidden" name="accion" id="filtro-accion" value="<?= htmlspecialchars($accion_f) ?>">

    <!-- Chips de acción -->
    <div class="flex flex-wrap gap-2 mb-3">
        <?php
        $chips_accion = [
            ['',            'Todos',       'bg-slate-800 text-white',    'bg-slate-100 text-slate-700 hover:bg-slate-200'],
            ['INSERT',      'Insert',      'bg-emerald-600 text-white',  'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'],
            ['UPDATE',      'Update',      'bg-blue-600 text-white',     'bg-blue-50 text-blue-700 hover:bg-blue-100'],
            ['SOFT_DELETE', 'Soft Delete', 'bg-amber-600 text-white',    'bg-amber-50 text-amber-700 hover:bg-amber-100'],
            ['DELETE',      'Delete',      'bg-red-600 text-white',      'bg-red-50 text-red-700 hover:bg-red-100'],
            ['RESTORE',     'Restore',     'bg-purple-600 text-white',   'bg-purple-50 text-purple-700 hover:bg-purple-100'],
        ];
        foreach ($chips_accion as $c):
            $val = $c[0]; $lbl = $c[1];
            $activo = ($accion_f === $val);
        ?>
            <button type="button"
                    onclick="document.getElementById('filtro-accion').value='<?= $val ?>'; this.form.submit();"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $activo ? $c[2] : $c[3] ?>">
                <?= $lbl ?>
            </button>
        <?php endforeach; ?>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">

        <div class="lg:col-span-2">
            <label class="block font-bold text-slate-600 mb-1">Buscar</label>
            <div style="position:relative;width:100%;"><input type="text" name="buscar" value="<?= htmlspecialchars($buscar) ?>"
                   placeholder="🔍 Usuario, tabla, ID o IP..."
                   class="w-full border border-slate-200 rounded-lg px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none" style="padding-right:60px;"><button type="button" class="voice-search-btn" onclick="(function(b){if(!('webkitSpeechRecognition'in window||'SpeechRecognition'in window)){alert('Tu navegador no soporta busqueda por voz. Usa Chrome, Edge o Safari.');return;}var SR=window.SpeechRecognition||window.webkitSpeechRecognition;var r=new SR();r.lang='es-MX';r.continuous=false;r.interimResults=false;var input=b.parentNode.querySelector('input[name=buscar]');b.style.background='#ef4444';b.style.color='#fff';r.onresult=function(e){var t=e.results[0][0].transcript;input.value=t;input.dispatchEvent(new Event('input'));b.style.background='#e2e8f0';b.style.color='#64748b';var f=input.closest('form');if(f){if(f.requestSubmit)f.requestSubmit();else f.submit();}};r.onerror=function(){b.style.background='#e2e8f0';b.style.color='#64748b';};r.onend=function(){b.style.background='#e2e8f0';b.style.color='#64748b';};r.start();})(this)" title="Buscar por voz" style="position:absolute;right:34px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;">&#127908;</button><button type="button" class="clear-search-btn" onclick="var i=this.parentNode.querySelector('input[name=buscar]');i.value='';this.style.display='none';var f=i.closest('form');if(f){if(f.requestSubmit)f.requestSubmit();else f.submit();}else i.focus();" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:none;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;font-weight:700;">&times;</button><script>(function(){var s=document.currentScript;var b=s.previousElementSibling;var i=b.parentNode.querySelector("input[name=buscar]");function u(){b.style.display=i.value.trim()?'flex':'none';}u();i.addEventListener('input',u);i.addEventListener('change',u);i.addEventListener('keydown',function(e){if(e.key==='Escape'&&i.value.trim()){e.preventDefault();b.click();}});})();</script></div>
        </div>

        <div>
            <label class="block font-bold text-slate-600 mb-1">Tabla</label>
            <select name="tabla" class="w-full border border-slate-200 rounded-lg px-3 py-2 bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                <option value="">Todas</option>
                <?php foreach ($tablas_lista as $t): ?>
                    <option value="<?= htmlspecialchars($t) ?>" <?= $tabla_f === $t ? 'selected' : '' ?>>
                        <?= htmlspecialchars(tablaNombre($t)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label class="block font-bold text-slate-600 mb-1">Usuario</label>
            <select name="usuario" class="w-full border border-slate-200 rounded-lg px-3 py-2 bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                <option value="">Todos</option>
                <?php foreach ($usuarios_lista as $u): ?>
                    <option value="<?= htmlspecialchars($u) ?>" <?= $usuario_f === $u ? 'selected' : '' ?>>
                        <?= htmlspecialchars($u) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label class="block font-bold text-slate-600 mb-1">Desde</label>
            <input type="date" name="fecha_desde" value="<?= htmlspecialchars($fecha_desde) ?>"
                   class="w-full border border-slate-200 rounded-lg px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
        </div>

        <div>
            <label class="block font-bold text-slate-600 mb-1">Hasta</label>
            <input type="date" name="fecha_hasta" value="<?= htmlspecialchars($fecha_hasta) ?>"
                   class="w-full border border-slate-200 rounded-lg px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
        </div>
    </div>

    <div class="flex justify-end gap-2 mt-3">
        <a href="index.php?modulo=auditoria"
           class="px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-lg transition">
            Limpiar
        </a>
        <button type="submit"
                class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-lg transition">
            <i class="fa-solid fa-magnifying-glass"></i> Filtrar
        </button>
    </div>
</form>

<!-- Tabla -->
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden mb-5">
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200">
                <tr class="text-left text-[10px] font-extrabold text-slate-500 uppercase tracking-wider">
                    <th class="px-4 py-3">Fecha</th>
                    <th class="px-4 py-3 hidden sm:table-cell">Usuario</th>
                    <th class="px-4 py-3">Tabla</th>
                    <th class="px-4 py-3 text-center">ID</th>
                    <th class="px-4 py-3 text-center">Acción</th>
                    <th class="px-4 py-3 hidden lg:table-cell">IP</th>
                    <th class="px-4 py-3 text-right">Ver</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if ($eventos && $eventos->num_rows > 0): ?>
                    <?php while ($ev = $eventos->fetch_assoc()):
                        $badge = accionBadge($ev['accion']);
                    ?>
                        <tr class="hover:bg-slate-50 transition">
                            <td class="px-4 py-2 text-slate-600 num whitespace-nowrap text-xs">
                                <div class="font-semibold"><?= date('d/m/Y', strtotime($ev['fecha'])) ?></div>
                                <div class="text-[10px] text-slate-400"><?= date('H:i:s', strtotime($ev['fecha'])) ?></div>
                            </td>
                            <td class="px-4 py-2 hidden sm:table-cell">
                                <div class="flex items-center gap-2">
                                    <?php if (!empty($ev['usuario_nombre'])): ?>
                                        <div class="w-6 h-6 rounded-full bg-gradient-to-br from-indigo-500 to-purple-600 text-white text-[10px] font-black flex items-center justify-center shrink-0">
                                            <?= mb_strtoupper(mb_substr($ev['usuario_nombre'], 0, 1)) ?>
                                        </div>
                                        <span class="text-xs font-semibold text-slate-700 truncate max-w-[150px]"><?= htmlspecialchars($ev['usuario_nombre']) ?></span>
                                    <?php else: ?>
                                        <span class="text-xs text-slate-400">Sistema</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="px-4 py-2">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-slate-100 text-slate-700">
                                    <i class="fa-solid fa-table text-[8px]"></i>
                                    <?= htmlspecialchars(tablaNombre($ev['tabla'])) ?>
                                </span>
                            </td>
                            <td class="px-4 py-2 text-center">
                                <?php if (!empty($ev['registro_id'])): ?>
                                    <span class="text-xs font-bold text-slate-600 num">#<?= intval($ev['registro_id']) ?></span>
                                <?php else: ?>
                                    <span class="text-slate-300">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-2 text-center">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold <?= $badge[0] ?>">
                                    <i class="fa-solid <?= $badge[1] ?>"></i>
                                    <?= $badge[2] ?>
                                </span>
                            </td>
                            <td class="px-4 py-2 hidden lg:table-cell">
                                <span class="text-[10px] font-mono text-slate-400"><?= htmlspecialchars($ev['ip'] ?? '—') ?></span>
                            </td>
                            <td class="px-4 py-2 text-right">
                                <button type="button"
                                        onclick="verDetalleAudit(<?= intval($ev['id']) ?>)"
                                        class="inline-flex w-8 h-8 items-center justify-center rounded-lg bg-slate-100 hover:bg-pink-100 text-slate-500 hover:text-pink-600 transition"
                                        title="Ver detalle">
                                    <i class="fa-solid fa-eye text-xs"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="px-4 py-12 text-center text-slate-400">
                            <i class="fa-solid fa-history text-3xl mb-2 block"></i>
                            No hay eventos que coincidan con los filtros.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Paginación -->
<?php if ($total_paginas > 1): ?>
    <div class="bg-white px-5 py-3 rounded-2xl shadow-sm border border-slate-200 flex flex-col sm:flex-row justify-between items-center gap-3 text-xs">
        <span class="text-slate-500 font-semibold">
            Página <?= $pagina ?> de <?= $total_paginas ?> · <?= number_format($total_eventos) ?> evento<?= $total_eventos === 1 ? '' : 's' ?>
        </span>
        <div class="flex items-center gap-1">
            <?php if ($pagina > 1): ?>
                <a href="<?= htmlspecialchars($url_pagina($pagina - 1)) ?>"
                   class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg">← Anterior</a>
            <?php endif; ?>
            <?php
            $ini = max(1, $pagina - 2);
            $fin = min($total_paginas, $pagina + 2);
            for ($i = $ini; $i <= $fin; $i++):
            ?>
                <a href="<?= htmlspecialchars($url_pagina($i)) ?>"
                   class="px-3 py-1.5 rounded-lg font-bold <?= $i === $pagina ? 'bg-pink-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
                    <?= $i ?>
                </a>
            <?php endfor; ?>
            <?php if ($pagina < $total_paginas): ?>
                <a href="<?= htmlspecialchars($url_pagina($pagina + 1)) ?>"
                   class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg">Siguiente →</a>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<!-- Modal: Detalle de evento -->
<div id="modal-audit" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarDetalleAudit()"></div>
    <div class="absolute right-0 top-0 h-full w-full max-w-2xl bg-white shadow-2xl flex flex-col">

        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 class="font-black text-slate-900 text-base flex items-center gap-2">
                    <i class="fa-solid fa-history text-slate-500"></i>
                    Detalle del evento
                </h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider" id="audit-id">—</p>
            </div>
            <button onclick="cerrarDetalleAudit()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div id="audit-cuerpo" class="flex-1 overflow-y-auto p-5">
            <div class="text-center text-slate-400 py-12">
                <i class="fa-solid fa-spinner fa-spin text-2xl"></i>
                <p class="mt-2 text-xs">Cargando...</p>
            </div>
        </div>
    </div>
</div>

<script>
    function verDetalleAudit(id) {
        document.getElementById('modal-audit').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        document.getElementById('audit-id').textContent = 'Evento #' + id;

        const cuerpo = document.getElementById('audit-cuerpo');
        cuerpo.innerHTML = '<div class="text-center text-slate-400 py-12"><i class="fa-solid fa-spinner fa-spin text-2xl"></i><p class="mt-2 text-xs">Cargando...</p></div>';

        fetch('auditoria_detalle.php?id=' + id)
            .then(r => r.json())
            .then(data => {
                if (!data.ok) {
                    cuerpo.innerHTML = '<div class="text-red-600 text-center py-8">Error: ' + (data.error || 'desconocido') + '</div>';
                    return;
                }
                const ev = data.evento;
                let html = '';

                // Info general
                html += '<div class="bg-slate-50 border border-slate-200 rounded-xl p-4 mb-4 text-xs space-y-2">';
                html += '<div class="grid grid-cols-2 gap-3">';
                html += '<div><span class="text-slate-500 font-bold uppercase text-[9px] block">Fecha</span><span class="font-bold text-slate-800">' + ev.fecha_fmt + '</span></div>';
                html += '<div><span class="text-slate-500 font-bold uppercase text-[9px] block">Usuario</span><span class="font-bold text-slate-800">' + (ev.usuario_nombre || 'Sistema') + '</span></div>';
                html += '<div><span class="text-slate-500 font-bold uppercase text-[9px] block">Tabla</span><span class="font-bold text-slate-800">' + ev.tabla_nombre + '</span></div>';
                html += '<div><span class="text-slate-500 font-bold uppercase text-[9px] block">Registro ID</span><span class="font-bold text-slate-800">' + (ev.registro_id ? '#' + ev.registro_id : '—') + '</span></div>';
                html += '<div><span class="text-slate-500 font-bold uppercase text-[9px] block">Acción</span><span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold ' + ev.accion_badge[0] + '"><i class="fa-solid ' + ev.accion_badge[1] + '"></i> ' + ev.accion_badge[2] + '</span></div>';
                html += '<div><span class="text-slate-500 font-bold uppercase text-[9px] block">IP</span><span class="font-mono text-slate-600">' + (ev.ip || '—') + '</span></div>';
                html += '</div></div>';

                // Antes / Después
                if (ev.datos_antes || ev.datos_despues) {
                    html += '<div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-4">';
                    if (ev.datos_antes) {
                        html += '<div>';
                        html += '<div class="text-[10px] font-extrabold text-red-700 uppercase tracking-wider mb-1"><i class="fa-solid fa-arrow-left"></i> Antes</div>';
                        html += '<pre class="bg-red-50 border border-red-200 rounded-xl p-3 text-[11px] text-slate-800 overflow-x-auto">' + escaparAud(ev.datos_antes) + '</pre>';
                        html += '</div>';
                    }
                    if (ev.datos_despues) {
                        html += '<div>';
                        html += '<div class="text-[10px] font-extrabold text-emerald-700 uppercase tracking-wider mb-1"><i class="fa-solid fa-arrow-right"></i> Después</div>';
                        html += '<pre class="bg-emerald-50 border border-emerald-200 rounded-xl p-3 text-[11px] text-slate-800 overflow-x-auto">' + escaparAud(ev.datos_despues) + '</pre>';
                        html += '</div>';
                    }
                    html += '</div>';
                }

                cuerpo.innerHTML = html;
            })
            .catch(err => {
                cuerpo.innerHTML = '<div class="text-red-600 text-center py-8">Error de red</div>';
            });
    }

    function cerrarDetalleAudit() {
        document.getElementById('modal-audit').classList.add('hidden');
        document.body.style.overflow = '';
    }

    function escaparAud(s) {
        const div = document.createElement('div');
        div.textContent = s == null ? '' : String(s);
        return div.innerHTML;
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') cerrarDetalleAudit();
    });
</script>
