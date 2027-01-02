<?php
require_once __DIR__ . '/includes/guard.php';
// Módulo Clientes — admin_v2
// Espera: $conexion, $rol_usuario, $nombre_usuario, $modulo

if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    echo '<div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded-xl">No tienes permiso para ver este módulo.</div>';
    return;
}

$tab_cli = ($_GET['tab'] ?? 'cartera') === 'web' ? 'web' : 'cartera';
if ($tab_cli === 'web') {
    ?>
<!-- Pestañas Clientes / Dónde Comprar (Web) -->
<div class="flex items-center gap-2 border-b border-slate-200 mb-5">
    <a href="index.php?modulo=clientes&tab=cartera"
       class="px-4 py-2.5 text-sm font-bold border-b-2 transition <?= $tab_cli === 'cartera' ? 'border-[#6a0973] text-[#6a0973]' : 'border-transparent text-slate-500 hover:text-slate-800' ?>">
        <i class="fa-solid fa-users mr-1.5"></i>Cartera de Clientes
    </a>
    <a href="index.php?modulo=clientes&tab=web"
       class="px-4 py-2.5 text-sm font-bold border-b-2 transition <?= $tab_cli === 'web' ? 'border-[#6a0973] text-[#6a0973]' : 'border-transparent text-slate-500 hover:text-slate-800' ?>">
        <i class="fa-solid fa-store mr-1.5"></i>Dónde Comprar (Web)
    </a>
</div>
    <?php
    include __DIR__ . '/distribuidores.php';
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
$buscar    = trim($_GET['buscar'] ?? '');
$tipo      = $_GET['tipo'] ?? '';              // '', 'distribuidor', 'menudeo'
$con_ventas = $_GET['con_ventas'] ?? '';       // '', '1', '0'

// ─── Paginación ─────────────────────────────────────────────
$pagina     = max(1, intval($_GET['pagina'] ?? 1));
$por_pagina = 30;
$offset     = ($pagina - 1) * $por_pagina;

// ─── WHERE dinámico ─────────────────────────────────────────
$where  = ['c.deleted_at IS NULL'];
$params = [];
$types  = '';

if ($buscar !== '') {
    $where[]  = "(c.nombre_negocio LIKE ? OR c.contacto LIKE ? OR c.telefono LIKE ? OR c.email LIKE ?)";
    $like     = '%' . $buscar . '%';
    $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
    $types   .= 'ssss';
}
if ($tipo !== '' && in_array($tipo, ['distribuidor', 'menudeo'], true)) {
    $where[]  = "c.tipo_cliente = ?";
    $params[] = $tipo;
    $types   .= 's';
}
if ($con_ventas === '1') {
    $where[] = "(SELECT COUNT(*) FROM ventas v WHERE v.cliente_id = c.id) > 0";
} elseif ($con_ventas === '0') {
    $where[] = "(SELECT COUNT(*) FROM ventas v WHERE v.cliente_id = c.id) = 0";
}

$where_sql = 'WHERE ' . implode(' AND ', $where);

// ─── Total ──────────────────────────────────────────────────
$total_clientes = 0;
$sql_total = "SELECT COUNT(*) AS total FROM clientes c $where_sql";
if ($params) {
    $stmt = $conexion->prepare($sql_total);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $total_clientes = intval($stmt->get_result()->fetch_assoc()['total']);
    $stmt->close();
} else {
    $r = $conexion->query($sql_total);
    $total_clientes = $r ? intval($r->fetch_assoc()['total']) : 0;
}

$total_paginas = max(1, (int)ceil($total_clientes / $por_pagina));
if ($pagina > $total_paginas) {
    $pagina = $total_paginas;
    $offset = ($pagina - 1) * $por_pagina;
}

// ─── Query principal (con conteo de ventas) ─────────────────
$sql = "
    SELECT c.*,
      (SELECT COUNT(*) FROM ventas v WHERE v.cliente_id = c.id) AS num_ventas,
      (SELECT COALESCE(SUM(v.precio_de_venta), 0) FROM ventas v WHERE v.cliente_id = c.id) AS total_comprado,
      (SELECT MAX(v.fecha_venta) FROM ventas v WHERE v.cliente_id = c.id) AS ultima_venta
    FROM clientes c
    $where_sql
    ORDER BY total_comprado DESC, c.nombre_negocio ASC
    LIMIT ? OFFSET ?
";
$params_data   = $params;
$params_data[] = $por_pagina;
$params_data[] = $offset;
$types_data    = $types . 'ii';

$stmt = $conexion->prepare($sql);
$stmt->bind_param($types_data, ...$params_data);
$stmt->execute();
$clientes = $stmt->get_result();
$stmt->close();

// ─── KPIs ───────────────────────────────────────────────────
$kpi = ['total' => 0, 'dist' => 0, 'menudeo' => 0, 'nuevos_mes' => 0];
$r = $conexion->query("SELECT COUNT(*) AS n FROM clientes WHERE deleted_at IS NULL");
if ($r) $kpi['total'] = intval($r->fetch_assoc()['n']);
$r = $conexion->query("SELECT COUNT(*) AS n FROM clientes WHERE deleted_at IS NULL AND tipo_cliente = 'distribuidor'");
if ($r) $kpi['dist'] = intval($r->fetch_assoc()['n']);
$r = $conexion->query("SELECT COUNT(*) AS n FROM clientes WHERE deleted_at IS NULL AND tipo_cliente = 'menudeo'");
if ($r) $kpi['menudeo'] = intval($r->fetch_assoc()['n']);
$r = $conexion->query("SELECT COUNT(*) AS n FROM clientes WHERE deleted_at IS NULL AND YEAR(fecha_registro) = YEAR(CURDATE()) AND MONTH(fecha_registro) = MONTH(CURDATE())");
if ($r) $kpi['nuevos_mes'] = intval($r->fetch_assoc()['n']);

// ─── URL helper ─────────────────────────────────────────────
$query_base = array_filter([
    'modulo'      => 'clientes',
    'buscar'      => $buscar,
    'tipo'        => $tipo,
    'con_ventas'  => $con_ventas,
], fn($v) => $v !== '' && $v !== null);

$url_pagina = function($n) use ($query_base) {
    $q = $query_base;
    $q['pagina'] = $n;
    return 'index.php?' . http_build_query($q);
};

$hay_filtros = ($buscar !== '' || $tipo !== '' || $con_ventas !== '');

$exito = $_GET['exito'] ?? '';
$nombre_param = $_GET['nombre'] ?? '';
?>

<?php if ($exito === 'cliente_guardado'): ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i>
        <div class="text-sm font-semibold">Cliente guardado correctamente.</div>
    </div>
<?php elseif ($exito === 'cliente_eliminado'): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-trash text-amber-600 text-xl"></i>
        <div class="text-sm font-semibold">Cliente eliminado (soft delete).</div>
    </div>
<?php endif; ?>

<!-- KPIs -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Clientes</span>
            <i class="fa-solid fa-address-book text-pink-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format($kpi['total']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Distribuidores</span>
            <i class="fa-solid fa-truck-fast text-indigo-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-indigo-600 num"><?= number_format($kpi['dist']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Menudeo</span>
            <i class="fa-solid fa-store text-emerald-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-emerald-600 num"><?= number_format($kpi['menudeo']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Nuevos este mes</span>
            <i class="fa-solid fa-user-plus text-amber-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-amber-600 num">+<?= number_format($kpi['nuevos_mes']) ?></div>
    </div>
</div>

<!-- Pestañas Clientes / Dónde Comprar (Web) -->
<div class="flex items-center gap-2 border-b border-slate-200 mb-5">
    <a href="index.php?modulo=clientes&tab=cartera"
       class="px-4 py-2.5 text-sm font-bold border-b-2 transition <?= $tab_cli === 'cartera' ? 'border-[#6a0973] text-[#6a0973]' : 'border-transparent text-slate-500 hover:text-slate-800' ?>">
        <i class="fa-solid fa-users mr-1.5"></i>Cartera de Clientes
    </a>
    <a href="index.php?modulo=clientes&tab=web"
       class="px-4 py-2.5 text-sm font-bold border-b-2 transition <?= $tab_cli === 'web' ? 'border-[#6a0973] text-[#6a0973]' : 'border-transparent text-slate-500 hover:text-slate-800' ?>">
        <i class="fa-solid fa-store mr-1.5"></i>Dónde Comprar (Web)
    </a>
</div>

<!-- Encabezado -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
    <div>
        <h2 class="text-xl font-black text-slate-900">Clientes</h2>
        <p class="text-xs text-slate-500 mt-0.5">
            <?= number_format($total_clientes) ?> cliente<?= $total_clientes === 1 ? '' : 's' ?>
            <?= $hay_filtros ? ' (filtrado' . ($total_clientes === 1 ? '' : 's') . ')' : '' ?>
        </p>
    </div>
    <button onclick="abrirModalCliente()"
            class="inline-flex items-center justify-center gap-2 px-5 py-3 bg-pink-600 hover:bg-pink-700 text-white font-bold text-sm rounded-xl shadow-sm transition">
        <i class="fa-solid fa-plus"></i>
        Nuevo cliente
    </button>
</div>

<!-- Filtros -->
<form method="GET" action="index.php" class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200 mb-5">
    <input type="hidden" name="modulo" value="clientes">
    <input type="hidden" name="tipo" id="filtro-tipo" value="<?= htmlspecialchars($tipo) ?>">
    <input type="hidden" name="con_ventas" id="filtro-conventas" value="<?= htmlspecialchars($con_ventas) ?>">

    <!-- Chips tipo -->
    <div class="flex flex-wrap gap-2 mb-3">
        <?php
        $chips = [
            ['',              'Todos',          'bg-slate-800 text-white',   'bg-slate-100 text-slate-700 hover:bg-slate-200'],
            ['distribuidor',  'Distribuidores', 'bg-indigo-600 text-white',  'bg-indigo-50 text-indigo-700 hover:bg-indigo-100'],
            ['menudeo',       'Menudeo',        'bg-emerald-600 text-white', 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'],
        ];
        foreach ($chips as $c):
            $val = $c[0]; $lbl = $c[1];
            $activo = ($tipo === $val);
        ?>
            <button type="button"
                    onclick="document.getElementById('filtro-tipo').value='<?= $val ?>'; this.form.submit();"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $activo ? $c[2] : $c[3] ?>">
                <?= $lbl ?>
            </button>
        <?php endforeach; ?>

        <div class="border-l border-slate-200 mx-1"></div>

        <?php
        $chips_v = [
            ['',   'Todos',        'bg-slate-800 text-white',    'bg-slate-100 text-slate-700 hover:bg-slate-200'],
            ['1',  'Con compras',  'bg-pink-600 text-white',     'bg-pink-50 text-pink-700 hover:bg-pink-100'],
            ['0',  'Sin compras',  'bg-slate-600 text-white',    'bg-slate-50 text-slate-600 hover:bg-slate-100'],
        ];
        foreach ($chips_v as $c):
            $val = $c[0]; $lbl = $c[1];
            $activo = ($con_ventas === $val);
        ?>
            <button type="button"
                    onclick="document.getElementById('filtro-conventas').value='<?= $val ?>'; this.form.submit();"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $activo ? $c[2] : $c[3] ?>">
                <?= $lbl ?>
            </button>
        <?php endforeach; ?>
    </div>

    <div class="flex flex-col sm:flex-row gap-3 text-xs">
        <div class="flex-1">
            <div style="position:relative;width:100%;"><input type="text" name="buscar" value="<?= htmlspecialchars($buscar) ?>"
                   placeholder="🔍 Buscar por negocio, contacto, teléfono o email..."
                   class="w-full border border-slate-200 rounded-lg px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none" style="padding-right:60px;"><button type="button" class="voice-search-btn" onclick="(function(b){if(!('webkitSpeechRecognition'in window||'SpeechRecognition'in window)){alert('Tu navegador no soporta búsqueda por voz. Usa Chrome, Edge o Safari.');return;}var SR=window.SpeechRecognition||window.webkitSpeechRecognition;var r=new SR();r.lang='es-MX';r.continuous=false;r.interimResults=false;var input=b.parentNode.querySelector('input[name=buscar]');b.style.background='#ef4444';b.style.color='#fff';r.onresult=function(e){var t=e.results[0][0].transcript;input.value=t;input.dispatchEvent(new Event('input'));b.style.background='#e2e8f0';b.style.color='#64748b';var f=input.closest('form');if(f){if(f.requestSubmit)f.requestSubmit();else f.submit();}};r.onerror=function(){b.style.background='#e2e8f0';b.style.color='#64748b';};r.onend=function(){b.style.background='#e2e8f0';b.style.color='#64748b';};r.start();})(this)" title="Buscar por voz" style="position:absolute;right:34px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;">&#127908;</button><button type="button" class="clear-search-btn" onclick="var i=this.parentNode.querySelector('input[name=buscar]');i.value='';this.style.display='none';var f=i.closest('form');if(f){if(f.requestSubmit)f.requestSubmit();else f.submit();}else i.focus();" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:none;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;font-weight:700;">&times;</button><script>(function(){var s=document.currentScript;var b=s.previousElementSibling;var i=b.parentNode.querySelector("input[name=buscar]");function u(){b.style.display=i.value.trim()?'flex':'none';}u();i.addEventListener('input',u);i.addEventListener('change',u);i.addEventListener('keydown',function(e){if(e.key==='Escape'&&i.value.trim()){e.preventDefault();b.click();}});})();</script></div>
        </div>
        <div class="flex gap-2">
            <a href="index.php?modulo=clientes"
               class="px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-lg transition whitespace-nowrap">
                Limpiar
            </a>
            <button type="submit"
                    class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-lg transition whitespace-nowrap">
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
                    <th class="px-4 py-3">Negocio</th>
                    <th class="px-4 py-3 hidden md:table-cell">Contacto</th>
                    <th class="px-4 py-3 hidden lg:table-cell">Teléfono</th>
                    <th class="px-4 py-3 text-center">Tipo</th>
                    <th class="px-4 py-3 text-center">Ventas</th>
                    <th class="px-4 py-3 text-right">Total</th>
                    <th class="px-4 py-3 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if ($clientes && $clientes->num_rows > 0): ?>
                    <?php $rank_visual = 0; while ($c = $clientes->fetch_assoc()):
                        $num_v = intval($c['num_ventas']);
                        $total_c = floatval($c['total_comprado']);
                        $es_dist = ($c['tipo_cliente'] === 'distribuidor');
                        $medalla = ''; $medalla_bg = '';
                        if ($total_c > 0) {
                            $rank_visual++;
                            if ($rank_visual === 1)      { $medalla = '🥇'; $medalla_bg = 'bg-amber-100'; }
                            elseif ($rank_visual === 2)  { $medalla = '🥈'; $medalla_bg = 'bg-slate-200'; }
                            elseif ($rank_visual === 3)  { $medalla = '🥉'; $medalla_bg = 'bg-orange-100'; }
                        }
                    ?>
                        <tr class="hover:bg-slate-50 transition">
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-800 flex items-center gap-1.5">
                                    <?php if ($medalla !== ''): ?>
                                        <span class="inline-flex items-center justify-center w-6 h-6 rounded-full <?= $medalla_bg ?> text-xs shrink-0" title="Top <?= $rank_visual ?> cliente">
                                            <?= $medalla ?>
                                        </span>
                                    <?php endif; ?>
                                    <span><?= htmlspecialchars($c['nombre_negocio']) ?></span>
                                </div>
                                <?php if (!empty($c['direccion'])): ?>
                                    <div class="text-[10px] text-slate-400 truncate max-w-[260px]" title="<?= htmlspecialchars($c['direccion']) ?>">
                                        <i class="fa-solid fa-location-dot"></i> <?= htmlspecialchars($c['direccion']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 hidden md:table-cell">
                                <?php if (!empty($c['contacto'])): ?>
                                    <div class="text-xs text-slate-700"><?= htmlspecialchars($c['contacto']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($c['nombre_responsable'])): ?>
                                    <div class="text-[10px] text-slate-400"><?= htmlspecialchars($c['nombre_responsable']) ?></div>
                                <?php endif; ?>
                                <?php if (empty($c['contacto']) && empty($c['nombre_responsable'])): ?>
                                    <span class="text-slate-300 text-xs">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 hidden lg:table-cell">
                                <?php if (!empty($c['telefono'])): ?>
                                    <div class="text-xs text-slate-600 num"><i class="fa-solid fa-phone"></i> <?= htmlspecialchars($c['telefono']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($c['email'])): ?>
                                    <div class="text-[10px] text-slate-400 truncate max-w-[200px]"><i class="fa-solid fa-envelope"></i> <?= htmlspecialchars($c['email']) ?></div>
                                <?php endif; ?>
                                <?php if (empty($c['telefono']) && empty($c['email'])): ?>
                                    <span class="text-slate-300 text-xs">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <?php if ($es_dist): ?>
                                    <span class="inline-flex px-2 py-0.5 rounded-md text-[10px] font-bold bg-indigo-100 text-indigo-700">
                                        <i class="fa-solid fa-truck-fast mr-1"></i> Dist.
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-100 text-emerald-700">
                                        <i class="fa-solid fa-store mr-1"></i> Menudeo
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <?php if ($num_v === 0): ?>
                                    <span class="inline-flex px-2 py-0.5 rounded-lg text-[10px] font-bold bg-slate-100 text-slate-500">Sin ventas</span>
                                <?php else: ?>
                                    <a href="index.php?modulo=ventas&buscar=<?= urlencode($c['nombre_negocio']) ?>"
                                       class="font-bold text-pink-600 hover:underline num" title="Ver ventas">
                                        <?= $num_v ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <?php if ($total_c > 0): ?>
                                    <span class="font-extrabold text-emerald-600 num">$<?= formatoMoneda($total_c) ?></span>
                                <?php else: ?>
                                    <span class="text-slate-300">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex justify-end gap-1">
                                    <button type="button"
                                            onclick='abrirModalEditarCliente(<?= htmlspecialchars(json_encode([
                                                "id" => intval($c["id"]),
                                                "nombre_negocio" => $c["nombre_negocio"],
                                                "nombre_responsable" => $c["nombre_responsable"],
                                                "telefono" => $c["telefono"],
                                                "email" => $c["email"],
                                                "direccion" => $c["direccion"],
                                                "contacto" => $c["contacto"],
                                                "tipo_cliente" => $c["tipo_cliente"],
                                                "tipo_demanda" => $c["tipo_demanda"] ?? "local",
                                                "precio_fijo" => $c["precio_fijo"] !== null ? floatval($c["precio_fijo"]) : "",
                                            ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)'
                                            class="inline-flex w-8 h-8 items-center justify-center rounded-lg bg-slate-100 hover:bg-blue-100 text-slate-500 hover:text-blue-600 transition"
                                            title="Editar">
                                        <i class="fa-solid fa-pen text-xs"></i>
                                    </button>
                                    <?php if ($rol_usuario === 'superadmin'): ?>
                                        <form method="POST" action="../guardar_cliente.php" class="inline"
                                              onsubmit="return confirm('¿Eliminar el cliente &quot;<?= htmlspecialchars(addslashes($c['nombre_negocio'])) ?>&quot;?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                            <input type="hidden" name="volver" value="admin_v2">
                                            <input type="hidden" name="eliminar" value="<?= intval($c['id']) ?>">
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
                        <td colspan="7" class="px-4 py-12 text-center text-slate-400">
                            <i class="fa-solid fa-address-book text-3xl mb-2 block"></i>
                            No hay clientes que coincidan con los filtros.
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
            Página <?= $pagina ?> de <?= $total_paginas ?> · <?= number_format($total_clientes) ?> cliente<?= $total_clientes === 1 ? '' : 's' ?>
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

<!-- Drawer: Nuevo/Editar cliente -->
<div id="modal-cliente" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalCliente()"></div>
    <div class="absolute right-0 top-0 h-full w-full max-w-md bg-white shadow-2xl flex flex-col">

        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 id="cli-modal-titulo" class="font-black text-slate-900 text-base">Nuevo cliente</h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Nombre y teléfono son obligatorios</p>
            </div>
            <button onclick="cerrarModalCliente()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" action="../guardar_cliente.php" class="flex flex-col flex-1 min-h-0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="volver" value="admin_v2">
            <input type="hidden" name="id_cliente" id="cli-id" value="">

            <div class="flex-1 overflow-y-auto p-5 space-y-4 text-sm">

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Nombre del negocio *</label>
                    <input type="text" name="nombre_negocio" id="cli-nombre" required maxlength="150"
                           placeholder="Ej. Piñatas Sedi"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Nombre del responsable</label>
                    <input type="text" name="nombre_responsable" id="cli-responsable" maxlength="150"
                           placeholder="Ej. Juan Pérez"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Contacto</label>
                        <input type="text" name="contacto" id="cli-contacto" maxlength="150"
                               placeholder="Ej. Elizabeth"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Teléfono *</label>
                        <input type="tel" name="telefono" id="cli-telefono" required maxlength="20"
                               placeholder="55 1234 5678"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Email</label>
                    <input type="email" name="email" id="cli-email" maxlength="100"
                           placeholder="cliente@correo.com"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Dirección</label>
                    <textarea name="direccion" id="cli-direccion" rows="2"
                              placeholder="Calle, colonia, ciudad, estado..."
                              class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none"></textarea>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Tipo de cliente *</label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="cursor-pointer">
                            <input type="radio" name="tipo_cliente" value="distribuidor" class="peer sr-only" checked>
                            <div class="px-3 py-3 rounded-xl border-2 border-slate-200 peer-checked:border-indigo-500 peer-checked:bg-indigo-50 transition text-center">
                                <i class="fa-solid fa-truck-fast text-indigo-500 text-base mb-1"></i>
                                <div class="text-[11px] font-bold text-indigo-700">Distribuidor</div>
                            </div>
                        </label>
                        <label class="cursor-pointer">
                            <input type="radio" name="tipo_cliente" value="menudeo" class="peer sr-only">
                            <div class="px-3 py-3 rounded-xl border-2 border-slate-200 peer-checked:border-emerald-500 peer-checked:bg-emerald-50 transition text-center">
                                <i class="fa-solid fa-store text-emerald-500 text-base mb-1"></i>
                                <div class="text-[11px] font-bold text-emerald-700">Menudeo</div>
                            </div>
                        </label>
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Mercado / Demanda *</label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="cursor-pointer">
                            <input type="radio" name="tipo_demanda" value="local" class="peer sr-only" checked>
                            <div class="px-3 py-2.5 rounded-xl border-2 border-slate-200 peer-checked:border-slate-700 peer-checked:bg-slate-50 transition text-center">
                                <i class="fa-solid fa-location-dot text-slate-600 text-sm mb-0.5"></i>
                                <div class="text-[11px] font-bold text-slate-700">Local</div>
                            </div>
                        </label>
                        <label class="cursor-pointer">
                            <input type="radio" name="tipo_demanda" value="foraneo" class="peer sr-only">
                            <div class="px-3 py-2.5 rounded-xl border-2 border-slate-200 peer-checked:border-sky-500 peer-checked:bg-sky-50 transition text-center">
                                <i class="fa-solid fa-globe text-sky-600 text-sm mb-0.5"></i>
                                <div class="text-[11px] font-bold text-sky-700">Exportación</div>
                            </div>
                        </label>
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Tarifa fija por piñata (opcional)</label>
                    <input type="number" name="precio_fijo" id="cli-precio-fijo" min="0" step="0.01" placeholder="Vacío = precio de catálogo"
                           class="w-full border border-slate-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-pink-500">
                    <p class="text-[10px] text-slate-400 mt-1">Si se captura, aplica parejo a todas las piñatas de este cliente.</p>
                </div>

            </div>

            <div class="border-t border-slate-200 p-4 shrink-0 bg-slate-50 flex gap-2">
                <button type="button" onclick="cerrarModalCliente()"
                        class="px-5 py-3 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">
                    Cancelar
                </button>
                <button type="submit"
                        class="flex-1 py-3 bg-gradient-to-r from-pink-600 to-purple-600 hover:from-pink-700 hover:to-purple-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span id="cli-modal-btn-texto">Crear cliente</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function abrirModalCliente() {
        document.getElementById('cli-modal-titulo').textContent = 'Nuevo cliente';
        document.getElementById('cli-modal-btn-texto').textContent = 'Crear cliente';
        document.getElementById('cli-id').value = '';
        document.getElementById('cli-nombre').value = '';
        document.getElementById('cli-responsable').value = '';
        document.getElementById('cli-contacto').value = '';
        document.getElementById('cli-telefono').value = '';
        document.getElementById('cli-email').value = '';
        document.getElementById('cli-direccion').value = '';
        document.querySelector('input[name="tipo_cliente"][value="distribuidor"]').checked = true;
        document.querySelector('input[name="tipo_demanda"][value="local"]').checked = true;
        document.getElementById('cli-precio-fijo').value = '';
        document.getElementById('modal-cliente').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('cli-nombre').focus(), 100);
    }

    function abrirModalEditarCliente(c) {
        document.getElementById('cli-modal-titulo').textContent = 'Editar cliente';
        document.getElementById('cli-modal-btn-texto').textContent = 'Guardar cambios';
        document.getElementById('cli-id').value = c.id || '';
        document.getElementById('cli-nombre').value = c.nombre_negocio || '';
        document.getElementById('cli-responsable').value = c.nombre_responsable || '';
        document.getElementById('cli-contacto').value = c.contacto || '';
        document.getElementById('cli-telefono').value = c.telefono || '';
        document.getElementById('cli-email').value = c.email || '';
        document.getElementById('cli-direccion').value = c.direccion || '';

        const radio = document.querySelector('input[name="tipo_cliente"][value="' + (c.tipo_cliente || 'distribuidor') + '"]');
        if (radio) radio.checked = true;
        const radioDem = document.querySelector('input[name="tipo_demanda"][value="' + (c.tipo_demanda || 'local') + '"]');
        if (radioDem) radioDem.checked = true;
        document.getElementById('cli-precio-fijo').value = (c.precio_fijo !== null && c.precio_fijo !== undefined && c.precio_fijo !== '') ? c.precio_fijo : '';

        document.getElementById('modal-cliente').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('cli-nombre').focus(), 100);
    }

    function cerrarModalCliente() {
        document.getElementById('modal-cliente').classList.add('hidden');
        document.body.style.overflow = '';
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') cerrarModalCliente();
    });
</script>
