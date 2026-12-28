<?php
require_once __DIR__ . '/includes/guard.php';
// Módulo de Ventas — admin_v2
// Espera: $conexion, $rol_usuario, $nombre_usuario, $modulo ya definidos por index.php

if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    echo '<div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded-xl">No tienes permiso para ver este módulo.</div>';
    return;
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Helpers (por si no vienen definidos)
if (!function_exists('formatoMoneda')) {
    function formatoMoneda($valor) {
        $v = floatval($valor);
        if (abs($v - round($v)) < 0.001) return number_format($v, 0, '.', ',');
        return number_format($v, 2, '.', ',');
    }
}
if (!function_exists('formatearFolio')) {
    function formatearFolio($folio) {
        $limpio = preg_replace('/^(Bolita[\s-]*)?/i', '', trim($folio));
        if (stripos($limpio, 'PB') === 0) return strtoupper($limpio);
        return 'PB-' . $limpio;
    }
}

// ─── Filtros ────────────────────────────────────────────────
$buscar      = trim($_GET['buscar'] ?? '');
$fecha_desde = trim($_GET['fecha_desde'] ?? '');
$fecha_hasta = trim($_GET['fecha_hasta'] ?? '');
$cliente_id  = intval($_GET['cliente_id'] ?? 0);
$pedido_id_url = intval($_GET['pedido_id'] ?? 0); // NUEVO

// ─── Paginación ─────────────────────────────────────────────
$pagina     = max(1, intval($_GET['pagina'] ?? 1));
$por_pagina = 20;
$offset     = ($pagina - 1) * $por_pagina;

// ─── Construir WHERE dinámico ───────────────────────────────
$where  = [];
$params = [];
$types  = '';

if ($buscar !== '') {
    $where[]  = "(v.folio_venta LIKE ? OR c.nombre_negocio LIKE ?)";
    $like     = '%' . $buscar . '%';
    $params[] = $like;
    $params[] = $like;
    $types   .= 'ss';
}
if ($fecha_desde !== '') {
    $where[]  = "DATE(v.fecha_venta) >= ?";
    $params[] = $fecha_desde;
    $types   .= 's';
}
if ($fecha_hasta !== '') {
    $where[]  = "DATE(v.fecha_venta) <= ?";
    $params[] = $fecha_hasta;
    $types   .= 's';
}
if ($cliente_id > 0) {
    $where[]  = "v.cliente_id = ?";
    $params[] = $cliente_id;
    $types   .= 'i';
}

$where_sql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// ─── Total de registros ─────────────────────────────────────
$total_ventas = 0;
$sql_total = "SELECT COUNT(*) AS total FROM ventas v LEFT JOIN clientes c ON v.cliente_id = c.id $where_sql";
if ($params) {
    $stmt = $conexion->prepare($sql_total);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $total_ventas = intval($stmt->get_result()->fetch_assoc()['total']);
    $stmt->close();
} else {
    $r = $conexion->query($sql_total);
    $total_ventas = $r ? intval($r->fetch_assoc()['total']) : 0;
}

$total_paginas = max(1, (int)ceil($total_ventas / $por_pagina));
if ($pagina > $total_paginas) {
    $pagina = $total_paginas;
    $offset = ($pagina - 1) * $por_pagina;
}

// ─── Query principal ────────────────────────────────────────
$sql_ventas = "
    SELECT v.*, c.nombre_negocio AS nombre_cliente, c.contacto AS contacto_cliente, p.folio_pedido AS folio_pedido,
           EXISTS(SELECT 1 FROM pagos_recibidos pr WHERE pr.venta_id = v.id AND pr.deleted_at IS NULL) AS tiene_pago,
           (SELECT COALESCE(SUM(pr.monto), 0) FROM pagos_recibidos pr 
            WHERE pr.venta_id = v.id AND pr.deleted_at IS NULL) AS total_cobrado,
           (SELECT COUNT(*) FROM pagos_recibidos pr 
            WHERE pr.venta_id = v.id AND pr.deleted_at IS NULL) AS num_pagos
    FROM ventas v
    LEFT JOIN clientes c ON v.cliente_id = c.id
    LEFT JOIN pedidos p ON v.pedido_id = p.id
    $where_sql
    ORDER BY v.fecha_venta DESC
    LIMIT ? OFFSET ?
";
$params_data   = $params;
$params_data[] = $por_pagina;
$params_data[] = $offset;
$types_data    = $types . 'ii';

$stmt = $conexion->prepare($sql_ventas);
$stmt->bind_param($types_data, ...$params_data);
$stmt->execute();
$resultado_ventas = $stmt->get_result();
$stmt->close();

// ─── Resumen semanal (respeta filtros activos, sin corte de paginación) ──
$resumen_semanal = [];
$sql_semanal = "
    SELECT DATE_SUB(DATE(v.fecha_venta), INTERVAL WEEKDAY(v.fecha_venta) DAY) AS semana_inicio,
           COUNT(*) AS total_ventas,
           COALESCE(SUM(v.total_piezas), 0) AS total_piezas,
           COALESCE(SUM(v.precio_de_venta), 0) AS total_monto,
           COALESCE(SUM(pr_sum.cobrado), 0) AS total_cobrado,
           COUNT(DISTINCT v.cliente_id) AS total_clientes
    FROM ventas v
    LEFT JOIN clientes c ON v.cliente_id = c.id
    LEFT JOIN (
        SELECT venta_id, SUM(monto) AS cobrado
        FROM pagos_recibidos
        WHERE deleted_at IS NULL
        GROUP BY venta_id
    ) pr_sum ON pr_sum.venta_id = v.id
    $where_sql
    GROUP BY semana_inicio
";
if ($params) {
    $stmt_sem = $conexion->prepare($sql_semanal);
    $stmt_sem->bind_param($types, ...$params);
    $stmt_sem->execute();
    $res_sem = $stmt_sem->get_result();
    while ($rs = $res_sem->fetch_assoc()) {
        $resumen_semanal[$rs['semana_inicio']] = $rs;
    }
    $stmt_sem->close();
} else {
    $res_sem = $conexion->query($sql_semanal);
    if ($res_sem) {
        while ($rs = $res_sem->fetch_assoc()) {
            $resumen_semanal[$rs['semana_inicio']] = $rs;
        }
    }
}

// ─── KPIs del día + Semana/Mes con comparativos ────────────
$kpi = [
    'hoy'     => ['total_hoy'=>0, 'monto_hoy'=>0, 'piezas_hoy'=>0],
    'semana'  => ['total'=>0, 'monto'=>0, 'piezas'=>0],
    'sem_ant' => ['total'=>0, 'monto'=>0, 'piezas'=>0],
    'mes'     => ['total'=>0, 'monto'=>0, 'piezas'=>0],
    'mes_ant' => ['total'=>0, 'monto'=>0, 'piezas'=>0],
];

$r = $conexion->query("SELECT COUNT(*) AS total_hoy, COALESCE(SUM(precio_de_venta), 0) AS monto_hoy, COALESCE(SUM(total_piezas), 0) AS piezas_hoy FROM ventas WHERE DATE(fecha_venta) = CURDATE()");
if ($r) $kpi['hoy'] = $r->fetch_assoc();

$r = $conexion->query("SELECT COUNT(*) AS total, COALESCE(SUM(precio_de_venta), 0) AS monto, COALESCE(SUM(total_piezas), 0) AS piezas FROM ventas WHERE YEARWEEK(fecha_venta, 1) = YEARWEEK(CURDATE(), 1)");
if ($r) $kpi['semana'] = $r->fetch_assoc();

$r = $conexion->query("SELECT COUNT(*) AS total, COALESCE(SUM(precio_de_venta), 0) AS monto, COALESCE(SUM(total_piezas), 0) AS piezas FROM ventas WHERE YEARWEEK(fecha_venta, 1) = YEARWEEK(DATE_SUB(CURDATE(), INTERVAL 7 DAY), 1)");
if ($r) $kpi['sem_ant'] = $r->fetch_assoc();

$r = $conexion->query("SELECT COUNT(*) AS total, COALESCE(SUM(precio_de_venta), 0) AS monto, COALESCE(SUM(total_piezas), 0) AS piezas FROM ventas WHERE YEAR(fecha_venta) = YEAR(CURDATE()) AND MONTH(fecha_venta) = MONTH(CURDATE())");
if ($r) $kpi['mes'] = $r->fetch_assoc();

$r = $conexion->query("SELECT COUNT(*) AS total, COALESCE(SUM(precio_de_venta), 0) AS monto, COALESCE(SUM(total_piezas), 0) AS piezas FROM ventas WHERE YEAR(fecha_venta) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) AND MONTH(fecha_venta) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))");
if ($r) $kpi['mes_ant'] = $r->fetch_assoc();

// ─── Catálogos para filtros y modal ─────────────────────────
$clientes_filtro  = $conexion->query("SELECT id, nombre_negocio, contacto FROM clientes WHERE deleted_at IS NULL ORDER BY nombre_negocio ASC");
$pedido_data = null;
if ($pedido_id_url > 0) {
    $stmt_ped = $conexion->prepare("SELECT cliente_id, folio_pedido FROM pedidos WHERE id = ?");
    $stmt_ped->bind_param("i", $pedido_id_url);
    $stmt_ped->execute();
    $pedido_data = $stmt_ped->get_result()->fetch_assoc();
    $stmt_ped->close();

    $stmt_prod_ped = $conexion->prepare("
        SELECT pd.producto_id as id, p.nombre, p.codigo_interno, p.codigo_barras, p.cantidad_disponible, p.img
        FROM pedido_detalle pd
        JOIN productos p ON pd.producto_id = p.id
        WHERE pd.pedido_id = ? AND pd.cantidad_pendiente > 0
    ");
    $stmt_prod_ped->bind_param("i", $pedido_id_url);
    $stmt_prod_ped->execute();
    $productos_modal = $stmt_prod_ped->get_result();
    $stmt_prod_ped->close();
} else {
    $productos_modal  = $conexion->query("SELECT id, nombre, codigo_interno, codigo_barras, cantidad_disponible, img, precio FROM productos WHERE deleted_at IS NULL ORDER BY nombre ASC");
}

// ─── URL helper para paginación (conserva filtros) ──────────
$query_base = array_filter([
    'modulo'      => 'ventas',
    'buscar'      => $buscar,
    'fecha_desde' => $fecha_desde,
    'fecha_hasta' => $fecha_hasta,
    'cliente_id'  => $cliente_id > 0 ? $cliente_id : '',
], fn($v) => $v !== '' && $v !== null);

$url_pagina = function($n) use ($query_base) {
    $q = $query_base;
    $q['pagina'] = $n;
    return 'index.php?' . http_build_query($q);
};
?>

<?php
$exito = $_GET['exito'] ?? '';
$error = $_GET['error'] ?? '';
?>
<?php if ($exito === 'venta_registrada'): ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i>
        <div class="text-sm font-semibold">Venta registrada correctamente y stock descontado.</div>
    </div>
<?php elseif ($error !== ''): ?>
    <div class="bg-red-50 border border-red-200 text-red-800 p-4 rounded-2xl mb-5 flex items-start gap-3">
        <i class="fa-solid fa-circle-exclamation text-red-600 text-xl mt-0.5"></i>
        <div class="text-sm font-semibold"><?= htmlspecialchars($error) ?></div>
    </div>
<?php endif; ?>

<!-- ─── KPIs del día + comparativos ─────────────────────────── -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">

    <!-- Ventas (conteo) -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-3">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Ventas hoy</span>
            <i class="fa-solid fa-receipt text-emerald-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= intval($kpi['hoy']['total_hoy']) ?></div>
        <div class="text-xs text-slate-500 font-semibold mt-1">venta<?= intval($kpi['hoy']['total_hoy']) === 1 ? '' : 's' ?> hoy</div>
        <div class="mt-4 pt-4 border-t border-slate-100 space-y-3 text-base">
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Semana</span>
                    <span class="font-black text-slate-800"><?= intval($kpi['semana']['total']) ?></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: <?= intval($kpi['sem_ant']['total']) ?></span>
                    <?= renderChip($kpi['semana']['total'], $kpi['sem_ant']['total']) ?>
                </div>
            </div>
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Mes</span>
                    <span class="font-black text-slate-800"><?= intval($kpi['mes']['total']) ?></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: <?= intval($kpi['mes_ant']['total']) ?></span>
                    <?= renderChip($kpi['mes']['total'], $kpi['mes_ant']['total']) ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Piezas (conteo) -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-3">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Piezas hoy</span>
            <i class="fa-solid fa-box text-pink-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format(intval($kpi['hoy']['piezas_hoy'])) ?></div>
        <div class="text-xs text-slate-500 font-semibold mt-1">piezas vendidas</div>
        <div class="mt-4 pt-4 border-t border-slate-100 space-y-3 text-base">
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Semana</span>
                    <span class="font-black text-slate-800"><?= number_format(intval($kpi['semana']['piezas'])) ?></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: <?= number_format(intval($kpi['sem_ant']['piezas'])) ?></span>
                    <?= renderChip($kpi['semana']['piezas'], $kpi['sem_ant']['piezas']) ?>
                </div>
            </div>
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Mes</span>
                    <span class="font-black text-slate-800"><?= number_format(intval($kpi['mes']['piezas'])) ?></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: <?= number_format(intval($kpi['mes_ant']['piezas'])) ?></span>
                    <?= renderChip($kpi['mes']['piezas'], $kpi['mes_ant']['piezas']) ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Monto (dinero + conteo en paréntesis, IGUAL que Dashboard) -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-3">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Monto hoy</span>
            <i class="fa-solid fa-dollar-sign text-indigo-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num">$<?= formatoMoneda($kpi['hoy']['monto_hoy']) ?></div>
        <div class="text-xs text-slate-500 font-semibold mt-1">facturado hoy</div>
        <div class="mt-4 pt-4 border-t border-slate-100 space-y-3 text-base">
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Semana</span>
                    <span class="font-black text-slate-800">$<?= formatoMoneda($kpi['semana']['monto']) ?> <span class="text-slate-400 text-sm">(<?= intval($kpi['semana']['total']) ?>)</span></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: $<?= formatoMoneda($kpi['sem_ant']['monto']) ?></span>
                    <?= renderChip($kpi['semana']['monto'], $kpi['sem_ant']['monto']) ?>
                </div>
            </div>
            <div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-600 font-semibold">Mes</span>
                    <span class="font-black text-slate-800">$<?= formatoMoneda($kpi['mes']['monto']) ?> <span class="text-slate-400 text-sm">(<?= intval($kpi['mes']['total']) ?>)</span></span>
                </div>
                <div class="flex justify-between items-center text-xs mt-0.5">
                    <span class="text-slate-400">ant: $<?= formatoMoneda($kpi['mes_ant']['monto']) ?></span>
                    <?= renderChip($kpi['mes']['monto'], $kpi['mes_ant']['monto']) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ─── Encabezado: título + CTA ─────────────────────────────── -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
    <div>
        <h2 class="text-xl font-black text-slate-900">Historial de ventas</h2>
        <p class="text-xs text-slate-500 mt-0.5">
            <?= number_format($total_ventas) ?> venta<?= $total_ventas === 1 ? '' : 's' ?> registrada<?= $total_ventas === 1 ? '' : 's' ?>
        </p>
    </div>
    <div class="flex gap-2">
        <a href="index.php?modulo=objetivos" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-[#6a0973] text-[#6a0973] bg-white hover:bg-slate-100 text-sm font-semibold transition"><i class="fa-solid fa-bullseye"></i><span>Objetivos</span></a>
            <a href="exportar_ventas_csv.php?<?= htmlspecialchars(http_build_query($query_base)) ?>"
           class="inline-flex items-center justify-center gap-2 px-4 py-3 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-sm rounded-xl shadow-sm transition">
            <i class="fa-solid fa-file-csv text-emerald-600"></i>
            Exportar CSV
        </a>
        <button onclick="abrirModalNuevaVenta()"
                class="inline-flex items-center justify-center gap-2 px-5 py-3 bg-pink-600 hover:bg-pink-700 text-white font-bold text-sm rounded-xl shadow-sm transition">
            <i class="fa-solid fa-plus"></i>
            Nueva venta
        </button>
    </div>
</div>

<!-- ─── Barra de filtros ─────────────────────────────────────── -->
<form method="GET" action="index.php" class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200 mb-5">
    <input type="hidden" name="modulo" value="ventas">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">

        <div class="lg:col-span-2">
            <label class="block font-bold text-slate-600 mb-1">Buscar</label>
            <div style="position:relative;width:100%;"><input type="text" name="buscar" value="<?= htmlspecialchars($buscar) ?>"
                   placeholder="Folio o cliente..."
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
            <label class="block font-bold text-slate-600 mb-1">Cliente</label>
            <select name="cliente_id" class="w-full border border-slate-200 rounded-lg px-3 py-2 bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                <option value="">Todos</option>
                <?php if ($clientes_filtro): while ($c = $clientes_filtro->fetch_assoc()): ?>
                    <option value="<?= $c['id'] ?>" <?= $cliente_id === intval($c['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['nombre_negocio']) ?>
                    </option>
                <?php endwhile; endif; ?>
            </select>
        </div>
    </div>

    <div class="flex justify-end gap-2 mt-3">
        <a href="index.php?modulo=ventas"
           class="px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-lg transition">
            Limpiar
        </a>
        <button type="submit"
                class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-lg transition">
            <i class="fa-solid fa-magnifying-glass"></i> Filtrar
        </button>
    </div>
</form>

<!-- ─── Tabla ────────────────────────────────────────────────── -->
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden mb-5">
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200">
                <tr class="text-left text-[10px] font-extrabold text-slate-500 uppercase tracking-wider">
                    <th class="px-4 py-3">Cliente</th>
                    <th class="px-4 py-3">Folio</th>
                    <th class="px-4 py-3">Fecha</th>
                    <th class="px-4 py-3 text-center">Piezas</th>
                    <th class="px-4 py-3 text-right">Total</th>
                    <th class="px-4 py-3 text-center">Cobrado</th>
                    <th class="px-2 sm:px-4 py-3 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if ($resultado_ventas && $resultado_ventas->num_rows > 0): ?>
                    <?php
                    $_semana_actual = null;
                    $_meses_es = [1=>'Ene',2=>'Feb',3=>'Mar',4=>'Abr',5=>'May',6=>'Jun',7=>'Jul',8=>'Ago',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dic'];
                    while ($v = $resultado_ventas->fetch_assoc()):
                        $_ts_v = strtotime($v['fecha_venta']);
                        $_dow  = (int)date('N', $_ts_v);
                        $_lun  = strtotime('-' . ($_dow - 1) . ' days', strtotime(date('Y-m-d', $_ts_v)));
                        $_dom  = strtotime('+6 days', $_lun);
                        $_sem_key = date('Y-m-d', $_lun);

                        if ($_sem_key !== $_semana_actual):
                            $_semana_actual = $_sem_key;
                            $_rs = $resumen_semanal[$_sem_key] ?? ['total_ventas'=>0, 'total_piezas'=>0, 'total_monto'=>0, 'total_cobrado'=>0, 'total_clientes'=>0];
                            $_m_lun = $_meses_es[(int)date('n', $_lun)];
                            $_m_dom = $_meses_es[(int)date('n', $_dom)];
                            $_rango_sem = (date('n', $_lun) === date('n', $_dom))
                                ? 'Semana del ' . date('j', $_lun) . ' al ' . date('j', $_dom) . ' ' . $_m_dom . ' ' . date('Y', $_dom)
                                : 'Semana del ' . date('j', $_lun) . ' ' . $_m_lun . ' al ' . date('j', $_dom) . ' ' . $_m_dom . ' ' . date('Y', $_dom);
                    ?>
                        <tr class="bg-slate-100 border-y border-slate-200">
                            <td colspan="7" class="px-4 py-2.5">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 font-black text-xs uppercase tracking-wider" style="color:#6a0973;">
                                        <i class="fa-regular fa-calendar-days"></i>
                                        <span><?= htmlspecialchars($_rango_sem) ?></span>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2 text-xs">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-slate-700 font-semibold">
                                            <i class="fa-solid fa-receipt text-slate-400"></i>
                                            <?= number_format((int)$_rs['total_ventas']) ?> <?= ((int)$_rs['total_ventas'] === 1 ? 'venta' : 'ventas') ?>
                                        </span>
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-slate-700 font-semibold">
                                            <i class="fa-solid fa-cubes text-slate-400"></i>
                                            <?= number_format((int)$_rs['total_piezas']) ?> pzas
                                        </span>
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-slate-700 font-semibold">
                                            <i class="fa-solid fa-users text-slate-400"></i>
                                            <?= number_format((int)$_rs['total_clientes']) ?> <?= ((int)$_rs['total_clientes'] === 1 ? 'cliente' : 'clientes') ?>
                                        </span>
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 font-bold" title="Cobrado de esta semana">
                                            <i class="fa-solid fa-circle-check text-emerald-600"></i>
                                            Cobrado $<?= number_format((float)$_rs['total_cobrado'], 0) ?>
                                        </span>
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-white font-bold" style="background-color:#6a0973;">
                                            $<?= number_format((float)$_rs['total_monto'], 0) ?>
                                        </span>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                        <tr class="hover:bg-slate-50 transition">
                            <td class="px-4 py-3 font-semibold text-slate-800">
                                <?= htmlspecialchars($v['nombre_cliente'] ?? '—') ?>
                                <?php if (!empty($v['contacto_cliente'])): ?>
                                    <span class="text-slate-400 font-normal">(<?= htmlspecialchars($v['contacto_cliente']) ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <a href="../imprimir_remision.php?folio=<?= urlencode($v['folio_venta']) ?>&volver=admin_v2"
                                   target="_blank"
                                   class="font-bold text-pink-600 hover:underline num">
                                    <?= htmlspecialchars(formatearFolio($v['folio_venta'])) ?>
                                </a>
                                <a href="../imprimir_remision.php?folio=<?= urlencode($v['folio_venta']) ?>&formato=ticket&volver=admin_v2"
                                   target="_blank"
                                   class="ml-1 inline-flex items-center justify-center w-5 h-5 rounded bg-slate-100 hover:bg-amber-100 text-slate-500 hover:text-amber-700 text-[10px] transition"
                                   title="Imprimir ticket">
                                    <i class="fa-solid fa-receipt"></i>
                                </a>
                                <?php if (!empty($v['pedido_id']) && !empty($v['folio_pedido'])): ?>
                                    <div class="mt-1">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold text-white" style="background-color:#6a0973;">
                                            <i class="fa-solid fa-box-open text-[9px]"></i> <?= htmlspecialchars($v['folio_pedido']) ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-slate-600 num whitespace-nowrap">
                                <?= date('d/m/Y', strtotime($v['fecha_venta'])) ?>
                            </td>
                            <td class="px-4 py-3 text-center font-bold text-slate-700 num">
                                <?= intval($v['total_piezas']) ?>
                            </td>
                            <td class="px-4 py-3 text-right font-extrabold text-emerald-600 num">
                                $<?= formatoMoneda($v['precio_de_venta']) ?>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <?php
                                $vt_total   = floatval($v['precio_de_venta']);
                                $vt_cobrado = floatval($v['total_cobrado'] ?? 0);
                                $vt_saldo   = max(0, $vt_total - $vt_cobrado);
                                if ($vt_cobrado >= $vt_total - 0.01 && $vt_cobrado > 0) {
                                    // Pagado completo
                                    $vt_clase = 'bg-emerald-100 text-emerald-700';
                                    $vt_icono = 'fa-circle-check';
                                    $vt_label = 'Pagado';
                                } elseif ($vt_cobrado > 0) {
                                    // Pago parcial
                                    $vt_clase = 'bg-amber-100 text-amber-700';
                                    $vt_icono = 'fa-hourglass-half';
                                    $vt_label = 'Parcial';
                                } else {
                                    // Sin pago
                                    $vt_clase = 'bg-rose-100 text-rose-700';
                                    $vt_icono = 'fa-circle-exclamation';
                                    $vt_label = 'Sin pago';
                                }
                                ?>
                                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-[10px] font-bold <?= $vt_clase ?>">
                                    <i class="fa-solid <?= $vt_icono ?>"></i> <?= $vt_label ?>
                                </span>
                                <?php if ($vt_cobrado > 0 && $vt_saldo > 0.01): ?>
                                    <div class="text-[10px] text-amber-600 font-semibold mt-0.5 num">
                                        Falta $<?= formatoMoneda($vt_saldo) ?>
                                    </div>
                                <?php elseif ($vt_cobrado > 0): ?>
                                    <div class="text-[10px] text-emerald-600 font-semibold mt-0.5 num">
                                        $<?= formatoMoneda($vt_cobrado) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-2 sm:px-4 py-3 text-right">
                                <div class="flex justify-end items-center gap-1.5 sm:gap-2">
                                    <button type="button"
                                            onclick="verDetalleVenta(<?= intval($v['id']) ?>)"
                                            class="inline-flex w-9 h-9 items-center justify-center rounded-lg bg-slate-100 hover:bg-pink-100 text-slate-600 hover:text-pink-600 transition shrink-0"
                                            title="Ver detalle">
                                        <i class="fa-solid fa-eye text-xs"></i>
                                    </button>
                                    <a href="../imprimir_remision.php?folio=<?= urlencode($v['folio_venta']) ?>&volver=admin_v2"
                                       target="_blank"
                                       class="inline-flex w-9 h-9 items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-800 text-slate-600 hover:text-white transition shrink-0"
                                       title="Imprimir remisión (carta)">
                                        <i class="fa-solid fa-print text-xs"></i>
                                    </a>
                                    <a href="../imprimir_remision.php?folio=<?= urlencode($v['folio_venta']) ?>&formato=ticket&volver=admin_v2"
                                       target="_blank"
                                       class="inline-flex w-9 h-9 items-center justify-center rounded-lg bg-slate-100 hover:bg-amber-200 text-slate-600 hover:text-amber-800 transition shrink-0"
                                       title="Imprimir ticket (58mm)">
                                        <i class="fa-solid fa-receipt text-xs"></i>
                                    </a>
                                    <button type="button"
                                            onclick='abrirCarrito(<?= htmlspecialchars(json_encode($v["folio_venta"]), ENT_QUOTES) ?>)'
                                            class="inline-flex w-9 h-9 items-center justify-center rounded-lg bg-slate-100 hover:bg-emerald-100 text-slate-600 hover:text-emerald-600 transition shrink-0"
                                            title="Agregar personajes">
                                        <i class="fa-solid fa-plus text-xs"></i>
                                    </button>
                                    <?php if ($rol_usuario === 'superadmin'): ?>
                                    <a href="index.php?modulo=pagos_clientes&nuevo=1&cliente_id=<?= intval($v['cliente_id']) ?>&venta_id=<?= intval($v['id']) ?>&monto=<?= urlencode($v['precio_de_venta']) ?>&volver=ventas"
                                       class="inline-flex w-9 h-9 items-center justify-center rounded-lg bg-slate-100 hover:bg-purple-100 text-slate-600 hover:text-purple-600 transition shrink-0"
                                       title="Registrar pago">
                                        <i class="fa-solid fa-money-bill-wave text-xs"></i>
                                    </a>
                                    <?php endif; ?>
                                    <?php if ($rol_usuario === 'superadmin' && intval($v['pedido_id'] ?? 0) > 0 && intval($v['num_pagos'] ?? 0) === 0): ?>
                                    <button type="button"
                                            onclick='reversarFolioAPedido(<?= intval($v["id"]) ?>, <?= htmlspecialchars(json_encode($v["folio_venta"]), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($v["folio_pedido"] ?? ""), ENT_QUOTES) ?>)'
                                            class="inline-flex w-9 h-9 items-center justify-center rounded-lg bg-slate-100 hover:bg-amber-100 text-slate-600 hover:text-amber-700 transition shrink-0"
                                            title="Reversar folio a pedido">
                                        <i class="fa-solid fa-rotate-left text-xs"></i>
                                    </button>
                                    <?php endif; ?>
                                    <?php if (intval($v['pedido_id'] ?? 0) === 0): ?>
                                    <button type="button"
                                            onclick='eliminarFolioDesdeTabla(<?= intval($v["id"]) ?>, <?= htmlspecialchars(json_encode($v["folio_venta"]), ENT_QUOTES) ?>)'
                                            class="inline-flex w-9 h-9 items-center justify-center rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition shrink-0"
                                            title="Eliminar folio">
                                        <i class="fa-solid fa-trash text-xs"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="px-4 py-12 text-center text-slate-400">
                            <i class="fa-solid fa-inbox text-3xl mb-2 block"></i>
                            No hay ventas que coincidan con los filtros.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ─── Paginación ───────────────────────────────────────────── -->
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

<!-- ─── Modal: Nueva venta ──────────────────────────────────── -->
<div id="modal-nueva-venta" class="hidden fixed inset-0 z-50">
    <!-- Overlay -->
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalNuevaVenta()"></div>

    <!-- Drawer derecho -->
    <div class="absolute right-0 top-0 h-full w-full max-w-xl bg-white shadow-2xl flex flex-col">

        <!-- Header modal -->
        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 class="font-black text-slate-900 text-base">Nueva venta</h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Precio automático según cliente / catálogo</p>
            </div>
            <button onclick="cerrarModalNuevaVenta()"
                    class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <!-- Formulario -->
<form method="POST" action="../procesar_venta.php" class="flex flex-col flex-1 min-h-0">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
    <input type="hidden" name="volver" value="admin_v2">
    <input type="hidden" name="pedido_id" value="<?= $pedido_id_url > 0 ? $pedido_id_url : '' ?>">

            <div class="flex-1 overflow-y-auto p-5 space-y-4">

                <!-- Cliente -->
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Cliente *</label>
<select name="cliente_id" id="select-cliente-modal" onchange="actualizarTotalModal()" required
        class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
    <option value="">-- Selecciona un cliente --</option>
    <?php if ($pedido_data && $pedido_data['cliente_id']): ?>
        <option value="<?= intval($pedido_data['cliente_id']) ?>" selected>
            (Cliente del pedido seleccionado)
        </option>
    <?php endif; ?>                        <?php
                        // Recargar clientes (el query anterior ya se consumió)
                        $clientes_modal = $conexion->query("SELECT id, nombre_negocio, contacto, precio_fijo FROM clientes WHERE deleted_at IS NULL ORDER BY nombre_negocio ASC");
                        if ($clientes_modal):
                            while ($c = $clientes_modal->fetch_assoc()):
                        ?>
                            <option value="<?= $c['id'] ?>" data-precio-fijo="<?= ($c['precio_fijo'] !== null && floatval($c['precio_fijo']) > 0) ? floatval($c['precio_fijo']) : '' ?>">
                                <?= htmlspecialchars($c['nombre_negocio']) ?><?= !empty($c['contacto']) ? ' (' . htmlspecialchars($c['contacto']) . ')' : '' ?>
                            </option>
                        <?php endwhile; endif; ?>
                    </select>
                </div>

                <!-- Buscador productos -->
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Productos</label>
                    <div style="position:relative;width:100%;">
                        <input type="text" id="buscador-modal"
                               oninput="filtrarProductosModal()"
                               placeholder="🔍 Buscar por nombre, código interno o de barras..."
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs mb-2 bg-slate-50 focus:ring-2 focus:ring-pink-500 focus:outline-none"
                               style="padding-right:60px;">
                        <button type="button" class="btn-voz-modal" title="Buscar por voz" style="position:absolute;right:34px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;">&#127908;</button>
                        <button type="button" class="btn-clear-modal" title="Limpiar búsqueda" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:none;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;font-weight:700;">&times;</button>
                    </div>

                    <script>
                    (function(){
                        var input = document.getElementById('buscador-modal');
                        var btnVoz = document.querySelector('.btn-voz-modal');
                        var btnClear = document.querySelector('.btn-clear-modal');
                        if (!input || !btnVoz || !btnClear) return;
                        function actualizarClear() {
                            btnClear.style.display = input.value.trim() ? 'flex' : 'none';
                        }
                        actualizarClear();
                        input.addEventListener('input', actualizarClear);
                        btnClear.addEventListener('click', function() {
                            input.value = '';
                            actualizarClear();
                            filtrarProductosModal();
                            input.focus();
                        });
                        btnVoz.addEventListener('click', function() {
                            var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
                            if (!SR) {
                                alert('Tu navegador no soporta búsqueda por voz. Usa Chrome, Edge o Safari.');
                                return;
                            }
                            var r = new SR();
                            r.lang = 'es-MX';
                            r.continuous = false;
                            r.interimResults = false;
                            btnVoz.style.background = '#ef4444';
                            btnVoz.style.color = '#fff';
                            r.onresult = function(e) {
                                input.value = e.results[0][0].transcript;
                                actualizarClear();
                                filtrarProductosModal();
                                btnVoz.style.background = '#e2e8f0';
                                btnVoz.style.color = '#64748b';
                            };
                            r.onerror = r.onend = function() {
                                btnVoz.style.background = '#e2e8f0';
                                btnVoz.style.color = '#64748b';
                            };
                            r.start();
                        });
                    })();
                    </script>
                    <div id="lista-productos-modal"
                         class="max-h-[400px] overflow-y-auto space-y-2 p-2 border border-slate-100 rounded-xl bg-slate-50">
                        <?php if ($productos_modal): while ($p = $productos_modal->fetch_assoc()):
                            $texto = strtolower($p['nombre'] . ' ' . ($p['codigo_interno'] ?? '') . ' ' . ($p['codigo_barras'] ?? ''));
                        ?>
                            <div class="item-producto-modal flex items-center justify-between bg-white p-2 rounded-lg border border-slate-200 text-xs gap-2"
                                 data-busqueda="<?= htmlspecialchars($texto) ?>">
                                <div class="flex items-center gap-2 flex-1 min-w-0">
                                    <img src="<?= htmlspecialchars($p['img']) ?>"
                                         class="w-8 h-8 object-cover rounded shrink-0"
                                         onerror="this.style.display='none'">
                                    <div class="leading-tight min-w-0">
                                        <span class="font-bold block text-slate-800 truncate"><?= htmlspecialchars($p['nombre']) ?></span>
                                        <span class="text-[10px] text-slate-400 block truncate">
                                            Int: <?= htmlspecialchars($p['codigo_interno'] ?? 'N/D') ?> ·
                                            Barras: <?= htmlspecialchars($p['codigo_barras'] ?? 'N/D') ?>
                                        </span>
                                        <span class="<?= intval($p['cantidad_disponible']) === 0 ? 'font-extrabold text-red-600' : 'text-slate-500' ?>">
                                            Stock: <strong><?= intval($p['cantidad_disponible']) ?></strong>
                                        </span>
                                    </div>
                                </div>
                                <div class="w-16 shrink-0">
                                    <input type="number"
                                           name="cantidad_pedido[<?= $p['id'] ?>]" data-precio="<?= floatval($p['precio'] ?? 300) ?>"
                                           min="0"
                                           max="<?= intval($p['cantidad_disponible']) ?>"
                                           value="0"
                                           oninput="actualizarTotalModal()"
                                           class="w-full text-center border border-slate-200 rounded-md py-1 font-bold text-slate-800 focus:ring-1 focus:ring-pink-500 focus:outline-none">
                                </div>
                            </div>
                        <?php endwhile; endif; ?>
                    </div>
                </div>

            </div>

            <!-- Footer modal: resumen en vivo + submit -->
            <div class="border-t border-slate-200 p-4 shrink-0 bg-slate-50">

                <!-- Resumen: piezas, personajes, total -->
                <div class="grid grid-cols-3 gap-2 mb-3">
                    <div class="bg-white rounded-xl px-3 py-2 border border-slate-200 text-center">
                        <div class="text-[9px] font-extrabold text-slate-400 uppercase tracking-wider">Piezas</div>
                        <div class="text-xl font-black text-slate-900 num" id="piezas-modal">0</div>
                    </div>
                    <div class="bg-white rounded-xl px-3 py-2 border border-slate-200 text-center">
                        <div class="text-[9px] font-extrabold text-slate-400 uppercase tracking-wider">Personajes</div>
                        <div class="text-xl font-black text-slate-900 num" id="personajes-modal">0</div>
                    </div>
                    <div class="bg-gradient-to-br from-pink-50 to-purple-50 rounded-xl px-3 py-2 border border-pink-200 text-center">
                        <div class="text-[9px] font-extrabold text-pink-700 uppercase tracking-wider">Total</div>
                        <div class="text-xl font-black text-pink-700 num">$<span id="total-modal">0</span></div>
                    </div>
                </div>

                <button type="submit"
                        onclick="return confirm('Confirmar pedido y descontar stock?');"
                        class="w-full py-3 bg-gradient-to-r from-pink-600 to-purple-600 hover:from-pink-700 hover:to-purple-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                    <i class="fa-solid fa-file-invoice-dollar"></i>
                    Procesar venta
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function abrirModalNuevaVenta() {
        document.getElementById('modal-nueva-venta').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function cerrarModalNuevaVenta() {
        document.getElementById('modal-nueva-venta').classList.add('hidden');
        document.body.style.overflow = '';
    }

    function filtrarProductosModal() {
        const q = document.getElementById('buscador-modal').value.toLowerCase().trim();
        document.querySelectorAll('.item-producto-modal').forEach(el => {
            const texto = el.dataset.busqueda || '';
            el.style.display = texto.includes(q) ? '' : 'none';
        });
    }

    function actualizarTotalModal() {
        let total = 0;
        let piezas = 0;
        let personajes = 0;

        const selCli = document.getElementById('select-cliente-modal');
        const optCli = selCli ? selCli.options[selCli.selectedIndex] : null;
        const pfRaw  = optCli ? optCli.getAttribute('data-precio-fijo') : '';
        const precioFijoCliente = (pfRaw && parseFloat(pfRaw) > 0) ? parseFloat(pfRaw) : null;

        document.querySelectorAll('#lista-productos-modal input[type="number"]').forEach(inp => {
            const cant = parseInt(inp.value) || 0;
            if (cant > 0) {
                const precioProd = parseFloat(inp.getAttribute('data-precio')) || 300;
                const pu = (precioFijoCliente !== null) ? precioFijoCliente : precioProd;
                total += cant * pu;
                piezas += cant;
                personajes++;
            }
        });

        document.getElementById('total-modal').textContent = total.toLocaleString('es-MX');
        document.getElementById('piezas-modal').textContent = piezas;
        document.getElementById('personajes-modal').textContent = personajes;
    }

    // Cerrar modal con Escape
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') cerrarModalNuevaVenta();
    });
</script>
<!-- ─── Modal: Detalle de venta (editable) ────────────── -->
<div id="modal-detalle-venta" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalDetalle()"></div>
    <div class="absolute right-0 top-0 h-full w-full max-w-2xl bg-white shadow-2xl flex flex-col">
        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 class="font-black text-slate-900 text-base">
                    <i class="fa-solid fa-receipt text-pink-600"></i> Detalle de venta
                </h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider" id="detalle-folio">—</p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" onclick="eliminarFolioActual()" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-red-100 hover:bg-red-200 text-red-700 font-bold text-xs transition">
                    <i class="fa-solid fa-trash"></i> Eliminar folio
                </button>
                <button onclick="cerrarModalDetalle()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
        </div>
        <div id="detalle-cuerpo" class="flex-1 overflow-y-auto p-5 space-y-4">
            <div class="text-center text-slate-400 py-12">
                <i class="fa-solid fa-spinner fa-spin text-2xl"></i>
                <p class="mt-2 text-xs">Cargando...</p>
            </div>
        </div>
        <div class="border-t border-slate-200 p-5 shrink-0 bg-slate-50">
            <div class="flex items-center justify-between gap-3 mb-3">
                <div class="flex gap-2">
                    <button type="button" onclick="abrirModalAgregarProducto()" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-pink-600 hover:bg-pink-700 text-white font-bold text-xs transition">
                        <i class="fa-solid fa-plus"></i> Agregar personaje
                    </button>
                    <button type="button" onclick="cambiarPrecio()" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs transition" title="Cambia el precio a TODOS los productos del folio">
                        <i class="fa-solid fa-tag"></i> Cambiar precio del folio
                    </button>
                </div>
                <div class="text-right">
                    <div class="text-xs font-bold text-slate-500 uppercase tracking-wider">Total del folio</div>
                    <div class="text-xl md:text-2xl font-black text-pink-600 num">$<span id="detalle-total">0</span></div>
                </div>
            </div>
            <div class="flex items-center justify-end">
                <a id="btn-imprimir-remision"
                   href="#"
                   target="_blank"
                   class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs transition shrink-0">
                    <i class="fa-solid fa-print"></i>
                    <span>Imprimir remisión</span>
                </a>
            </div>
        </div>
    </div>
</div>

<!-- ─── Modal: Agregar producto al folio ────────────── -->
<div id="modal-agregar-producto" class="hidden fixed inset-0 z-[60]">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalAgregarProducto()"></div>
    <div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg pointer-events-auto max-h-[85vh] flex flex-col">
            <div class="h-14 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
                <div>
                    <h3 class="font-black text-slate-900 text-base">
                        <i class="fa-solid fa-plus-circle text-pink-600"></i> Agregar personaje
                    </h3>
                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">
                        Folio <span id="agregar-folio-label">—</span>
                    </p>
                </div>
                <button onclick="cerrarModalAgregarProducto()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="p-4 border-b border-slate-200 shrink-0">
                <input type="text" id="buscador-agregar" oninput="filtrarProductosAgregar()" placeholder="🔍 Buscar producto..."
                       class="w-full border border-slate-200 rounded-lg px-3 py-2 text-xs focus:ring-2 focus:ring-pink-500 focus:outline-none">
            </div>
            <div id="lista-productos-agregar" class="flex-1 overflow-y-auto p-3 space-y-2">
                <?php if (isset($productos_modal) && $productos_modal && $productos_modal->num_rows > 0):
                    $productos_modal->data_seek(0);
                    while ($p = $productos_modal->fetch_assoc()):
                        $texto = strtolower($p['nombre'] . ' ' . ($p['codigo_interno'] ?? '') . ' ' . ($p['codigo_barras'] ?? ''));
                ?>
                    <div class="item-producto-agregar flex items-center justify-between bg-white p-2 rounded-lg border border-slate-200 text-xs gap-2"
                         data-busqueda="<?= htmlspecialchars($texto) ?>"
                         data-producto-id="<?= intval($p['id']) ?>"
                         data-producto-nombre="<?= htmlspecialchars($p['nombre']) ?>">
                        <div class="flex items-center gap-2 flex-1 min-w-0">
                            <img src="<?= htmlspecialchars($p['img']) ?>" class="w-8 h-8 object-cover rounded shrink-0" onerror="this.style.display='none'">
                            <div class="leading-tight min-w-0">
                                <span class="font-bold block text-slate-800 truncate"><?= htmlspecialchars($p['nombre']) ?></span>
                                <span class="text-[10px] text-slate-400">
                                    Stock: <strong class="<?= intval($p['cantidad_disponible']) === 0 ? 'text-red-600' : 'text-slate-500' ?>"><?= intval($p['cantidad_disponible']) ?></strong>
                                </span>
                            </div>
                        </div>
                        <div class="flex items-center gap-1 shrink-0">
                            <input type="number" min="1" max="<?= intval($p['cantidad_disponible']) ?>" value="1"
                                   class="cantidad-agregar w-16 text-center border rounded-md py-1 font-bold text-slate-800 text-xs">
                            <button type="button" onclick="agregarProductoAlFolio(<?= intval($p['id']) ?>, this)"
                                    class="px-2 py-1 rounded-md bg-emerald-500 hover:bg-emerald-600 text-white font-bold text-[10px]">
                                <i class="fa-solid fa-plus"></i>
                            </button>
                        </div>
                    </div>
                <?php endwhile; endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ─── Modal: Carrito de personajes ────────────── -->
<div id="modal-carrito" class="hidden fixed inset-0 z-[70]">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarCarrito()"></div>
    <div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl pointer-events-auto max-h-[90vh] flex flex-col">
            <div class="h-14 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
                <div>
                    <h3 class="font-black text-slate-900 text-base">
                        <i class="fa-solid fa-cart-plus text-emerald-600"></i> Agregar personajes
                    </h3>
                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">
                        Folio <span id="carrito-folio">—</span>
                    </p>
                </div>
                <button onclick="cerrarCarrito()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="p-3 border-b border-slate-200 shrink-0">
                <input type="text" id="carrito-buscador" oninput="filtrarCarrito()" placeholder="🔍 Buscar producto..."
                       class="w-full border border-slate-200 rounded-lg px-3 py-2 text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">
            </div>
            <div id="carrito-lista" class="flex-1 overflow-y-auto p-3 space-y-2" style="min-height:180px;max-height:300px">
                <?php if (isset($productos_modal) && $productos_modal && $productos_modal->num_rows > 0):
                    $productos_modal->data_seek(0);
                    while ($p = $productos_modal->fetch_assoc()):
                        $texto = strtolower($p['nombre'] . ' ' . ($p['codigo_interno'] ?? '') . ' ' . ($p['codigo_barras'] ?? ''));
                        $stock_actual = intval($p['cantidad_disponible']);
                ?>
                    <div class="item-carrito flex items-center justify-between bg-white p-2 rounded-lg border border-slate-200 text-xs gap-2"
                         data-busqueda="<?= htmlspecialchars($texto) ?>">
                        <div class="flex items-center gap-2 flex-1 min-w-0">
                            <img src="<?= htmlspecialchars($p['img']) ?>" class="w-8 h-8 object-cover rounded shrink-0" onerror="this.style.display='none'">
                            <div class="leading-tight min-w-0">
                                <span class="font-bold block text-slate-800 truncate"><?= htmlspecialchars($p['nombre']) ?></span>
                                <span class="text-[10px] text-slate-400">
                                    Stock: <strong class="<?= $stock_actual === 0 ? 'text-red-600' : ($stock_actual < 3 ? 'text-amber-600' : 'text-slate-500') ?>"><?= $stock_actual ?></strong>
                                </span>
                            </div>
                        </div>
                        <button type="button"
                                onclick='agregarAlCarrito(<?= intval($p["id"]) ?>, <?= htmlspecialchars(json_encode($p["nombre"]), ENT_QUOTES) ?>, <?= $stock_actual ?>)'
                                class="px-3 py-1.5 rounded-md bg-emerald-500 hover:bg-emerald-600 text-white font-bold text-[10px] shrink-0"
                                <?= $stock_actual === 0 ? 'disabled style="opacity:.4;cursor:not-allowed"' : '' ?>>
                            <i class="fa-solid fa-plus"></i> Agregar
                        </button>
                    </div>
                <?php endwhile; endif; ?>
            </div>
            <div id="carrito-panel" class="px-4 py-3 border-t border-slate-200 bg-slate-50 max-h-[220px] overflow-y-auto">
                <div class="text-center text-slate-400 text-xs py-4">🛒 Carrito vacío — agrega personajes desde la lista</div>
            </div>
            <div class="p-4 border-t border-slate-200 flex gap-2 shrink-0">
                <button type="button" onclick="cerrarCarrito()"
                        class="px-5 py-2.5 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">
                    Cancelar
                </button>
                <button type="button" id="btn-confirmar-carrito" onclick="confirmarCarrito()" disabled
                        class="flex-1 py-2.5 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider opacity-50 cursor-not-allowed">
                    Agregar 0 al folio
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    let _folioActual = '';
    let _ventaIdActual = 0;
    let _precioActual = 300;

    // ═══ Carrito de personajes ═══
    let _carrito = {};
    let _carritoFolio = '';
    let _carritoPrecio = 300;

    function abrirCarrito(folio) {
        _carritoFolio = folio;
        _carritoPrecio = 300;
        _carrito = {};
        document.getElementById('carrito-folio').textContent = folio;
        document.getElementById('carrito-buscador').value = '';
        document.getElementById('modal-carrito').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        filtrarCarrito();
        actualizarCarrito();
        setTimeout(() => document.getElementById('carrito-buscador').focus(), 100);
    }

    function cerrarCarrito() {
        document.getElementById('modal-carrito').classList.add('hidden');
        document.body.style.overflow = '';
        _carrito = {};
    }

    function filtrarCarrito() {
        const q = document.getElementById('carrito-buscador').value.toLowerCase().trim();
        document.querySelectorAll('#carrito-lista .item-carrito').forEach(el => {
            const t = el.dataset.busqueda || '';
            el.style.display = (!q || t.includes(q)) ? '' : 'none';
        });
    }

    function agregarAlCarrito(id, nombre, stock) {
        if (_carrito[id]) {
            if (_carrito[id].cantidad >= stock) {
                alert('Stock máximo alcanzado para: ' + nombre);
                return;
            }
            _carrito[id].cantidad++;
        } else {
            _carrito[id] = { nombre: nombre, cantidad: 1, stock: stock };
        }
        actualizarCarrito();
    }

    function quitarDelCarrito(id) {
        delete _carrito[id];
        actualizarCarrito();
    }

    function cambiarCantidadCarrito(id, delta) {
        if (!_carrito[id]) return;
        _carrito[id].cantidad += delta;
        if (_carrito[id].cantidad <= 0) {
            delete _carrito[id];
        } else if (_carrito[id].cantidad > _carrito[id].stock) {
            _carrito[id].cantidad = _carrito[id].stock;
        }
        actualizarCarrito();
    }

    function actualizarCarrito() {
        const panel = document.getElementById('carrito-panel');
        const btn = document.getElementById('btn-confirmar-carrito');
        const ids = Object.keys(_carrito);

        if (ids.length === 0) {
            panel.innerHTML = '<div class="text-center text-slate-400 text-xs py-4">🛒 Carrito vacío — agrega personajes desde la lista</div>';
            btn.textContent = 'Agregar 0 al folio';
            btn.disabled = true;
            btn.classList.add('opacity-50', 'cursor-not-allowed');
            return;
        }

        let html = '<div class="text-xs font-bold text-slate-700 mb-2">🛒 Carrito (' + ids.length + ' modelo' + (ids.length === 1 ? '' : 's') + ')</div>';
        let total = 0;
        let piezas = 0;

        ids.forEach(id => {
            const item = _carrito[id];
            const subtotal = item.cantidad * _carritoPrecio;
            total += subtotal;
            piezas += item.cantidad;
            html += '<div class="flex items-center gap-2 py-1 text-xs">';
            html += '<span class="font-semibold text-slate-800 truncate flex-1">' + escaparHTML(item.nombre) + '</span>';
            html += '<button onclick="cambiarCantidadCarrito(' + id + ', -1)" class="w-6 h-6 rounded bg-slate-200 hover:bg-slate-300 font-black text-slate-700">−</button>';
            html += '<span class="w-8 text-center font-black">' + item.cantidad + '</span>';
            html += '<button onclick="cambiarCantidadCarrito(' + id + ', 1)" class="w-6 h-6 rounded bg-slate-200 hover:bg-slate-300 font-black text-slate-700">+</button>';
            html += '<span class="font-bold text-slate-700 w-20 text-right">$ ' + subtotal.toLocaleString('es-MX') + '</span>';
            html += '<button onclick="quitarDelCarrito(' + id + ')" class="ml-1 text-red-500 hover:text-red-700 w-6"><i class="fa-solid fa-xmark"></i></button>';
            html += '</div>';
        });

        html += '<div class="border-t border-slate-200 pt-2 mt-2 flex justify-between text-sm font-black">';
        html += '<span>Total (' + piezas + ' pieza' + (piezas === 1 ? '' : 's') + ')</span>';
        html += '<span class="text-emerald-600">$ ' + total.toLocaleString('es-MX') + '</span>';
        html += '</div>';

        panel.innerHTML = html;
        btn.textContent = 'Agregar ' + ids.length + ' al folio';
        btn.disabled = false;
        btn.classList.remove('opacity-50', 'cursor-not-allowed');
    }

    function confirmarCarrito() {
        const ids = Object.keys(_carrito);
        if (ids.length === 0) return;

        const btn = document.getElementById('btn-confirmar-carrito');
        btn.disabled = true;
        btn.textContent = 'Guardando...';

        const items = ids.map(id => ({ producto_id: parseInt(id), cantidad: _carrito[id].cantidad }));

        const fd = new FormData();
        fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
        fd.append('volver', 'admin_v2');
        fd.append('folio', _carritoFolio);
        fd.append('precio_unitario', _carritoPrecio);
        fd.append('items', JSON.stringify(items));

        fetch('../agregar_multiples_folio.php', { method: 'POST', body: fd })
            .then(() => recargarManteniendoEstado('exito=productos_agregados'))
            .catch(() => { alert('Error de red'); btn.disabled = false; actualizarCarrito(); });
    }

    function verDetalleVenta(venta_id) {
        if (!venta_id) return;
        _ventaIdActual = venta_id;
        document.getElementById('modal-detalle-venta').classList.remove('hidden');
        document.body.style.overflow = 'hidden';

        const cuerpo = document.getElementById('detalle-cuerpo');
        cuerpo.innerHTML = '<div class="text-center text-slate-400 py-12"><i class="fa-solid fa-spinner fa-spin text-2xl"></i><p class="mt-2 text-xs">Cargando...</p></div>';

        fetch('venta_detalle.php?id=' + venta_id)
            .then(r => r.json())
            .then(data => {
                if (!data.ok) {
                    cuerpo.innerHTML = '<div class="text-red-600 text-center py-8">Error: ' + (data.error || 'desconocido') + '</div>';
                    return;
                }
                const v = data.venta;
                _folioActual = v.folio;
                // Guardar precio actual del primer producto (aplica a todo el folio)
                _precioActual = (data.productos.length > 0) ? Number(data.productos[0].precio_unitario) : 300;
                document.getElementById('detalle-folio').textContent = v.folio;
                document.getElementById('agregar-folio-label').textContent = v.folio;
                document.getElementById('btn-imprimir-remision').href = '../imprimir_remision.php?folio=' + encodeURIComponent(v.folio) + '&volver=admin_v2';
                document.getElementById('detalle-total').textContent = Number(v.precio_de_venta).toLocaleString('es-MX');

                // Info del cliente
                let html = '<div class="bg-slate-50 rounded-xl p-3 border border-slate-200 text-xs space-y-1">';
                html += '<div><strong>Cliente:</strong> ' + escaparHTML(v.nombre_cliente) + '</div>';
                if (v.contacto_cliente) html += '<div><strong>Contacto:</strong> ' + escaparHTML(v.contacto_cliente) + '</div>';
                if (v.telefono_cliente) html += '<div><strong>Teléfono:</strong> ' + escaparHTML(v.telefono_cliente) + '</div>';
                html += '<div><strong>Fecha:</strong> ' + new Date(v.fecha).toLocaleString('es-MX') + '</div>';
                html += '<div><strong>Piezas:</strong> ' + v.total_piezas + '</div>';
                html += '</div>';

                // Productos editables
                html += '<div class="space-y-2">';
                if (data.productos.length === 0) {
                    html += '<div class="text-center text-slate-400 py-8 text-xs">Este folio no tiene productos. Usa "Agregar personaje".</div>';
                } else {
                    data.productos.forEach(p => {
                        const stockInfo = '';
                        html += '<div class="bg-white rounded-xl p-3 border border-slate-200 hover:border-pink-200 transition">';
                        html += '<div class="flex items-center gap-3">';

                        html += '<div class="flex-1 min-w-0">';
                        html += '<div class="font-bold text-sm text-slate-800 truncate">' + escaparHTML(p.nombre) + '</div>';
                        if (p.codigo_interno) html += '<div class="text-[10px] text-slate-400">Int: ' + escaparHTML(p.codigo_interno) + '</div>';
                        html += '</div>';

                        // Cantidad
                        html += '<div class="flex items-center gap-1">';
                        html += '<label class="text-[10px] font-bold text-slate-500">Cant:</label>';
                        html += '<input type="number" min="0" value="' + p.cantidad + '" id="cant-' + p.producto_id + '" ' +
                                'class="w-16 text-center border rounded-md py-1 font-bold text-slate-800 text-xs focus:ring-1 focus:ring-pink-500 focus:outline-none">';
                        html += '<button type="button" onclick="guardarCantidad(' + p.producto_id + ')" ' +
                                'class="w-7 h-7 inline-flex items-center justify-center rounded-md bg-emerald-100 hover:bg-emerald-200 text-emerald-700 transition" title="Guardar cantidad">' +
                                '<i class="fa-solid fa-check text-xs"></i></button>';
                        html += '</div>';

                        // Precio (solo lectura, se cambia desde el footer)
                        html += '<div class="flex items-center gap-1">';
                        html += '<label class="text-[10px] font-bold text-slate-500">P.U.:</label>';
                        html += '<input type="number" min="0" step="0.01" value="' + Number(p.precio_unitario) + '" id="pu-' + p.producto_id + '" ' +
                                'class="w-20 text-center border rounded-md py-1 font-bold text-slate-800 text-xs focus:ring-1 focus:ring-pink-500 focus:outline-none">';
                        html += '<button type="button" onclick="guardarPrecioProducto(' + p.producto_id + ')" ' +
                                'class="w-7 h-7 inline-flex items-center justify-center rounded-md bg-emerald-100 hover:bg-emerald-200 text-emerald-700 transition" title="Guardar precio unitario">' +
                                '<i class="fa-solid fa-check text-xs"></i></button>';
                        html += '</div>';

                        // Subtotal
                        html += '<div class="text-right text-xs w-20">';
                        html += '<div class="font-extrabold text-emerald-600">$' + Number(p.subtotal).toLocaleString('es-MX') + '</div>';
                        html += '</div>';

                        // Botón eliminar
                        html += '<button type="button" onclick="eliminarProductoDelFolio(' + p.producto_id + ')" ' +
                                'class="w-7 h-7 inline-flex items-center justify-center rounded-md bg-red-100 hover:bg-red-200 text-red-700 transition" title="Quitar del folio">' +
                                '<i class="fa-solid fa-trash text-xs"></i></button>';

                        html += '</div>';

                        html += '</div>';
                    });
                }
                html += '</div>';

                cuerpo.innerHTML = html;
            })
            .catch(err => {
                cuerpo.innerHTML = '<div class="text-red-600 text-center py-8">Error de red</div>';
            });
    }

    // ═══ Guardar cantidad ═══
    function guardarCantidad(producto_id) {
        const cant = parseInt(document.getElementById('cant-' + producto_id).value) || 0;
        const fd = new FormData();
        fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
        fd.append('volver', 'admin_v2');
        fd.append('folio_modificar', _folioActual);
        fd.append('producto_modificar', producto_id);
        fd.append('nueva_cantidad', cant);

        fetch('../modificar_producto_folio.php', { method: 'POST', body: fd })
            .then(() => recargarManteniendoEstado('exito=producto_modificado'))
            .catch(() => alert('Error de red'));
    }

    // ═══ Cambiar precio a TODO el folio (con prompt) ═══
    function guardarPrecioProducto(producto_id) {
        const inputEl = document.getElementById('pu-' + producto_id);
        const nuevoPrecio = parseFloat(inputEl ? inputEl.value : '');
        if (isNaN(nuevoPrecio) || nuevoPrecio < 0) {
            alert('Precio inválido');
            return;
        }
        if (nuevoPrecio > 100000) {
            alert('Precio fuera de rango (máx. 0,000)');
            return;
        }

        const fd = new FormData();
        fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
        fd.append('volver', 'admin_v2');
        fd.append('folio', _folioActual);
        fd.append('producto_id', producto_id);
        fd.append('nuevo_precio', nuevoPrecio);

        fetch('../actualizar_precio_venta.php', { method: 'POST', body: fd })
            .then(() => recargarManteniendoEstado('exito=precio_actualizado'))
            .catch(() => alert('Error de red'));
    }

    function cambiarPrecio() {
        const input = prompt(
            'Nuevo precio unitario para TODOS los productos del folio:',
            _precioActual
        );
        if (input === null) return;  // Canceló

        const nuevoPrecio = parseFloat(input);
        if (isNaN(nuevoPrecio) || nuevoPrecio < 0) {
            alert('Precio inválido');
            return;
        }
        if (nuevoPrecio > 100000) {
            alert('Precio fuera de rango (máx. $100,000)');
            return;
        }

        const fd = new FormData();
        fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
        fd.append('volver', 'admin_v2');
        fd.append('folio', _folioActual);
        fd.append('nuevo_precio', nuevoPrecio);

        fetch('../actualizar_precio_venta.php', { method: 'POST', body: fd })
            .then(() => recargarManteniendoEstado('exito=precio_actualizado'))
            .catch(() => alert('Error de red'));
    }

    // ═══ Eliminar producto del folio (cantidad=0) ═══
    function eliminarProductoDelFolio(producto_id) {
        if (!confirm('¿Quitar este producto del folio?')) return;
        const fd = new FormData();
        fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
        fd.append('volver', 'admin_v2');
        fd.append('folio_modificar', _folioActual);
        fd.append('producto_modificar', producto_id);
        fd.append('nueva_cantidad', 0);

        fetch('../modificar_producto_folio.php', { method: 'POST', body: fd })
            .then(() => recargarManteniendoEstado('exito=producto_modificado'))
            .catch(() => alert('Error de red'));
    }

    // ═══ Eliminar folio completo ═══
    function reversarFolioAPedido(venta_id, folio, folioPedido) {
        if (!confirm('↩️ ¿Reversar el folio ' + folio + ' al pedido ' + folioPedido + '?\n\nSe devolverá el stock al inventario y las piezas volverán a quedar pendientes en el pedido para volver a surtirlas.')) return;

        const fd = new FormData();
        fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
        fd.append('folio', folio);

        fetch('../reversar_folio_pedido.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    recargarManteniendoEstado('exito=folio_reversado');
                } else {
                    alert('⚠️ ' + (data.error || 'No se pudo reversar el folio.'));
                }
            })
            .catch(() => alert('Error de red al reversar el folio.'));
    }

    function eliminarFolioDesdeTabla(venta_id, folio) {
        if (!confirm('⚠️ ¿Eliminar el folio ' + folio + '?\n\nSe restaurará el stock de todos los productos.')) return;

        const fd = new FormData();
        fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
        fd.append('volver', 'admin_v2');
        fd.append('ajax', '1');
        fd.append('folio', folio);

        fetch('../eliminar_folio.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    recargarManteniendoEstado('exito=folio_eliminado');
                } else {
                    alert('⚠️ ' + (data.error || 'No se pudo eliminar el folio.'));
                }
            })
            .catch(() => alert('Error de red'));
    }

    function eliminarFolioActual() {
        if (!confirm('⚠️ ¿Eliminar TODO el folio ' + _folioActual + '?\n\nSe restaurará el stock de todos los productos.')) return;
        const fd = new FormData();
        fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
        fd.append('volver', 'admin_v2');
        fd.append('ajax', '1');
        fd.append('folio', _folioActual);

        fetch('../eliminar_folio.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    recargarManteniendoEstado('exito=folio_eliminado');
                } else {
                    alert('⚠️ ' + (data.error || 'No se pudo eliminar el folio.'));
                }
            })
            .catch(() => alert('Error de red'));
    }

    // ═══ Modal Agregar producto ═══
    function abrirModalAgregarProducto() {
        document.getElementById('modal-agregar-producto').classList.remove('hidden');
        document.getElementById('buscador-agregar').value = '';
        filtrarProductosAgregar();
        setTimeout(() => document.getElementById('buscador-agregar').focus(), 100);
    }

    function cerrarModalAgregarProducto() {
        document.getElementById('modal-agregar-producto').classList.add('hidden');
    }

    function filtrarProductosAgregar() {
        const q = document.getElementById('buscador-agregar').value.toLowerCase().trim();
        document.querySelectorAll('.item-producto-agregar').forEach(el => {
            const t = el.dataset.busqueda || '';
            el.style.display = t.includes(q) ? '' : 'none';
        });
    }

    function agregarProductoAlFolio(producto_id, btn) {
        const item = btn.closest('.item-producto-agregar');
        const cant = parseInt(item.querySelector('.cantidad-agregar').value) || 0;
        if (cant <= 0) { alert('Ingresa una cantidad'); return; }

        btn.disabled = true;
        const fd = new FormData();
        fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
        fd.append('volver', 'admin_v2');
        fd.append('folio', _folioActual);
        fd.append('producto_id', producto_id);
        fd.append('cantidad', cant);

        fetch('../agregar_producto_folio.php', { method: 'POST', body: fd })
            .then(() => recargarManteniendoEstado('exito=producto_agregado'))
            .catch(() => { alert('Error de red'); btn.disabled = false; });
    }

    function cerrarModalDetalle() {
        document.getElementById('modal-detalle-venta').classList.add('hidden');
        document.body.style.overflow = '';
    }

    function escaparHTML(s) {
        const div = document.createElement('div');
        div.textContent = s == null ? '' : String(s);
        return div.innerHTML;
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') cerrarModalDetalle();
    });
</script>
