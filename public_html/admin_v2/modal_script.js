/**
 * Modal: Análisis ABC — JavaScript
 * Sesión 24, 23 oct 2026
 * Diseño: 4 columnas (Producto, Ritmo de venta, Stock mínimo sugerido, Acción)
 */

// ─── Variables globales ──────────────────────────────────────────
let abcDatos = null;

// ─── Abrir modal ────────────────────────────────────────────────
function abrirModalABC() {
    document.getElementById('modalABC').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    cargarABC();
}

// ─── Cerrar modal ───────────────────────────────────────────────
function cerrarModalABC() {
    document.getElementById('modalABC').classList.add('hidden');
    document.body.style.overflow = '';
}

// ─── Cargar datos del backend ───────────────────────────────────
function cargarABC() {
    const periodo = document.getElementById('abcPeriodo').value;
    const diasCobertura = document.getElementById('abcDiasCobertura').value;
    const excluirGrandes = document.getElementById('abcExcluirGrandes').checked ? 1 : 0;
    const excluirTemporada = document.getElementById('abcExcluirTemporada').checked ? 1 : 0;
    const excluirClienteId = document.getElementById('abcExcluirMaster').checked ? 17 : 0;

    document.getElementById('abcTablaBody').innerHTML = `
        <tr>
            <td colspan="7" class="px-4 py-8 text-center text-slate-400">
                <i class="fa-solid fa-spinner fa-spin text-2xl mb-2"></i>
                <p>Cargando...</p>
            </td>
        </tr>
    `;

    const url = `analisis_abc_ajax.php?periodo=${periodo}&dias_cobertura=${diasCobertura}&excluir_pedidos_grandes=${excluirGrandes}&umbral_fijo=20&excluir_temporada=${excluirTemporada}&excluir_cliente_id=${excluirClienteId}`;

    fetch(url)
        .then(response => response.json())
        .then(data => {
            if (!data.ok) throw new Error(data.error || 'Error desconocido');
            abcDatos = data;
            llenarResumen(data.resumen);
            llenarTabla(data.productos, periodo);
            llenarPedidosExcluidos(data.pedidos_atipicos_excluidos);
        })
        .catch(error => {
            document.getElementById('abcTablaBody').innerHTML = `
                <tr>
                    <td colspan="7" class="px-4 py-8 text-center text-rose-600">
                        <i class="fa-solid fa-triangle-exclamation text-2xl mb-2"></i>
                        <p>Error: ${error.message}</p>
                    </td>
                </tr>
            `;
        });
}

// ─── Llenar resumen ─────────────────────────────────────────────
function llenarResumen(resumen) {
    document.getElementById('abcTotalProductos').textContent = resumen.total_productos;
    document.getElementById('abcSegmentoA').textContent = resumen.segmento_a;
    document.getElementById('abcSegmentoB').textContent = resumen.segmento_b;
    document.getElementById('abcTotalProducir').textContent = resumen.total_a_producir;
}

// ─── Llenar tabla (4 columnas) ──────────────────────────────────
function llenarTabla(productos, periodo) {
    const tbody = document.getElementById('abcTablaBody');

    if (!productos || productos.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="7" class="px-4 py-8 text-center text-slate-400">
                    <p>No hay productos para mostrar.</p>
                </td>
            </tr>
        `;
        return;
    }

    const segmentoColor = {
        'A': 'bg-emerald-100 text-emerald-800',
        'B': 'bg-amber-100 text-amber-800',
        'C': 'bg-orange-100 text-orange-800',
        'cero': 'bg-slate-100 text-slate-600'
    };

    const segmentoIcono = {
        'A': '🟢',
        'B': '🟡',
        'C': '🟠',
        'cero': '⚪'
    };

    let html = '';
    productos.forEach(p => {
        const colorBadge = segmentoColor[p.segmento] || 'bg-slate-100 text-slate-600';
        const icono = segmentoIcono[p.segmento] || '';

        let accionHTML = '';
        if (p.segmento === 'cero') {
            accionHTML = `<span class="text-slate-500">⚪ Bajo pedido</span>`;
        } else if (p.faltante <= 0) {
            accionHTML = `<span class="text-emerald-600 font-bold">✅ Stock suficiente</span>`;
        } else {
            const bases = p.bases_necesarias || 0;
            const cantidad = p.cantidad_a_producir || 0;
            const base = p.base_produccion || 0;
            accionHTML = `<span class="text-pink-600 font-bold">${icono} Producir <strong>${cantidad} piezas</strong> (${bases} base${bases > 1 ? 's' : ''} de ${base})</span>`;
        }

        html += `
            <tr data-segmento="${p.segmento}" class="border-b border-slate-100 hover:bg-slate-50 transition">
                <td class="px-4 py-3">
                    <div class="flex items-center gap-2">
                        <span class="font-bold text-slate-800">${p.nombre}</span>
                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-bold ${colorBadge}">${p.segmento}</span>
                    </div>
                </td>
                <td class="px-4 py-3 text-center font-semibold">${p.piezas_vendidas} / ${periodo} días</td>
                <td class="px-3 py-3 text-center">${p.stock_actual ?? 0}</td>
                <td class="px-3 py-3 text-center">${p.en_produccion ?? 0}</td>
                <td class="px-3 py-3 text-center">${p.pedidos_pendientes ?? 0}</td>
                <td class="px-3 py-3 text-center font-bold">${p.stock_minimo_req}</td>
                <td class="px-4 py-3">${accionHTML}</td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
    filtrarTablaABC();
}

// ─── Llenar pedidos atípicos excluidos ─────────────────────────
function llenarPedidosExcluidos(pedidos) {
    const contenedor = document.getElementById("abcPedidosExcluidos");
    const lista = document.getElementById("abcPedidosExcluidosLista");

    if (!pedidos || pedidos.length === 0) {
        contenedor.classList.add("hidden");
        return;
    }

    contenedor.classList.remove("hidden");
    const totalPiezas = pedidos.reduce((sum, p) => sum + parseInt(p.piezas), 0);
    lista.innerHTML = `<p class="text-sm text-amber-800"><strong>Nota:</strong> Se excluyeron <strong>${pedidos.length}</strong> pedido(s) atípico(s) del análisis (total: <strong>${totalPiezas}</strong> piezas) para evitar distorsiones en el cálculo de stock mínimo.</p>`;
}

// ─── Filtrar tabla (solo con faltante) ──────────────────────────
function filtrarTablaABC() {
    const soloFaltante = document.getElementById('abcSoloFaltante').checked;
    const inputBuscar = document.getElementById('abcBuscarProducto');
    const selectSeg = document.getElementById('abcFiltroSegmento');
    const termino = inputBuscar
        ? inputBuscar.value.trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
        : '';
    const segmentoSel = selectSeg ? selectSeg.value : '';
    const filas = document.querySelectorAll('#abcTablaBody tr');
    let total = 0;
    let visibles = 0;

    filas.forEach(fila => {
        const celdas = fila.querySelectorAll('td');
        if (celdas.length === 7) {
            total++;
            const nombreTexto = celdas[0].textContent.trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            const accionTexto = celdas[6].textContent.trim();
            const segFila = fila.dataset.segmento || '';
            const esSuficiente = accionTexto.includes('Stock suficiente') || accionTexto.includes('Bajo pedido');

            const coincideNombre = !termino || nombreTexto.includes(termino);
            const coincideSegmento = !segmentoSel || segFila === segmentoSel;
            const coincideFaltante = !soloFaltante || !esSuficiente;

            const mostrar = coincideNombre && coincideSegmento && coincideFaltante;
            fila.style.display = mostrar ? '' : 'none';
            if (mostrar) visibles++;
        }
    });

    const badge = document.getElementById('abcContadorFiltrados');
    if (badge) {
        if (total === 0) {
            badge.textContent = '0 productos';
        } else if (visibles === total) {
            badge.textContent = `${total} productos`;
        } else {
            badge.textContent = `Mostrando ${visibles} de ${total}`;
        }
    }
}

// ─── Imprimir / PDF ─────────────────────────────────────────────
function imprimirABC() {
    const periodo = document.getElementById('abcPeriodo').value;
    const diasCobertura = document.getElementById('abcDiasCobertura').value;
    const excluirGrandes = document.getElementById('abcExcluirGrandes').checked ? 1 : 0;
    const excluirTemporada = document.getElementById('abcExcluirTemporada').checked ? 1 : 0;
    const excluirClienteId = document.getElementById('abcExcluirMaster').checked ? 17 : 0;

    const url = `reporte_abc_print.php?periodo=${periodo}&dias_cobertura=${diasCobertura}&excluir_pedidos_grandes=${excluirGrandes}&umbral_fijo=20&excluir_temporada=${excluirTemporada}&excluir_cliente_id=${excluirClienteId}&solo_faltante=${soloFaltante}`;
    window.open(url, '_blank');
}

// ─── Cerrar modal con ESC ───────────────────────────────────────
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const modal = document.getElementById('modalABC');
        if (modal && !modal.classList.contains('hidden')) {
            cerrarModalABC();
        }
    }
});

// ─── Exportar CSV ───────────────────────────────────────────────
function exportarCSVABC() {
    const soloFaltante = document.getElementById('abcSoloFaltante').checked ? 1 : 0;
    const periodo = document.getElementById('abcPeriodo').value;
    const diasCobertura = document.getElementById('abcDiasCobertura').value;
    const excluirGrandes = document.getElementById('abcExcluirGrandes').checked ? 1 : 0;
    const excluirTemporada = document.getElementById('abcExcluirTemporada').checked ? 1 : 0;
    const excluirClienteId = document.getElementById('abcExcluirMaster').checked ? 17 : 0;

    const url = `reporte_abc_print.php?periodo=${periodo}&dias_cobertura=${diasCobertura}&excluir_pedidos_grandes=${excluirGrandes}&umbral_fijo=20&excluir_temporada=${excluirTemporada}&excluir_cliente_id=${excluirClienteId}&solo_faltante=${soloFaltante}&format=csv`;
    window.location.href = url;
}


// ─── Limpiar filtros del modal ──────────────────────────────────
function limpiarFiltrosABC() {
    const inputBuscar = document.getElementById('abcBuscarProducto');
    const selectSeg = document.getElementById('abcFiltroSegmento');
    const chkFaltante = document.getElementById('abcSoloFaltante');

    if (inputBuscar) inputBuscar.value = '';
    if (selectSeg) selectSeg.value = '';
    if (chkFaltante) chkFaltante.checked = false;

    filtrarTablaABC();
}
