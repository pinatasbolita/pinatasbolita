<?php
require_once __DIR__ . '/includes/guard.php';
// Módulo Compras — admin_v2
// Espera: $conexion, $rol_usuario, $nombre_usuario, $modulo

if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    echo '<div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded-xl">No tienes permiso para ver este módulo.</div>';
    return;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

if (!function_exists('formatoMoneda')) {
    function formatoMoneda($valor) {
        $v = floatval($valor);
        if (abs($v - round($v)) < 0.001) return number_format($v, 0, '.', ',');
        return number_format($v, 0, '.', ',');
    }
}

if (!function_exists('formatoMonedaSinDecimales')) {
    function formatoMonedaSinDecimales($valor) {
        return '$' . number_format(floatval($valor), 0, '.', ',');
    }
}

// ─── Filtros ────────────────────────────────────────────────
$buscar      = trim($_GET['buscar'] ?? '');
$fecha_desde = trim($_GET['fecha_desde'] ?? '');
$fecha_hasta = trim($_GET['fecha_hasta'] ?? '');
$cat_id      = intval($_GET['cat_id'] ?? 0);
$proveedor   = trim($_GET['proveedor'] ?? '');
$tipo_doc    = trim($_GET['tipo_doc'] ?? '');

// ─── Paginación ─────────────────────────────────────────────
$pagina     = max(1, intval($_GET['pagina'] ?? 1));
$por_pagina = 30;
$offset     = ($pagina - 1) * $por_pagina;

// ─── WHERE dinámico ─────────────────────────────────────────
$where  = ["(m.categoria_id IS NULL OR m.categoria_id NOT IN (14,15,16,17,18,19))", "c.deleted_at IS NULL"];
$params = [];
$types  = '';

if ($buscar !== '') {
    $where[]  = "(m.nombre_material LIKE ? OR c.proveedor LIKE ? OR c.nota LIKE ?)";
    $like     = '%' . $buscar . '%';
    $params[] = $like; $params[] = $like; $params[] = $like;
    $types   .= 'sss';
}
if ($fecha_desde !== '') {
    $where[]  = "DATE(c.fecha_compra) >= ?";
    $params[] = $fecha_desde;
    $types   .= 's';
}
if ($fecha_hasta !== '') {
    $where[]  = "DATE(c.fecha_compra) <= ?";
    $params[] = $fecha_hasta;
    $types   .= 's';
}
if ($cat_id > 0) {
    $where[]  = "m.categoria_id = ?";
    $params[] = $cat_id;
    $types   .= 'i';
}
if ($proveedor !== '') {
    $where[]  = "c.proveedor = ?";
    $params[] = $proveedor;
    $types   .= 's';
}
if ($tipo_doc !== '') {
    $where[]  = "c.tipo_documento = ?";
    $params[] = $tipo_doc;
    $types   .= 's';
}

$where_sql = 'WHERE ' . implode(' AND ', $where);

// ─── Total de registros ─────────────────────────────────────
$total_compras = 0;
$sql_total = "
    SELECT COUNT(*) AS total, COALESCE(SUM(c.subtotal), 0) AS monto_filtrado
    FROM material_compras c
    LEFT JOIN inventario_materiales m ON c.material_id = m.id
    $where_sql
";
if ($params) {
    $stmt = $conexion->prepare($sql_total);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $row_total = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} else {
    $r = $conexion->query($sql_total);
    $row_total = $r ? $r->fetch_assoc() : ['total' => 0, 'monto_filtrado' => 0];
}
$total_compras   = intval($row_total['total']);
$monto_filtrado  = floatval($row_total['monto_filtrado']);

$total_paginas = max(1, (int)ceil($total_compras / $por_pagina));
if ($pagina > $total_paginas) {
    $pagina = $total_paginas;
    $offset = ($pagina - 1) * $por_pagina;
}

// ─── Query principal ────────────────────────────────────────
$sql = "
    SELECT c.*,
           m.nombre_material, m.unidad AS unidad_material, m.categoria_id,
           cat.nombre AS categoria_nombre,
           u.nombre AS usuario_nombre
    FROM material_compras c
    LEFT JOIN inventario_materiales m ON c.material_id = m.id
    LEFT JOIN categorias_materiales cat ON m.categoria_id = cat.id
    LEFT JOIN usuarios u ON c.usuario_id = u.id
    $where_sql
    ORDER BY c.fecha_compra DESC, c.id DESC
    LIMIT ? OFFSET ?
";
$params_data   = $params;
$params_data[] = $por_pagina;
$params_data[] = $offset;
$types_data    = $types . 'ii';

$stmt = $conexion->prepare($sql);
$stmt->bind_param($types_data, ...$params_data);
$stmt->execute();
$compras = $stmt->get_result();
$stmt->close();

// ─── KPIs globales (sin filtros) ────────────────────────────
$kpi = ['hoy' => 0, 'mes' => 0, 'total' => 0, 'num_compras' => 0];

$r = $conexion->query("SELECT COALESCE(SUM(mc.subtotal), 0) AS v FROM material_compras mc INNER JOIN inventario_materiales im ON im.id = mc.material_id WHERE mc.deleted_at IS NULL AND im.categoria_id NOT IN (14,15,16,17,18,19) AND DATE(mc.fecha_compra) = CURDATE()");
if ($r) $kpi['hoy'] = floatval($r->fetch_assoc()['v']);

$r = $conexion->query("SELECT COALESCE(SUM(mc.subtotal), 0) AS v FROM material_compras mc INNER JOIN inventario_materiales im ON im.id = mc.material_id WHERE mc.deleted_at IS NULL AND im.categoria_id NOT IN (14,15,16,17,18,19) AND YEAR(mc.fecha_compra) = YEAR(CURDATE()) AND MONTH(mc.fecha_compra) = MONTH(CURDATE())");
if ($r) $kpi['mes'] = floatval($r->fetch_assoc()['v']);

$r = $conexion->query("SELECT COALESCE(SUM(mc.subtotal), 0) AS v, COUNT(*) AS n FROM material_compras mc INNER JOIN inventario_materiales im ON im.id = mc.material_id WHERE mc.deleted_at IS NULL AND im.categoria_id NOT IN (14,15,16,17,18,19)");
if ($r) {
    $row = $r->fetch_assoc();
    $kpi['total'] = floatval($row['v']);
    $kpi['num_compras'] = intval($row['n']);
}

// ─── Categorías para filtros ────────────────────────────────
$cats_list = [];
$r = $conexion->query("SELECT id, nombre FROM categorias_materiales WHERE deleted_at IS NULL ORDER BY nombre ASC");
if ($r) { while ($c = $r->fetch_assoc()) $cats_list[] = $c; }

// ─── Proveedores activos (para filtro) ──────────────────────
$proveedores = [];
$r = $conexion->query("SELECT nombre FROM proveedores WHERE deleted_at IS NULL AND activo = 1 ORDER BY nombre ASC LIMIT 30");
if ($r) { while ($p = $r->fetch_assoc()) $proveedores[] = $p['nombre']; }

// ─── Proveedores activos (para dropdown) ───────────────────
$lista_proveedores = [];
$r = $conexion->query("SELECT id, nombre FROM proveedores WHERE deleted_at IS NULL AND activo = 1 ORDER BY nombre ASC");
if ($r) { while ($p = $r->fetch_assoc()) $lista_proveedores[] = $p; }

// ─── URL helper para paginación ─────────────────────────────
$query_base = array_filter([
    'modulo'      => 'compras',
    'buscar'      => $buscar,
    'fecha_desde' => $fecha_desde,
    'fecha_hasta' => $fecha_hasta,
    'cat_id'      => $cat_id > 0 ? $cat_id : '',
    'proveedor'   => $proveedor,
    'tipo_doc'    => $tipo_doc,
], fn($v) => $v !== '' && $v !== null);

$url_pagina = function($n) use ($query_base) {
    $q = $query_base;
    $q['pagina'] = $n;
    return 'index.php?' . http_build_query($q);
};

$hay_filtros = ($buscar !== '' || $fecha_desde !== '' || $fecha_hasta !== '' || $cat_id > 0 || $proveedor !== '' || $tipo_doc !== '');

$exito = $_GET['exito'] ?? '';
?>

<!-- KPIs -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Hoy</span>
            <i class="fa-solid fa-calendar-day text-emerald-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-emerald-600 num"><?= formatoMonedaSinDecimales($kpi['hoy']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Este mes</span>
            <i class="fa-solid fa-calendar-week text-indigo-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-indigo-600 num"><?= formatoMonedaSinDecimales($kpi['mes']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Total</span>
            <i class="fa-solid fa-sack-dollar text-pink-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-pink-600 num"><?= formatoMonedaSinDecimales($kpi['total']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Compras</span>
            <i class="fa-solid fa-receipt text-slate-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format($kpi['num_compras']) ?></div>
    </div>
</div>

<!-- Encabezado -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
    <div>
        <h2 class="text-xl font-black text-slate-900">Compras</h2>
        <p class="text-xs text-slate-500 mt-0.5">
            <?php if ($hay_filtros): ?>
                <?= number_format($total_compras) ?> compra<?= $total_compras === 1 ? '' : 's' ?> ·
                <span class="font-bold text-emerald-600"><?= formatoMonedaSinDecimales($monto_filtrado) ?></span> filtrado<?= $total_compras === 1 ? '' : 's' ?>
            <?php else: ?>
                <?= number_format($total_compras) ?> compra<?= $total_compras === 1 ? '' : 's' ?> registrada<?= $total_compras === 1 ? '' : 's' ?>
            <?php endif; ?>
        </p>
    </div>
    <a href="exportar_compras_csv.php?<?= htmlspecialchars(http_build_query($query_base)) ?>"
       class="inline-flex items-center justify-center gap-2 px-4 py-3 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-sm rounded-xl shadow-sm transition">
        <i class="fa-solid fa-file-csv text-emerald-600"></i>
        Exportar CSV
    </a>
</div>

<!-- Filtros -->
<form method="GET" action="index.php" class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200 mb-5">
    <input type="hidden" name="modulo" value="compras">
    <input type="hidden" name="tipo_doc" id="filtro-tipo-doc" value="<?= htmlspecialchars($tipo_doc) ?>">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">

        <div class="lg:col-span-2">
            <label class="block font-bold text-slate-600 mb-1">Buscar</label>
            <div style="position:relative;width:100%;"><input type="text" name="buscar" value="<?= htmlspecialchars($buscar) ?>"
                   placeholder="Material, proveedor o nota..."
                   class="w-full border border-slate-200 rounded-lg px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none" style="padding-right:60px;"><button type="button" class="voice-search-btn" onclick="(function(b){if(!('webkitSpeechRecognition'in window||'SpeechRecognition'in window)){alert('Tu navegador no soporta búsqueda por voz. Usa Chrome, Edge o Safari.');return;}var SR=window.SpeechRecognition||window.webkitSpeechRecognition;var r=new SR();r.lang='es-MX';r.continuous=false;r.interimResults=false;var input=b.parentNode.querySelector('input[name=buscar]');b.style.background='#ef4444';b.style.color='#fff';r.onresult=function(e){var t=e.results[0][0].transcript;input.value=t;input.dispatchEvent(new Event('input'));b.style.background='#e2e8f0';b.style.color='#64748b';var f=input.closest('form');if(f){if(f.requestSubmit)f.requestSubmit();else f.submit();}};r.onerror=function(){b.style.background='#e2e8f0';b.style.color='#64748b';};r.onend=function(){b.style.background='#e2e8f0';b.style.color='#64748b';};r.start();})(this)" title="Buscar por voz" style="position:absolute;right:34px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;">&#127908;</button><button type="button" class="clear-search-btn" onclick="var i=this.parentNode.querySelector('input[name=buscar]');i.value='';this.style.display='none';var f=i.closest('form');if(f){if(f.requestSubmit)f.requestSubmit();else f.submit();}else i.focus();" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:none;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;font-weight:700;">&times;</button><script>(function(){var s=document.currentScript;var b=s.previousElementSibling;var i=b.parentNode.querySelector("input[name=buscar]");function u(){b.style.display=i.value.trim()?'flex':'none';}u();i.addEventListener('input',u);i.addEventListener('change',u);i.addEventListener('keydown',function(e){if(e.key==='Escape'&&i.value.trim()){e.preventDefault();b.click();}});})();</script></div>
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

        <div>
            <label class="block font-bold text-slate-600 mb-1">Categoría</label>
            <select name="cat_id" class="w-full border border-slate-200 rounded-lg px-3 py-2 bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                <option value="">Todas</option>
                <?php foreach ($cats_list as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $cat_id === intval($c['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['nombre']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <!-- Chips tipo documento -->
    <div class="mt-3 text-xs">
        <label class="block font-bold text-slate-600 mb-1">Tipo de documento</label>
        <div class="flex flex-wrap gap-1.5">
            <?php
            $chips_doc = [
                ['',          'Todos',      'bg-slate-800 text-white',  'bg-slate-100 text-slate-700 hover:bg-slate-200'],
                ['ninguno',   'Sin doc.',   'bg-slate-600 text-white',  'bg-slate-50 text-slate-600 hover:bg-slate-100'],
                ['factura',   'Factura',    'bg-pink-600 text-white',   'bg-pink-50 text-pink-700 hover:bg-pink-100'],
                ['remision',  'Remisión',   'bg-indigo-600 text-white', 'bg-indigo-50 text-indigo-700 hover:bg-indigo-100'],
                ['nota',      'Nota',       'bg-amber-500 text-white',  'bg-amber-50 text-amber-700 hover:bg-amber-100'],
                ['ticket',    'Ticket',     'bg-emerald-600 text-white','bg-emerald-50 text-emerald-700 hover:bg-emerald-100'],
            ];
            foreach ($chips_doc as $ch):
                $val = $ch[0]; $lbl = $ch[1];
                $activo = ($tipo_doc === $val);
            ?>
                <button type="button"
                        onclick="document.getElementById('filtro-tipo-doc').value='<?= $val ?>'; this.form.submit();"
                        class="px-2.5 py-1 rounded-lg text-[10px] font-bold transition <?= $activo ? $ch[2] : $ch[3] ?>">
                    <?= $lbl ?>
                </button>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if (!empty($proveedores)): ?>
        <div class="mt-3 text-xs">
            <label class="block font-bold text-slate-600 mb-1">Filtrar por proveedor</label>
            <div class="flex flex-wrap gap-1.5">
                <a href="index.php?modulo=compras<?= $fecha_desde !== '' ? '&fecha_desde=' . urlencode($fecha_desde) : '' ?><?= $fecha_hasta !== '' ? '&fecha_hasta=' . urlencode($fecha_hasta) : '' ?>"
                   class="px-2.5 py-1 rounded-lg text-[10px] font-bold transition <?= $proveedor === '' ? 'bg-slate-800 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
                    Todos
                </a>
                <?php foreach ($proveedores as $prov): ?>
                    <a href="index.php?modulo=compras&proveedor=<?= urlencode($prov) ?><?= $fecha_desde !== '' ? '&fecha_desde=' . urlencode($fecha_desde) : '' ?><?= $fecha_hasta !== '' ? '&fecha_hasta=' . urlencode($fecha_hasta) : '' ?>"
                       class="px-2.5 py-1 rounded-lg text-[10px] font-bold transition <?= $proveedor === $prov ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
                        <?= htmlspecialchars($prov) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="flex justify-end gap-2 mt-3">
        <a href="index.php?modulo=compras"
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
                    <th class="px-3 py-3">Fecha</th>
                    <th class="px-3 py-3">Material</th>
                    <th class="px-3 py-3 hidden md:table-cell">Categoría</th>
                    <th class="px-3 py-3 text-center">Cantidad</th>
                    <th class="px-3 py-3 text-right hidden sm:table-cell">P. Unit.</th>
                    <th class="px-3 py-3 text-right">Total</th>
                    <th class="px-3 py-3 text-center">Doc.</th>
                    <th class="px-3 py-3 hidden lg:table-cell">Proveedor</th>
                    <th class="px-3 py-3 text-center">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if ($compras && $compras->num_rows > 0): ?>
                    <?php while ($c = $compras->fetch_assoc()): ?>
                        <tr class="hover:bg-slate-50 transition">
                            <td class="px-3 py-3 text-slate-600 num whitespace-nowrap">
                                <div class="font-semibold"><?= date('d/m/Y', strtotime($c['fecha_compra'])) ?></div>
                                <div class="text-[10px] text-slate-400"><?= date('H:i', strtotime($c['fecha_compra'])) ?></div>
                            </td>
                            <td class="px-3 py-3">
                                <div class="font-bold text-slate-800"><?= htmlspecialchars($c['nombre_material'] ?? 'Material eliminado') ?></div>
                                <?php if (!empty($c['categoria_nombre'])): ?>
                                <div class="md:hidden text-[10px] text-slate-500 font-semibold mt-0.5">
                                    <i class="fa-solid fa-tag text-[8px]"></i> <?= htmlspecialchars($c['categoria_nombre']) ?>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($c['nota'])): ?>
                                    <div class="text-[10px] text-slate-400 truncate max-w-[200px]" title="<?= htmlspecialchars($c['nota']) ?>">
                                        <i class="fa-solid fa-note-sticky"></i> <?= htmlspecialchars($c['nota']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-3 hidden md:table-cell">
                                <?php if (!empty($c['categoria_nombre'])): ?>
                                    <span class="text-[11px] text-slate-600"><?= htmlspecialchars($c['categoria_nombre']) ?></span>
                                <?php else: ?>
                                    <span class="text-slate-300">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-3 text-center whitespace-nowrap">
                                <span class="font-black text-slate-800 num"><?= rtrim(rtrim(number_format((float)$c['cantidad'], 2, '.', ','), '0'), '.') ?></span>
                                <span class="text-[10px] text-slate-400 font-semibold"><?= htmlspecialchars($c['unidad']) ?></span>
                            </td>
                            <td class="px-3 py-3 text-right hidden sm:table-cell">
                                <span class="text-slate-600 num"><?= formatoMonedaSinDecimales($c['precio_unitario']) ?></span>
                            </td>
                            <td class="px-3 py-3 text-right">
                                <span class="font-extrabold text-emerald-600 num"><?= formatoMonedaSinDecimales($c['subtotal']) ?></span>
                            </td>
                            <td class="px-3 py-3 text-center">
                                <?php
                                $td = $c['tipo_documento'] ?? 'ninguno';
                                $folio = trim($c['folio_documento'] ?? '');
                                if ($td !== 'ninguno'):
                                    $badges = [
                                        'factura'  => ['bg-pink-100 text-pink-700', 'fa-file-invoice'],
                                        'remision' => ['bg-indigo-100 text-indigo-700', 'fa-file-lines'],
                                        'nota'     => ['bg-amber-100 text-amber-700', 'fa-note-sticky'],
                                        'ticket'   => ['bg-emerald-100 text-emerald-700', 'fa-receipt'],
                                    ];
                                    $b = $badges[$td] ?? ['bg-slate-100 text-slate-600', 'fa-file'];
                                ?>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold <?= $b[0] ?>"
                                          title="<?= ucfirst($td) ?><?= $folio !== '' ? ' · ' . htmlspecialchars($folio) : '' ?>">
                                        <i class="fa-solid <?= $b[1] ?>"></i>
                                        <?php if ($folio !== ''): ?>
                                            <?= htmlspecialchars(mb_strimwidth($folio, 0, 10, '…')) ?>
                                        <?php else: ?>
                                            <?= ucfirst($td) ?>
                                        <?php endif; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-slate-300 text-xs">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-3 hidden lg:table-cell">
                                <?php if (!empty($c['proveedor'])): ?>
                                    <span class="inline-flex px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 text-[10px] font-bold">
                                        <?= htmlspecialchars($c['proveedor']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-slate-300 text-xs">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-3 text-center">
                                <button type="button"
                                        onclick='abrirModalEditarCompra(<?= htmlspecialchars(json_encode(["id" => $c["id"], "nombre_material" => $c["nombre_material"], "cantidad" => $c["cantidad"], "unidad" => $c["unidad"], "precio_unitario" => $c["precio_unitario"], "proveedor" => $c["proveedor"], "proveedor_id" => $c["proveedor_id"], "nota" => $c["nota"], "tipo_documento" => $c["tipo_documento"], "folio_documento" => $c["folio_documento"], "fecha_compra" => $c["fecha_compra"]], JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES) ?>)'
                                        class="text-slate-400 hover:text-pink-600 transition"
                                        title="Editar compra">
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                                <button type="button"
                                        onclick="confirmarEliminarCompra(<?= intval($c['id']) ?>, '<?= htmlspecialchars(addslashes($c['nombre_material'] ?? 'material')) ?>', <?= floatval($c['cantidad']) ?>, '<?= htmlspecialchars(addslashes($c['unidad'] ?? '')) ?>')"
                                        class="text-slate-400 hover:text-red-600 transition ml-2"
                                        title="Eliminar compra">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9" class="px-4 py-12 text-center text-slate-400">
                            <i class="fa-solid fa-receipt text-3xl mb-2 block"></i>
                            No hay compras que coincidan con los filtros.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
            <?php if ($compras && $total_compras > 0): ?>
                <tfoot class="bg-slate-50 border-t-2 border-slate-300">
                    <tr>
                        <td colspan="5" class="px-3 py-3 text-right font-black text-slate-700 uppercase text-[11px] tracking-wider">
                            Total<?= $hay_filtros ? ' (filtrado)' : '' ?>:
                        </td>
                        <td class="px-3 py-3 text-right font-black text-emerald-700 num text-base">
                            <?= formatoMonedaSinDecimales($monto_filtrado) ?>
                        </td>
                        <td></td>
                        <td class="hidden lg:table-cell"></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<!-- Paginación -->
<?php if ($total_paginas > 1): ?>
    <div class="bg-white px-5 py-3 rounded-2xl shadow-sm border border-slate-200 flex flex-col sm:flex-row justify-between items-center gap-3 text-xs">
        <span class="text-slate-500 font-semibold">
            Página <?= $pagina ?> de <?= $total_paginas ?> · <?= number_format($total_compras) ?> compra<?= $total_compras === 1 ? '' : 's' ?>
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

<?php if ($total_compras === 0 && !$hay_filtros): ?>
    <div class="bg-blue-50 border border-blue-200 text-blue-800 p-4 rounded-2xl text-xs flex items-start gap-2">
        <i class="fa-solid fa-circle-info text-blue-600 mt-0.5"></i>
        <div>
            <strong>Aún no hay compras registradas.</strong>
            Ve al módulo <a href="index.php?modulo=materiales" class="underline font-bold">Materiales</a>
            y usa el botón <i class="fa-solid fa-money-bill-wave text-emerald-600"></i> de cada material para registrar una compra.
        </div>
    </div>
<?php endif; ?>

<!-- ─── Modal Editar Compra ──────────────────────────────── -->
<div id="modal-editar-compra" class="hidden fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
        <form id="form-editar-compra" class="p-6">
            <input type="hidden" id="edit-compra-id">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-black text-slate-900">Editar compra</h3>
                <button type="button" onclick="cerrarModalCompra()" class="text-slate-400 hover:text-slate-700">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Material</label>
                    <input type="text" id="edit-material-nombre" disabled class="w-full px-3 py-2.5 bg-slate-100 border border-slate-200 rounded-xl text-sm text-slate-600">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Cantidad *</label>
                    <input type="number" id="edit-cantidad" step="0.01" min="0.01" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Unidad *</label>
                    <select id="edit-unidad" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                        <option value="pieza">pieza</option>
                        <option value="metro">metro</option>
                        <option value="kilo">kilo</option>
                        <option value="rollo">rollo</option>
                        <option value="litro">litro</option>
                        <option value="paquete">paquete</option>
                        <option value="bulto">bulto</option>
                        <option value="cubeta">cubeta</option>
                        <option value="galon">galon</option>
                        <option value="carrete">carrete</option>
                        <option value="otro">otro</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Precio unitario *</label>
                    <input type="number" id="edit-precio" step="0.01" min="0" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Fecha de compra *</label>
                    <input type="date" id="edit-fecha-compra" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Proveedor</label>
                    <select id="edit-proveedor" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                        <option value="0">-- Sin proveedor --</option>
                        <?php foreach ($lista_proveedores as $p): ?>
                            <option value="<?= intval($p['id']) ?>"><?= htmlspecialchars($p['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Tipo documento</label>
                    <select id="edit-tipo-doc" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                        <option value="ninguno">Ninguno</option>
                        <option value="factura">Factura</option>
                        <option value="remision">Remisión</option>
                        <option value="nota">Nota</option>
                        <option value="ticket">Ticket</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Folio documento</label>
                    <input type="text" id="edit-folio" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nota</label>
                    <textarea id="edit-nota" rows="2" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm"></textarea>
                </div>
            </div>
            <div id="edit-mensaje" class="hidden mt-4 p-3 rounded-xl text-sm"></div>
            <div class="flex justify-end gap-2 mt-6">
                <button type="button" onclick="cerrarModalCompra()" class="px-4 py-2 text-sm font-bold text-slate-600 hover:text-slate-800 transition">Cancelar</button>
                <button type="submit" class="px-5 py-2.5 bg-gradient-to-r from-pink-500 to-pink-600 hover:from-pink-600 hover:to-pink-700 text-white font-bold rounded-xl shadow-md text-sm transition">Guardar cambios</button>
            </div>
        </form>
    </div>
</div>

<script>
// ─── Eliminar compra ────────────────────────────────────────
function confirmarEliminarCompra(id, nombre, cantidad, unidad) {
    var msg = '¿Eliminar la compra?\n\nMaterial: ' + nombre + '\nCantidad: ' + cantidad + ' ' + unidad + '\n\nSe restará del inventario y no aparecerá en reportes. La compra queda en la BD (soft-delete).';
    if (!confirm(msg)) return;
    
    var fd = new FormData();
    fd.append('csrf_token', '<?= $csrf_token ?>');
    fd.append('id', id);
    
    fetch('eliminar_compra.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.ok) {
                alert('Compra eliminada correctamente.\n\nEl registro ya no aparecerá en listados ni reportes.');
                location.reload();
            } else {
                alert('Error: ' + (data.error || 'desconocido'));
            }
        })
        .catch(() => alert('Error de conexión'));
}

function abrirModalEditarCompra(data) {
    document.getElementById('edit-compra-id').value       = data.id;
    document.getElementById('edit-material-nombre').value = data.nombre_material || 'Material eliminado';
    document.getElementById('edit-cantidad').value        = data.cantidad;
    document.getElementById('edit-unidad').value          = data.unidad;
    document.getElementById('edit-precio').value          = data.precio_unitario;
    document.getElementById('edit-proveedor').value       = data.proveedor_id || 0;
    document.getElementById('edit-tipo-doc').value        = data.tipo_documento || 'ninguno';
    document.getElementById('edit-folio').value           = data.folio_documento || '';
    document.getElementById('edit-nota').value            = data.nota || '';
    // Prellenar fecha (convertir 'YYYY-MM-DD HH:MM:SS' a 'YYYY-MM-DDTHH:MM')
    var fcRaw = String(data.fecha_compra || '').trim();
    var fcMatch = fcRaw.match(/^(\d{4}-\d{2}-\d{2})/);
    document.getElementById('edit-fecha-compra').value = (fcMatch && fcMatch[1] !== '0000-00-00') ? fcMatch[1] : '';
    document.getElementById('edit-mensaje').classList.add('hidden');
    document.getElementById('modal-editar-compra').classList.remove('hidden');
}
function cerrarModalCompra() {
    document.getElementById('modal-editar-compra').classList.add('hidden');
}
document.getElementById('form-editar-compra').addEventListener('submit', async function(e) {
    e.preventDefault();
    var fd = new FormData();
    fd.append('csrf_token', '<?= $csrf_token ?>');
    fd.append('compra_id', document.getElementById('edit-compra-id').value);
    fd.append('cantidad', document.getElementById('edit-cantidad').value);
    var fcVal = document.getElementById('edit-fecha-compra').value;
    fd.append('fecha_compra', fcVal ? (fcVal + ' 00:00:00') : '');
    fd.append('unidad', document.getElementById('edit-unidad').value);
    fd.append('precio_unitario', document.getElementById('edit-precio').value);
    fd.append('proveedor_id', document.getElementById('edit-proveedor').value);
    fd.append('nota', document.getElementById('edit-nota').value);
    fd.append('tipo_documento', document.getElementById('edit-tipo-doc').value);
    fd.append('folio_documento', document.getElementById('edit-folio').value);

    var msg = document.getElementById('edit-mensaje');
    msg.classList.add('hidden');

    try {
        var r = await fetch('editar_compra.php', { method: 'POST', body: fd });
        var data = await r.json();
        if (data.ok) {
            msg.className = 'mt-4 p-3 rounded-xl text-sm bg-emerald-50 text-emerald-700';
            msg.textContent = 'Compra actualizada. Recargando...';
            msg.classList.remove('hidden');
            setTimeout(function(){ location.reload(); }, 800);
        } else {
            msg.className = 'mt-4 p-3 rounded-xl text-sm bg-rose-50 text-rose-700';
            msg.textContent = data.error || 'Error al guardar';
            msg.classList.remove('hidden');
        }
    } catch (err) {
        msg.className = 'mt-4 p-3 rounded-xl text-sm bg-rose-50 text-rose-700';
        msg.textContent = 'Error de conexion';
        msg.classList.remove('hidden');
    }
});
</script>

