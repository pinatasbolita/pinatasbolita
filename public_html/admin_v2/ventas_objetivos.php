<?php
if (!isset($modulo)) {
    header('Location: index.php?modulo=objetivos');
    exit;
}
?>

<div class="space-y-6">
  <!-- Barra superior y filtros -->
  <div class="bg-white border border-slate-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
    <div>
      <div class="flex items-center gap-3">
        <a href="index.php?modulo=ventas"
           class="text-xs font-semibold px-2.5 py-1.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100">
          <i class="fa-solid fa-arrow-left mr-1"></i>Ventas
        </a>
        <h2 class="text-lg font-bold text-[#6a0973]">Avance Semanal de Objetivos</h2>
      </div>
      <p class="text-xs text-slate-500 mt-1">Lunes a Domingo · Objetivo Mínimo (base) vs. Meta Objetivo (+30%)</p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <select id="selMesObj" class="border border-slate-300 rounded-lg px-3 py-2 text-sm bg-white">
        <option value="1">Enero</option><option value="2">Febrero</option>
        <option value="3">Marzo</option><option value="4">Abril</option>
        <option value="5">Mayo</option><option value="6">Junio</option>
        <option value="7">Julio</option><option value="8">Agosto</option>
        <option value="9">Septiembre</option><option value="10">Octubre</option>
        <option value="11">Noviembre</option><option value="12">Diciembre</option>
      </select>
      <select id="selAnioObj" class="border border-slate-300 rounded-lg px-3 py-2 text-sm bg-white">
        <option value="2026">2026</option>
        <option value="2027" selected>2027</option>
        <option value="2028">2028</option>
      </select>
      <button id="btnAbrirMetasObj" type="button"
        style="background-color:#6a0973;" class="bg-purple-800 hover:bg-[#520759] text-white text-sm font-semibold px-4 py-2 rounded-lg">
        <i class="fa-solid fa-sliders mr-1.5"></i>Configurar Mínimos
      </button>
    </div>
  </div>

  <div id="alertaErrorObj" class="hidden bg-red-50 border border-red-300 text-red-800 text-sm rounded-xl p-3"></div>

  <!-- Tarjetas KPI -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="bg-white border border-slate-200 rounded-xl p-4">
      <div class="flex items-center justify-between">
        <span class="text-xs font-semibold uppercase text-slate-500">Meta Objetivo (+30%)</span>
        <span id="badgeTipoMesObj" class="text-xs font-bold px-2 py-0.5 rounded bg-slate-200 text-slate-700">-</span>
      </div>
      <div class="mt-2 flex items-baseline gap-2">
        <span id="kpiPzasTotalObj" class="text-2xl font-bold text-slate-900">0</span>
        <span id="kpiPzasMetaObj" class="text-sm font-semibold text-[#6a0973]">/ 0</span>
      </div>
      <div class="w-full bg-slate-200 h-2 rounded mt-3">
        <div id="barraPzasObj" style="background-color:#09cddb;" class="bg-cyan-400 h-2 rounded" style="width: 0%"></div>
      </div>
      <p id="kpiPzasPctObj" class="text-xs text-slate-600 mt-1">0% Meta Obj. · 0% Obj. Mínimo</p>
      <p id="kpiMetaMinRef" class="text-xs text-slate-400 mt-0.5">Obj. Mínimo: 0 pzas</p>
    </div>

    <div class="bg-white border border-slate-200 rounded-xl p-4">
      <span class="text-xs font-semibold uppercase text-slate-500">Local vs. Foráneo (Mínimo)</span>
      <div class="mt-2 space-y-1 text-sm">
        <div class="flex justify-between">
          <span class="text-slate-600">Local:</span>
          <span id="kpiLocalObj" class="font-bold text-slate-900">0 / 0</span>
        </div>
        <div class="flex justify-between">
          <span class="text-slate-600">Foráneo:</span>
          <span id="kpiForaneoObj" class="font-bold text-[#d90d98]">0 / 0</span>
        </div>
      </div>
      <p id="kpiFoliosObj" class="text-xs text-slate-500 mt-3">0 folios registrados</p>
    </div>

    <div class="bg-white border border-slate-200 rounded-xl p-4">
      <span class="text-xs font-semibold uppercase text-slate-500">Ventas ($) y Precio Prom.</span>
      <div class="mt-2">
        <div id="kpiMontoObj" class="text-2xl font-bold text-slate-900">$0</div>
        <div id="kpiMetaMontoObj" class="text-xs text-slate-500">Meta Obj.: $0</div>
        <div id="kpiMetaMontoMin" class="text-xs text-slate-400">Obj. Mínimo: $0</div>
      </div>
      <div class="mt-2 pt-2 border-t border-slate-100 flex justify-between items-center text-xs">
        <span class="text-slate-600">Precio prom.:</span>
        <span id="kpiPrecioPromObj" class="font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-800">$0</span>
      </div>
    </div>

    <div class="bg-white border border-slate-200 rounded-xl p-4">
      <span class="text-xs font-semibold uppercase text-slate-500">Ritmo Requerido</span>
      <div id="kpiFaltanObj" class="mt-2 text-2xl font-bold text-[#6a0973]">0 pzas</div>
      <p id="kpiRitmoObj" class="text-xs text-slate-600 mt-1">Meta Obj.: 0 pzas/sem</p>
      <p id="kpiRitmoMin" class="text-xs text-slate-500 mt-0.5">Obj. Mínimo: 0 pzas/sem</p>
      <p id="kpiNotasObj" class="text-xs text-slate-400 mt-2 truncate"></p>
    </div>
  </div>

  <!-- Tabla semanal Lunes a Domingo -->
  <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
    <div class="px-4 py-3 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
      <h3 class="font-bold text-slate-800">Desglose Semanal (Lunes a Domingo)</h3>
      <div class="flex items-center gap-3 text-xs text-slate-500">
        <span><span class="inline-block w-2.5 h-2.5 rounded bg-emerald-600 mr-1"></span>Meta Obj. (+30%)</span>
        <span><span class="inline-block w-2.5 h-2.5 rounded bg-[#c7990f] mr-1"></span>Obj. Mínimo</span>
      </div>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 text-slate-600 text-xs uppercase border-b border-slate-200">
          <tr>
            <th class="px-4 py-3">Semana (Lun–Dom)</th>
            <th class="px-3 py-3 text-right">Obj. Mínimo</th>
            <th class="px-3 py-3 text-right text-[#6a0973]">Meta Obj. (+30%)</th>
            <th class="px-3 py-3 text-right">Local</th>
            <th class="px-3 py-3 text-right">Foráneo</th>
            <th class="px-3 py-3 text-right">Total Pzas</th>
            <th class="px-3 py-3 text-right">Dif. vs Obj.</th>
            <th class="px-3 py-3 text-right">Monto ($)</th>
            <th class="px-3 py-3 text-right">Prom. ($)</th>
            <th class="px-4 py-3 text-right">Avance</th>
          </tr>
        </thead>
        <tbody id="tbodySemanasObj" class="divide-y divide-slate-200"></tbody>
        <tfoot id="tfootResumenObj" class="bg-slate-100 font-bold border-t-2 border-slate-300"></tfoot>
      </table>
    </div>
  </div>
</div>

<!-- Modal Configurar Objetivos Mínimos Anuales -->
<div id="modalMetasObj" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50">
  <div class="bg-white rounded-xl max-w-4xl w-full max-h-[90vh] flex flex-col border border-slate-300">
    <div class="px-5 py-4 border-b border-slate-200 flex justify-between items-center">
      <div>
        <h3 id="tituloModalMetasObj" class="text-lg font-bold text-[#6a0973]">Configurar Objetivos Mínimos 2027</h3>
        <p class="text-xs text-slate-500">La Meta Objetivo (+30%) se calcula automáticamente sobre estos valores.</p>
      </div>
      <button id="btnCerrarModalObj" type="button" class="text-slate-500 hover:text-slate-800 text-xl font-bold">&times;</button>
    </div>
    <div class="p-4 overflow-y-auto">
      <table class="w-full text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-600 border-b border-slate-200">
          <tr>
            <th class="p-2 text-left">Mes</th>
            <th class="p-2 text-left">Tipo</th>
            <th class="p-2 text-right">Mín. Local</th>
            <th class="p-2 text-right">Mín. Foráneo</th>
            <th class="p-2 text-right">Mín. Monto ($)</th>
            <th class="p-2 text-left">Notas</th>
          </tr>
        </thead>
        <tbody id="tbodyMetasFormObj" class="divide-y divide-slate-200"></tbody>
      </table>
    </div>
    <div class="px-5 py-3 border-t border-slate-200 flex justify-end gap-2 bg-slate-50">
      <button id="btnCancelarModalObj" type="button" class="px-4 py-2 text-sm border border-slate-300 rounded-lg bg-white">Cancelar</button>
      <button id="btnGuardarMetasObj" type="button" class="px-4 py-2 text-sm font-semibold rounded-lg bg-[#09cddb] text-slate-900">
        Guardar Mínimos
      </button>
    </div>
  </div>
</div>

<script>
(function() {
  const MESES = ['','Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
  const fmtNum = n => Math.round(Number(n || 0)).toLocaleString('es-MX');
  const fmtMxn = n => '$' + Math.round(Number(n || 0)).toLocaleString('es-MX');

  const selMes  = document.getElementById('selMesObj');
  const selAnio = document.getElementById('selAnioObj');
  const alerta  = document.getElementById('alertaErrorObj');

  function mostrarError(msg) {
    alerta.textContent = msg;
    alerta.classList.remove('hidden');
  }
  function limpiarError() {
    alerta.classList.add('hidden');
  }

  async function cargarSeguimiento() {
    limpiarError();
    try {
      const resp = await fetch(`api_objetivos_ventas.php?accion=resumen&anio=${selAnio.value}&mes=${selMes.value}`, {
        credentials: 'same-origin'
      });
      if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
      const data = await resp.json();
      if (!data.ok) throw new Error(data.error || 'Error al cargar objetivos.');

      const obj = data.objetivo;
      const r   = data.resumen;

      const badge = document.getElementById('badgeTipoMesObj');
      badge.textContent = obj.tipo_mes;
      badge.className = 'text-xs font-bold px-2 py-0.5 rounded ' + (
        obj.tipo_mes === 'Pico' ? 'bg-[#d90d98] text-white' :
        obj.tipo_mes === 'Bajo' ? 'bg-[#c7990f] text-white' : 'bg-[#09cddb] text-slate-900'
      );

      document.getElementById('kpiPzasTotalObj').textContent = fmtNum(r.pzas_total);
      document.getElementById('kpiPzasMetaObj').textContent  = '/ ' + fmtNum(obj.meta_obj_total);
      document.getElementById('barraPzasObj').style.width    = Math.min(100, r.avance_obj_pct) + '%';
      document.getElementById('kpiPzasPctObj').textContent   = `${r.avance_obj_pct}% Meta Obj. · ${r.avance_min_pct}% Mínimo`;
      document.getElementById('kpiMetaMinRef').textContent   = `Obj. Mínimo: ${fmtNum(obj.meta_min_total)} pzas`;

      document.getElementById('kpiLocalObj').textContent   = `${fmtNum(r.pzas_local)} / ${fmtNum(obj.meta_piezas_local)}`;
      document.getElementById('kpiForaneoObj').textContent = `${fmtNum(r.pzas_foraneo)} / ${fmtNum(obj.meta_piezas_foraneo)}`;
      document.getElementById('kpiFoliosObj').textContent  = `${fmtNum(r.folios)} folios registrados`;

      document.getElementById('kpiMontoObj').textContent     = fmtMxn(r.monto_total);
      document.getElementById('kpiMetaMontoObj').textContent = `Meta Obj. (+30%): ${fmtMxn(obj.meta_obj_monto)} (${r.avance_mto_obj_pct}%)`;
      document.getElementById('kpiMetaMontoMin').textContent = `Obj. Mínimo: ${fmtMxn(obj.meta_min_monto)}`;

      const elProm = document.getElementById('kpiPrecioPromObj');
      elProm.textContent = fmtMxn(r.precio_promedio);
      const debajoPiso = r.pzas_total > 0 && r.precio_promedio < r.precio_piso;
      elProm.className = 'font-bold px-2 py-0.5 rounded ' + (
        r.pzas_total === 0 ? 'bg-slate-200 text-slate-700' :
        (debajoPiso ? 'bg-red-600 text-white' : 'bg-emerald-600 text-white')
      );

      document.getElementById('kpiFaltanObj').textContent = r.faltan_obj_pzas > 0 ? `${fmtNum(r.faltan_obj_pzas)} pzas` : 'Meta Obj. lograda';
      document.getElementById('kpiRitmoObj').textContent  = r.dias_restantes > 0
        ? `Meta Obj.: ${fmtNum(r.ritmo_semanal_obj)} pzas/sem (${r.dias_restantes}d)`
        : 'Mes cerrado';
      document.getElementById('kpiRitmoMin').textContent  = r.dias_restantes > 0
        ? `Obj. Mínimo: ${fmtNum(r.ritmo_semanal_min)} pzas/sem`
        : '';
      document.getElementById('kpiNotasObj').textContent = obj.notas || '';

      document.getElementById('tbodySemanasObj').innerHTML = data.semanas.map(s => {
        const difColor = s.diferencia_obj >= 0 ? 'text-emerald-700 font-semibold' : (s.diferencia_min >= 0 ? 'text-[#c7990f] font-semibold' : 'text-red-600 font-semibold');
        const difSigno = s.diferencia_obj > 0 ? '+' : '';
        const pctColor = s.avance_obj_pct >= 100
          ? 'bg-emerald-600 text-white'
          : (s.avance_min_pct >= 100 ? 'bg-[#c7990f] text-white' : 'bg-slate-200 text-slate-700');
        return `
          <tr class="hover:bg-slate-50">
            <td class="px-4 py-3 font-medium">
              Sem ${String(s.semana_iso).slice(-2)}
              <span class="text-xs text-slate-500 block">${s.fecha_inicio} al ${s.fecha_fin} (${s.dias_en_mes}d)</span>
            </td>
            <td class="px-3 py-3 text-right text-slate-600">${fmtNum(s.meta_min_pzas)}</td>
            <td class="px-3 py-3 text-right font-semibold text-[#6a0973]">${fmtNum(s.meta_obj_pzas)}</td>
            <td class="px-3 py-3 text-right">${fmtNum(s.pzas_local)}</td>
            <td class="px-3 py-3 text-right text-[#d90d98] font-medium">${fmtNum(s.pzas_foraneo)}</td>
            <td class="px-3 py-3 text-right font-bold">${fmtNum(s.pzas_total)}</td>
            <td class="px-3 py-3 text-right ${difColor}">${difSigno}${fmtNum(s.diferencia_obj)}</td>
            <td class="px-3 py-3 text-right">${fmtMxn(s.monto_total)}</td>
            <td class="px-3 py-3 text-right">${fmtMxn(s.precio_promedio)}</td>
            <td class="px-4 py-3 text-right">
              <span class="text-xs font-bold px-2 py-0.5 rounded ${pctColor}">${s.avance_obj_pct}%</span>
              <span class="text-[11px] text-slate-400 block mt-0.5">Mín: ${s.avance_min_pct}%</span>
            </td>
          </tr>`;
      }).join('');

      const difTot = r.pzas_total - obj.meta_obj_total;
      document.getElementById('tfootResumenObj').innerHTML = `
        <tr>
          <td class="px-4 py-3">TOTAL ${MESES[data.mes].toUpperCase()} ${data.anio}</td>
          <td class="px-3 py-3 text-right">${fmtNum(obj.meta_min_total)}</td>
          <td class="px-3 py-3 text-right text-[#6a0973]">${fmtNum(obj.meta_obj_total)}</td>
          <td class="px-3 py-3 text-right">${fmtNum(r.pzas_local)}</td>
          <td class="px-3 py-3 text-right text-[#d90d98]">${fmtNum(r.pzas_foraneo)}</td>
          <td class="px-3 py-3 text-right">${fmtNum(r.pzas_total)}</td>
          <td class="px-3 py-3 text-right ${difTot >= 0 ? 'text-emerald-700' : 'text-red-600'}">${difTot > 0 ? '+' : ''}${fmtNum(difTot)}</td>
          <td class="px-3 py-3 text-right">${fmtMxn(r.monto_total)}</td>
          <td class="px-3 py-3 text-right">${fmtMxn(r.precio_promedio)}</td>
          <td class="px-4 py-3 text-right">${r.avance_obj_pct}%</td>
        </tr>`;
    } catch (err) {
      mostrarError('No se pudo cargar el seguimiento de objetivos: ' + err.message);
    }
  }

  const modal = document.getElementById('modalMetasObj');
  const cerrarModal = () => modal.classList.add('hidden');
  document.getElementById('btnCerrarModalObj').onclick = cerrarModal;
  document.getElementById('btnCancelarModalObj').onclick = cerrarModal;

  document.getElementById('btnAbrirMetasObj').onclick = async () => {
    limpiarError();
    try {
      const anio = selAnio.value;
      document.getElementById('tituloModalMetasObj').textContent = `Configurar Objetivos Mínimos ${anio}`;
      const resp = await fetch(`api_objetivos_ventas.php?accion=metas_anuales&anio=${anio}`, {
        credentials: 'same-origin'
      });
      const data = await resp.json();
      if (!data.ok) throw new Error(data.error || 'Error al cargar metas.');

      document.getElementById('tbodyMetasFormObj').innerHTML = data.metas.map(m => `
        <tr data-mes="${m.mes}">
          <td class="p-2 font-semibold">${MESES[m.mes]}</td>
          <td class="p-2">
            <select class="inp-tipo border border-slate-300 rounded px-2 py-1 text-xs">
              <option value="Bajo" ${m.tipo_mes === 'Bajo' ? 'selected' : ''}>Bajo</option>
              <option value="Normal" ${m.tipo_mes === 'Normal' ? 'selected' : ''}>Normal</option>
              <option value="Pico" ${m.tipo_mes === 'Pico' ? 'selected' : ''}>Pico</option>
            </select>
          </td>
          <td class="p-2"><input type="number" min="0" class="inp-loc w-20 text-right border border-slate-300 rounded px-2 py-1" value="${m.meta_piezas_local}"></td>
          <td class="p-2"><input type="number" min="0" class="inp-for w-20 text-right border border-slate-300 rounded px-2 py-1" value="${m.meta_piezas_foraneo}"></td>
          <td class="p-2"><input type="number" min="0" step="1" class="inp-mto w-28 text-right border border-slate-300 rounded px-2 py-1" value="${Math.round(Number(m.meta_monto || 0))}"></td>
          <td class="p-2"><input type="text" class="inp-nota w-full border border-slate-300 rounded px-2 py-1 text-xs" value="${(m.notas || '').replace(/"/g, '&quot;')}"></td>
        </tr>`).join('');
      modal.classList.remove('hidden');
    } catch (err) {
      mostrarError('No se pudo abrir el editor de metas: ' + err.message);
    }
  };

  document.getElementById('btnGuardarMetasObj').onclick = async () => {
    const filas = [...document.querySelectorAll('#tbodyMetasFormObj tr')];
    const metas = filas.map(tr => ({
      mes: Number(tr.dataset.mes),
      tipo_mes: tr.querySelector('.inp-tipo').value,
      meta_piezas_local: Number(tr.querySelector('.inp-loc').value || 0),
      meta_piezas_foraneo: Number(tr.querySelector('.inp-for').value || 0),
      meta_monto: Number(tr.querySelector('.inp-mto').value || 0),
      notas: tr.querySelector('.inp-nota').value
    }));

    const resp = await fetch('api_objetivos_ventas.php?accion=guardar_metas', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ anio: Number(selAnio.value), metas })
    });
    const res = await resp.json();
    if (res.ok) {
      cerrarModal();
      cargarSeguimiento();
    } else {
      mostrarError(res.error || 'No se pudieron guardar las metas.');
    }
  };

  selMes.onchange  = cargarSeguimiento;
  selAnio.onchange = cargarSeguimiento;

  selMes.value = '1';
  cargarSeguimiento();
})();
</script>
