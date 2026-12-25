<?php
require_once __DIR__ . '/includes/guard.php';
// Módulo Pagos Recibidos — admin_v2
// Solo superadmin
// Espera: $conexion, $rol_usuario, $nombre_usuario, $modulo

if ($rol_usuario !== 'superadmin') {
    echo '<div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded-xl">No tienes permiso para ver este módulo.</div>';
    return;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token  = $_SESSION['csrf_token'];
$usuario_id  = intval($_SESSION['admin_id'] ?? 1);

// ─── POST handler (guardar / editar / eliminar) ────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $volver_post = trim($_POST['volver'] ?? $_GET['volver'] ?? '');

    $redir_prg = static function (string $url): void {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (!headers_sent()) {
            header('Location: ' . $url, true, 303);
            exit;
        }
        echo '<!doctype html><meta charset="utf-8"><script>window.location.replace('
            . json_encode($url, JSON_UNESCAPED_SLASHES)
            . ');</script>';
        exit;
    };

    if (!isset($_POST['csrf_token']) || !hash_equals($csrf_token, $_POST['csrf_token'])) {
        $redir_prg($volver_post === 'ventas'
            ? 'index.php?modulo=ventas&error=csrf'
            : 'index.php?modulo=pagos_clientes&error=csrf');
    }

    $accion = $_POST['accion'] ?? '';

    // Detectar columna de baja lógica en pagos_recibidos (ventas no usa deleted_at)
    $pr_has_deleted_at = false;
    $colRes = $conexion->query("SHOW COLUMNS FROM `pagos_recibidos` LIKE 'deleted_at'");
    if ($colRes && $colRes->num_rows > 0) {
        $pr_has_deleted_at = true;
    }
    $pr_activo_where = $pr_has_deleted_at ? ' AND deleted_at IS NULL' : '';

    if ($accion === 'guardar' || $accion === 'editar') {
        $id          = intval($_POST['id'] ?? 0);
        $cliente_id  = intval($_POST['cliente_id'] ?? 0);
        $venta_id    = intval($_POST['venta_id'] ?? 0);
        $monto       = round(floatval(str_replace(',', '', $_POST['monto'] ?? '0')), 2);
        $fecha_pago  = trim($_POST['fecha_pago'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_pago)) $fecha_pago .= ' 00:00:00';
        $metodo_pago = trim($_POST['metodo_pago'] ?? 'efectivo');
        $referencia  = trim($_POST['referencia'] ?? '');
        $nota        = trim($_POST['nota'] ?? '');

        $metodos_validos = ['efectivo','transferencia','cheque','tarjeta','otro'];
        if (!in_array($metodo_pago, $metodos_validos, true)) {
            $metodo_pago = 'otro';
        }

        $destino_ok = ($volver_post === 'ventas')
            ? 'index.php?modulo=ventas&ok=pago'
            : 'index.php?modulo=pagos_clientes&ok=1';

        if ($cliente_id > 0 && $monto > 0 && $fecha_pago !== '') {
            $venta_id_sql   = $venta_id > 0 ? $venta_id : null;
            $usuario_id_sql = isset($usuario_id) ? intval($usuario_id) : 0;

            $conexion->begin_transaction();
            try {
                if ($accion === 'guardar') {
                    if ($venta_id > 0) {
                        $stV = $conexion->prepare("SELECT precio_de_venta FROM ventas WHERE id = ? FOR UPDATE");
                        if (!$stV) {
                            throw new RuntimeException('Error preparando consulta de venta');
                        }
                        $stV->bind_param('i', $venta_id);
                        $stV->execute();
                        $rowV = $stV->get_result()->fetch_assoc();
                        $stV->close();

                        if (!$rowV) {
                            $conexion->rollback();
                            $redir_prg($volver_post === 'ventas'
                                ? 'index.php?modulo=ventas&error=venta_no_encontrada'
                                : 'index.php?modulo=pagos_clientes&error=venta_no_encontrada');
                        }

                        $total_folio = round(floatval($rowV['precio_de_venta']), 2);
                        $sqlSum = "SELECT COALESCE(SUM(monto), 0) AS pagado FROM pagos_recibidos WHERE venta_id = ?" . $pr_activo_where;
                        $stP = $conexion->prepare($sqlSum);
                        if (!$stP) {
                            throw new RuntimeException('Error preparando suma de pagos');
                        }
                        $stP->bind_param('i', $venta_id);
                        $stP->execute();
                        $pagado_folio = round(floatval($stP->get_result()->fetch_assoc()['pagado'] ?? 0), 2);
                        $stP->close();

                        $saldo_folio = round($total_folio - $pagado_folio, 2);
                        if ($monto > ($saldo_folio + 0.009)) {
                            $conexion->rollback();
                            $redir_prg($volver_post === 'ventas'
                                ? 'index.php?modulo=pagos_clientes&volver=ventas&nuevo=1&cliente_id=' . $cliente_id . '&venta_id=' . $venta_id . '&error=excede_saldo'
                                : 'index.php?modulo=pagos_clientes&error=excede_saldo');
                        }
                    }

                    $sql = "INSERT INTO pagos_recibidos (cliente_id, venta_id, monto, fecha_pago, metodo_pago, referencia, nota, usuario_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                    $stmt = $conexion->prepare($sql);
                    if (!$stmt) {
                        throw new RuntimeException('Error preparando INSERT de pago');
                    }
                    $stmt->bind_param('iidssssi', $cliente_id, $venta_id_sql, $monto, $fecha_pago, $metodo_pago, $referencia, $nota, $usuario_id_sql);
                    $stmt->execute();
                    $stmt->close();
                } else {
                    $sql = "UPDATE pagos_recibidos SET cliente_id=?, venta_id=?, monto=?, fecha_pago=?, metodo_pago=?, referencia=?, nota=? WHERE id=?" . $pr_activo_where;
                    $stmt = $conexion->prepare($sql);
                    if (!$stmt) {
                        throw new RuntimeException('Error preparando UPDATE de pago');
                    }
                    $stmt->bind_param('iidssssi', $cliente_id, $venta_id_sql, $monto, $fecha_pago, $metodo_pago, $referencia, $nota, $id);
                    $stmt->execute();
                    $stmt->close();
                }

                $conexion->commit();
            } catch (Throwable $e) {
                $conexion->rollback();
                error_log('[pagos_clientes PRG] ' . $e->getMessage());
                $redir_prg($volver_post === 'ventas'
                    ? 'index.php?modulo=ventas&error=validacion_pago'
                    : 'index.php?modulo=pagos_clientes&error=validacion_pago');
            }
        }

        $redir_prg($destino_ok);
    }

    if ($accion === 'eliminar') {
        $id = intval($_POST['id'] ?? 0);
        if ($id > 0 && $pr_has_deleted_at) {
            $conexion->begin_transaction();
            try {
                $sql = "UPDATE pagos_recibidos SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL";
                $stmt = $conexion->prepare($sql);
                if (!$stmt) {
                    throw new RuntimeException('Error preparando baja de pago');
                }
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();
                $conexion->commit();
            } catch (Throwable $e) {
                $conexion->rollback();
                error_log('[pagos_clientes delete] ' . $e->getMessage());
            }
        }
        $redir_prg('index.php?modulo=pagos_clientes&ok=1');
    }
}
// ─── Filtros ────────────────────────────────────────────────
$buscar       = trim($_GET['buscar'] ?? '');
$fecha_desde  = trim($_GET['fecha_desde'] ?? '');
$fecha_hasta  = trim($_GET['fecha_hasta'] ?? '');
$cliente_id   = intval($_GET['cliente_id'] ?? 0);
$metodo_pago  = trim($_GET['metodo_pago'] ?? '');

// ─── Paginación ─────────────────────────────────────────────
$pagina     = max(1, intval($_GET['pagina'] ?? 1));
$por_pagina = 30;
$offset     = ($pagina - 1) * $por_pagina;

// ─── WHERE dinámico ─────────────────────────────────────────
$where  = ['p.deleted_at IS NULL'];
$params = [];
$types  = '';

if ($buscar !== '') {
    $where[]  = "(cl.nombre_negocio LIKE ? OR p.referencia LIKE ? OR p.nota LIKE ? OR EXISTS (SELECT 1 FROM ventas vb WHERE vb.id = p.venta_id AND vb.folio_venta LIKE ?))";
    $like     = '%' . $buscar . '%';
    $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
    $types   .= 'ssss';
}
if ($fecha_desde !== '') {
    $where[]  = "DATE(p.fecha_pago) >= ?";
    $params[] = $fecha_desde;
    $types   .= 's';
}
if ($fecha_hasta !== '') {
    $where[]  = "DATE(p.fecha_pago) <= ?";
    $params[] = $fecha_hasta;
    $types   .= 's';
}
if ($cliente_id > 0) {
    $where[]  = "p.cliente_id = ?";
    $params[] = $cliente_id;
    $types   .= 'i';
}
if ($metodo_pago !== '') {
    $where[]  = "p.metodo_pago = ?";
    $params[] = $metodo_pago;
    $types   .= 's';
}

$where_sql  = 'WHERE ' . implode(' AND ', $where);
$hay_filtros = ($buscar !== '' || $fecha_desde !== '' || $fecha_hasta !== '' || $cliente_id > 0 || $metodo_pago !== '');

// ─── KPIs globales (sin filtros) ────────────────────────────
$kpi = ['hoy' => 0, 'mes' => 0, 'anio' => 0, 'num_pagos' => 0];

$r = $conexion->query("SELECT COALESCE(SUM(monto), 0) AS v FROM pagos_recibidos WHERE DATE(fecha_pago) = CURDATE() AND deleted_at IS NULL");
if ($r) $kpi['hoy'] = floatval($r->fetch_assoc()['v']);

$r = $conexion->query("SELECT COALESCE(SUM(monto), 0) AS v FROM pagos_recibidos WHERE YEAR(fecha_pago) = YEAR(CURDATE()) AND MONTH(fecha_pago) = MONTH(CURDATE()) AND deleted_at IS NULL");
if ($r) $kpi['mes'] = floatval($r->fetch_assoc()['v']);

$r = $conexion->query("SELECT COALESCE(SUM(monto), 0) AS v FROM pagos_recibidos WHERE YEAR(fecha_pago) = YEAR(CURDATE()) AND deleted_at IS NULL");
if ($r) $kpi['anio'] = floatval($r->fetch_assoc()['v']);

$r = $conexion->query("SELECT COUNT(*) AS n FROM pagos_recibidos WHERE deleted_at IS NULL");
if ($r) $kpi['num_pagos'] = intval($r->fetch_assoc()['n']);

// ─── Total de registros + monto filtrado ────────────────────
$total_pagos = 0;
$monto_filtrado = 0;
$sql_total = "SELECT COUNT(*) AS total, COALESCE(SUM(p.monto), 0) AS monto
              FROM pagos_recibidos p
              LEFT JOIN clientes cl ON p.cliente_id = cl.id
              $where_sql";
if ($params) {
    $stmt = $conexion->prepare($sql_total);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $row_total = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} else {
    $row_total = $conexion->query($sql_total)->fetch_assoc();
}
$total_pagos    = intval($row_total['total'] ?? 0);
$monto_filtrado = floatval($row_total['monto'] ?? 0);

$total_paginas = max(1, (int)ceil($total_pagos / $por_pagina));
if ($pagina > $total_paginas) $pagina = $total_paginas;

// ─── Query principal ────────────────────────────────────────
$sql_main = "SELECT p.id, p.cliente_id, p.monto, p.fecha_pago, p.metodo_pago, p.referencia, p.nota,
                    p.venta_id, p.usuario_id,
                    cl.nombre_negocio AS cliente_nombre,
                    v.folio_venta AS folio,
                    u.nombre AS usuario_nombre
             FROM pagos_recibidos p
             LEFT JOIN clientes cl ON p.cliente_id = cl.id
             LEFT JOIN ventas v ON p.venta_id = v.id
             LEFT JOIN usuarios u ON p.usuario_id = u.id
             $where_sql
             ORDER BY p.fecha_pago DESC, p.id DESC
             LIMIT ? OFFSET ?";
$params_lim = array_merge($params, [$por_pagina, $offset]);
$types_lim  = $types . 'ii';
$stmt = $conexion->prepare($sql_main);
if ($params_lim) {
    $stmt->bind_param($types_lim, ...$params_lim);
}
$stmt->execute();
$pagos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ─── Listas auxiliares para modales ─────────────────────────
$lista_clientes = [];
$r = $conexion->query("SELECT id, nombre_negocio FROM clientes WHERE deleted_at IS NULL ORDER BY nombre_negocio ASC");
if ($r) { while ($row = $r->fetch_assoc()) $lista_clientes[] = $row; }

$lista_ventas = [];
$r = $conexion->query("SELECT v.id, v.folio_venta, v.cliente_id, v.precio_de_venta, cl.nombre_negocio
                       FROM ventas v LEFT JOIN clientes cl ON v.cliente_id = cl.id
                       ORDER BY v.fecha_venta DESC LIMIT 500");
if ($r) { while ($row = $r->fetch_assoc()) $lista_ventas[] = $row; }

$cobrado_por_venta = [];
$res_cob_global = $conexion->query("SELECT venta_id, COALESCE(SUM(monto), 0) AS cobrado FROM pagos_recibidos WHERE venta_id IS NOT NULL AND deleted_at IS NULL GROUP BY venta_id");
if ($res_cob_global) {
    while ($rc = $res_cob_global->fetch_assoc()) {
        $cobrado_por_venta[intval($rc['venta_id'])] = round(floatval($rc['cobrado']), 2);
    }
}

// ─── Saldo por cliente (top 20 con saldo) ───────────────────
$saldos = [];
$sql_saldos = "
    SELECT cl.id, cl.nombre_negocio,
           COALESCE(v.total_vendido, 0) AS total_vendido,
           COALESCE(p.total_pagado, 0) AS total_pagado
    FROM clientes cl
    LEFT JOIN (
        SELECT cliente_id, SUM(precio_de_venta) AS total_vendido
        FROM ventas GROUP BY cliente_id
    ) v ON v.cliente_id = cl.id
    LEFT JOIN (
        SELECT cliente_id, SUM(monto) AS total_pagado
        FROM pagos_recibidos WHERE deleted_at IS NULL GROUP BY cliente_id
    ) p ON p.cliente_id = cl.id
    WHERE cl.deleted_at IS NULL
    HAVING (total_vendido - total_pagado) > 0
    ORDER BY (total_vendido - total_pagado) DESC
    LIMIT 20
";
$r = $conexion->query($sql_saldos);
if ($r) { while ($row = $r->fetch_assoc()) $saldos[] = $row; }

// ─── Helper formatoMoneda (por si no existe) ────────────────
if (!function_exists('formatoMoneda')) {
    function formatoMoneda($valor) {
        return '$' . number_format(floatval($valor), 0, '.', ',');
    }
}
?>
<!-- ─── KPIs ──────────────────────────────────────────────── -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Hoy</span>
            <i class="fa-solid fa-calendar-day text-emerald-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-emerald-600 num">$<?= formatoMoneda($kpi['hoy']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Este mes</span>
            <i class="fa-solid fa-calendar-week text-indigo-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-indigo-600 num">$<?= formatoMoneda($kpi['mes']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Este año</span>
            <i class="fa-solid fa-calendar text-pink-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-pink-600 num">$<?= formatoMoneda($kpi['anio']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Pagos</span>
            <i class="fa-solid fa-receipt text-slate-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format($kpi['num_pagos']) ?></div>
    </div>
</div>

<!-- ─── Encabezado ────────────────────────────────────────── -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
    <div>
        <h2 class="text-xl font-black text-slate-900">Ingresos</h2>
        <p class="text-xs text-slate-500 mt-1">
            <?= number_format($total_pagos) ?> pago<?= $total_pagos === 1 ? '' : 's' ?> ·
            <span class="font-bold text-emerald-600">$<?= formatoMoneda($monto_filtrado) ?></span> filtrado<?= $total_pagos === 1 ? '' : 's' ?>
        </p>
    </div>
    <button onclick="abrirModalRegistrar()" class="inline-flex items-center gap-2 px-4 py-2.5 bg-gradient-to-r from-pink-500 to-purple-600 hover:from-pink-600 hover:to-purple-700 text-white font-bold rounded-xl shadow-md text-sm transition">
        <i class="fa-solid fa-plus"></i> Registrar pago
    </button>
</div>

<!-- ─── Filtros ───────────────────────────────────────────── -->
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5 mb-6">
    <form method="GET" action="index.php" class="space-y-4">
        <input type="hidden" name="modulo" value="pagos_clientes">
        <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-5 gap-4">
            <div class="lg:col-span-2">
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Buscar</label>
                <div style="position:relative;">
                    <input type="text" name="buscar" value="<?= htmlspecialchars($buscar) ?>" placeholder="Cliente, referencia o nota..." style="padding-right:60px;" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                    <button type="button" class="voice-search-btn" onclick="(function(b){if(!('webkitSpeechRecognition' in window || 'SpeechRecognition' in window)){alert('Tu navegador no soporta búsqueda por voz. Usa Chrome, Edge o Safari.');return;}var SR=window.SpeechRecognition||window.webkitSpeechRecognition;var r=new SR();r.lang='es-MX';r.continuous=false;r.interimResults=false;var input=b.parentNode.querySelector('input[name=buscar]');b.style.background='#ef4444';b.style.color='#fff';r.onresult=function(e){var t=e.results[0][0].transcript;input.value=t;input.dispatchEvent(new Event('input'));b.style.background='#e2e8f0';b.style.color='#64748b';var f=input.closest('form');if(f){if(f.requestSubmit)f.requestSubmit();else f.submit();}};r.onerror=function(){b.style.background='#e2e8f0';b.style.color='#64748b';};r.onend=function(){b.style.background='#e2e8f0';b.style.color='#64748b';};r.start();})(this)" title="Buscar por voz" style="position:absolute;right:34px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;">&#127908;</button>
                    <button type="button" class="clear-search-btn" onclick="var i=this.parentNode.querySelector('input[name=buscar]');i.value='';this.style.display='none';var f=i.closest('form');if(f){if(f.requestSubmit)f.requestSubmit();else f.submit();}else i.focus();" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:none;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;font-weight:700;">&times;</button>
                    <script>(function(){var s=document.currentScript;var b=s.previousElementSibling;var i=b.parentNode.querySelector("input[name=buscar]");function u(){b.style.display=i.value.trim()?'flex':'none';}u();i.addEventListener('input',u);i.addEventListener('change',u);i.addEventListener('keydown',function(e){if(e.key==='Escape'&&i.value.trim()){e.preventDefault();b.click();}});})();</script>
                </div>
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Desde</label>
                <input type="date" name="fecha_desde" value="<?= htmlspecialchars($fecha_desde) ?>" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Hasta</label>
                <input type="date" name="fecha_hasta" value="<?= htmlspecialchars($fecha_hasta) ?>" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Método</label>
                <select name="metodo_pago" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                    <option value="">Todos</option>
                    <?php foreach (['efectivo','transferencia','cheque','tarjeta','otro'] as $m): ?>
                        <option value="<?= $m ?>" <?= $metodo_pago === $m ? 'selected' : '' ?>><?= ucfirst($m) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Cliente</label>
                <select name="cliente_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                    <option value="0">Todos</option>
                    <?php foreach ($lista_clientes as $cl): ?>
                        <option value="<?= $cl['id'] ?>" <?= $cliente_id === (int)$cl['id'] ? 'selected' : '' ?>><?= htmlspecialchars($cl['nombre_negocio']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="flex justify-end gap-2">
            <?php if ($hay_filtros): ?>
                <a href="index.php?modulo=pagos_clientes" class="px-4 py-2 text-sm font-bold text-slate-600 hover:text-slate-800 transition">Limpiar</a>
            <?php endif; ?>
            <button type="submit" class="px-5 py-2.5 text-white font-bold rounded-xl text-sm transition" style="background-color:#d90d98;" onmouseover="this.style.backgroundColor='#6a0973'" onmouseout="this.style.backgroundColor='#d90d98'"">
                <i class="fa-solid fa-filter"></i> Filtrar
            </button>
        </div>
    </form>
</div>

<!-- ─── Tabla de pagos ────────────────────────────────────── -->
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
    <?php if (empty($pagos)): ?>
        <div class="p-12 text-center">
            <i class="fa-solid fa-inbox text-4xl text-slate-300 mb-3"></i>
            <p class="text-sm text-slate-500">
                <?= $hay_filtros ? 'No hay pagos con esos filtros.' : 'Aún no hay pagos registrados.' ?>
            </p>
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200">
                    <tr>
                        <th class="text-left px-4 py-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Fecha</th>
                        <th class="text-left px-4 py-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Cliente</th>
                        <th class="text-right px-4 py-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Monto</th>
                        <th class="text-left px-4 py-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Método</th>
                        <th class="text-left px-4 py-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Folio / Referencia</th>
                        <th class="text-left px-4 py-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Nota</th>
                        <th class="text-left px-4 py-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Registró</th>
                        <th class="text-center px-4 py-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($pagos as $p): ?>
                        <tr class="hover:bg-slate-50 transition">
                            <td class="px-4 py-3 text-slate-600 num"><?= date('d/m/Y', strtotime($p['fecha_pago'])) ?></td>
                            <td class="px-4 py-3 font-bold text-slate-800"><?= htmlspecialchars($p['cliente_nombre'] ?? '—') ?></td>
                            <td class="px-4 py-3 text-right font-extrabold text-emerald-600 num">$<?= formatoMoneda($p['monto']) ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600"><?= ucfirst($p['metodo_pago']) ?></span>
                            </td>
                            <td class="px-4 py-3 text-slate-600 text-xs">
                                <?php if ($p['folio']): ?>
                                    <span class="font-mono"><?= htmlspecialchars($p['folio']) ?></span>
                                <?php endif; ?>
                                <?php if ($p['referencia']): ?>
                                    <div class="text-slate-400"><?= htmlspecialchars($p['referencia']) ?></div>
                                <?php endif; ?>
                                <?php if (!$p['folio'] && !$p['referencia']): ?>—<?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-slate-500 text-xs max-w-xs truncate" title="<?= htmlspecialchars($p['nota'] ?? '') ?>"><?= htmlspecialchars($p['nota'] ?? '') ?></td>
                            <td class="px-4 py-3 text-slate-500 text-xs"><?= htmlspecialchars($p['usuario_nombre'] ?? '—') ?></td>
                            <td class="px-4 py-3 text-center">
                                <button onclick='abrirModalEditar(<?= json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-slate-400 hover:text-indigo-600 transition mr-2" title="Editar">
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                                <button onclick="confirmarEliminar(<?= $p['id'] ?>)" class="text-slate-400 hover:text-red-600 transition" title="Eliminar">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- ─── Paginación ──────────────────────────────────────────── -->
<?php if ($total_paginas > 1): ?>
<div class="flex items-center justify-between mt-4 text-sm">
    <div class="text-slate-500">
        Página <?= $pagina ?> de <?= $total_paginas ?>
    </div>
    <div class="flex gap-2">
        <?php if ($pagina > 1): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['pagina' => $pagina - 1])) ?>" class="px-3 py-1.5 bg-white border border-slate-200 rounded-lg hover:bg-slate-50 font-bold text-slate-700 transition">← Anterior</a>
        <?php endif; ?>
        <?php if ($pagina < $total_paginas): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['pagina' => $pagina + 1])) ?>" class="px-3 py-1.5 bg-white border border-slate-200 rounded-lg hover:bg-slate-50 font-bold text-slate-700 transition">Siguiente →</a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- ─── Modal Registrar Pago ──────────────────────────────── -->
<div id="modal-registrar" class="hidden fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-3xl max-h-[90vh] flex flex-col overflow-hidden">
        <form method="POST" action="index.php?modulo=pagos_clientes" class="p-6">
            <input type="hidden" name="volver" id="pb-volver-post" value="<?= htmlspecialchars($_GET['volver'] ?? '') ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="accion" value="guardar">
            <input type="hidden" name="volver" value="<?= htmlspecialchars($_GET['volver'] ?? '') ?>">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-black text-slate-900">Registrar pago recibido</h3>
                <button type="button" onclick="cerrarModal('modal-registrar')" class="text-slate-400 hover:text-slate-700">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
            <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 mb-4 text-xs flex items-start gap-2">
                <i class="fa-solid fa-circle-info text-amber-600 mt-0.5"></i>
                <div class="text-amber-800">
                    <strong>Esto registra un NUEVO pago.</strong> El folio acumula pagos parciales.
                    Si necesitas corregir un pago existente, cierra este modal y usa el <i class="fa-solid fa-pen"></i> en la lista.
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Cliente *</label>
                    <select name="cliente_id" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                        <option value="">Seleccionar...</option>
                        <?php foreach ($lista_clientes as $cl): ?>
                            <option value="<?= $cl['id'] ?>"><?= htmlspecialchars($cl['nombre_negocio']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Monto *</label>
                    <input type="number" name="monto" step="0.01" min="0.01" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Fecha del pago *</label>
                    <input type="date" name="fecha_pago" required value="<?= date('Y-m-d') ?>" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Método de pago *</label>
                    <select name="metodo_pago" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                        <option value="efectivo">Efectivo</option>
                        <option value="transferencia">Transferencia</option>
                        <option value="cheque">Cheque</option>
                        <option value="tarjeta">Tarjeta</option>
                        <option value="otro">Otro</option>
                    </select>
                </div>
                <div class="md:col-span-2 space-y-2.5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <label class="block text-xs font-bold text-slate-600">Venta asociada (opcional)</label>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="hidden px-3 py-1 rounded-lg text-xs font-bold text-white transition" style="background-color:#6a0973;">Liquidar saldo</button>
    </div>
    <select name="venta_id" class="w-full px-3 py-2.5 bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#d90d98] text-sm tabular-nums">
        <option value="0">— Sin folio —</option>
        <?php foreach ($lista_ventas as $v): ?>
            <?php $vt = round(floatval($v['precio_de_venta'] ?? 0), 2); $vp = $cobrado_por_venta[intval($v['id'])] ?? 0.0; $vs = max(0, round($vt - $vp, 2)); ?>
            <option value="<?= $v['id'] ?>" data-total="<?= $vt ?>" data-pagado="<?= $vp ?>" data-saldo="<?= $vs ?>"><?= htmlspecialchars($v['folio_venta']) ?> · <?= htmlspecialchars($v['nombre_negocio'] ?? '—') ?> (Saldo: $<?= formatoMoneda($vs) ?>)</option>
        <?php endforeach; ?>
    </select>
    <div id="pb-resumen-folio-pago" class="hidden p-3 rounded-xl bg-slate-50 border border-slate-200">
        <div class="grid grid-cols-3 gap-3">
            <div class="px-3 py-2 rounded-lg bg-white border border-slate-200">
                <div class="text-[11px] font-semibold text-slate-500">Total folio</div>
                <div id="pb-folio-total" class="text-sm font-black text-slate-900 tabular-nums"><div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Venta asociada (opcional)</label>
                    <?php
$cobrado_por_venta = [];
$res_cob = $conexion->query("SELECT venta_id, COALESCE(SUM(monto), 0) AS cobrado FROM pagos_recibidos WHERE venta_id IS NOT NULL AND deleted_at IS NULL GROUP BY venta_id");
if ($res_cob) {
    while ($rc = $res_cob->fetch_assoc()) {
        $cobrado_por_venta[intval($rc['venta_id'])] = round(floatval($rc['cobrado']), 2);
    }
}
?>
                    <div id="pb-resumen-folio-pago" class="hidden mb-3 p-3 rounded-xl bg-slate-50 border border-slate-200">
    <div class="grid grid-cols-3 gap-2.5">
        <div class="p-2.5 rounded-lg bg-white border border-slate-200">
            <div class="text-[11px] font-semibold text-slate-500">Total folio</div>
            <div id="pb-folio-total" class="text-sm font-black text-slate-900 tabular-nums"><div id="pb-resumen-folio-pago" class="hidden md:col-span-2 mb-1 p-3.5 rounded-xl bg-white border border-slate-200">
    <div class="grid grid-cols-3 gap-3 items-center">
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Total folio</div>
            <div id="pb-folio-total" class="text-sm font-black text-slate-900 tabular-nums"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Pagado</div>
            <div id="pb-folio-pagado" class="text-sm font-black tabular-nums" style="color:#0694a2;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80 flex items-center justify-between gap-2">
            <div>
                <div class="text-[11px] font-semibold text-slate-500">Saldo pendiente</div>
                <div id="pb-folio-saldo" class="text-sm font-black tabular-nums" style="color:#d90d98;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
            </div>
            <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="shrink-0 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-white transition" style="background-color:#6a0973;">Liquidar</button>
        </div>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-xs font-semibold text-rose-600"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-white border border-slate-200">
            <div class="text-[11px] font-semibold text-slate-500">Pagado</div>
            <div id="pb-folio-pagado" class="text-sm font-black tabular-nums" style="color:#0694a2;"><div id="pb-resumen-folio-pago" class="hidden md:col-span-2 mb-1 p-3.5 rounded-xl bg-white border border-slate-200">
    <div class="grid grid-cols-3 gap-3 items-center">
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Total folio</div>
            <div id="pb-folio-total" class="text-sm font-black text-slate-900 tabular-nums"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Pagado</div>
            <div id="pb-folio-pagado" class="text-sm font-black tabular-nums" style="color:#0694a2;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80 flex items-center justify-between gap-2">
            <div>
                <div class="text-[11px] font-semibold text-slate-500">Saldo pendiente</div>
                <div id="pb-folio-saldo" class="text-sm font-black tabular-nums" style="color:#d90d98;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
            </div>
            <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="shrink-0 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-white transition" style="background-color:#6a0973;">Liquidar</button>
        </div>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-xs font-semibold text-rose-600"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-white border border-slate-200">
            <div class="text-[11px] font-semibold text-slate-500">Saldo pendiente</div>
            <div id="pb-folio-saldo" class="text-sm font-black tabular-nums" style="color:#d90d98;"><div id="pb-resumen-folio-pago" class="hidden md:col-span-2 mb-1 p-3.5 rounded-xl bg-white border border-slate-200">
    <div class="grid grid-cols-3 gap-3 items-center">
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Total folio</div>
            <div id="pb-folio-total" class="text-sm font-black text-slate-900 tabular-nums"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Pagado</div>
            <div id="pb-folio-pagado" class="text-sm font-black tabular-nums" style="color:#0694a2;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80 flex items-center justify-between gap-2">
            <div>
                <div class="text-[11px] font-semibold text-slate-500">Saldo pendiente</div>
                <div id="pb-folio-saldo" class="text-sm font-black tabular-nums" style="color:#d90d98;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
            </div>
            <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="shrink-0 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-white transition" style="background-color:#6a0973;">Liquidar</button>
        </div>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-xs font-semibold text-rose-600"></p>
</div>
                    .00</div>
        </div>
    </div>
    <div class="mt-2.5 flex items-center justify-between gap-3">
        <p id="pb-folio-alerta" class="hidden text-xs font-semibold text-rose-600"></p>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="ml-auto shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold text-white transition" style="background-color:#6a0973;">Liquidar saldo</button>
    </div>
</div>
                    <select name="venta_id" class="w-full px-3 py-2.5 bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#d90d98] text-sm tabular-nums">
                        <option value="0">— Sin folio —</option>
                        <?php foreach ($lista_ventas as $v): ?>
                            <?php $vt = round(floatval($v['precio_de_venta'] ?? 0), 2); $vp = $cobrado_por_venta[intval($v['id'])] ?? 0.0; $vs = max(0, round($vt - $vp, 2)); ?><option value="<?= $v['id'] ?>" data-total="<?= $vt ?>" data-pagado="<?= $vp ?>" data-saldo="<?= $vs ?>"><?= htmlspecialchars($v['folio_venta']) ?> · <?= htmlspecialchars($v['nombre_negocio'] ?? '—') ?> (Saldo: $<?= formatoMoneda($vs) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>.00</div>
            </div>
            <div class="px-3 py-2 rounded-lg bg-white border border-slate-200">
                <div class="text-[11px] font-semibold text-slate-500">Pagado</div>
                <div id="pb-folio-pagado" class="text-sm font-black tabular-nums" style="color:#0694a2;"><div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Venta asociada (opcional)</label>
                    <?php
$cobrado_por_venta = [];
$res_cob = $conexion->query("SELECT venta_id, COALESCE(SUM(monto), 0) AS cobrado FROM pagos_recibidos WHERE venta_id IS NOT NULL AND deleted_at IS NULL GROUP BY venta_id");
if ($res_cob) {
    while ($rc = $res_cob->fetch_assoc()) {
        $cobrado_por_venta[intval($rc['venta_id'])] = round(floatval($rc['cobrado']), 2);
    }
}
?>
                    <div id="pb-resumen-folio-pago" class="hidden mb-3 p-3 rounded-xl bg-slate-50 border border-slate-200">
    <div class="grid grid-cols-3 gap-2.5">
        <div class="p-2.5 rounded-lg bg-white border border-slate-200">
            <div class="text-[11px] font-semibold text-slate-500">Total folio</div>
            <div id="pb-folio-total" class="text-sm font-black text-slate-900 tabular-nums"><div id="pb-resumen-folio-pago" class="hidden md:col-span-2 mb-1 p-3.5 rounded-xl bg-white border border-slate-200">
    <div class="grid grid-cols-3 gap-3 items-center">
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Total folio</div>
            <div id="pb-folio-total" class="text-sm font-black text-slate-900 tabular-nums"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Pagado</div>
            <div id="pb-folio-pagado" class="text-sm font-black tabular-nums" style="color:#0694a2;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80 flex items-center justify-between gap-2">
            <div>
                <div class="text-[11px] font-semibold text-slate-500">Saldo pendiente</div>
                <div id="pb-folio-saldo" class="text-sm font-black tabular-nums" style="color:#d90d98;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
            </div>
            <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="shrink-0 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-white transition" style="background-color:#6a0973;">Liquidar</button>
        </div>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-xs font-semibold text-rose-600"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-white border border-slate-200">
            <div class="text-[11px] font-semibold text-slate-500">Pagado</div>
            <div id="pb-folio-pagado" class="text-sm font-black tabular-nums" style="color:#0694a2;"><div id="pb-resumen-folio-pago" class="hidden md:col-span-2 mb-1 p-3.5 rounded-xl bg-white border border-slate-200">
    <div class="grid grid-cols-3 gap-3 items-center">
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Total folio</div>
            <div id="pb-folio-total" class="text-sm font-black text-slate-900 tabular-nums"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Pagado</div>
            <div id="pb-folio-pagado" class="text-sm font-black tabular-nums" style="color:#0694a2;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80 flex items-center justify-between gap-2">
            <div>
                <div class="text-[11px] font-semibold text-slate-500">Saldo pendiente</div>
                <div id="pb-folio-saldo" class="text-sm font-black tabular-nums" style="color:#d90d98;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
            </div>
            <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="shrink-0 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-white transition" style="background-color:#6a0973;">Liquidar</button>
        </div>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-xs font-semibold text-rose-600"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-white border border-slate-200">
            <div class="text-[11px] font-semibold text-slate-500">Saldo pendiente</div>
            <div id="pb-folio-saldo" class="text-sm font-black tabular-nums" style="color:#d90d98;"><div id="pb-resumen-folio-pago" class="hidden md:col-span-2 mb-1 p-3.5 rounded-xl bg-white border border-slate-200">
    <div class="grid grid-cols-3 gap-3 items-center">
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Total folio</div>
            <div id="pb-folio-total" class="text-sm font-black text-slate-900 tabular-nums"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Pagado</div>
            <div id="pb-folio-pagado" class="text-sm font-black tabular-nums" style="color:#0694a2;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80 flex items-center justify-between gap-2">
            <div>
                <div class="text-[11px] font-semibold text-slate-500">Saldo pendiente</div>
                <div id="pb-folio-saldo" class="text-sm font-black tabular-nums" style="color:#d90d98;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
            </div>
            <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="shrink-0 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-white transition" style="background-color:#6a0973;">Liquidar</button>
        </div>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-xs font-semibold text-rose-600"></p>
</div>
                    .00</div>
        </div>
    </div>
    <div class="mt-2.5 flex items-center justify-between gap-3">
        <p id="pb-folio-alerta" class="hidden text-xs font-semibold text-rose-600"></p>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="ml-auto shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold text-white transition" style="background-color:#6a0973;">Liquidar saldo</button>
    </div>
</div>
                    <select name="venta_id" class="w-full px-3 py-2.5 bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#d90d98] text-sm tabular-nums">
                        <option value="0">— Sin folio —</option>
                        <?php foreach ($lista_ventas as $v): ?>
                            <?php $vt = round(floatval($v['precio_de_venta'] ?? 0), 2); $vp = $cobrado_por_venta[intval($v['id'])] ?? 0.0; $vs = max(0, round($vt - $vp, 2)); ?><option value="<?= $v['id'] ?>" data-total="<?= $vt ?>" data-pagado="<?= $vp ?>" data-saldo="<?= $vs ?>"><?= htmlspecialchars($v['folio_venta']) ?> · <?= htmlspecialchars($v['nombre_negocio'] ?? '—') ?> (Saldo: $<?= formatoMoneda($vs) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>.00</div>
            </div>
            <div class="px-3 py-2 rounded-lg bg-white border border-slate-200">
                <div class="text-[11px] font-semibold text-slate-500">Saldo pendiente</div>
                <div id="pb-folio-saldo" class="text-sm font-black tabular-nums" style="color:#d90d98;"><div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Venta asociada (opcional)</label>
                    <?php
$cobrado_por_venta = [];
$res_cob = $conexion->query("SELECT venta_id, COALESCE(SUM(monto), 0) AS cobrado FROM pagos_recibidos WHERE venta_id IS NOT NULL AND deleted_at IS NULL GROUP BY venta_id");
if ($res_cob) {
    while ($rc = $res_cob->fetch_assoc()) {
        $cobrado_por_venta[intval($rc['venta_id'])] = round(floatval($rc['cobrado']), 2);
    }
}
?>
                    <div id="pb-resumen-folio-pago" class="hidden mb-3 p-3 rounded-xl bg-slate-50 border border-slate-200">
    <div class="grid grid-cols-3 gap-2.5">
        <div class="p-2.5 rounded-lg bg-white border border-slate-200">
            <div class="text-[11px] font-semibold text-slate-500">Total folio</div>
            <div id="pb-folio-total" class="text-sm font-black text-slate-900 tabular-nums"><div id="pb-resumen-folio-pago" class="hidden md:col-span-2 mb-1 p-3.5 rounded-xl bg-white border border-slate-200">
    <div class="grid grid-cols-3 gap-3 items-center">
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Total folio</div>
            <div id="pb-folio-total" class="text-sm font-black text-slate-900 tabular-nums"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Pagado</div>
            <div id="pb-folio-pagado" class="text-sm font-black tabular-nums" style="color:#0694a2;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80 flex items-center justify-between gap-2">
            <div>
                <div class="text-[11px] font-semibold text-slate-500">Saldo pendiente</div>
                <div id="pb-folio-saldo" class="text-sm font-black tabular-nums" style="color:#d90d98;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
            </div>
            <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="shrink-0 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-white transition" style="background-color:#6a0973;">Liquidar</button>
        </div>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-xs font-semibold text-rose-600"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-white border border-slate-200">
            <div class="text-[11px] font-semibold text-slate-500">Pagado</div>
            <div id="pb-folio-pagado" class="text-sm font-black tabular-nums" style="color:#0694a2;"><div id="pb-resumen-folio-pago" class="hidden md:col-span-2 mb-1 p-3.5 rounded-xl bg-white border border-slate-200">
    <div class="grid grid-cols-3 gap-3 items-center">
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Total folio</div>
            <div id="pb-folio-total" class="text-sm font-black text-slate-900 tabular-nums"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Pagado</div>
            <div id="pb-folio-pagado" class="text-sm font-black tabular-nums" style="color:#0694a2;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80 flex items-center justify-between gap-2">
            <div>
                <div class="text-[11px] font-semibold text-slate-500">Saldo pendiente</div>
                <div id="pb-folio-saldo" class="text-sm font-black tabular-nums" style="color:#d90d98;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
            </div>
            <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="shrink-0 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-white transition" style="background-color:#6a0973;">Liquidar</button>
        </div>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-xs font-semibold text-rose-600"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-white border border-slate-200">
            <div class="text-[11px] font-semibold text-slate-500">Saldo pendiente</div>
            <div id="pb-folio-saldo" class="text-sm font-black tabular-nums" style="color:#d90d98;"><div id="pb-resumen-folio-pago" class="hidden md:col-span-2 mb-1 p-3.5 rounded-xl bg-white border border-slate-200">
    <div class="grid grid-cols-3 gap-3 items-center">
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Total folio</div>
            <div id="pb-folio-total" class="text-sm font-black text-slate-900 tabular-nums"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80">
            <div class="text-[11px] font-semibold text-slate-500">Pagado</div>
            <div id="pb-folio-pagado" class="text-sm font-black tabular-nums" style="color:#0694a2;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
        </div>
        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/80 flex items-center justify-between gap-2">
            <div>
                <div class="text-[11px] font-semibold text-slate-500">Saldo pendiente</div>
                <div id="pb-folio-saldo" class="text-sm font-black tabular-nums" style="color:#d90d98;"><div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    .00</div>
            </div>
            <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="shrink-0 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-white transition" style="background-color:#6a0973;">Liquidar</button>
        </div>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-xs font-semibold text-rose-600"></p>
</div>
                    .00</div>
        </div>
    </div>
    <div class="mt-2.5 flex items-center justify-between gap-3">
        <p id="pb-folio-alerta" class="hidden text-xs font-semibold text-rose-600"></p>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="ml-auto shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold text-white transition" style="background-color:#6a0973;">Liquidar saldo</button>
    </div>
</div>
                    <select name="venta_id" class="w-full px-3 py-2.5 bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#d90d98] text-sm tabular-nums">
                        <option value="0">— Sin folio —</option>
                        <?php foreach ($lista_ventas as $v): ?>
                            <?php $vt = round(floatval($v['precio_de_venta'] ?? 0), 2); $vp = $cobrado_por_venta[intval($v['id'])] ?? 0.0; $vs = max(0, round($vt - $vp, 2)); ?><option value="<?= $v['id'] ?>" data-total="<?= $vt ?>" data-pagado="<?= $vp ?>" data-saldo="<?= $vs ?>"><?= htmlspecialchars($v['folio_venta']) ?> · <?= htmlspecialchars($v['nombre_negocio'] ?? '—') ?> (Saldo: $<?= formatoMoneda($vs) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>.00</div>
            </div>
        </div>
        <p id="pb-folio-alerta" class="hidden mt-2 text-xs font-semibold text-rose-600"></p>
    </div>
</div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Referencia (opcional)</label>
                    <input type="text" name="referencia" placeholder="# transferencia, # cheque, etc." class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nota (opcional)</label>
                    <textarea name="nota" rows="2" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm"></textarea>
                </div>
            </div>
            <div class="flex justify-end gap-2 mt-6">
                <button type="button" onclick="cerrarModal('modal-registrar')" class="px-4 py-2 text-sm font-bold text-slate-600 hover:text-slate-800 transition">Cancelar</button>
                <button type="submit" class="px-5 py-2.5 text-white font-bold rounded-xl text-sm transition" style="background-color:#d90d98;" onmouseover="this.style.backgroundColor='#6a0973'" onmouseout="this.style.backgroundColor='#d90d98'"">Guardar pago</button>
            </div>
        </form>
    </div>
</div>

<!-- ─── Modal Editar Pago ──────────────────────────────────── -->
<div id="modal-editar" class="hidden fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
        <form method="POST" action="index.php?modulo=pagos_clientes" class="p-6">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="accion" value="editar">
            <input type="hidden" name="volver" value="<?= htmlspecialchars($_GET['volver'] ?? '') ?>">
            <input type="hidden" name="id" id="edit-id">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-black text-slate-900">Editar pago</h3>
                <button type="button" onclick="cerrarModal('modal-editar')" class="text-slate-400 hover:text-slate-700">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
            <div class="bg-blue-50 border border-blue-200 rounded-xl p-3 mb-4 text-xs flex items-start gap-2">
                <i class="fa-solid fa-circle-info text-blue-600 mt-0.5"></i>
                <div class="text-blue-800">
                    <strong>Esto CORRIGE el pago existente.</strong> No crea un registro nuevo.
                    Si el cliente hizo un pago adicional, cierra este modal y usa <i class="fa-solid fa-money-bill"></i>.
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Cliente *</label>
                    <select name="cliente_id" id="edit-cliente" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                        <?php foreach ($lista_clientes as $cl): ?>
                            <option value="<?= $cl['id'] ?>"><?= htmlspecialchars($cl['nombre_negocio']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Monto *</label>
                    <input type="number" name="monto" id="edit-monto" step="0.01" min="0.01" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Fecha *</label>
                    <input type="date" name="fecha_pago" id="edit-fecha" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Método *</label>
                    <select name="metodo_pago" id="edit-metodo" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                        <option value="efectivo">Efectivo</option>
                        <option value="transferencia">Transferencia</option>
                        <option value="cheque">Cheque</option>
                        <option value="tarjeta">Tarjeta</option>
                        <option value="otro">Otro</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Venta asociada</label>
                    <?php
$cobrado_por_venta = [];
$res_cob = $conexion->query("SELECT venta_id, COALESCE(SUM(monto), 0) AS cobrado FROM pagos_recibidos WHERE venta_id IS NOT NULL AND deleted_at IS NULL GROUP BY venta_id");
if ($res_cob) {
    while ($rc = $res_cob->fetch_assoc()) {
        $cobrado_por_venta[intval($rc['venta_id'])] = round(floatval($rc['cobrado']), 2);
    }
}
?>
                    <div id="pb-resumen-folio-pago" class="hidden mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-4">
            <span>Total folio: <strong id="pb-folio-total" class="text-slate-900">$0.00</strong></span>
            <span>Pagado: <strong id="pb-folio-pagado" class="text-teal-700">$0.00</strong></span>
            <span>Saldo pendiente: <strong id="pb-folio-saldo" class="text-pink-600">$0.00</strong></span>
        </div>
        <button type="button" id="pb-btn-liquidar-saldo" onclick="pbLiquidarSaldoFolio()" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800 transition">Liquidar saldo</button>
    </div>
    <p id="pb-folio-alerta" class="hidden mt-2 text-rose-600 font-semibold"></p>
</div>
                    <select name="venta_id" id="edit-venta" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                        <option value="0">— Sin folio —</option>
                        <?php foreach ($lista_ventas as $v): ?>
                            <option value="<?= $v['id'] ?>"><?= htmlspecialchars($v['folio_venta']) ?> · <?= htmlspecialchars($v['nombre_negocio'] ?? '—') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Referencia</label>
                    <input type="text" name="referencia" id="edit-referencia" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nota</label>
                    <textarea name="nota" id="edit-nota" rows="3" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm"></textarea>
                </div>
            </div>
            <div class="flex justify-end gap-2 mt-6">
                <button type="button" onclick="cerrarModal('modal-editar')" class="px-4 py-2 text-sm font-bold text-slate-600 hover:text-slate-800 transition">Cancelar</button>
                <button type="submit" class="px-5 py-2.5 bg-gradient-to-r from-pink-500 to-purple-600 hover:from-pink-600 hover:to-purple-700 text-white font-bold rounded-xl shadow-md text-sm transition">Guardar cambios</button>
            </div>
        </form>
    </div>
</div>

<!-- ─── Form oculto para eliminar ─────────────────────────── -->
<form id="form-eliminar" method="POST" action="index.php?modulo=pagos_clientes" class="hidden">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
    <input type="hidden" name="accion" value="eliminar">
            <input type="hidden" name="volver" value="<?= htmlspecialchars($_GET['volver'] ?? '') ?>">
    <input type="hidden" name="id" id="delete-id">
</form>

<script>
function abrirModalRegistrar() {
    document.getElementById('modal-registrar').classList.remove('hidden');
}
function cerrarModal(id) {
    document.getElementById(id).classList.add('hidden');
}
function abrirModalEditar(pago) {
    document.getElementById('edit-id').value          = pago.id;
    document.getElementById('edit-cliente').value     = pago.cliente_id;
    document.getElementById('edit-monto').value       = pago.monto;
    var fpRaw = String(pago.fecha_pago || '').trim(); var fpMatch = fpRaw.match(/^(\d{4}-\d{2}-\d{2})/); document.getElementById('edit-fecha').value = (fpMatch && fpMatch[1] !== '0000-00-00') ? fpMatch[1] : '';
    document.getElementById('edit-metodo').value      = pago.metodo_pago;
    document.getElementById('edit-venta').value       = pago.venta_id || 0;
    document.getElementById('edit-referencia').value  = pago.referencia || '';
    document.getElementById('edit-nota').value        = pago.nota || '';
    document.getElementById('modal-editar').classList.remove('hidden');
}
function confirmarEliminar(id) {
    if (confirm('¿Eliminar este pago? Esta acción se puede revertir desde la base de datos.')) {
        document.getElementById('delete-id').value = id;
        document.getElementById('form-eliminar').submit();
    }
}
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.getElementById('modal-registrar').classList.add('hidden');
        document.getElementById('modal-editar').classList.add('hidden');
    }
});

// ─── Auto-open del modal con prellenado (desde ventas.php) ──
(function() {
    const params = new URLSearchParams(window.location.search);
    if (params.get('nuevo') !== '1') return;

    const cliente_id = params.get('cliente_id');
    const venta_id   = params.get('venta_id');
    const monto      = params.get('monto');

    const modal = document.getElementById('modal-registrar');
    if (!modal) return;

    const selCliente = modal.querySelector('[name="cliente_id"]');
    const inpMonto   = modal.querySelector('[name="monto"]');
    const selVenta   = modal.querySelector('[name="venta_id"]');

    if (selCliente && cliente_id) selCliente.value = cliente_id;
    if (inpMonto   && monto)      inpMonto.value   = monto;
    if (selVenta   && venta_id)   selVenta.value   = venta_id;

    modal.classList.remove('hidden');

    // Limpiar la URL (para que al recargar no se abra de nuevo)
    if (window.history && window.history.replaceState) {
        const url = new URL(window.location.href);
        url.searchParams.delete('nuevo');
        url.searchParams.delete('cliente_id');
        url.searchParams.delete('venta_id');
        url.searchParams.delete('monto');
        window.history.replaceState({}, '', url.toString());
    }
})();
</script>
<script id="pb-pagos-validacion-js">
(function() {
    function parseNum(v) {
        var n = parseFloat(String(v || '0').replace(/[^0-9.-]/g, ''));
        return isNaN(n) ? 0 : n;
    }
    function fmtMoney(n) {
        return '$' + n.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    window.pbRefrescarResumenFolio = function() {
        var modal = document.getElementById('modal-registrar');
        var sel = modal ? modal.querySelector('[name="venta_id"]') : document.querySelector('[name="venta_id"]');
        var inpMonto = modal ? modal.querySelector('[name="monto"]') : document.querySelector('[name="monto"]');
        var btnSubmit = modal ? modal.querySelector('button[type="submit"]') : null;
        var box = document.getElementById('pb-resumen-folio-pago');
        var alerta = document.getElementById('pb-folio-alerta');
        var btnLiq = document.getElementById('pb-btn-liquidar-saldo');
        if (!sel || !box) return;

        var vid = parseInt(sel.value || '0', 10);
        var opt = sel.options[sel.selectedIndex];
        if (!vid || !opt) {
            box.classList.add('hidden'); if (btnLiq) btnLiq.classList.add('hidden');
            if (inpMonto) inpMonto.removeAttribute('max');
            if (btnSubmit) { btnSubmit.disabled = false; btnSubmit.classList.remove('opacity-50', 'cursor-not-allowed'); }
            return;
        }
        var total  = parseNum(opt.dataset.total);
        var pagado = parseNum(opt.dataset.pagado);
        var saldo  = opt.dataset.saldo !== undefined ? parseNum(opt.dataset.saldo) : Math.max(0, total - pagado);

        box.classList.remove('hidden'); if (btnLiq) btnLiq.classList.remove('hidden');
        document.getElementById('pb-folio-total').textContent  = fmtMoney(total);
        document.getElementById('pb-folio-pagado').textContent = fmtMoney(pagado);
        document.getElementById('pb-folio-saldo').textContent  = fmtMoney(saldo);

        if (btnLiq) {
            btnLiq.disabled = saldo <= 0;
            btnLiq.classList.toggle('opacity-50', saldo <= 0);
        }
        if (inpMonto) {
            inpMonto.max = saldo.toFixed(2);
            var monto = parseNum(inpMonto.value);
            var excede = saldo <= 0 || monto <= 0 || monto > (saldo + 0.009);
            if (alerta) {
                if (saldo <= 0) {
                    alerta.textContent = 'Este folio ya está liquidado ($0.00 de saldo pendiente).';
                    alerta.classList.remove('hidden');
                } else if (monto > (saldo + 0.009)) {
                    alerta.textContent = 'El monto excede el saldo pendiente del folio (' + fmtMoney(saldo) + ').';
                    alerta.classList.remove('hidden');
                } else {
                    alerta.classList.add('hidden');
                }
            }
            if (btnSubmit) {
                btnSubmit.disabled = excede;
                btnSubmit.style.opacity = excede ? '0.45' : '1';
                btnSubmit.classList.toggle('cursor-not-allowed', excede);
            }
        }
    };
    window.pbLiquidarSaldoFolio = function() {
        var modal = document.getElementById('modal-registrar');
        var sel = modal ? modal.querySelector('[name="venta_id"]') : document.querySelector('[name="venta_id"]');
        var inpMonto = modal ? modal.querySelector('[name="monto"]') : document.querySelector('[name="monto"]');
        if (!sel || !inpMonto) return;
        var opt = sel.options[sel.selectedIndex];
        if (!opt) return;
        var saldo = Math.max(0, parseNum(opt.dataset.saldo || (parseNum(opt.dataset.total) - parseNum(opt.dataset.pagado))));
        inpMonto.value = saldo.toFixed(2);
        window.pbRefrescarResumenFolio();
    };
    document.addEventListener('change', function(e) {
        if (e.target && (e.target.name === 'venta_id' || e.target.name === 'monto')) window.pbRefrescarResumenFolio();
    });
    document.addEventListener('input', function(e) {
        if (e.target && e.target.name === 'monto') window.pbRefrescarResumenFolio();
    });
    document.addEventListener('DOMContentLoaded', function() {
        setTimeout(window.pbRefrescarResumenFolio, 120);
    });
})();
</script><script id="pb-modal-ventas-sync">
(function() {
    function pbEsDesdeVentas() {
        var params = new URLSearchParams(window.location.search);
        var inp = document.getElementById('pb-volver-post');
        return params.get('volver') === 'ventas' || (inp && inp.value === 'ventas');
    }

    function pbIrAVentas() {
        if (pbEsDesdeVentas()) {
            window.location.replace('index.php?modulo=ventas');
        }
    }

    function pbParseMoney(v) {
        var n = parseFloat(String(v || '0').replace(/[^0-9.-]/g, ''));
        return isNaN(n) ? 0 : Math.max(0, n);
    }

    function pbFmt(n) {
        return '$' + n.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function pbSyncSaldoModal(ajustarMonto) {
        var modal = document.getElementById('modal-registrar');
        if (!modal) return;
        var sel = modal.querySelector('[name="venta_id"]');
        var inpMonto = modal.querySelector('[name="monto"]');
        var btnGuardar = modal.querySelector('button[type="submit"]');
        var box = document.getElementById('pb-resumen-folio-pago');
        var btnLiq = document.getElementById('pb-btn-liquidar-saldo');
        var alerta = document.getElementById('pb-folio-alerta');
        if (!sel || !inpMonto) return;

        var vid = parseInt(sel.value || '0', 10);
        var opt = sel.options[sel.selectedIndex];
        if (!vid || !opt) {
            if (box) box.classList.add('hidden');
            if (btnLiq) btnLiq.classList.add('hidden');
            inpMonto.removeAttribute('max');
            if (btnGuardar) { btnGuardar.disabled = false; btnGuardar.style.opacity = '1'; }
            return;
        }

        var total  = pbParseMoney(opt.dataset.total);
        var pagado = pbParseMoney(opt.dataset.pagado);
        var saldo  = opt.dataset.saldo !== undefined ? pbParseMoney(opt.dataset.saldo) : Math.max(0, total - pagado);

        if (box) box.classList.remove('hidden');
        if (btnLiq) {
            btnLiq.classList.remove('hidden');
            btnLiq.disabled = saldo <= 0;
            btnLiq.style.opacity = saldo <= 0 ? '0.45' : '1';
        }

        var elTotal  = document.getElementById('pb-folio-total');
        var elPagado = document.getElementById('pb-folio-pagado');
        var elSaldo  = document.getElementById('pb-folio-saldo');
        if (elTotal)  elTotal.textContent  = pbFmt(total);
        if (elPagado) elPagado.textContent = pbFmt(pagado);
        if (elSaldo)  elSaldo.textContent  = pbFmt(saldo);

        inpMonto.max = saldo.toFixed(2);
        if (ajustarMonto) {
            var actual = pbParseMoney(inpMonto.value);
            if (actual <= 0 || actual > saldo + 0.009) {
                inpMonto.value = saldo.toFixed(2);
            }
        }

        var monto = pbParseMoney(inpMonto.value);
        var invalido = saldo <= 0 || monto <= 0 || monto > (saldo + 0.009);
        if (alerta) {
            if (saldo <= 0) {
                alerta.textContent = 'Este folio ya está liquidado ($0.00 de saldo pendiente).';
                alerta.classList.remove('hidden');
            } else if (monto > (saldo + 0.009)) {
                alerta.textContent = 'El monto excede el saldo pendiente (' + pbFmt(saldo) + ').';
                alerta.classList.remove('hidden');
            } else {
                alerta.classList.add('hidden');
            }
        }
        if (btnGuardar) {
            btnGuardar.disabled = invalido;
            btnGuardar.style.opacity = invalido ? '0.45' : '1';
        }
    }

    document.addEventListener('change', function(e) {
        if (e.target && e.target.name === 'venta_id') pbSyncSaldoModal(true);
    });
    document.addEventListener('input', function(e) {
        if (e.target && e.target.name === 'monto') pbSyncSaldoModal(false);
    });

    document.addEventListener('DOMContentLoaded', function() {
        var modal = document.getElementById('modal-registrar');
        if (modal) {
            var estabaAbierto = !modal.classList.contains('hidden');
            var obs = new MutationObserver(function() {
                var ahoraCerrado = modal.classList.contains('hidden');
                if (estabaAbierto && ahoraCerrado) {
                    pbIrAVentas();
                }
                estabaAbierto = !ahoraCerrado;
            });
            obs.observe(modal, { attributes: true, attributeFilter: ['class'] });
        }
        setTimeout(function() { pbSyncSaldoModal(true); }, 180);
    });
})();
</script>