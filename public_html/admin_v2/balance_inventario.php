<?php
require_once __DIR__ . '/cron_corte_inventario.php';
date_default_timezone_set('America/Mexico_City');
$db = $conn ?? $conexion ?? $mysqli;
$db->query("SET time_zone = '-06:00'");
asegurarTablasBalanceInventario($db);

$hoy = date('Y-m-d');
$desde = $_GET['desde'] ?? date('Y-m-d', strtotime('-14 days'));
$hasta = $_GET['hasta'] ?? $hoy;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) $desde = date('Y-m-d', strtotime('-14 days'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) $hasta = $hoy;

// Cargar cortes cerrados en el rango
$st = $db->prepare("
    SELECT * FROM inventario_cortes_diarios
    WHERE fecha BETWEEN ? AND ?
    ORDER BY fecha DESC
");
$st->bind_param("ss", $desde, $hasta);
$st->execute();
$cortes = $st->get_result()->fetch_all(MYSQLI_ASSOC);

// Si hoy está dentro del rango, reemplazar/agregar la fila de HOY calculada en tiempo real
$filas = [];
$hoyEnRango = ($hoy >= $desde && $hoy <= $hasta);
if ($hoyEnRango) {
    $live = calcularBalanceDia($db, $hoy, false)['resumen'];
    $live['en_curso'] = true;
    $filas[] = $live;
}
foreach ($cortes as $c) {
    if ($c['fecha'] === $hoy && $hoyEnRango) continue;
    $c['en_curso'] = false;
    $filas[] = $c;
}

// KPIs del periodo
$kpiProd = 0; $kpiVent = 0; $kpiAju = 0;
foreach ($filas as $f) {
    $kpiProd += (int)$f['entradas_produccion'];
    $kpiVent += (int)$f['salidas_ventas'];
    $kpiAju  += (int)$f['ajustes_netos'];
}
$kpiVarNeta = $kpiProd - $kpiVent + $kpiAju;
$kpiStockActual = !empty($filas) ? (int)$filas[0]['stock_final_total'] : 0;
?>

<div class="space-y-5">
    <!-- Filtros y acciones -->
    <div class="bg-white border border-slate-200 rounded-xl p-4 flex flex-wrap items-end justify-between gap-3">
        <form method="GET" action="index.php" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="modulo" value="balance_inventario">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Desde</label>
                <input type="date" name="desde" value="<?= htmlspecialchars($desde) ?>" class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Hasta</label>
                <input type="date" name="hasta" value="<?= htmlspecialchars($hasta) ?>" class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm">
            </div>
            <button type="submit" class="px-4 py-2 rounded-lg text-sm font-semibold text-white hover:opacity-90" style="background-color:#6a0973;">
                <i class="fa-solid fa-filter mr-1"></i> Filtrar
            </button>
        </form>

        <div class="flex items-center gap-2">
            <button type="button" onclick="tomarCorteHoy()" id="btn-corte-hoy" class="px-3.5 py-2 rounded-lg text-sm font-semibold text-white hover:opacity-90" style="background-color:#09cddb;">
                <i class="fa-solid fa-camera mr-1"></i> Guardar foto de hoy
            </button>
        </div>
    </div>

    <!-- Tarjetas KPI -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white border border-slate-200 rounded-xl p-4">
            <p class="text-xs font-semibold text-slate-500 uppercase">Inventario Actual</p>
            <p class="text-2xl font-bold text-slate-800 mt-1"><?= number_format($kpiStockActual) ?> <span class="text-xs font-normal text-slate-500">pzas</span></p>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-4">
            <p class="text-xs font-semibold text-slate-500 uppercase">(+) Producido en periodo</p>
            <p class="text-2xl font-bold text-emerald-600 mt-1">+<?= number_format($kpiProd) ?> <span class="text-xs font-normal text-slate-500">pzas</span></p>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-4">
            <p class="text-xs font-semibold text-slate-500 uppercase">(-) Vendido en periodo</p>
            <p class="text-2xl font-bold mt-1" style="color:#d90d98;">-<?= number_format($kpiVent) ?> <span class="text-xs font-normal text-slate-500">pzas</span></p>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-4">
            <p class="text-xs font-semibold text-slate-500 uppercase">Variación Neta</p>
            <p class="text-2xl font-bold <?= $kpiVarNeta >= 0 ? 'text-emerald-600' : 'text-rose-600' ?> mt-1">
                <?= ($kpiVarNeta >= 0 ? '+' : '') . number_format($kpiVarNeta) ?> <span class="text-xs font-normal text-slate-500">pzas</span>
            </p>
        </div>
    </div>

    <!-- Tabla cronológica -->
    <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Fecha</th>
                        <th class="px-4 py-3 text-right">Inv. Inicial</th>
                        <th class="px-4 py-3 text-right">(+) Producción</th>
                        <th class="px-4 py-3 text-right">(-) Ventas</th>
                        <th class="px-4 py-3 text-right">(+/-) Ajustes</th>
                        <th class="px-4 py-3 text-right">Inv. Final</th>
                        <th class="px-4 py-3 text-right">Balance</th>
                        <th class="px-4 py-3 text-center">Acción</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($filas)): ?>
                        <tr><td colspan="8" class="px-4 py-8 text-center text-slate-400">No hay cortes registrados en este rango de fechas.</td></tr>
                    <?php else: foreach ($filas as $f):
                        $bal = (int)$f['stock_final_total'] - (int)$f['stock_inicial_total'];
                        $fechaFmt = date('d/m/Y', strtotime($f['fecha']));
                    ?>
                        <tr class="hover:bg-slate-50 cursor-pointer" onclick="abrirDetalleDia('<?= $f['fecha'] ?>')">
                            <td class="px-4 py-3 font-semibold text-slate-800">
                                <?= $fechaFmt ?>
                                <?php if (!empty($f['en_curso'])): ?>
                                    <span class="ml-2 px-2 py-0.5 text-xs font-bold rounded-full" style="background-color:rgba(9,205,219,0.15);color:#09cddb;">En curso</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-right text-slate-600"><?= number_format($f['stock_inicial_total']) ?></td>
                            <td class="px-4 py-3 text-right font-semibold text-emerald-600">+<?= number_format($f['entradas_produccion']) ?></td>
                            <td class="px-4 py-3 text-right font-semibold" style="color:#d90d98;">-<?= number_format($f['salidas_ventas']) ?></td>
                            <td class="px-4 py-3 text-right <?= $f['ajustes_netos'] == 0 ? 'text-slate-400' : 'font-semibold text-amber-600' ?>">
                                <?= ($f['ajustes_netos'] > 0 ? '+' : '') . number_format($f['ajustes_netos']) ?>
                            </td>
                            <td class="px-4 py-3 text-right font-bold text-slate-900"><?= number_format($f['stock_final_total']) ?></td>
                            <td class="px-4 py-3 text-right font-semibold <?= $bal >= 0 ? 'text-emerald-600' : 'text-rose-600' ?>">
                                <?= ($bal >= 0 ? '+' : '') . number_format($bal) ?>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <button type="button" class="px-3 py-1 rounded-lg text-xs font-semibold text-white hover:opacity-90" style="background-color:#d90d98;">
                                    <i class="fa-solid fa-eye mr-1"></i> Ver detalle
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal de Detalle del Día -->
<div id="modal-balance" onclick="if(event.target===this)cerrarModalBalance()" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4" style="background-color:rgba(15,23,42,0.6);">
    <div class="bg-white rounded-2xl border border-slate-200" style="width:100%;max-width:1150px;max-height:90vh;display:flex;flex-direction:column;overflow:hidden;">
        <!-- Header modal -->
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between bg-slate-50">
            <div>
                <h3 id="modal-titulo" class="text-lg font-bold text-slate-800">Balance del día</h3>
                <p id="modal-subtitulo" class="text-sm font-semibold mt-1" style="color:#6a0973;"></p>
            </div>
            <div class="flex items-center gap-2">
                <a id="btn-csv-dia" href="#" class="px-3 py-1.5 rounded-lg text-xs font-semibold text-white hover:opacity-90" style="background-color:#6a0973;">
                    <i class="fa-solid fa-file-csv mr-1"></i> Exportar CSV
                </a>
                <button type="button" onclick="cerrarModalBalance()" class="w-8 h-8 rounded-lg text-slate-500 hover:bg-slate-200 flex items-center justify-center">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
        </div>

        <!-- Pestañas -->
        <div class="px-6 pt-3 border-b border-slate-200 flex flex-wrap gap-2 bg-white">
            <button type="button" onclick="cambiarTab('foto')" id="tab-btn-foto" class="tab-btn px-4 py-2 text-xs font-bold border-b-2 border-pink-600 text-pink-600">1. Fotografía al cierre</button>
            <button type="button" onclick="cambiarTab('entradas')" id="tab-btn-entradas" class="tab-btn px-4 py-2 text-xs font-bold border-b-2 border-transparent text-slate-500">2. Entradas (Producción)</button>
            <button type="button" onclick="cambiarTab('salidas')" id="tab-btn-salidas" class="tab-btn px-4 py-2 text-xs font-bold border-b-2 border-transparent text-slate-500">3. Salidas (Ventas)</button>
            <button type="button" onclick="cambiarTab('ajustes')" id="tab-btn-ajustes" class="tab-btn px-4 py-2 text-xs font-bold border-b-2 border-transparent text-slate-500">4. Ajustes y Cancelaciones</button>
        </div>

        <!-- Contenido scrollable -->
        <div class="p-6" style="overflow-y:auto;flex:1;min-height:0;">
            <!-- Tab 1: Fotografía -->
            <div id="tab-foto" class="tab-panel space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <input type="text" id="filtro-texto-foto" oninput="renderFoto()" placeholder="Buscar modelo o código..." class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm w-64">
                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" onclick="setFiltroFoto('todos')" class="fbtn px-3 py-1 rounded-lg text-xs font-semibold bg-slate-800 text-white" data-f="todos">Todos</button>
                        <button type="button" onclick="setFiltroFoto('mov')" class="fbtn px-3 py-1 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700" data-f="mov">Con movimiento</button>
                        <button type="button" onclick="setFiltroFoto('cero')" class="fbtn px-3 py-1 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700" data-f="cero">Stock 0</button>
                        <button type="button" onclick="setFiltroFoto('critico')" class="fbtn px-3 py-1 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700" data-f="critico">Crítico (1-3)</button>
                    </div>
                </div>
                <table class="w-full text-xs text-left border border-slate-200 rounded-lg overflow-hidden">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr>
                            <th class="px-3 py-2">Modelo</th>
                            <th class="px-3 py-2 text-right">Inicial</th>
                            <th class="px-3 py-2 text-right">(+) Prod.</th>
                            <th class="px-3 py-2 text-right">(-) Ventas</th>
                            <th class="px-3 py-2 text-right">(+/-) Ajustes</th>
                            <th class="px-3 py-2 text-right">Final</th>
                        </tr>
                    </thead>
                    <tbody id="tbody-foto" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>

            <!-- Tab 2: Entradas -->
            <div id="tab-entradas" class="tab-panel hidden">
                <table class="w-full text-xs text-left border border-slate-200">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr><th class="px-3 py-2">Hora</th><th class="px-3 py-2">Modelo</th><th class="px-3 py-2">Armador</th><th class="px-3 py-2 text-right">Cantidad</th></tr>
                    </thead>
                    <tbody id="tbody-entradas" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>

            <!-- Tab 3: Salidas -->
            <div id="tab-salidas" class="tab-panel hidden">
                <table class="w-full text-xs text-left border border-slate-200">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr><th class="px-3 py-2">Hora</th><th class="px-3 py-2">Folio</th><th class="px-3 py-2">Cliente</th><th class="px-3 py-2">Modelo</th><th class="px-3 py-2 text-right">Cantidad</th></tr>
                    </thead>
                    <tbody id="tbody-salidas" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>

            <!-- Tab 4: Ajustes -->
            <div id="tab-ajustes" class="tab-panel hidden">
                <table class="w-full text-xs text-left border border-slate-200">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr><th class="px-3 py-2">Hora</th><th class="px-3 py-2">Tipo</th><th class="px-3 py-2">Detalle</th><th class="px-3 py-2">Usuario</th><th class="px-3 py-2 text-right">Piezas</th></tr>
                    </thead>
                    <tbody id="tbody-ajustes" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
let datosModal = null;
let filtroFotoActual = 'todos';

async function abrirDetalleDia(fecha) {
    document.getElementById('modal-balance').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    document.getElementById('modal-titulo').textContent = 'Cargando balance del ' + fecha + '...';
    document.getElementById('btn-csv-dia').href = 'balance_inventario_api.php?accion=csv_detalle&fecha=' + encodeURIComponent(fecha);
    cambiarTab('foto');

    const res = await fetch('balance_inventario_api.php?accion=detalle&fecha=' + encodeURIComponent(fecha));
    datosModal = await res.json();

    const r = datosModal.resumen || {};
    document.getElementById('modal-titulo').textContent = 'Balance Diario: ' + fecha + (datosModal.en_curso ? ' (En curso)' : '');
    document.getElementById('modal-subtitulo').textContent =
        `Inicial: ${r.stock_inicial_total ?? 0} | +Prod: ${r.entradas_produccion ?? 0} | -Ventas: ${r.salidas_ventas ?? 0} | Ajustes: ${r.ajustes_netos ?? 0} | Final: ${r.stock_final_total ?? 0}`;

    const fotoArr = datosModal.fotografia || [];
    const entArr  = datosModal.entradas || [];
    const salArr  = datosModal.salidas || [];
    const ajuArr  = datosModal.ajustes || [];

    const fotoModelos = fotoArr.filter(p => Number(p.stock_final) > 0).length;
    const fotoPiezas  = fotoArr.reduce((acc, p) => acc + Number(p.stock_final || 0), 0);

    const entModelos  = new Set(entArr.map(e => e.producto)).size;
    const entPiezas   = entArr.reduce((acc, e) => acc + Number(e.cantidad || 0), 0);

    const salModelos  = new Set(salArr.map(s => s.producto)).size;
    const salPiezas   = salArr.reduce((acc, s) => acc + Number(s.cantidad || 0), 0);

    const ajuModelos  = ajuArr.length;
    const ajuPiezas   = ajuArr.reduce((acc, a) => acc + Number(a.piezas || 0), 0);

    document.getElementById('tab-btn-foto').textContent     = `1. Fotografía (Modelos ${fotoModelos} | Piezas ${fotoPiezas})`;
    document.getElementById('tab-btn-entradas').textContent = `2. Entradas (Modelos ${entModelos} | Piezas ${entPiezas})`;
    document.getElementById('tab-btn-salidas').textContent  = `3. Salidas (Modelos ${salModelos} | Piezas ${salPiezas})`;
    document.getElementById('tab-btn-ajustes').textContent  = `4. Ajustes (Modelos ${ajuModelos} | Piezas ${ajuPiezas})`;

    renderFoto();
    renderEntradas();
    renderSalidas();
    renderAjustes();
}

function cerrarModalBalance() {
    document.getElementById('modal-balance').classList.add('hidden');
    document.body.style.overflow = '';
}

function cambiarTab(tab) {
    document.querySelectorAll('.tab-panel').forEach(el => el.classList.add('hidden'));
    document.getElementById('tab-' + tab).classList.remove('hidden');
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.remove('border-pink-600', 'text-pink-600');
        btn.classList.add('border-transparent', 'text-slate-500');
    });
    const active = document.getElementById('tab-btn-' + tab);
    active.classList.add('border-pink-600', 'text-pink-600');
    active.classList.remove('border-transparent', 'text-slate-500');
}

function setFiltroFoto(tipo) {
    filtroFotoActual = tipo;
    document.querySelectorAll('.fbtn').forEach(b => {
        const on = b.dataset.f === tipo;
        b.className = 'fbtn px-3 py-1 rounded-lg text-xs font-semibold ' + (on ? 'bg-slate-800 text-white' : 'bg-slate-100 text-slate-700');
    });
    renderFoto();
}

function renderFoto() {
    if (!datosModal) return;
    const q = (document.getElementById('filtro-texto-foto').value || '').toLowerCase().trim();
    const rows = (datosModal.fotografia || []).filter(p => {
        if (q && !(p.producto_nombre.toLowerCase().includes(q) || (p.codigo_interno || '').toLowerCase().includes(q))) return false;
        if (filtroFotoActual === 'mov') return (p.entradas_prod != 0 || p.salidas_venta != 0 || p.ajustes_netos != 0);
        const esBajoPedidoOculto = (Number(p.bajo_pedido) === 1) && (Number(p.en_produccion) !== 1) && (Number(p.entradas_prod) <= 0);
        if (esBajoPedidoOculto) return false;
        if (filtroFotoActual === 'cero') return Number(p.stock_final) <= 0;
        if (filtroFotoActual === 'critico') return Number(p.stock_final) > 0 && Number(p.stock_final) <= 3;
        return true;
    });
    document.getElementById('tbody-foto').innerHTML = rows.length ? rows.map(p => `
        <tr class="hover:bg-slate-50">
            <td class="px-3 py-2 font-medium text-slate-800">${p.producto_nombre} <span class="text-slate-400">${p.codigo_interno || ''}</span> ${Number(p.bajo_pedido) === 1 ? '<span class="ml-1 px-1.5 py-0.5 rounded font-semibold" style="font-size:10px;background-color:#fef3c7;color:#b45309;">Bajo pedido</span>' : ''}</td>
            <td class="px-3 py-2 text-right text-slate-600">${p.stock_inicial}</td>
            <td class="px-3 py-2 text-right font-semibold text-emerald-600">${p.entradas_prod > 0 ? '+' + p.entradas_prod : '0'}</td>
            <td class="px-3 py-2 text-right font-semibold" style="color:#d90d98;">${p.salidas_venta > 0 ? '-' + p.salidas_venta : '0'}</td>
            <td class="px-3 py-2 text-right font-semibold" style="color:#c7990f;">${p.ajustes_netos > 0 ? '+' + p.ajustes_netos : p.ajustes_netos}</td>
            <td class="px-3 py-2 text-right font-bold text-slate-900">${p.stock_final}</td>
        </tr>
    `).join('') : '<tr><td colspan="6" class="px-3 py-6 text-center text-slate-400">Sin productos con este filtro.</td></tr>';
}

function renderEntradas() {
    const rows = datosModal.entradas || [];
    document.getElementById('tbody-entradas').innerHTML = rows.length ? rows.map(e => `
        <tr><td class="px-3 py-2">${e.hora}</td><td class="px-3 py-2 font-medium">${e.producto}</td><td class="px-3 py-2">${e.armador}</td><td class="px-3 py-2 text-right font-bold text-emerald-600">+${e.cantidad}</td></tr>
    `).join('') : '<tr><td colspan="4" class="px-3 py-6 text-center text-slate-400">Sin entradas de producción este día.</td></tr>';
}

function renderSalidas() {
    const rows = datosModal.salidas || [];
    document.getElementById('tbody-salidas').innerHTML = rows.length ? rows.map(s => `
        <tr><td class="px-3 py-2">${s.hora}</td><td class="px-3 py-2 font-mono" style="color:#d90d98;">${s.folio_venta}</td><td class="px-3 py-2">${s.cliente}</td><td class="px-3 py-2 font-medium">${s.producto}</td><td class="px-3 py-2 text-right font-bold" style="color:#d90d98;">-${s.cantidad}</td></tr>
    `).join('') : '<tr><td colspan="5" class="px-3 py-6 text-center text-slate-400">Sin salidas de ventas este día.</td></tr>';
}

function renderAjustes() {
    const rows = datosModal.ajustes || [];
    document.getElementById('tbody-ajustes').innerHTML = rows.length ? rows.map(a => `
        <tr><td class="px-3 py-2">${a.hora}</td><td class="px-3 py-2 font-semibold">${a.tipo}</td><td class="px-3 py-2">${a.detalle}</td><td class="px-3 py-2">${a.usuario}</td><td class="px-3 py-2 text-right font-bold">${a.piezas}</td></tr>
    `).join('') : '<tr><td colspan="5" class="px-3 py-6 text-center text-slate-400">Sin cancelaciones ni ajustes registrados este día.</td></tr>';
}

async function tomarCorteHoy() {
    const btn = document.getElementById('btn-corte-hoy');
    btn.disabled = true;
    btn.textContent = 'Guardando...';
    const res = await fetch('balance_inventario_api.php?accion=cerrar_hoy', { method: 'POST' });
    const data = await res.json();
    if (data.ok) location.reload();
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') cerrarModalBalance(); });
</script>
