<?php
if (!function_exists('pb_color_swatch')) {
    function pb_color_swatch($nombre) {
        $n = mb_strtolower(trim((string)$nombre), 'UTF-8');
        $n = strtr($n, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n']);
        $mapa = [
            'amarillo canario' => '#fde047', 'amarillo mango' => '#f59e0b', 'amarillo' => '#facc15',
            'azul cielo' => '#38bdf8', 'azul rey' => '#1d4ed8', 'azul marino' => '#1e3a8a',
            'azul turquesa' => '#06b6d4', 'azul' => '#2563eb', 'blanco' => '#ffffff',
            'cafe' => '#78350f', 'camello' => '#c19a6b', 'carne' => '#f5cba7', 'piel' => '#f5cba7',
            'fiusha' => '#d90d98', 'fucsia' => '#d90d98', 'magenta' => '#d90d98',
            'gris' => '#94a3b8', 'lila' => '#c084fc', 'menta' => '#6ee7b7',
            'morado' => '#7e22ce', 'violeta' => '#7c3aed', 'naranja' => '#f97316',
            'negro' => '#111827', 'rojo' => '#dc2626', 'vino' => '#881337',
            'rosa' => '#f472b6', 'verde bandera' => '#15803d', 'verde limon' => '#84cc16',
            'verde' => '#16a34a', 'dorado' => '#d4af37', 'oro' => '#d4af37',
            'plateado' => '#cbd5e1', 'plata' => '#cbd5e1', 'beige' => '#e5d3b3',
            'crema' => '#fef3c7', 'turquesa' => '#14b8a6', 'coral' => '#fb7185',
        ];
        foreach ($mapa as $clave => $hex) {
            if (strpos($n, $clave) !== false) return $hex;
        }
        return null;
    }
}
?>
<?php
require_once __DIR__ . '/includes/guard.php';
// Módulo Materiales — admin_v2 (v2 con acordeón por categoría)
// Espera: $conexion, $rol_usuario, $nombre_usuario, $modulo definidos por index.php


if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// ─── Filtros ────────────────────────────────────────────────
$buscar   = trim($_GET['buscar'] ?? '');
$cat_id   = intval($_GET['cat_id'] ?? 0);
$nivel    = $_GET['nivel'] ?? '';
$urgente  = $_GET['urgente'] ?? '';
$comprar  = $_GET['comprar'] ?? '';

$hay_filtros = ($buscar !== '' || $cat_id > 0 || $nivel !== '' || $urgente === '1' || $comprar === '1');

// ─── WHERE dinámico ─────────────────────────────────────────
$where  = ['m.deleted_at IS NULL'];
$params = [];
$types  = '';

if ($buscar !== '') {
    $where[]  = "m.nombre_material LIKE ?";
    $params[] = '%' . $buscar . '%';
    $types   .= 's';
}
if ($cat_id > 0) {
    $where[]  = "m.categoria_id = ?";
    $params[] = $cat_id;
    $types   .= 'i';
}
if ($nivel !== '' && in_array($nivel, ['optimo','medio','critico','agotado'], true)) {
    $where[]  = "m.nivel_stock = ?";
    $params[] = $nivel;
    $types   .= 's';
}
if ($urgente === '1') $where[] = "m.urgente = 1";
if ($comprar === '1') $where[] = "m.comprar = 1";

$where_sql = 'WHERE ' . implode(' AND ', $where);

// ─── Query principal ────────────────────────────────────────
$sql = "
    SELECT m.*, c.nombre AS categoria_nombre
    FROM inventario_materiales m
    LEFT JOIN categorias_materiales c ON m.categoria_id = c.id
    $where_sql
    ORDER BY m.nombre_material ASC
";
$stmt = $conexion->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$res = $stmt->get_result();
$stmt->close();

// ─── Agrupar por categoría ──────────────────────────────────
$grupos = [];
$total_mostrados = 0;
while ($m = $res->fetch_assoc()) {
    $cat_key = $m['categoria_id'] . '|' . $m['categoria_nombre'];
    if (!isset($grupos[$cat_key])) {
        $grupos[$cat_key] = [
            'categoria_id'     => $m['categoria_id'],
            'categoria_nombre' => $m['categoria_nombre'] ?? 'Sin categoría',
            'materiales'       => [],
            'urgentes'         => 0,
            'criticos'         => 0,
        ];
    }
    $grupos[$cat_key]['materiales'][] = $m;
    if ((int)$m['urgente'] === 1) $grupos[$cat_key]['urgentes']++;
    if (in_array($m['nivel_stock'], ['critico','agotado'], true)) $grupos[$cat_key]['criticos']++;
    $total_mostrados++;
}

// ─── Ordenar grupos: alfabeticamente ──────────────────────
uasort($grupos, function($a, $b) {
    return strcasecmp($a['categoria_nombre'], $b['categoria_nombre']);
});

// ─── KPIs globales ──────────────────────────────────────────
$kpi = ['total'=>0, 'critico'=>0, 'urgentes'=>0, 'comprar'=>0];
$r = $conexion->query("SELECT COUNT(*) AS n FROM inventario_materiales WHERE deleted_at IS NULL");
if ($r) $kpi['total'] = intval($r->fetch_assoc()['n']);
$r = $conexion->query("SELECT COUNT(*) AS n FROM inventario_materiales WHERE deleted_at IS NULL AND nivel_stock IN ('critico','agotado')");
if ($r) $kpi['critico'] = intval($r->fetch_assoc()['n']);
$r = $conexion->query("SELECT COUNT(*) AS n FROM inventario_materiales WHERE deleted_at IS NULL AND urgente = 1");
if ($r) $kpi['urgentes'] = intval($r->fetch_assoc()['n']);
$r = $conexion->query("SELECT COUNT(*) AS n FROM inventario_materiales WHERE deleted_at IS NULL AND comprar = 1");
if ($r) $kpi['comprar'] = intval($r->fetch_assoc()['n']);

// ─── Reporte: materiales para comprar (agotado / urgente / comprar) ───
$materiales_comprar = [];
$sql_compra = "SELECT m.id, m.nombre_material, m.nivel_stock, m.cantidad_estimada, m.precio_ultimo, m.unidad, m.comprar, m.urgente, c.nombre AS categoria FROM inventario_materiales m LEFT JOIN categorias_materiales c ON c.id = m.categoria_id WHERE m.deleted_at IS NULL AND (m.nivel_stock = 'agotado' OR m.comprar = 1 OR m.urgente = 1) ORDER BY c.nombre ASC, CASE m.nivel_stock WHEN 'agotado' THEN 1 WHEN 'critico' THEN 2 WHEN 'medio' THEN 3 WHEN 'optimo' THEN 4 ELSE 5 END ASC, m.nombre_material ASC";
$r_compra = $conexion->query($sql_compra);
if ($r_compra) { while ($row = $r_compra->fetch_assoc()) $materiales_comprar[] = $row; }
$total_comprar = count($materiales_comprar);

// ─── Categorías para filtros y drawer ───────────────────────
$cats_list = [];
$r = $conexion->query("SELECT id, nombre FROM categorias_materiales WHERE deleted_at IS NULL ORDER BY nombre ASC");
if ($r) { while ($c = $r->fetch_assoc()) $cats_list[] = $c; }

// ─── Proveedores activos (con categorías asignadas) ────────
$proveedores_all = [];
$sql_prov = "
    SELECT p.id, p.nombre, p.sirve_todas,
           (SELECT GROUP_CONCAT(pc.categoria_id SEPARATOR ',')
            FROM proveedor_categoria pc WHERE pc.proveedor_id = p.id) AS categorias_ids
    FROM proveedores p
    WHERE p.deleted_at IS NULL AND p.activo = 1
    ORDER BY p.nombre ASC
";
$r = $conexion->query($sql_prov);
if ($r) { while ($pp = $r->fetch_assoc()) $proveedores_all[] = $pp; }

// ─── Mapas de clases (Tailwind estático) ────────────────────
$CAT_COLORES = [
    1 => ['bg' => 'bg-pink-500',    'bg_soft' => 'bg-pink-50',    'text' => 'text-pink-700',    'border' => 'border-pink-200'],
    2 => ['bg' => 'bg-indigo-500',  'bg_soft' => 'bg-indigo-50',  'text' => 'text-indigo-700',  'border' => 'border-indigo-200'],
    3 => ['bg' => 'bg-emerald-500', 'bg_soft' => 'bg-emerald-50', 'text' => 'text-emerald-700', 'border' => 'border-emerald-200'],
    4 => ['bg' => 'bg-amber-500',   'bg_soft' => 'bg-amber-50',   'text' => 'text-amber-700',   'border' => 'border-amber-200'],
    5 => ['bg' => 'bg-purple-500',  'bg_soft' => 'bg-purple-50',  'text' => 'text-purple-700',  'border' => 'border-purple-200'],
    6 => ['bg' => 'bg-sky-500',     'bg_soft' => 'bg-sky-50',     'text' => 'text-sky-700',     'border' => 'border-sky-200'],
    7 => ['bg' => 'bg-rose-500',    'bg_soft' => 'bg-rose-50',    'text' => 'text-rose-700',    'border' => 'border-rose-200'],
    8 => ['bg' => 'bg-teal-500',    'bg_soft' => 'bg-teal-50',    'text' => 'text-teal-700',    'border' => 'border-teal-200'],
    9 => ['bg' => 'bg-orange-500',  'bg_soft' => 'bg-orange-50',  'text' => 'text-orange-700',  'border' => 'border-orange-200'],
    10 => ['bg' => 'bg-violet-500', 'bg_soft' => 'bg-violet-50',  'text' => 'text-violet-700',  'border' => 'border-violet-200'],
];
$catDefault = ['bg' => 'bg-slate-400', 'bg_soft' => 'bg-slate-50', 'text' => 'text-slate-700', 'border' => 'border-slate-200'];

$NIVELES = [
    'optimo'  => ['label' => 'Óptimo',  'dot' => 'bg-emerald-500', 'text' => 'text-emerald-700', 'bg' => 'bg-emerald-50',  'border' => 'border-emerald-200'],
    'medio'   => ['label' => 'Medio',   'dot' => 'bg-amber-500',   'text' => 'text-amber-700',   'bg' => 'bg-amber-50',    'border' => 'border-amber-200'],
    'critico' => ['label' => 'Crítico', 'dot' => 'bg-orange-500',  'text' => 'text-orange-700',  'bg' => 'bg-orange-50',   'border' => 'border-orange-200'],
    'agotado' => ['label' => 'Agotado', 'dot' => 'bg-red-500',     'text' => 'text-red-700',     'bg' => 'bg-red-50',      'border' => 'border-red-200'],
];

$exito = $_GET['exito'] ?? '';
$error = $_GET['error'] ?? '';
?>

<?php if ($exito === 'material_guardado'): ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i>
        <div class="text-sm font-semibold">Material guardado correctamente.</div>
    </div>
<?php elseif ($exito === 'material_eliminado'): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-trash text-amber-600 text-xl"></i>
        <div class="text-sm font-semibold">Material eliminado (soft delete).</div>
    </div>
<?php elseif ($exito === 'compra_registrada'): ?>
    <?php $monto_banner = floatval($_GET['monto'] ?? 0); ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i>
        <div class="text-sm font-semibold">
            Compra registrada correctamente.
            <?php if ($monto_banner > 0): ?>
                <span class="font-black">Total: $<?= number_format($monto_banner, 2) ?></span>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<!-- KPIs -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Materiales</span>
            <i class="fa-solid fa-cubes-stacked text-pink-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format($kpi['total']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Críticos</span>
            <i class="fa-solid fa-triangle-exclamation text-orange-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-orange-600 num"><?= number_format($kpi['critico']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Urgentes</span>
            <i class="fa-solid fa-fire text-red-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-red-600 num"><?= number_format($kpi['urgentes']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Por comprar</span>
            <i class="fa-solid fa-cart-shopping text-indigo-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-indigo-600 num"><?= number_format($kpi['comprar']) ?></div>
    </div>
</div>

<!-- Encabezado -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
    <div>
        <h2 class="text-xl font-black text-slate-900">Materiales</h2>
        <p class="text-xs text-slate-500 mt-0.5">
            <?= count($grupos) ?> categoría<?= count($grupos) === 1 ? '' : 's' ?>
            · <?= number_format($total_mostrados) ?> material<?= $total_mostrados === 1 ? '' : 'es' ?>
        </p>
    </div>
    <div class="flex gap-2">
        <button type="button" onclick="expandirTodo()"
                class="hidden sm:inline-flex items-center gap-2 px-4 py-3 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-sm rounded-xl shadow-sm transition">
            <i class="fa-solid fa-angles-down text-slate-500"></i>
            <span class="hidden md:inline">Expandir</span>
        </button>
        <button type="button" onclick="colapsarTodo()"
                class="hidden sm:inline-flex items-center gap-2 px-4 py-3 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-sm rounded-xl shadow-sm transition">
            <i class="fa-solid fa-angles-up text-slate-500"></i>
            <span class="hidden md:inline">Colapsar</span>
        </button>
        <button onclick="abrirModalMaterial()"
                class="inline-flex items-center justify-center gap-2 px-5 py-3 bg-pink-600 hover:bg-pink-700 text-white font-bold text-sm rounded-xl shadow-sm transition">
            <i class="fa-solid fa-plus"></i>
            Nuevo material
        </button>
    </div>
</div>

<!-- Filtros -->
<form method="GET" action="index.php" class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200 mb-5">
    <input type="hidden" name="modulo" value="materiales">
    <input type="hidden" name="nivel" id="filtro-nivel" value="<?= htmlspecialchars($nivel) ?>">
    <input type="hidden" name="urgente" id="filtro-urgente" value="<?= htmlspecialchars($urgente) ?>">
    <input type="hidden" name="comprar" id="filtro-comprar" value="<?= htmlspecialchars($comprar) ?>">

    <!-- Chips de nivel -->
    <div class="flex flex-wrap gap-2 mb-3">
        <?php
        $chips = [
            ['',        'Todos',    'bg-slate-800 text-white',   'bg-slate-100 text-slate-700 hover:bg-slate-200'],
            ['optimo',  'Óptimos',  'bg-emerald-600 text-white', 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'],
            ['medio',   'Medios',   'bg-amber-500 text-white',   'bg-amber-50 text-amber-700 hover:bg-amber-100'],
            ['critico', 'Críticos', 'bg-orange-500 text-white',  'bg-orange-50 text-orange-700 hover:bg-orange-100'],
            ['agotado', 'Agotados', 'bg-red-600 text-white',     'bg-red-50 text-red-700 hover:bg-red-100'],
        ];
        foreach ($chips as $c):
            $val = $c[0]; $lbl = $c[1];
            $activo = ($nivel === $val);
        ?>
            <button type="button"
                    onclick="document.getElementById('filtro-nivel').value='<?= $val ?>'; this.form.submit();"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $activo ? $c[2] : $c[3] ?>">
                <?= $lbl ?>
            </button>
        <?php endforeach; ?>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
        <div class="lg:col-span-2">
            <label class="block font-bold text-slate-600 mb-1">Buscar</label>
            <div style="position:relative;width:100%;"><input type="text" name="buscar" value="<?= htmlspecialchars($buscar) ?>"
                   placeholder="Nombre del material..."
                   class="w-full border border-slate-200 rounded-lg px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none" style="padding-right:60px;"><button type="button" class="voice-search-btn" onclick="(function(b){if(!('webkitSpeechRecognition'in window||'SpeechRecognition'in window)){alert('Tu navegador no soporta busqueda por voz. Usa Chrome, Edge o Safari.');return;}var SR=window.SpeechRecognition||window.webkitSpeechRecognition;var r=new SR();r.lang='es-MX';r.continuous=false;r.interimResults=false;var input=b.parentNode.querySelector('input[name=buscar]');b.style.background='#ef4444';b.style.color='#fff';r.onresult=function(e){var t=e.results[0][0].transcript;input.value=t;input.dispatchEvent(new Event('input'));b.style.background='#e2e8f0';b.style.color='#64748b';var f=input.closest('form');if(f){if(f.requestSubmit)f.requestSubmit();else f.submit();}};r.onerror=function(){b.style.background='#e2e8f0';b.style.color='#64748b';};r.onend=function(){b.style.background='#e2e8f0';b.style.color='#64748b';};r.start();})(this)" title="Buscar por voz" style="position:absolute;right:34px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;">&#127908;</button><button type="button" class="clear-search-btn" onclick="var i=this.parentNode.querySelector('input[name=buscar]');i.value='';this.style.display='none';var f=i.closest('form');if(f){if(f.requestSubmit)f.requestSubmit();else f.submit();}else i.focus();" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:none;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;font-weight:700;">&times;</button><script>(function(){var s=document.currentScript;var b=s.previousElementSibling;var i=b.parentNode.querySelector("input[name=buscar]");function u(){b.style.display=i.value.trim()?'flex':'none';}u();i.addEventListener('input',u);i.addEventListener('change',u);i.addEventListener('keydown',function(e){if(e.key==='Escape'&&i.value.trim()){e.preventDefault();b.click();}});})();</script></div>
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
        <div class="flex flex-col justify-end gap-2">
            <label class="flex items-center gap-2 cursor-pointer text-xs">
                <input type="checkbox" <?= $urgente === '1' ? 'checked' : '' ?>
                       onchange="document.getElementById('filtro-urgente').value=this.checked?'1':''; this.form.submit();"
                       class="rounded border-slate-300 text-red-500">
                <span class="font-semibold text-red-700">Solo urgentes</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer text-xs">
                <input type="checkbox" <?= $comprar === '1' ? 'checked' : '' ?>
                       onchange="document.getElementById('filtro-comprar').value=this.checked?'1':''; this.form.submit();"
                       class="rounded border-slate-300 text-indigo-500">
                <span class="font-semibold text-indigo-700">Solo por comprar</span>
            </label>
        </div>
    </div>

    <div class="flex justify-end gap-2 mt-3">
        <a href="index.php?modulo=materiales"
           class="px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-lg transition">
            Limpiar
        </a>
        <button type="submit"
                class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-lg transition">
            <i class="fa-solid fa-magnifying-glass"></i> Filtrar
        </button>
    </div>
</form>

<!-- Acordeón por categoría -->

<!-- Reporte: Materiales para comprar -->
<?php if (in_array($rol_usuario, ["superadmin", "admin"], true)): ?>
<div id="reporte-mat-comprar" class="bg-white rounded-2xl shadow-sm border border-slate-200 mb-5">
    <div class="flex items-center justify-between p-4 cursor-pointer" onclick="toggleReporteMat()">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center">
                <i class="fa-solid fa-cart-shopping"></i>
            </div>
            <div>
                <h3 class="text-base font-black text-slate-900">Materiales para comprar</h3>
                <p class="text-xs text-slate-500 font-semibold">
                    <?= $total_comprar ?> material<?= $total_comprar === 1 ? "" : "es" ?> (agotados, urgentes o marcados)
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2" onclick="event.stopPropagation()">
            <button onclick="imprimirReporteMat()" class="px-3 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold rounded-xl text-xs transition shadow-sm flex items-center gap-2">
                <i class="fa-solid fa-print"></i> Imprimir
            </button>
            <i class="fa-solid fa-chevron-down text-slate-400 text-sm transition-transform" id="chevron-mat"></i>
        </div>
    </div>

    <div id="reporte-mat-body" class="hidden border-t border-slate-100 p-4">
        <?php if ($total_comprar > 0): ?>
        <div class="overflow-x-auto">
            <table class="text-left text-sm">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 text-xs uppercase">
                        <th class="p-2 w-10 text-center font-bold">#</th>
                        <th class="p-2 font-bold">Material</th>
                        <th class="p-2 font-bold">Categoría</th>
                        <th class="p-2 text-center font-bold w-24">Estado</th>
                        <th class="p-2 text-center font-bold w-20">Cant.</th>
                        <th class="p-2 text-center font-bold w-20">Unidad</th>
                        <th class="p-2 text-right font-bold w-24">Últ. precio</th>
                        <th class="p-2 text-center font-bold w-20">Urgente</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php $i = 1; foreach ($materiales_comprar as $m):
                        $nivel = $m["nivel_stock"];
                        if ($nivel === "agotado") { $cls = "bg-red-100 text-red-700"; }
                        elseif ($nivel === "critico") { $cls = "bg-orange-100 text-orange-700"; }
                        elseif ($nivel === "medio") { $cls = "bg-amber-100 text-amber-700"; }
                        else { $cls = "bg-emerald-100 text-emerald-700"; }
                        $cant = $m["cantidad_estimada"] !== null ? number_format((float)$m["cantidad_estimada"], 2, ".", ",") : "—";
                        $precio = !empty($m["precio_ultimo"]) ? "$" . number_format((float)$m["precio_ultimo"], 2, ".", ",") : "—";
                        $urg = ((int)$m["urgente"] === 1);
                    ?>
                        <tr class="hover:bg-slate-50 align-middle">
                            <td class="p-2 text-center text-slate-400 font-medium"><?= $i++ ?></td>
                            <td class="p-2 font-bold text-slate-800 text-xs"><?= htmlspecialchars($m["nombre_material"]) ?></td>
                            <td class="p-2 text-xs text-slate-600"><?= htmlspecialchars($m["categoria"] ?? "—") ?></td>
                            <td class="p-2 text-center"><span class="inline-block px-3 py-1 rounded-full text-xs font-black <?= $cls ?>"><?= ucfirst($nivel) ?></span></td>
                            <td class="p-2 text-center text-xs text-slate-700"><?= $cant ?></td>
                            <td class="p-2 text-center text-xs text-slate-500"><?= htmlspecialchars($m["unidad"] ?? "—") ?></td>
                            <td class="p-2 text-right text-xs text-slate-700"><?= $precio ?></td>
                            <td class="p-2 text-center text-xs"><?= $urg ? "<span class=\"text-red-600 font-bold\">⚠️ Sí</span>" : "<span class=\"text-slate-300\">—</span>" ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <div class="p-6 text-center text-slate-500 font-bold bg-slate-50 rounded-xl">
                <i class="fa-solid fa-circle-check text-emerald-500 text-2xl mb-2"></i>
                <p class="text-sm">¡Excelente! No hay materiales para comprar.</p>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<script>
function toggleReporteMat() {
    var body = document.getElementById("reporte-mat-body");
    var chevron = document.getElementById("chevron-mat");
    if (!body) return;
    var abierto = !body.classList.contains("hidden");
    if (abierto) {
        body.classList.add("hidden");
        if (chevron) chevron.style.transform = "rotate(0deg)";
    } else {
        body.classList.remove("hidden");
        if (chevron) chevron.style.transform = "rotate(180deg)";
    }
}
function imprimirReporteMat() {
    window.open("reporte_materiales_print.php", "_blank", "width=1100,height=700");
}
</script>

<?php if (!empty($grupos)): ?>

    <div id="acordeon-materiales" class="space-y-3 mb-6">
        <?php foreach ($grupos as $cat_key => $g):
            $catId   = intval($g['categoria_id']);
            $catCol  = $CAT_COLORES[$catId] ?? $catDefault;
            $slugCat = 'cat-' . $catId;
            $hayCrit = ($g['criticos'] > 0);
            $hayUrg  = ($g['urgentes'] > 0);
            // Si hay filtros activos, abrir automáticamente
            $abrir   = $hay_filtros ? 'true' : 'false';
        ?>
            <div class="acordeon-grupo bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden"
                 data-cat="<?= $catId ?>"
                 data-cat-slug="<?= $slugCat ?>">

                <!-- Header del grupo -->
                <button type="button"
                        onclick="toggleGrupo('<?= $slugCat ?>', this)"
                        class="acordeon-header w-full flex items-center justify-between gap-3 px-5 py-4 hover:bg-slate-50 transition text-left">
                    <div class="flex items-center gap-3 min-w-0 flex-1">
                        <span class="acordeon-chevron w-6 h-6 flex items-center justify-center rounded-lg <?= $catCol['bg_soft'] ?> <?= $catCol['text'] ?> transition-transform">
                            <i class="fa-solid fa-chevron-right text-xs"></i>
                        </span>
                        <div class="min-w-0">
                            <div class="font-black text-slate-900 text-sm flex items-center gap-2">
                                <span class="w-2.5 h-2.5 rounded-full <?= $catCol['bg'] ?>"></span>
                                <?= htmlspecialchars($g['categoria_nombre']) ?>
                            </div>
                            <div class="text-[11px] text-slate-500 font-semibold mt-0.5">
                                <?= count($g['materiales']) ?> color<?= count($g['materiales']) === 1 ? '' : 'es' ?>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <?php if ($hayCrit): ?>
                            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-orange-100 text-orange-700 text-[10px] font-bold">
                                <i class="fa-solid fa-triangle-exclamation"></i>
                                <?= $g['criticos'] ?>
                            </span>
                        <?php endif; ?>
                        <?php if ($hayUrg): ?>
                            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-red-100 text-red-700 text-[10px] font-bold">
                                <i class="fa-solid fa-fire"></i>
                                <?= $g['urgentes'] ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </button>

                <!-- Contenido del grupo -->
                <div class="acordeon-body hidden border-t border-slate-100 bg-white">

                    <!-- VISTA TABLA COMPACTA -->
                    <div class="vista-mat-tabla overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                                    <th class="py-2.5 px-4">Material</th>
                                    <th class="py-2.5 px-2 text-center w-24">Óptimo</th>
                                    <th class="py-2.5 px-2 text-center w-24">Medio</th>
                                    <th class="py-2.5 px-2 text-center w-24">Agotado</th>
                                    <th class="py-2.5 px-2 text-center w-32">Compra Urgente</th>
                                    <th class="py-2.5 px-4 text-right w-32">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-sm">
                                <?php foreach ($g['materiales'] as $m):
                                    $niv_key = $m['nivel_stock'] ?? 'optimo';
                                    $sw      = pb_color_swatch($m['nombre_material']);
                                    $es_urg  = ((int)$m['urgente'] === 1);
                                    $es_alerta = ($es_urg || $niv_key === 'agotado' || $niv_key === 'critico');
                                ?>
                                    <tr class="material-tarjeta hover:bg-slate-50/80 transition <?= $es_alerta ? 'bg-red-50/25' : '' ?>"
                                        style="<?= $es_alerta ? 'box-shadow: inset 3px 0 0 #ef4444;' : '' ?>"
                                        data-id="<?= intval($m['id']) ?>"
                                        data-nivel="<?= htmlspecialchars($niv_key) ?>"
                                        data-urgente="<?= $es_urg ? '1' : '0' ?>"
                                        data-material='<?= htmlspecialchars(json_encode($m, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>'>
                                        <td class="py-2.5 px-4">
                                            <div class="flex items-center gap-2.5">
                                                <?php if ($sw): ?>
                                                    <span style="width:14px;height:14px;border-radius:9999px;background:<?= $sw ?>;border:1px solid rgba(15,23,42,0.2);flex-shrink:0;display:inline-block;"></span>
                                                <?php endif; ?>
                                                <span class="font-bold text-slate-800"><?= htmlspecialchars($m['nombre_material']) ?></span>
                                            </div>
                                        </td>
                                        <?php
                                        $cols_estado = [
                                            'optimo'  => ['titulo' => 'Óptimo',  'activo' => 'bg-emerald-500 text-white border-emerald-500 shadow-sm', 'inactivo' => 'bg-white text-transparent border-slate-200 hover:border-emerald-400 hover:bg-emerald-50'],
                                            'medio'   => ['titulo' => 'Medio',   'activo' => 'bg-amber-500 text-white border-amber-500 shadow-sm',     'inactivo' => 'bg-white text-transparent border-slate-200 hover:border-amber-400 hover:bg-amber-50'],
                                            'agotado' => ['titulo' => 'Agotado', 'activo' => 'bg-red-500 text-white border-red-500 shadow-sm',         'inactivo' => 'bg-white text-transparent border-slate-200 hover:border-red-400 hover:bg-red-50'],
                                        ];
                                        foreach ($cols_estado as $ek => $ec):
                                            $seleccionado = ($niv_key === $ek) || ($ek === 'agotado' && $niv_key === 'critico');
                                        ?>
                                        <td class="py-2.5 px-2 text-center">
                                            <button type="button"
                                                    data-estado-btn="<?= $ek ?>"
                                                    onclick="cambiarNivelInline(this, <?= intval($m['id']) ?>, '<?= $ek ?>', '<?= htmlspecialchars(addslashes($m['nombre_material'])) ?>')"
                                                    class="inline-flex items-center justify-center w-7 h-7 rounded-full border-2 text-xs font-bold transition cursor-pointer <?= $seleccionado ? $ec['activo'] : $ec['inactivo'] ?>"
                                                    title="Marcar como <?= $ec['titulo'] ?>">
                                                <i class="fa-solid fa-check"></i>
                                            </button>
                                        </td>
                                        <?php endforeach; ?>
                                        <td class="py-2.5 px-2 text-center">
                                            <button type="button"
                                                    data-urgente-btn="1"
                                                    onclick="toggleUrgenteInline(this, <?= intval($m['id']) ?>, '<?= htmlspecialchars(addslashes($m['nombre_material'])) ?>')"
                                                    class="inline-flex items-center justify-center gap-1 min-w-[58px] px-2.5 py-1 rounded-full text-xs font-bold border transition cursor-pointer <?= $es_urg ? 'bg-red-500 text-white border-red-500 shadow-sm hover:bg-red-600' : 'bg-white text-slate-500 border-slate-200 hover:border-red-300 hover:text-red-600' ?>"
                                                    title="Alternar compra urgente">
                                                <?= $es_urg ? '<i class="fa-solid fa-check text-[10px]"></i> Sí' : 'No' ?>
                                            </button>
                                        </td>
                                        <td class="py-2.5 px-4 text-right whitespace-nowrap">
                                            <div class="inline-flex items-center gap-1.5">
                                                <button type="button"
                                                        onclick="abrirModalCompra(<?= intval($m['id']) ?>, '<?= htmlspecialchars(addslashes($m['nombre_material'])) ?>', '<?= htmlspecialchars($m['unidad'] ?? 'pieza') ?>', <?= $m['precio_ultimo'] ?? 'null' ?>, <?= intval($m['categoria_id']) ?>)"
                                                        class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-600 hover:text-emerald-700 text-xs transition cursor-pointer"
                                                        title="Registrar compra">
                                                    <i class="fa-solid fa-money-bill-wave"></i>
                                                </button>
                                                <button type="button"
                                                        onclick="abrirEditarMaterial(this.closest('tr'))"
                                                        class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-blue-100 text-slate-500 hover:text-blue-600 text-xs transition cursor-pointer"
                                                        title="Editar material">
                                                    <i class="fa-solid fa-pen"></i>
                                                </button>
                                                <button type="button"
                                                        onclick="confirmarEliminarMaterial(<?= intval($m['id']) ?>, '<?= htmlspecialchars(addslashes($m['nombre_material'])) ?>')"
                                                        class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-red-100 text-slate-400 hover:text-red-600 text-xs transition cursor-pointer"
                                                        title="Eliminar material">
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- VISTA TARJETAS MEJORADA -->
                    <div class="vista-mat-tarjetas hidden bg-slate-50/50 p-4">
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-2.5">
                            <?php foreach ($g['materiales'] as $m):
                                $niv = $NIVELES[$m['nivel_stock']] ?? $NIVELES['optimo'];
                                $sw  = pb_color_swatch($m['nombre_material']);
                            ?>
                                <div class="material-tarjeta bg-white rounded-xl border <?= (int)$m['urgente'] === 1 ? 'border-red-300' : 'border-slate-200' ?> hover:border-pink-300 hover:shadow-sm transition cursor-pointer flex flex-col justify-between relative"
                                     data-material='<?= htmlspecialchars(json_encode($m, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>'
                                     onclick="abrirEditarMaterial(this)">
                                    <div class="p-3">
                                        <div class="flex items-center gap-2 mb-2">
                                            <?php if ($sw): ?>
                                                <span style="width:12px;height:12px;border-radius:9999px;background:<?= $sw ?>;border:1px solid rgba(15,23,42,0.2);flex-shrink:0;"></span>
                                            <?php endif; ?>
                                            <div class="font-bold text-slate-800 text-xs leading-tight truncate"><?= htmlspecialchars($m['nombre_material']) ?></div>
                                        </div>
                                        <div class="flex items-center justify-between gap-1 mb-1.5">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold <?= $niv['bg'] ?> <?= $niv['text'] ?> border <?= $niv['border'] ?>">
                                                <span class="w-1.5 h-1.5 rounded-full <?= $niv['dot'] ?>"></span>
                                                <?= $niv['label'] ?>
                                            </span>
                                            <span class="text-xs font-extrabold text-slate-800">
                                                <?= $m['cantidad_estimada'] !== null ? number_format((float)$m['cantidad_estimada'], 0, '.', ',') . ' ' . htmlspecialchars($m['unidad'] ?? 'pza') : '—' ?>
                                            </span>
                                        </div>
                                        <div class="text-[11px] text-slate-500 font-medium">
                                            <?= !empty($m['precio_ultimo']) ? 'Último: $' . number_format((float)$m['precio_ultimo'], 2) . '/' . htmlspecialchars($m['unidad'] ?? 'pieza') : 'Sin compra registrada' ?>
                                        </div>
                                    </div>
                                    <div class="px-3 py-2 border-t border-slate-100 flex items-center justify-between gap-1">
                                        <button type="button" onclick="event.stopPropagation(); toggleMaterial(<?= intval($m['id']) ?>, 'urgente', <?= (int)$m['urgente'] ?>)" class="flex-1 py-1 rounded-md text-[10px] font-bold transition <?= (int)$m['urgente'] === 1 ? 'bg-red-100 text-red-700' : 'bg-slate-50 hover:bg-red-50 text-slate-400 hover:text-red-600' ?>" title="Urgente"><i class="fa-solid fa-fire"></i></button>
                                        <button type="button" onclick="event.stopPropagation(); toggleMaterial(<?= intval($m['id']) ?>, 'comprar', <?= (int)$m['comprar'] ?>)" class="flex-1 py-1 rounded-md text-[10px] font-bold transition <?= (int)$m['comprar'] === 1 ? 'bg-indigo-100 text-indigo-700' : 'bg-slate-50 hover:bg-indigo-50 text-slate-400 hover:text-indigo-600' ?>" title="Por comprar"><i class="fa-solid fa-cart-shopping"></i></button>
                                        <button type="button" onclick="event.stopPropagation(); abrirModalCompra(<?= intval($m['id']) ?>, '<?= htmlspecialchars(addslashes($m['nombre_material'])) ?>', '<?= htmlspecialchars($m['unidad'] ?? 'pieza') ?>', <?= $m['precio_ultimo'] ?? 'null' ?>, <?= intval($m['categoria_id']) ?>)" class="w-7 h-6 inline-flex items-center justify-center rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-600 text-[10px] transition" title="Registrar compra"><i class="fa-solid fa-money-bill-wave"></i></button>
                                        <button type="button" onclick="event.stopPropagation(); confirmarEliminarMaterial(<?= intval($m['id']) ?>, '<?= htmlspecialchars(addslashes($m['nombre_material'])) ?>')" class="w-7 h-6 inline-flex items-center justify-center rounded-md bg-slate-50 hover:bg-red-100 text-slate-400 hover:text-red-600 text-[10px] transition" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                </div>
            </div>
        <?php endforeach; ?>
    </div>

<?php else: ?>
    <div class="bg-white p-12 rounded-2xl shadow-sm border border-slate-200 text-center max-w-2xl mx-auto">
        <div class="w-20 h-20 bg-slate-100 text-slate-400 rounded-full flex items-center justify-center text-3xl mx-auto mb-4">
            <i class="fa-solid fa-cubes-stacked"></i>
        </div>
        <h2 class="text-xl font-bold text-slate-800 mb-2">Sin materiales</h2>
        <p class="text-sm text-slate-500 mb-6">No hay materiales que coincidan con los filtros aplicados.</p>
        <a href="index.php?modulo=materiales" class="inline-flex items-center gap-2 px-5 py-3 bg-pink-600 hover:bg-pink-700 text-white font-bold text-sm rounded-xl transition shadow-sm">
            <i class="fa-solid fa-rotate-left"></i> Limpiar filtros
        </a>
    </div>
<?php endif; ?>

<!-- Drawer: Nuevo/Editar material -->
<div id="modal-material" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalMaterial()"></div>
    <div class="absolute right-0 top-0 h-full w-full max-w-md bg-white shadow-2xl flex flex-col">
        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 id="mat-modal-titulo" class="font-black text-slate-900 text-base">Nuevo material</h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Nombre y categoría son obligatorios</p>
            </div>
            <button onclick="cerrarModalMaterial()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" action="../guardar_material.php" class="flex flex-col flex-1 min-h-0" id="form-material">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="volver" value="admin_v2">
            <input type="hidden" name="guardar_material" value="1">
            <input type="hidden" name="id" id="mat-id" value="">

            <div class="flex-1 overflow-y-auto p-5 space-y-4 text-sm">

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Nombre del material *</label>
                    <input type="text" name="nombre_material" id="mat-nombre" required
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Categoría *</label>
                    <select name="categoria_id" id="mat-categoria" required
                            class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        <option value="">-- Selecciona una categoría --</option>
                        <?php foreach ($cats_list as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Nivel de stock *</label>
                    <div class="grid grid-cols-2 gap-2">
                        <?php foreach ($NIVELES as $key => $info): ?>
                            <label class="cursor-pointer">
                                <input type="radio" name="nivel_stock" value="<?= $key ?>" class="peer sr-only" <?= $key === 'optimo' ? 'checked' : '' ?>>
                                <div class="px-3 py-2 rounded-xl border-2 border-slate-200 peer-checked:border-pink-500 peer-checked:bg-pink-50 transition text-center">
                                    <span class="w-2 h-2 rounded-full <?= $info['dot'] ?> inline-block mr-1"></span>
                                    <span class="text-xs font-bold <?= $info['text'] ?>"><?= $info['label'] ?></span>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">
                        Cantidad estimada
                        <span class="text-slate-400 font-normal">(opcional)</span>
                    </label>
                    <div class="flex gap-2">
                        <input type="number" step="1" min="0" name="cantidad_estimada" id="mat-cantidad"
                               placeholder="Ej. 15"
                               class="flex-1 border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        <select name="unidad" id="mat-unidad"
                                class="w-32 border border-slate-200 rounded-xl px-3 py-2 bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                            <option value="pieza">pieza</option>
                            <option value="metro">metro</option>
                            <option value="kilo">kilo</option>
                            <option value="rollo">rollo</option>
                            <option value="litro">litro</option>
                            <option value="paquete">paquete</option>
                            <option value="bulto">bulto</option>
                            <option value="cubeta">cubeta</option>
                            <option value="galon">galón</option>
                            <option value="carrete">carrete</option>
                            <option value="otro">otro</option>
                        </select>
                    </div>
                    <div class="text-[10px] text-slate-400 mt-1 italic">
                        Se suma automáticamente al registrar compras. Edita si haces inventario físico.
                    </div>
                </div>

                <div class="space-y-2 border border-slate-200 rounded-xl p-3 bg-slate-50">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="urgente" id="mat-urgente" value="1"
                               class="rounded border-slate-300 text-red-500 w-4 h-4">
                        <span class="font-bold text-xs text-red-700"><i class="fa-solid fa-fire"></i> Marcar como urgente</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="comprar" id="mat-comprar" value="1"
                               class="rounded border-slate-300 text-indigo-500 w-4 h-4">
                        <span class="font-bold text-xs text-indigo-700"><i class="fa-solid fa-cart-shopping"></i> Agregar a lista de compras</span>
                    </label>
                </div>

            </div>

            <div class="border-t border-slate-200 p-4 shrink-0 bg-slate-50 flex gap-2">
                <button type="button" onclick="cerrarModalMaterial()"
                        class="px-5 py-3 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">
                    Cancelar
                </button>
                <button type="submit"
                        class="flex-1 py-3 bg-gradient-to-r from-pink-600 to-purple-600 hover:from-pink-700 hover:to-purple-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                    <i class="fa-solid fa-floppy-disk"></i>
                    Guardar material
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Registrar compra de material -->
<div id="modal-compra" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalCompra()"></div>
    <div class="absolute right-0 top-0 h-full w-full max-w-md bg-white shadow-2xl flex flex-col">
        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 class="font-black text-slate-900 text-base">Registrar compra</h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Control de gastos de materiales</p>
            </div>
            <button onclick="cerrarModalCompra()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form id="form-compra" class="flex flex-col flex-1 min-h-0" onsubmit="return guardarCompra(event)">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="material_id" id="compra-material-id" value="">

            <div class="flex-1 overflow-y-auto p-5 space-y-4 text-sm">

                <!-- Material (solo lectura) -->
                <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-3">
                    <div class="text-[10px] font-extrabold text-emerald-700 uppercase tracking-wider mb-1">Material</div>
                    <div class="font-black text-slate-900 text-base" id="compra-material-nombre">—</div>
                </div>

                <!-- Fecha -->
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Fecha de compra</label>
                    <input type="date" name="fecha_compra" id="compra-fecha" required
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <!-- Cantidad + Unidad -->
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Cantidad *</label>
                    <div class="flex gap-2">
                        <input type="number" step="0.01" min="0.01" name="cantidad" id="compra-cantidad" required
                               placeholder="Ej. 5"
                               oninput="actualizarSubtotalCompra()"
                               class="flex-1 border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        <select name="unidad" id="compra-unidad"
                                class="w-32 border border-slate-200 rounded-xl px-3 py-2 bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                            <option value="pieza">pieza</option>
                            <option value="metro">metro</option>
                            <option value="kilo">kilo</option>
                            <option value="rollo">rollo</option>
                            <option value="litro">litro</option>
                            <option value="paquete">paquete</option>
                            <option value="bulto">bulto</option>
                            <option value="cubeta">cubeta</option>
                            <option value="galon">galón</option>
                            <option value="carrete">carrete</option>
                            <option value="otro">otro</option>
                        </select>
                    </div>
                </div>

                <!-- Precio unitario -->
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Precio por unidad *</label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm">$</span>
                        <input type="number" step="0.01" min="0" name="precio_unitario" id="compra-precio" required
                               placeholder="0.00"
                               oninput="actualizarSubtotalCompra()"
                               class="w-full border border-slate-200 rounded-xl pl-7 pr-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                </div>

                <!-- Proveedor (dropdown filtrado por categoría) -->
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Proveedor</label>
                    <select name="proveedor_id" id="compra-proveedor"
                            class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        <option value="">-- Sin proveedor --</option>
                    </select>
                    <div class="text-[10px] text-slate-500 mt-1 flex items-center justify-between gap-2">
                        <span id="compra-prov-info">Mostrando proveedores de esta categoría</span>
                        <a href="index.php?modulo=configuracion&seccion=proveedores" target="_blank"
                           class="text-pink-600 hover:underline font-bold whitespace-nowrap">
                            <i class="fa-solid fa-plus"></i> Nuevo
                        </a>
                    </div>
                </div>

                <!-- Documento (opcional) -->
                <div class="border border-slate-200 rounded-xl p-3 bg-slate-50 space-y-3">
                    <div class="flex items-center justify-between">
                        <div class="text-[10px] font-extrabold text-slate-500 uppercase tracking-wider">
                            Documento (opcional)
                        </div>
                        <label class="flex items-center gap-1.5 cursor-pointer">
                            <input type="checkbox" id="compra-tiene-doc" onchange="toggleSeccionDocumento()"
                                   class="rounded border-slate-300 text-pink-500 w-3.5 h-3.5">
                            <span class="text-[10px] font-bold text-slate-600">Agregar</span>
                        </label>
                    </div>

                    <div id="compra-doc-seccion" class="hidden space-y-3">
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">Tipo de documento</label>
                            <select name="tipo_documento" id="compra-tipo-doc"
                                    class="w-full border border-slate-200 rounded-lg px-2 py-1.5 text-xs bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                                <option value="ninguno">Ninguno</option>
                                <option value="factura">Factura</option>
                                <option value="remision">Remisión</option>
                                <option value="nota">Nota</option>
                                <option value="ticket">Ticket</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block font-bold text-slate-700 text-[10px] mb-1">Folio</label>
                                <input type="text" name="folio_documento" id="compra-folio-doc" maxlength="50"
                                       placeholder="Ej. A-12345"
                                       class="w-full border border-slate-200 rounded-lg px-2 py-1.5 text-xs focus:ring-2 focus:ring-pink-500 focus:outline-none">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 text-[10px] mb-1">Fecha del doc.</label>
                                <input type="date" name="fecha_documento" id="compra-fecha-doc"
                                       class="w-full border border-slate-200 rounded-lg px-2 py-1.5 text-xs focus:ring-2 focus:ring-pink-500 focus:outline-none">
                            </div>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">Monto del documento</label>
                            <div class="relative">
                                <span class="absolute left-2 top-1/2 -translate-y-1/2 text-slate-400 text-xs">$</span>
                                <input type="number" step="0.01" min="0" name="monto_documento" id="compra-monto-doc"
                                       placeholder="0.00"
                                       class="w-full border border-slate-200 rounded-lg pl-6 pr-2 py-1.5 text-xs focus:ring-2 focus:ring-pink-500 focus:outline-none">
                            </div>
                            <div class="text-[9px] text-slate-400 mt-0.5 italic">
                                Puede diferir del subtotal si hay IVA o descuentos
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Nota -->
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Nota (opcional)</label>
                    <textarea name="nota" id="compra-nota" rows="2"
                              placeholder="Ej. Color más oscuro de lo normal"
                              class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none"></textarea>
                </div>

            </div>

            <!-- Footer: subtotal + submit -->
            <div class="border-t border-slate-200 p-4 shrink-0 bg-slate-50">
                <div class="flex justify-between items-center mb-3">
                    <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Subtotal</span>
                    <span class="text-xl md:text-2xl font-black text-emerald-600 num">$<span id="compra-subtotal">0.00</span></span>
                </div>
                <div class="flex gap-2">
                    <button type="button" onclick="cerrarModalCompra()"
                            class="px-5 py-3 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">
                        Cancelar
                    </button>
                    <button type="submit" id="compra-submit"
                            class="flex-1 py-3 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                        <i class="fa-solid fa-money-bill-wave"></i>
                        Registrar compra
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
<script>
    const LS_KEY = 'mat_acordeon_abiertos_v1';

    // ─── Acordeón ──────────────────────────────────────────
    function getAbiertos() {
        try {
            const raw = localStorage.getItem(LS_KEY);
            return raw ? JSON.parse(raw) : [];
        } catch(e) { return []; }
    }
    function setAbiertos(arr) {
        try { localStorage.setItem(LS_KEY, JSON.stringify(arr)); } catch(e) {}
    }

    function toggleGrupo(slug, btn) {
        const grupo = btn.closest('.acordeon-grupo');
        const body = grupo.querySelector('.acordeon-body');
        const chevron = grupo.querySelector('.acordeon-chevron');
        const abierto = !body.classList.contains('hidden');

        if (abierto) {
            body.classList.add('hidden');
            chevron.style.transform = '';
            let abiertos = getAbiertos().filter(s => s !== slug);
            setAbiertos(abiertos);
        } else {
            body.classList.remove('hidden');
            chevron.style.transform = 'rotate(90deg)';
            let abiertos = getAbiertos();
            if (!abiertos.includes(slug)) abiertos.push(slug);
            setAbiertos(abiertos);
        }
    }

    function expandirTodo() {
        document.querySelectorAll('.acordeon-grupo').forEach(g => {
            const body = g.querySelector('.acordeon-body');
            const chevron = g.querySelector('.acordeon-chevron');
            body.classList.remove('hidden');
            chevron.style.transform = 'rotate(90deg)';
        });
        const slugs = Array.from(document.querySelectorAll('.acordeon-grupo')).map(g => g.dataset.catSlug);
        setAbiertos(slugs);
    }

    function colapsarTodo() {
        document.querySelectorAll('.acordeon-grupo').forEach(g => {
            const body = g.querySelector('.acordeon-body');
            const chevron = g.querySelector('.acordeon-chevron');
            body.classList.add('hidden');
            chevron.style.transform = '';
        });
        setAbiertos([]);
    }

    // Al cargar: aplicar estado de localStorage (a menos que haya filtros activos)
    (function initAcordeon() {
        const hayFiltros = <?= $hay_filtros ? 'true' : 'false' ?>;
        const abiertos = hayFiltros ? null : getAbiertos();

        document.querySelectorAll('.acordeon-grupo').forEach(g => {
            const slug = g.dataset.catSlug;
            const body = g.querySelector('.acordeon-body');
            const chevron = g.querySelector('.acordeon-chevron');

            const debeAbrir = hayFiltros ? true : (abiertos && abiertos.includes(slug));
            if (debeAbrir) {
                body.classList.remove('hidden');
                chevron.style.transform = 'rotate(90deg)';
            } else {
                body.classList.add('hidden');
                chevron.style.transform = '';
            }
        });
    })();

    // ─── Modal ─────────────────────────────────────────────
    function abrirModalMaterial() {
        document.getElementById('mat-modal-titulo').textContent = 'Nuevo material';
        document.getElementById('mat-id').value = '';
        document.getElementById('mat-nombre').value = '';
        document.getElementById('mat-categoria').value = '';
        document.querySelector('input[name="nivel_stock"][value="optimo"]').checked = true;
        document.getElementById('mat-cantidad').value = '';
        document.getElementById('mat-unidad').value = 'pieza';
        document.getElementById('mat-urgente').checked = false;
        document.getElementById('mat-comprar').checked = false;
        document.getElementById('modal-material').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('mat-nombre').focus(), 100);
    }

    function abrirEditarMaterial(tarjeta) {
        const data = JSON.parse(tarjeta.dataset.material);
        document.getElementById('mat-modal-titulo').textContent = 'Editar material';
        document.getElementById('mat-id').value = data.id || '';
        document.getElementById('mat-nombre').value = data.nombre_material || '';
        document.getElementById('mat-categoria').value = data.categoria_id || '';

        const radio = document.querySelector('input[name="nivel_stock"][value="' + (data.nivel_stock || 'optimo') + '"]');
        if (radio) radio.checked = true;

        // Cantidad estimada + unidad
        const cantEst = parseFloat(data.cantidad_estimada);
        document.getElementById('mat-cantidad').value = (!isNaN(cantEst) && cantEst > 0) ? Math.round(cantEst) : '';
        document.getElementById('mat-unidad').value = data.unidad || 'pieza';

        document.getElementById('mat-urgente').checked = (parseInt(data.urgente) === 1);
        document.getElementById('mat-comprar').checked = (parseInt(data.comprar) === 1);

        document.getElementById('modal-material').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('mat-nombre').focus(), 100);
    }

    function cerrarModalMaterial() {
        document.getElementById('modal-material').classList.add('hidden');
        document.body.style.overflow = '';
    }

    // ─── Eliminar material ──────────────────────────────────────
    function confirmarEliminarMaterial(id, nombre) {
        if (!confirm('¿Eliminar el material "' + nombre + '"?\n\nSe ocultará de la lista pero las compras históricas se conservan.')) return;
        var fd = new FormData();
        fd.append('csrf_token', '<?= $csrf_token ?>');
        fd.append('id', id);
        fetch('eliminar_material.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    alert('Material eliminado.' + (data.compras_historicas > 0 ? '\n\nSe conservan ' + data.compras_historicas + ' compras históricas.' : ''));
                    location.reload();
                } else {
                    alert('Error: ' + (data.error || 'desconocido'));
                }
            })
            .catch(() => alert('Error de conexión'));
    }

    // ─── Toggle urgente/comprar vía AJAX ───────────────────
    function toggleMaterial(id, campo, valorActual) {
        const nuevoValor = valorActual === 1 ? 0 : 1;
        const fd = new FormData();
        fd.append('csrf_token', '<?= $csrf_token ?>');
        fd.append('id', id);
        fd.append('campo', campo);
        fd.append('valor', nuevoValor);

        fetch('toggle_material.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    recargarManteniendoEstado();
                } else {
                    alert('Error: ' + (data.error || 'desconocido'));
                }
            })
            .catch(() => alert('Error de red'));
    }

    // ─── Datos de proveedores (inyectados desde PHP) ───────
    const PROVEEDORES = <?= json_encode(array_map(function($p) {
        return [
            "id" => intval($p["id"]),
            "nombre" => $p["nombre"],
            "sirve_todas" => intval($p["sirve_todas"]),
            "categorias_ids" => array_filter(array_map("intval", explode(",", $p["categorias_ids"] ?? ""))),
        ];
    }, $proveedores_all), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;

    // ─── Modal Compra ──────────────────────────────────────
    function abrirModalCompra(id, nombre, unidad, precioUltimo, categoriaId) {
        document.getElementById('compra-material-id').value = id;
        document.getElementById('compra-material-nombre').textContent = nombre;
        document.getElementById('compra-fecha').value = new Date().toISOString().split('T')[0];
        document.getElementById('compra-cantidad').value = '';
        document.getElementById('compra-unidad').value = unidad || 'pieza';
        document.getElementById('compra-precio').value = precioUltimo || '';
        document.getElementById('compra-nota').value = '';
        document.getElementById('compra-subtotal').textContent = '0.00';

        // Reset documento
        document.getElementById('compra-tiene-doc').checked = false;
        document.getElementById('compra-tipo-doc').value = 'ninguno';
        document.getElementById('compra-folio-doc').value = '';
        document.getElementById('compra-fecha-doc').value = '';
        document.getElementById('compra-monto-doc').value = '';
        toggleSeccionDocumento();

        // Cargar proveedores filtrados por categoría
        cargarProveedoresPorCategoria(categoriaId);

        document.getElementById('modal-compra').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('compra-cantidad').focus(), 100);
    }

    function cargarProveedoresPorCategoria(categoriaId) {
        const select = document.getElementById('compra-proveedor');
        const info = document.getElementById('compra-prov-info');
        select.innerHTML = '<option value="">-- Sin proveedor --</option>';

        const catId = parseInt(categoriaId) || 0;
        let proveedoresFiltrados = PROVEEDORES.filter(p => {
            if (p.sirve_todas === 1) return true;
            return p.categorias_ids.includes(catId);
        });

        // Si no hay ninguno asignado, mostrar todos con aviso
        let mostrarTodos = false;
        if (proveedoresFiltrados.length === 0 && PROVEEDORES.length > 0) {
            proveedoresFiltrados = PROVEEDORES;
            mostrarTodos = true;
        }

        proveedoresFiltrados.forEach(p => {
            const opt = document.createElement('option');
            opt.value = p.id;
            opt.textContent = p.nombre + (p.sirve_todas === 1 ? ' ⭐' : '');
            select.appendChild(opt);
        });

        if (PROVEEDORES.length === 0) {
            info.textContent = 'No hay proveedores registrados';
            info.className = 'text-red-500';
        } else if (mostrarTodos) {
            info.textContent = 'Sin proveedores para esta categoría. Mostrando todos.';
            info.className = 'text-amber-600';
        } else {
            info.textContent = proveedoresFiltrados.length + ' proveedor' + (proveedoresFiltrados.length === 1 ? '' : 'es') + ' para esta categoría';
            info.className = 'text-slate-500';
        }
    }

    function toggleSeccionDocumento() {
        const tiene = document.getElementById('compra-tiene-doc').checked;
        document.getElementById('compra-doc-seccion').classList.toggle('hidden', !tiene);
    }

    function cerrarModalCompra() {
        document.getElementById('modal-compra').classList.add('hidden');
        document.body.style.overflow = '';
    }

    function actualizarSubtotalCompra() {
        const cant = parseFloat(document.getElementById('compra-cantidad').value) || 0;
        const precio = parseFloat(document.getElementById('compra-precio').value) || 0;
        const sub = cant * precio;
        document.getElementById('compra-subtotal').textContent = sub.toFixed(2);

        // Autocompletar monto_documento si está activo y vacío
        const tieneDoc = document.getElementById('compra-tiene-doc').checked;
        const montoDoc = document.getElementById('compra-monto-doc');
        if (tieneDoc && (!montoDoc.value || parseFloat(montoDoc.value) === 0)) {
            montoDoc.value = sub.toFixed(2);
        }
    }

    function guardarCompra(ev) {
        ev.preventDefault();
        const btn = document.getElementById('compra-submit');
        const originalHTML = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Guardando...';

        const fd = new FormData(document.getElementById('form-compra'));

        fetch('registrar_compra.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    recargarManteniendoEstado('exito=compra_registrada&monto=' + data.subtotal);
                } else {
                    alert('Error: ' + (data.error || 'desconocido'));
                    btn.disabled = false;
                    btn.innerHTML = originalHTML;
                }
            })
            .catch(err => {
                alert('Error de red: ' + err.message);
                btn.disabled = false;
                btn.innerHTML = originalHTML;
            });

        return false;
    }

    // Cerrar modal compra con Escape
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') cerrarModalCompra();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') cerrarModalMaterial();
    });
</script>

<script>
(function() {
    var key = 'pb_mat_vista';
    function aplicarVistaMat(modo) {
        document.querySelectorAll('.vista-mat-tabla').forEach(function(el){ el.classList.toggle('hidden', modo !== 'tabla'); });
        document.querySelectorAll('.vista-mat-tarjetas').forEach(function(el){ el.classList.toggle('hidden', modo !== 'tarjetas'); });
        var bT = document.getElementById('btnVistaMatTabla');
        var bC = document.getElementById('btnVistaMatTarjetas');
        if (bT && bC) {
            bT.style.background = modo === 'tabla' ? '#0f172a' : 'transparent';
            bT.style.color      = modo === 'tabla' ? '#ffffff' : '#475569';
            bC.style.background = modo === 'tarjetas' ? '#0f172a' : 'transparent';
            bC.style.color      = modo === 'tarjetas' ? '#ffffff' : '#475569';
        }
        try { localStorage.setItem(key, modo); } catch(e) {}
    }
    window.setVistaMat = aplicarVistaMat;
    var primerAcordeon = document.querySelector('.acordeon-body');
    if (primerAcordeon) {
        var contenedor = primerAcordeon.closest('.space-y-3, .space-y-4') || primerAcordeon.parentElement.parentElement;
        var bar = document.createElement('div');
        bar.style.cssText = 'display:flex;justify-content:flex-end;margin-bottom:10px;';
        bar.innerHTML = '<div style="display:inline-flex;align-items:center;gap:4px;background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:3px;">' +
            '<span style="font-size:11px;font-weight:700;color:#94a3b8;text-transform:uppercase;padding:0 8px;">Vista</span>' +
            '<button type="button" id="btnVistaMatTabla" onclick="setVistaMat(\'tabla\')" style="display:inline-flex;align-items:center;gap:5px;padding:5px 12px;border-radius:7px;font-size:12px;font-weight:700;border:0;cursor:pointer;"><i class="fa-solid fa-list"></i> Tabla</button>' +
            '<button type="button" id="btnVistaMatTarjetas" onclick="setVistaMat(\'tarjetas\')" style="display:inline-flex;align-items:center;gap:5px;padding:5px 12px;border-radius:7px;font-size:12px;font-weight:700;border:0;cursor:pointer;"><i class="fa-solid fa-grip"></i> Tarjetas</button>' +
            '</div>';
        contenedor.parentElement.insertBefore(bar, contenedor);
    }
    var guardado = 'tabla';
    try { guardado = localStorage.getItem(key) || 'tabla'; } catch(e) {}
    aplicarVistaMat(guardado);
})();
</script>
<script>
(function() {
    var CSRF_MAT = '<?= $csrf_token ?>';
    var ESTILOS_ESTADO = {
        optimo:  { on: 'bg-emerald-500 text-white border-emerald-500 shadow-sm', off: 'bg-white text-transparent border-slate-200 hover:border-emerald-400 hover:bg-emerald-50', label: 'Óptimo' },
        medio:   { on: 'bg-amber-500 text-white border-amber-500 shadow-sm',     off: 'bg-white text-transparent border-slate-200 hover:border-amber-400 hover:bg-amber-50',     label: 'Medio' },
        agotado: { on: 'bg-red-500 text-white border-red-500 shadow-sm',         off: 'bg-white text-transparent border-slate-200 hover:border-red-400 hover:bg-red-50',         label: 'Agotado' }
    };

    function mostrarToastMat(msg, esError) {
        var t = document.getElementById('pbMatToast');
        if (!t) {
            t = document.createElement('div');
            t.id = 'pbMatToast';
            t.style.cssText = 'position:fixed;bottom:20px;right:20px;z-index:9999;padding:10px 16px;border-radius:10px;font-size:12px;font-weight:700;color:#fff;box-shadow:0 8px 20px rgba(15,23,42,0.18);transition:opacity 0.2s ease;pointer-events:none;';
            document.body.appendChild(t);
        }
        t.style.background = esError ? '#dc2626' : '#0f172a';
        t.textContent = msg;
        t.style.opacity = '1';
        clearTimeout(t._timer);
        t._timer = setTimeout(function(){ t.style.opacity = '0'; }, 1800);
    }

    function pintarFilaMat(tr, nivel, urgente) {
        tr.dataset.nivel = nivel;
        tr.dataset.urgente = urgente ? '1' : '0';
        var esAlerta = urgente || nivel === 'agotado' || nivel === 'critico';
        tr.style.boxShadow = esAlerta ? 'inset 3px 0 0 #ef4444' : '';
        tr.classList.toggle('bg-red-50/25', esAlerta);

        tr.querySelectorAll('[data-estado-btn]').forEach(function(b) {
            var k = b.getAttribute('data-estado-btn');
            var activo = (nivel === k) || (k === 'agotado' && nivel === 'critico');
            b.className = 'inline-flex items-center justify-center w-7 h-7 rounded-full border-2 text-xs font-bold transition cursor-pointer ' + (activo ? ESTILOS_ESTADO[k].on : ESTILOS_ESTADO[k].off);
        });

        var bu = tr.querySelector('[data-urgente-btn]');
        if (bu) {
            bu.className = 'inline-flex items-center justify-center gap-1 min-w-[58px] px-2.5 py-1 rounded-full text-xs font-bold border transition cursor-pointer ' +
                (urgente ? 'bg-red-500 text-white border-red-500 shadow-sm hover:bg-red-600' : 'bg-white text-slate-500 border-slate-200 hover:border-red-300 hover:text-red-600');
            bu.innerHTML = urgente ? '<i class="fa-solid fa-check text-[10px]"></i> Sí' : 'No';
        }

        try {
            var obj = JSON.parse(tr.getAttribute('data-material') || '{}');
            obj.nivel_stock = nivel;
            obj.urgente = urgente ? 1 : 0;
            tr.setAttribute('data-material', JSON.stringify(obj));
        } catch(e) {}
    }

    window.cambiarNivelInline = function(btn, id, nuevoNivel, nombre) {
        var tr = btn.closest('tr');
        var prevNivel = tr.dataset.nivel || 'optimo';
        var urg = tr.dataset.urgente === '1';
        if (prevNivel === nuevoNivel) return;

        pintarFilaMat(tr, nuevoNivel, urg);
        var fd = new FormData();
        fd.append('csrf_token', CSRF_MAT);
        fd.append('id', id);
        fd.append('campo', 'nivel_stock');
        fd.append('valor', nuevoNivel);

        fetch('toggle_material.php', { method: 'POST', body: fd })
            .then(function(r){ return r.json(); })
            .then(function(data){
                if (data.ok) {
                    mostrarToastMat(nombre + ' → ' + ESTILOS_ESTADO[nuevoNivel].label, false);
                } else {
                    pintarFilaMat(tr, prevNivel, urg);
                    mostrarToastMat('Error: ' + (data.error || 'No se pudo guardar'), true);
                }
            })
            .catch(function(){
                pintarFilaMat(tr, prevNivel, urg);
                mostrarToastMat('Error de conexión', true);
            });
    };

    window.toggleUrgenteInline = function(btn, id, nombre) {
        var tr = btn.closest('tr');
        var nivel = tr.dataset.nivel || 'optimo';
        var prevUrg = tr.dataset.urgente === '1';
        var nuevoUrg = !prevUrg;

        pintarFilaMat(tr, nivel, nuevoUrg);
        var fd = new FormData();
        fd.append('csrf_token', CSRF_MAT);
        fd.append('id', id);
        fd.append('campo', 'urgente');
        fd.append('valor', nuevoUrg ? 1 : 0);

        fetch('toggle_material.php', { method: 'POST', body: fd })
            .then(function(r){ return r.json(); })
            .then(function(data){
                if (data.ok) {
                    mostrarToastMat(nombre + ' → Urgente: ' + (nuevoUrg ? 'Sí' : 'No'), false);
                } else {
                    pintarFilaMat(tr, nivel, prevUrg);
                    mostrarToastMat('Error: ' + (data.error || 'No se pudo guardar'), true);
                }
            })
            .catch(function(){
                pintarFilaMat(tr, nivel, prevUrg);
                mostrarToastMat('Error de conexión', true);
            });
    };
})();
</script>