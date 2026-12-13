function abrirModalABC() {
    document.getElementById('modalABC').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    cargarDatosABC();
}
function cerrarModalABC() {
    document.getElementById('modalABC').classList.add('hidden');
    document.body.style.overflow = 'auto';
}
function cargarDatosABC() {
    const cont = document.getElementById('datosABC');
    cont.innerHTML = '<div class="flex flex-col items-center justify-center py-20 text-slate-400"><i class="fa-solid fa-spinner fa-spin text-4xl mb-4 text-pink-500"></i><p class="font-semibold">Calculando...</p></div>';
    const fDesde = document.getElementById('fecha-desde')?.value || '';
    const fHasta = document.getElementById('fecha-hasta')?.value || '';
    const url = 'analisis_abc_ajax.php?desde=' + fDesde + '&hasta=' + fHasta;
    fetch(url).then(r => r.json()).then(data => {
        let html = '<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">';
        html += '<div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 relative overflow-hidden"><div class="absolute top-0 left-0 w-1.5 h-full bg-emerald-500"></div><div class="pl-1"><span class="text-[10px] font-extrabold text-emerald-600 uppercase tracking-wider">Cat A</span><div class="text-3xl font-black text-slate-800">' + data.catA.length + '</div><div class="text-xs text-slate-500 font-semibold mt-1">Vacas Sagradas</div></div></div>';
        html += '<div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 relative overflow-hidden"><div class="absolute top-0 left-0 w-1.5 h-full bg-blue-500"></div><div class="pl-1"><span class="text-[10px] font-extrabold text-blue-600 uppercase tracking-wider">Cat B</span><div class="text-3xl font-black text-slate-800">' + data.catB.length + '</div><div class="text-xs text-slate-500 font-semibold mt-1">Alta Rotación</div></div></div>';
        html += '<div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 relative overflow-hidden"><div class="absolute top-0 left-0 w-1.5 h-full bg-amber-500"></div><div class="pl-1"><span class="text-[10px] font-extrabold text-amber-600 uppercase tracking-wider">Cat C</span><div class="text-3xl font-black text-slate-800">' + data.catC.length + '</div><div class="text-xs text-slate-500 font-semibold mt-1">Promedio</div></div></div>';
        html += '</div>';
        
        html += '<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden mb-6"><div class="px-5 py-4 border-b border-slate-100 bg-slate-50"><h4 class="font-bold text-slate-800 text-sm">Top 20: Las más vendidas</h4></div><div class="overflow-x-auto"><table class="w-full text-sm text-left"><thead class="bg-white border-b border-slate-200 text-[10px] font-extrabold text-slate-500 uppercase tracking-wider"><tr><th class="px-5 py-3">Modelo</th><th class="px-5 py-3 text-center">Vendidos</th><th class="px-5 py-3 text-center">Venta Semanal</th><th class="px-5 py-3 text-center">Producir</th></tr></thead><tbody class="divide-y divide-slate-100">';
        data.top20.forEach(p => { html += '<tr class="hover:bg-slate-50"><td class="px-5 py-3 font-bold text-slate-700">' + p.nombre + '</td><td class="px-5 py-3 text-center text-emerald-600 font-black text-base">' + p.vendidos + '</td><td class="px-5 py-3 text-center text-slate-600 font-bold">' + p.venta_semanal + '</td><td class="px-5 py-3 text-center"><span class="inline-flex px-3 py-1 rounded-lg bg-emerald-100 text-emerald-700 font-black text-xs">' + p.lote_produccion + ' pzas</span></td></tr>'; });
        html += '</tbody></table></div></div>';

        html += '<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden mb-6"><div class="px-5 py-4 border-b border-slate-100 bg-slate-50"><h4 class="font-bold text-slate-800 text-sm">Detalle Cat. A (Vacas Sagradas)</h4></div><div class="overflow-x-auto"><table class="w-full text-sm text-left"><thead class="bg-white border-b border-slate-200 text-[10px] font-extrabold text-slate-500 uppercase tracking-wider"><tr><th class="px-5 py-3">Modelo</th><th class="px-5 py-3 text-center">Vendidos</th><th class="px-5 py-3 text-center">Producir</th></tr></thead><tbody class="divide-y divide-slate-100">';
        data.catA.forEach(p => { html += '<tr class="hover:bg-slate-50"><td class="px-5 py-3 font-bold text-slate-700">' + p.nombre + '</td><td class="px-5 py-3 text-center text-emerald-600 font-black">' + p.vendidos + '</td><td class="px-5 py-3 text-center"><span class="inline-flex px-3 py-1 rounded-lg bg-emerald-100 text-emerald-700 font-black text-xs">' + p.lote_produccion + ' pzas</span></td></tr>'; });
        html += '</tbody></table></div></div>';

        html += '<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden mb-6"><div class="px-5 py-4 border-b border-slate-100 bg-slate-50"><h4 class="font-bold text-slate-800 text-sm">Detalle Cat. B (Alta Rotación)</h4></div><div class="overflow-x-auto"><table class="w-full text-sm text-left"><thead class="bg-white border-b border-slate-200 text-[10px] font-extrabold text-slate-500 uppercase tracking-wider"><tr><th class="px-5 py-3">Modelo</th><th class="px-5 py-3 text-center">Vendidos</th><th class="px-5 py-3 text-center">Producir</th></tr></thead><tbody class="divide-y divide-slate-100">';
        data.catB.forEach(p => { html += '<tr class="hover:bg-slate-50"><td class="px-5 py-3 font-bold text-slate-700">' + p.nombre + '</td><td class="px-5 py-3 text-center text-emerald-600 font-black">' + p.vendidos + '</td><td class="px-5 py-3 text-center"><span class="inline-flex px-3 py-1 rounded-lg bg-emerald-100 text-emerald-700 font-black text-xs">' + p.lote_produccion + ' pzas</span></td></tr>'; });
        html += '</tbody></table></div></div>';

        html += '<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden mb-6"><div class="px-5 py-4 border-b border-slate-100 bg-slate-50"><h4 class="font-bold text-slate-800 text-sm">Detalle Cat. C (Promedio)</h4></div><div class="overflow-x-auto"><table class="w-full text-sm text-left"><thead class="bg-white border-b border-slate-200 text-[10px] font-extrabold text-slate-500 uppercase tracking-wider"><tr><th class="px-5 py-3">Modelo</th><th class="px-5 py-3 text-center">Vendidos</th><th class="px-5 py-3 text-center">Producir</th></tr></thead><tbody class="divide-y divide-slate-100">';
        data.catC.forEach(p => { html += '<tr class="hover:bg-slate-50"><td class="px-5 py-3 font-bold text-slate-700">' + p.nombre + '</td><td class="px-5 py-3 text-center text-emerald-600 font-black">' + p.vendidos + '</td><td class="px-5 py-3 text-center"><span class="inline-flex px-3 py-1 rounded-lg bg-emerald-100 text-emerald-700 font-black text-xs">' + p.lote_produccion + ' pzas</span></td></tr>'; });
        html += '</tbody></table></div></div>';

        html += '<div class="bg-white rounded-2xl shadow-sm border border-rose-200 overflow-hidden"><div class="px-5 py-4 border-b border-rose-100 bg-rose-50"><h4 class="font-bold text-rose-800 text-sm">Cero Ventas: Sugerido Bajo Pedido</h4></div><div class="p-5 grid grid-cols-2 md:grid-cols-4 gap-2">';
        data.ceroVentas.slice(0, 12).forEach(p => { html += '<div class="text-[11px] font-semibold p-2 bg-white border border-slate-200 rounded-lg text-slate-600">' + p.nombre + '</div>'; });
        if(data.ceroVentas.length > 12) html += '<div class="text-[11px] font-semibold p-2 text-slate-500 italic text-center">... y ' + (data.ceroVentas.length - 12) + ' más</div>';
        html += '</div></div>';
        
        cont.innerHTML = html;
    }).catch(err => { cont.innerHTML = '<div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded-xl text-sm">Error: ' + err + '</div>'; });
}
function abrirReporteImpresion() {
    const fDesde = document.getElementById("fecha-desde")?.value || "";
    const fHasta = document.getElementById("fecha-hasta")?.value || "";
    const url = "imprimir_reporte.php?desde=" + fDesde + "&hasta=" + fHasta;
    const iframe = document.createElement("iframe");
    iframe.style.position = "absolute"; iframe.style.width = "0"; iframe.style.height = "0"; iframe.style.border = "none"; iframe.src = url;
    document.body.appendChild(iframe);
    iframe.onload = function() { iframe.contentWindow.print(); setTimeout(() => { document.body.removeChild(iframe); }, 1000); };
}
function limpiarFechas() {
    document.getElementById("fecha-desde").value = "";
    document.getElementById("fecha-hasta").value = "";
    cargarDatosABC();
}
