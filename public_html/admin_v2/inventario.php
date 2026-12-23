<?php
require_once __DIR__ . '/includes/guard.php';
// Módulo Inventario — admin_v2
// Espera: $conexion, $rol_usuario, $nombre_usuario, $modulo definidos por index.php

if (!in_array($rol_usuario, ['superadmin', 'admin', 'inventario'], true)) {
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
        return number_format($v, 2, '.', ',');
    }
}

// ─── Filtros ────────────────────────────────────────────────
$buscar       = trim($_GET['buscar'] ?? '');
$cat_id       = intval($_GET['cat_id'] ?? 0);
$stock_estado = $_GET['stock_estado'] ?? '';
$visible      = $_GET['visible'] ?? '';

// ─── Paginación ─────────────────────────────────────────────
$pagina     = max(1, intval($_GET['pagina'] ?? 1));
$por_pagina = 30;
$offset     = ($pagina - 1) * $por_pagina;

// ─── WHERE dinámico ─────────────────────────────────────────
$where  = ['p.deleted_at IS NULL'];
$params = [];
$types  = '';

if ($buscar !== '') {
    $where[]  = "(p.nombre LIKE ? OR p.codigo_interno LIKE ? OR p.codigo_comercial LIKE ? OR p.codigo_barras LIKE ?)";
    $like     = '%' . $buscar . '%';
    $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
    $types   .= 'ssss';
}
if ($cat_id > 0) {
    $where[]  = "EXISTS (SELECT 1 FROM producto_categoria pc WHERE pc.producto_id = p.id AND pc.categoria_id = ?)";
    $params[] = $cat_id;
    $types   .= 'i';
}
if ($stock_estado === 'sin')          $where[] = "p.cantidad_disponible = 0";
elseif ($stock_estado === 'critico')  $where[] = "p.cantidad_disponible BETWEEN 1 AND 2";
elseif ($stock_estado === 'ok')       $where[] = "p.cantidad_disponible > 2";
elseif ($stock_estado === 'sin_prod') $where[] = "p.cantidad_disponible = 0 AND p.bajo_pedido = 0 AND NOT EXISTS (SELECT 1 FROM produccion_asignaciones pa WHERE pa.producto_id = p.id AND pa.deleted_at IS NULL AND pa.estatus = 'Pendiente')";

if ($visible === '1')       $where[] = "p.visible = 1";
elseif ($visible === '0')   $where[] = "p.visible = 0";

$where_sql = 'WHERE ' . implode(' AND ', $where);

// ─── Total ──────────────────────────────────────────────────
$total_productos = 0;
$sql_total = "SELECT COUNT(*) AS total FROM productos p $where_sql";
if ($params) {
    $stmt = $conexion->prepare($sql_total);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $total_productos = intval($stmt->get_result()->fetch_assoc()['total']);
    $stmt->close();
} else {
    $r = $conexion->query($sql_total);
    $total_productos = $r ? intval($r->fetch_assoc()['total']) : 0;
}

$total_paginas = max(1, (int)ceil($total_productos / $por_pagina));
if ($pagina > $total_paginas) {
    $pagina = $total_paginas;
    $offset = ($pagina - 1) * $por_pagina;
}

// ─── Query principal (con categorías concatenadas) ──────────
$sql = "
    SELECT p.*,
      (SELECT GROUP_CONCAT(c.nombre_categoria SEPARATOR ', ')
       FROM producto_categoria pc
       LEFT JOIN categorias c ON pc.categoria_id = c.id
       WHERE pc.producto_id = p.id) AS categorias_texto,
      (SELECT GROUP_CONCAT(pc.categoria_id SEPARATOR ',')
       FROM producto_categoria pc
       WHERE pc.producto_id = p.id) AS categorias_ids,
      (SELECT COALESCE(SUM(pa.cantidad), 0)
       FROM produccion_asignaciones pa
       WHERE pa.producto_id = p.id AND pa.deleted_at IS NULL AND pa.estatus = 'Pendiente') AS en_produccion,
      (SELECT GROUP_CONCAT(CONCAT(COALESCE(u.nombre, 'Sin asignar'), ': ', pa.cantidad) ORDER BY u.nombre SEPARATOR ', ')
       FROM produccion_asignaciones pa
       LEFT JOIN usuarios u ON pa.usuario_id = u.id
       WHERE pa.producto_id = p.id AND pa.deleted_at IS NULL AND pa.estatus = 'Pendiente') AS en_produccion_detalle
    FROM productos p
    $where_sql
    ORDER BY p.nombre ASC
    LIMIT ? OFFSET ?
";
$params_data   = $params;
$params_data[] = $por_pagina;
$params_data[] = $offset;
$types_data    = $types . 'ii';

$stmt = $conexion->prepare($sql);
$stmt->bind_param($types_data, ...$params_data);
$stmt->execute();
$productos = $stmt->get_result();
$stmt->close();

// ─── KPIs ───────────────────────────────────────────────────
$kpi = ['total' => 0, 'sin' => 0, 'critico' => 0, 'valor' => 0];
$r = $conexion->query("SELECT COUNT(*) AS n FROM productos WHERE deleted_at IS NULL AND cantidad_disponible > 0");
if ($r) $kpi['total'] = intval($r->fetch_assoc()['n']);
$r = $conexion->query("SELECT COUNT(*) AS n FROM productos WHERE deleted_at IS NULL AND cantidad_disponible = 0 AND bajo_pedido = 0");
if ($r) $kpi['sin'] = intval($r->fetch_assoc()['n']);
$r = $conexion->query("SELECT COUNT(*) AS n FROM productos WHERE deleted_at IS NULL AND cantidad_disponible BETWEEN 1 AND 2 AND bajo_pedido = 0");
if ($r) $kpi['critico'] = intval($r->fetch_assoc()['n']);
$r = $conexion->query("SELECT COALESCE(SUM(precio * cantidad_disponible), 0) AS v FROM productos WHERE deleted_at IS NULL");
if ($r) $kpi['valor'] = floatval($r->fetch_assoc()['v']);
$r = $conexion->query("SELECT COALESCE(SUM(cantidad_disponible), 0) AS n FROM productos WHERE deleted_at IS NULL");
if ($r) $kpi['piezas'] = intval($r->fetch_assoc()['n']);

// ─── Comparativos desde snapshots históricos ────────────────
$kpi['sem_ant'] = ['total'=>0, 'sin'=>0, 'critico'=>0, 'valor'=>0];
$kpi['mes_ant'] = ['total'=>0, 'sin'=>0, 'critico'=>0, 'valor'=>0];

$r = $conexion->query("
    SELECT productos_activos AS total, productos_sin_stock AS sin,
           productos_criticos AS critico, piezas_totales AS piezas, valor_inventario AS valor
    FROM inventario_snapshots
    WHERE fecha <= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    ORDER BY fecha DESC LIMIT 1
");
if ($r && $row = $r->fetch_assoc()) $kpi['sem_ant'] = $row;

$r = $conexion->query("
    SELECT productos_activos AS total, productos_sin_stock AS sin,
           productos_criticos AS critico, piezas_totales AS piezas, valor_inventario AS valor
    FROM inventario_snapshots
    WHERE fecha <= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    ORDER BY fecha DESC LIMIT 1
");
if ($r && $row = $r->fetch_assoc()) $kpi['mes_ant'] = $row;

// ─── Categorías ─────────────────────────────────────────────
$cats_list = [];
$r = $conexion->query("SELECT id, nombre_categoria FROM categorias WHERE deleted_at IS NULL ORDER BY nombre_categoria ASC");
if ($r) { while ($c = $r->fetch_assoc()) $cats_list[] = $c; }

// ─── URL helper ─────────────────────────────────────────────
$query_base = array_filter([
    'modulo'       => 'inventario',
    'buscar'       => $buscar,
    'cat_id'       => $cat_id > 0 ? $cat_id : '',
    'stock_estado' => $stock_estado,
    'visible'      => $visible,
], fn($v) => $v !== '' && $v !== null);

$url_pagina = function($n) use ($query_base) {
    $q = $query_base;
    $q['pagina'] = $n;
    return 'index.php?' . http_build_query($q);
};

$exito = $_GET['exito'] ?? '';
$error = $_GET['error'] ?? '';
?>

<?php if ($exito === '1'): ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i>
        <div class="text-sm font-semibold">Modelo guardado correctamente.</div>
    </div>
<?php elseif ($error === 'nombre_vacio'): ?>
    <div class="bg-red-50 border border-red-200 text-red-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-exclamation text-red-600 text-xl"></i>
        <div class="text-sm font-semibold">El nombre del modelo es obligatorio.</div>
    </div>
<?php endif; ?>

<!-- KPIs -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">

    <!-- Disponibles -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-3">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Disponibles</span>
            <i class="fa-solid fa-boxes-stacked text-emerald-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format($kpi['total']) ?></div>
        <div class="text-xs text-slate-500 font-semibold mt-1">modelos activos</div>
        <div class="text-xs text-slate-400 font-semibold mt-0.5"><?= number_format($kpi['piezas']) ?> piezas disponibles</div>
        <div class="mt-4 pt-4 border-t border-slate-100 space-y-3 text-base">
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Modelos</span>
                    <span class="font-black text-slate-800"><?= number_format($kpi['total']) ?></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: <?= $kpi['sem_ant']['total'] > 0 ? number_format($kpi['sem_ant']['total']) : '—' ?></span>
                    <?= renderChip($kpi['total'], $kpi['sem_ant']['total']) ?>
                </div>
            </div>
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Piezas</span>
                    <span class="font-black text-slate-800"><?= number_format($kpi['piezas']) ?></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: <?= ($kpi['sem_ant']['piezas'] ?? 0) > 0 ? number_format($kpi['sem_ant']['piezas']) : '—' ?></span>
                    <?= renderChip($kpi['piezas'], $kpi['sem_ant']['piezas'] ?? 0) ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Stock crítico -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-3">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Stock crítico</span>
            <i class="fa-solid fa-triangle-exclamation text-amber-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format($kpi['critico']) ?></div>
        <div class="text-xs text-slate-500 font-semibold mt-1">quedan 1 o 2</div>
        <div class="mt-4 pt-4 border-t border-slate-100 space-y-3 text-base">
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Semana</span>
                    <span class="font-black text-slate-800"><?= number_format($kpi['critico']) ?></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: <?= $kpi['sem_ant']['critico'] > 0 ? number_format($kpi['sem_ant']['critico']) : '—' ?></span>
                    <?= renderChip($kpi['critico'], $kpi['sem_ant']['critico']) ?>
                </div>
            </div>
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Mes</span>
                    <span class="font-black text-slate-800"><?= number_format($kpi['critico']) ?></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: <?= $kpi['mes_ant']['critico'] > 0 ? number_format($kpi['mes_ant']['critico']) : '—' ?></span>
                    <?= renderChip($kpi['critico'], $kpi['mes_ant']['critico']) ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Sin stock -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-3">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Sin stock</span>
            <i class="fa-solid fa-circle-xmark text-red-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format($kpi['sin']) ?></div>
        <div class="text-xs text-slate-500 font-semibold mt-1">modelos en cero</div>
        <div class="mt-4 pt-4 border-t border-slate-100 space-y-3 text-base">
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Semana</span>
                    <span class="font-black text-slate-800"><?= number_format($kpi['sin']) ?></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: <?= $kpi['sem_ant']['sin'] > 0 ? number_format($kpi['sem_ant']['sin']) : '—' ?></span>
                    <?= renderChip($kpi['sin'], $kpi['sem_ant']['sin']) ?>
                </div>
            </div>
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Mes</span>
                    <span class="font-black text-slate-800"><?= number_format($kpi['sin']) ?></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: <?= $kpi['mes_ant']['sin'] > 0 ? number_format($kpi['mes_ant']['sin']) : '—' ?></span>
                    <?= renderChip($kpi['sin'], $kpi['mes_ant']['sin']) ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Valor inventario -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-3">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Valor inventario</span>
            <i class="fa-solid fa-dollar-sign text-emerald-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num">$<?= formatoMoneda($kpi['valor']) ?></div>
        <div class="text-xs text-slate-500 font-semibold mt-1">valor del stock</div>
        <div class="mt-4 pt-4 border-t border-slate-100 space-y-3 text-base">
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Semana</span>
                    <span class="font-black text-slate-800">$<?= formatoMoneda($kpi['valor']) ?></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: <?= $kpi['sem_ant']['valor'] > 0 ? '$' . formatoMoneda($kpi['sem_ant']['valor']) : '—' ?></span>
                    <?= renderChip($kpi['valor'], $kpi['sem_ant']['valor']) ?>
                </div>
            </div>
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Mes</span>
                    <span class="font-black text-slate-800">$<?= formatoMoneda($kpi['valor']) ?></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: <?= $kpi['mes_ant']['valor'] > 0 ? '$' . formatoMoneda($kpi['mes_ant']['valor']) : '—' ?></span>
                    <?= renderChip($kpi['valor'], $kpi['mes_ant']['valor']) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Encabezado -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
    <div>
        <h2 class="text-xl font-black text-slate-900">Inventario</h2>
        <p class="text-xs text-slate-500 mt-0.5">
            <?= number_format($total_productos) ?> modelo<?= $total_productos === 1 ? '' : 's' ?>
        </p>
    </div>
    <div class="flex gap-2">
        <a href="exportar_inventario_csv.php?<?= htmlspecialchars(http_build_query($query_base)) ?>"
           class="inline-flex items-center justify-center gap-2 px-4 py-3 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-sm rounded-xl shadow-sm transition">
            <i class="fa-solid fa-file-csv text-emerald-600"></i>
            Exportar CSV
        </a>
        <a href="#" onclick="window.open('reporte_abc_print.php?periodo=30&dias_cobertura=15&excluir_pedidos_grandes=1&umbral_fijo=20', '_blank'); return false;" class="inline-flex items-center justify-center gap-2 px-5 py-3 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-sm rounded-xl shadow-sm transition"><i class="fa-solid fa-chart-pie text-pink-600"></i> Análisis ABC</a>
        <button onclick="abrirModalProducto()"
                class="inline-flex items-center justify-center gap-2 px-5 py-3 bg-pink-600 hover:bg-pink-700 text-white font-bold text-sm rounded-xl shadow-sm transition">
            <i class="fa-solid fa-plus"></i>
            Nuevo modelo
        </button>
    </div>
</div>

<!-- Filtros -->
<form method="GET" action="index.php" class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200 mb-5">
    <input type="hidden" name="modulo" value="inventario">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
        <div class="lg:col-span-2">
            <label class="block font-bold text-slate-600 mb-1">Buscar</label>
            <div style="position:relative;width:100%;"><input type="text" name="buscar" value="<?= htmlspecialchars($buscar) ?>"
                   placeholder="Nombre, código interno, comercial o barras..."
                   class="w-full border border-slate-200 rounded-lg px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none" style="padding-right:60px;"><button type="button" class="voice-search-btn" onclick="(function(b){if(!('webkitSpeechRecognition'in window||'SpeechRecognition'in window)){alert('Tu navegador no soporta búsqueda por voz. Usa Chrome, Edge o Safari.');return;}var SR=window.SpeechRecognition||window.webkitSpeechRecognition;var r=new SR();r.lang='es-MX';r.continuous=false;r.interimResults=false;var input=b.parentNode.querySelector('input[name=buscar]');b.style.background='#ef4444';b.style.color='#fff';r.onresult=function(e){var t=e.results[0][0].transcript;input.value=t;input.dispatchEvent(new Event('input'));b.style.background='#e2e8f0';b.style.color='#64748b';var f=input.closest('form');if(f){if(f.requestSubmit)f.requestSubmit();else f.submit();}};r.onerror=function(){b.style.background='#e2e8f0';b.style.color='#64748b';};r.onend=function(){b.style.background='#e2e8f0';b.style.color='#64748b';};r.start();})(this)" title="Buscar por voz" style="position:absolute;right:34px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;">&#127908;</button><button type="button" class="clear-search-btn" onclick="var i=this.parentNode.querySelector('input[name=buscar]');i.value='';this.style.display='none';var f=i.closest('form');if(f){if(f.requestSubmit)f.requestSubmit();else f.submit();}else i.focus();" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:none;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;font-weight:700;">&times;</button><script>(function(){var s=document.currentScript;var b=s.previousElementSibling;var i=b.parentNode.querySelector("input[name=buscar]");function u(){b.style.display=i.value.trim()?'flex':'none';}u();i.addEventListener('input',u);i.addEventListener('change',u);i.addEventListener('keydown',function(e){if(e.key==='Escape'&&i.value.trim()){e.preventDefault();b.click();}});})();</script></div>
        </div>
        <div>
            <label class="block font-bold text-slate-600 mb-1">Categoría</label>
            <select name="cat_id" class="w-full border border-slate-200 rounded-lg px-3 py-2 bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                <option value="">Todas</option>
                <?php foreach ($cats_list as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $cat_id === intval($c['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['nombre_categoria']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block font-bold text-slate-600 mb-1">Stock</label>
            <select name="stock_estado" class="w-full border border-slate-200 rounded-lg px-3 py-2 bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                <option value="" <?= $stock_estado === '' ? 'selected' : '' ?>>Todos</option>
                <option value="ok" <?= $stock_estado === 'ok' ? 'selected' : '' ?>>Con stock (&gt;5)</option>
                <option value="critico" <?= $stock_estado === 'critico' ? 'selected' : '' ?>>Crítico (1-5)</option>
                <option value="sin" <?= $stock_estado === 'sin' ? 'selected' : '' ?>>Sin stock (0)</option>
                <option value="sin_prod" <?= $stock_estado === 'sin_prod' ? 'selected' : '' ?>>Sin stock y sin prod.</option>
            </select>
        </div>
    </div>
    <div class="flex justify-between items-center gap-2 mt-3">
        <div class="text-xs text-slate-500">
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="visible" value="1" <?= $visible === '1' ? 'checked' : '' ?> class="rounded border-slate-300 text-pink-500">
                <span class="font-semibold">Solo visibles en web</span>
            </label>
        </div>
        <div class="flex gap-2">
            <a href="index.php?modulo=inventario"
               class="px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-lg transition">
                Limpiar
            </a>
            <button type="submit"
                    class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-lg transition">
                <i class="fa-solid fa-magnifying-glass"></i> Filtrar
            </button>
        </div>
    </div>
</form>

<!-- Tabla -->
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden mb-5">
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200">
                <tr class="text-left text-[10px] font-extrabold text-slate-500 uppercase tracking-wider">
                    <th class="px-3 py-3 w-12"></th>
                    <th class="px-3 py-3">Modelo</th>
                    <th class="px-3 py-3 hidden md:table-cell">Categorías</th>
                    <th class="px-3 py-3 text-right hidden sm:table-cell">Precio</th>
                    <th class="px-3 py-3 text-center">Stock</th>
                    <th class="px-3 py-3 text-center">En Prod.</th>
                    <th class="px-3 py-3 text-center hidden sm:table-cell">Web</th>
                    <th class="px-3 py-3 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if ($productos && $productos->num_rows > 0): ?>
                    <?php while ($p = $productos->fetch_assoc()):
                        $stock = intval($p['cantidad_disponible']);
                        if ($stock === 0)       $stock_clase = 'bg-red-100 text-red-700';
                        elseif ($stock <= 5)    $stock_clase = 'bg-amber-100 text-amber-700';
                        else                    $stock_clase = 'bg-emerald-100 text-emerald-700';
                        $cats_ids_arr = !empty($p['categorias_ids']) ? explode(',', $p['categorias_ids']) : [];
                    ?>
                        <tr class="hover:bg-slate-50 transition">
                            <td class="px-3 py-2">
                                <?php if (!empty($p['img'])): ?>
                                    <img src="<?= htmlspecialchars($p['img']) ?>"
                                         class="w-10 h-10 object-cover rounded-lg border border-slate-200"
                                         onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                    <div class="w-10 h-10 rounded-lg bg-slate-100 text-slate-400 items-center justify-center hidden">
                                        <i class="fa-solid fa-image text-xs"></i>
                                    </div>
                                <?php else: ?>
                                    <div class="w-10 h-10 rounded-lg bg-slate-100 text-slate-400 flex items-center justify-center">
                                        <i class="fa-solid fa-image text-xs"></i>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-2">
                                <div class="font-bold text-slate-800"><?= htmlspecialchars($p['nombre']) ?></div>
                                <div class="text-[10px] text-slate-400">
                                    <?php if (!empty($p['codigo_interno'])): ?>Int: <?= htmlspecialchars($p['codigo_interno']) ?><?php endif; ?>
                                    <?php if (!empty($p['codigo_barras'])): ?> · Barras: <?= htmlspecialchars($p['codigo_barras']) ?><?php endif; ?>
                                </div>
                            </td>
                            <td class="px-3 py-2 hidden md:table-cell">
                                <?php if (!empty($p['categorias_texto'])): ?>
                                    <span class="text-[11px] text-slate-600"><?= htmlspecialchars($p['categorias_texto']) ?></span>
                                <?php else: ?>
                                    <span class="text-[10px] text-slate-300">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-2 text-right hidden sm:table-cell">
                                <span class="font-extrabold text-slate-800 num">$<?= formatoMoneda($p['precio']) ?></span>
                            </td>
                            <td class="px-3 py-2 text-center">
                                <span class="inline-flex px-2 py-1 rounded-lg text-xs font-black num <?= $stock_clase ?>">
                                    <?= $stock ?>
                                </span>
                                <button type="button" onclick='abrirModalStock(<?= intval($p["id"]) ?>, <?= htmlspecialchars(json_encode($p["nombre"]), ENT_QUOTES) ?>, <?= intval($p["cantidad_disponible"]) ?>)' class="inline-flex w-6 h-6 items-center justify-center rounded-md bg-slate-100 hover:bg-emerald-100 text-slate-500 hover:text-emerald-600 transition ml-1" title="Cambiar stock"><i class="fa-solid fa-pen text-[10px]"></i></button>
                                <button type="button" onclick='toggleBajoPedido(<?= intval($p["id"]) ?>, <?= (int)$p["bajo_pedido"] ?>)' class="inline-flex w-6 h-6 items-center justify-center rounded-md <?= ((int)$p['bajo_pedido'] === 1) ? 'bg-amber-100 text-amber-700 hover:bg-amber-200' : 'bg-slate-100 hover:bg-amber-100 text-slate-500 hover:text-amber-600' ?> transition ml-1" title="<?= ((int)$p['bajo_pedido'] === 1) ? 'Bajo pedido (click para quitar)' : 'Marcar como bajo pedido' ?>"><i class="fa-solid fa-tag text-[10px]"></i></button>
                            </td>
                            <td class="px-3 py-2 text-center">
                                <?php $en_prod = intval($p['en_produccion'] ?? 0); ?>
                                <?php if ($en_prod > 0): ?>
                                    <a href="index.php?modulo=produccion&buscar=<?= urlencode($p['nombre']) ?>"
                                       class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-xs font-black num bg-purple-100 text-purple-700 hover:bg-purple-200 transition"
                                       title="<?= htmlspecialchars('En taller: ' . ($p['en_produccion_detalle'] ?? '')) ?>">
                                        <i class="fa-solid fa-hammer text-[10px]"></i> <?= $en_prod ?>
                                    </a>
                                <?php else: ?>
                                    <span class="text-xs text-slate-300">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-2 text-center hidden sm:table-cell">
                                <?php if ((int)$p['visible'] === 1): ?>
                                    <span class="text-emerald-500" title="Visible en web"><i class="fa-solid fa-circle-check"></i></span>
                                <?php else: ?>
                                    <span class="text-slate-300" title="Oculto"><i class="fa-solid fa-circle-xmark"></i></span>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-2 text-right">
                                <div class="flex justify-end items-center gap-1">
                                    <button type="button"
                                            onclick='editarProducto(<?= json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>)'
                                            class="inline-flex w-8 h-8 items-center justify-center rounded-lg bg-slate-100 hover:bg-blue-100 text-slate-500 hover:text-blue-600 transition"
                                            title="Editar">
                                        <i class="fa-solid fa-pen text-xs"></i>
                                    </button>
                                    <?php if ($rol_usuario === 'superadmin'): ?>
                                        <form method="POST" action="../guardar_producto.php" class="inline"
                                              onsubmit="return confirm('¿Eliminar este modelo? Solo se ocultará (soft delete).');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                            <input type="hidden" name="volver" value="admin_v2">
                                            <input type="hidden" name="eliminar" value="<?= intval($p['id']) ?>">
                                            <button type="submit"
                                                    class="inline-flex w-8 h-8 items-center justify-center rounded-lg bg-slate-100 hover:bg-red-100 text-slate-500 hover:text-red-600 transition"
                                                    title="Eliminar">
                                                <i class="fa-solid fa-trash text-xs"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8" class="px-4 py-12 text-center text-slate-400">
                            <i class="fa-solid fa-inbox text-3xl mb-2 block"></i>
                            No hay modelos que coincidan con los filtros.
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
            Página <?= $pagina ?> de <?= $total_paginas ?>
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

<!-- Drawer: Nuevo/Editar producto -->
<div id="modal-stock" class="hidden fixed inset-0 z-[70]"><div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalStock()"></div><div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none"><div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm pointer-events-auto"><div class="h-14 px-5 border-b border-slate-200 flex items-center justify-between"><div><h3 class="font-black text-slate-900 text-base"><i class="fa-solid fa-pen text-emerald-600"></i> Actualizar stock</h3><p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Edición rápida</p></div><button onclick="cerrarModalStock()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600"><i class="fa-solid fa-xmark"></i></button></div><form class="p-5 space-y-4" onsubmit="return guardarStock(event)"><input type="hidden" id="stock-producto-id"><div class="bg-slate-50 border border-slate-200 rounded-xl p-3 text-xs"><div class="font-bold text-slate-800 text-sm" id="stock-producto-nombre">-</div><div class="text-slate-500 mt-1">Stock actual: <strong id="stock-producto-actual">0</strong> piezas</div></div><div><label class="block font-bold text-slate-700 text-xs mb-1">Nueva cantidad *</label><input type="number" id="stock-producto-nueva" min="0" required class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xl md:text-2xl font-black text-center focus:ring-2 focus:ring-emerald-500 focus:outline-none"></div><div class="flex gap-2 pt-2"><button type="button" onclick="cerrarModalStock()" class="px-5 py-2.5 bg-white border border-slate-200 text-slate-700 font-bold text-xs rounded-xl">Cancelar</button><button type="submit" id="btn-guardar-stock" class="flex-1 py-2.5 bg-emerald-600 text-white font-bold rounded-xl text-xs uppercase"><i class="fa-solid fa-check"></i> Guardar</button></div></form></div></div></div>
<div id="modal-producto" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalProducto()"></div>
    <div class="absolute right-0 top-0 h-full w-full max-w-xl bg-white shadow-2xl flex flex-col">
        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 id="modal-titulo" class="font-black text-slate-900 text-base">Nuevo modelo</h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Todos los campos con * son obligatorios</p>
            </div>
            <button onclick="cerrarModalProducto()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" action="../guardar_producto.php" class="flex flex-col flex-1 min-h-0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="volver" value="admin_v2">
            <input type="hidden" name="id" id="prod-id" value="">

            <div class="flex-1 overflow-y-auto p-5 space-y-4 text-sm">

                <!-- Básico -->
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Nombre *</label>
                    <input type="text" name="nombre" id="prod-nombre" required
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Descripción</label>
                    <textarea name="desc" id="prod-desc" rows="2"
                              class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">Piñata ideal para ti para tu fiesta o evento.</textarea>
                </div>

                <!-- Identificadores -->
                <div class="border border-slate-200 rounded-xl p-3 bg-slate-50 space-y-2">
                    <div class="text-[10px] font-extrabold text-slate-500 uppercase tracking-wider mb-1">Identificadores</div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">Código Interno</label>
                            <input type="text" name="codigo_interno" id="prod-codigo-interno" placeholder="PB-00001"
                                   class="w-full border border-slate-200 rounded-lg px-2 py-1.5 text-xs bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">Código Comercial</label>
                            <input type="text" name="codigo_comercial" id="prod-codigo-comercial"
                                   class="w-full border border-slate-200 rounded-lg px-2 py-1.5 text-xs bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-[10px] mb-1">Código de Barras</label>
                        <input type="text" name="codigo_barras" id="prod-codigo-barras" placeholder="7501234567890"
                               class="w-full border border-slate-200 rounded-lg px-2 py-1.5 text-xs bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                </div>

                <!-- Precios -->
                <div class="border border-slate-200 rounded-xl p-3 bg-slate-50 space-y-2">
                    <div class="text-[10px] font-extrabold text-slate-500 uppercase tracking-wider mb-1">Precios y stock</div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">Precio *</label>
                            <input type="number" step="0.01" name="precio" id="prod-precio" value="300.00" required
                                   class="w-full border border-slate-200 rounded-lg px-2 py-1.5 text-xs bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">Stock</label>
                            <input type="number" name="cantidad_disponible" id="prod-cantidad" value="0"
                                   class="w-full border border-slate-200 rounded-lg px-2 py-1.5 text-xs bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">Precio mayoreo</label>
                            <input type="number" step="0.01" name="precio_mayoreo" id="prod-precio-mayoreo" value="300.00"
                                   class="w-full border border-slate-200 rounded-lg px-2 py-1.5 text-xs bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">Precio distribuidor</label>
                            <input type="number" step="0.01" name="precio_distribuidor" id="prod-precio-distribuidor" value="300.00"
                                   class="w-full border border-slate-200 rounded-lg px-2 py-1.5 text-xs bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        </div>
                    </div>
                </div>

                <!-- Imagen -->
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">URL o ruta de imagen</label>
                    <input type="text" name="img" id="prod-img" placeholder="imagenes/producto.jpg"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <!-- Categorías -->
                <div class="border border-slate-200 rounded-xl p-3 bg-slate-50">
                    <div class="text-[10px] font-extrabold text-slate-500 uppercase tracking-wider mb-2">Categorías</div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                        <?php foreach ($cats_list as $cat): ?>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="categorias[]" value="<?= $cat['id'] ?>"
                                       class="rounded border-slate-300 text-pink-500 cat-checkbox"
                                       data-cat="<?= $cat['id'] ?>">
                                <span><?= htmlspecialchars($cat['nombre_categoria']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Visible -->
                <div class="bg-pink-50/50 p-3 rounded-xl border border-pink-100">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="visible" id="prod-visible" value="1" checked
                               class="rounded border-slate-300 text-pink-500 w-4 h-4">
                        <span class="font-bold text-xs text-pink-900">Visible en el catálogo público de la web</span>
                    </label>
                </div>

            </div>

            <div class="border-t border-slate-200 p-4 shrink-0 bg-slate-50 flex gap-2">
                <button type="button" onclick="cerrarModalProducto()"
                        class="px-5 py-3 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">
                    Cancelar
                </button>
                <button type="submit"
                        class="flex-1 py-3 bg-gradient-to-r from-pink-600 to-purple-600 hover:from-pink-700 hover:to-purple-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                    <i class="fa-solid fa-floppy-disk"></i>
                    Guardar modelo
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function abrirModalProducto() {
        document.getElementById('modal-titulo').textContent = 'Nuevo modelo';
        document.getElementById('prod-id').value = '';
        document.getElementById('prod-nombre').value = '';
        document.getElementById('prod-desc').value = 'Piñata ideal para ti para tu fiesta o evento.';
        document.getElementById('prod-codigo-interno').value = '';
        document.getElementById('prod-codigo-comercial').value = '';
        document.getElementById('prod-codigo-barras').value = '';
        document.getElementById('prod-precio').value = '300.00';
        document.getElementById('prod-cantidad').value = '0';
        document.getElementById('prod-precio-mayoreo').value = '300.00';
        document.getElementById('prod-precio-distribuidor').value = '300.00';
        document.getElementById('prod-img').value = '';
        document.getElementById('prod-visible').checked = true;
        document.querySelectorAll('.cat-checkbox').forEach(cb => cb.checked = false);
        document.getElementById('modal-producto').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('prod-nombre').focus(), 100);
    }

    function abrirModalStock(id,n,c){document.getElementById("stock-producto-id").value=id;document.getElementById("stock-producto-nombre").textContent=n;document.getElementById("stock-producto-actual").textContent=c;document.getElementById("stock-producto-nueva").value=c;document.getElementById("modal-stock").classList.remove("hidden");document.body.style.overflow="hidden";setTimeout(function(){var i=document.getElementById("stock-producto-nueva");i.focus();i.select();},100);}
function cerrarModalStock(){document.getElementById("modal-stock").classList.add("hidden");document.body.style.overflow="";}
function guardarStock(e){e.preventDefault();var b=document.getElementById("btn-guardar-stock");b.disabled=true;b.textContent="Guardando...";var fd=new FormData();fd.append("csrf_token","<?= htmlspecialchars($csrf_token) ?>");fd.append("producto_id",document.getElementById("stock-producto-id").value);fd.append("cantidad",document.getElementById("stock-producto-nueva").value);fetch("../actualizar_stock_producto.php",{method:"POST",body:fd}).then(r=>r.json()).then(d=>{if(d.ok){recargarManteniendoEstado("exito=1");}else{alert("Error: "+(d.error||"desconocido"));b.disabled=false;b.textContent="Guardar";}}).catch(function(){alert("Error de red");b.disabled=false;b.textContent="Guardar";});return false;}
function toggleBajoPedido(id, actual){var nuevo=actual?0:1;var fd=new FormData();fd.append("csrf_token","<?= htmlspecialchars($csrf_token) ?>");fd.append("producto_id",id);fd.append("bajo_pedido",nuevo);fetch("../actualizar_bajo_pedido.php",{method:"POST",body:fd}).then(r=>r.json()).then(d=>{if(d.ok){recargarManteniendoEstado("exito=1");}else{alert("Error: "+(d.error||"desconocido"));}}).catch(function(){alert("Error de red");});}
function editarProducto(p) {
        document.getElementById('modal-titulo').textContent = 'Editar modelo';
        document.getElementById('prod-id').value = p.id || '';
        document.getElementById('prod-nombre').value = p.nombre || '';
        document.getElementById('prod-desc').value = p.desc || '';
        document.getElementById('prod-codigo-interno').value = p.codigo_interno || '';
        document.getElementById('prod-codigo-comercial').value = p.codigo_comercial || '';
        document.getElementById('prod-codigo-barras').value = p.codigo_barras || '';
        document.getElementById('prod-precio').value = p.precio || '300.00';
        document.getElementById('prod-cantidad').value = p.cantidad_disponible || '0';
        document.getElementById('prod-precio-mayoreo').value = p.precio_mayoreo || '300.00';
        document.getElementById('prod-precio-distribuidor').value = p.precio_distribuidor || '300.00';
        document.getElementById('prod-img').value = p.img || '';
        document.getElementById('prod-visible').checked = (parseInt(p.visible) === 1);

        const ids = (p.categorias_ids || '').toString().split(',').filter(Boolean);
        document.querySelectorAll('.cat-checkbox').forEach(cb => {
            cb.checked = ids.includes(cb.dataset.cat);
        });

        document.getElementById('modal-producto').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('prod-nombre').focus(), 100);
    }

    function cerrarModalProducto() {
        document.getElementById('modal-producto').classList.add('hidden');
        document.body.style.overflow = '';
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') cerrarModalProducto();
    });
</script>

<!-- Modal ABC -->
<?php require_once __DIR__ . '/modal_abc.php'; ?>
<script src="modal_script.js"></script>
