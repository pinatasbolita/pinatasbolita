<!-- Modal: Análisis ABC -->
<!-- Sesión 24, 23 oct 2026 -->
<!-- Diseño: 4 columnas (Producto, Ritmo de venta, Stock mínimo sugerido, Acción) -->
<!-- Leyenda de segmentos debajo de la tabla -->

<div id="modalABC" class="fixed inset-0 z-[100] hidden bg-slate-900/70 backdrop-blur-sm p-4 md:p-8 flex items-center justify-center">
<div class="bg-slate-50 rounded-2xl shadow-2xl w-full max-w-5xl max-h-[92vh] flex flex-col border border-slate-300">

        <!-- Header del modal -->
        <div class="flex items-center justify-between px-6 py-4 bg-white border-b border-slate-200 shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-pink-50 flex items-center justify-center text-pink-600">
                    <i class="fa-solid fa-chart-pie text-lg"></i>
                </div>
                <div>
                    <h3 class="font-black text-slate-900 text-xl leading-tight">Análisis de Inventario (ABC)</h3>
                    <p class="text-sm text-pink-600 font-bold mt-1">Sugerencia de producción basada en tus ventas históricas</p>
                </div>
            </div>
            <button onclick="cerrarModalABC()" class="w-10 h-10 flex items-center justify-center rounded-xl bg-slate-100 hover:bg-rose-100 text-slate-500 hover:text-rose-600 transition">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>

        <!-- Controles / filtros -->
        <div class="px-6 py-3 bg-white border-b border-slate-200 shrink-0">
            <div class="flex flex-wrap items-center gap-3">

                <!-- Periodo -->
                <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                    <span>Periodo de venta:</span>
                    <select id="abcPeriodo" class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-pink-500 focus:border-pink-500">
                        <option value="15">15 días</option>
                        <option value="30">30 días</option>
                        <option value="60">60 días</option>
                        <option value="90" selected>90 días</option>
                    </select>
                </label>

                <!-- Días de cobertura -->
                <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                    <span>Días cobertura:</span>
                    <input type="number" id="abcDiasCobertura" value="15" min="1" max="60" class="w-20 border border-slate-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-pink-500 focus:border-pink-500">
                </label>

                <!-- Checkbox: Excluir pedidos grandes -->
                <label class="flex items-center gap-2 text-sm font-semibold text-slate-700 cursor-pointer">
                    <input type="checkbox" id="abcExcluirGrandes" checked class="w-4 h-4 text-pink-600 rounded focus:ring-pink-500">
                    <span>Excluir pedidos grandes (&gt; 20 piezas)</span>
                </label>

                <!-- Checkbox: Excluir temporada -->
                <label class="flex items-center gap-2 text-sm font-semibold text-slate-700 cursor-pointer">
                    <input type="checkbox" id="abcExcluirTemporada" checked class="w-4 h-4 text-pink-600 rounded focus:ring-pink-500">
                    <span>Excluir temporada</span>
                </label>

                <!-- Checkbox: Excluir M&B Master Distributors -->
                <label class="flex items-center gap-2 text-sm font-semibold text-slate-700 cursor-pointer">
                    <input type="checkbox" id="abcExcluirMaster" checked class="w-4 h-4 text-pink-600 rounded focus:ring-pink-500">
                    <span>Excluir M&amp;B Master</span>
                </label>

                <!-- Botón de actualizar -->
                <button onclick="cargarABC()" class="ml-auto px-5 py-2 bg-pink-600 hover:bg-pink-700 text-white font-bold text-sm rounded-xl transition shadow-sm flex items-center gap-2">
                    <i class="fa-solid fa-rotate"></i> Actualizar
                </button>
            </div>
        </div>

        <!-- Contenido (resumen + tabla + leyenda) -->
        <div class="flex-1 overflow-y-auto p-6" id="abcContenido" style="max-height: 70vh;">
            <!-- Resumen -->
            <div id="abcResumen" class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                <div class="bg-white rounded-xl p-4 border border-slate-200 shadow-sm">
                    <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Productos Analizados</p>
                    <p class="text-2xl font-black text-slate-900 mt-1" id="abcTotalProductos">—</p>
                </div>
                <div class="bg-white rounded-xl p-4 border border-slate-200 shadow-sm">
                    <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Productos Estrella (A)</p>
                    <p class="text-2xl font-black text-emerald-600 mt-1" id="abcSegmentoA">—</p>
                </div>
                <div class="bg-white rounded-xl p-4 border border-slate-200 shadow-sm">
                    <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Productos de Rotación Media (B)</p>
                    <p class="text-2xl font-black text-amber-600 mt-1" id="abcSegmentoB">—</p>
                </div>
                <div class="bg-white rounded-xl p-4 border border-slate-200 shadow-sm">
                    <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Piezas Sugeridas a Producir</p>
                    <p class="text-2xl font-black text-pink-600 mt-1" id="abcTotalProducir">—</p>
                </div>
            </div>

            <!-- Tabla de productos (4 columnas) -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
                    <h4 class="font-bold text-slate-900">Productos Analizados</h4>
                    <div class="flex flex-wrap items-center gap-3">
                        <div class="relative">
                            <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                            <input type="text" id="abcBuscarProducto" oninput="filtrarTablaABC()" placeholder="Buscar producto..." class="border border-slate-300 rounded-lg pl-8 pr-3 py-1.5 text-sm focus:ring-2 focus:ring-pink-500 focus:border-pink-500 w-56">
                        </div>
                        <span id="abcContadorFiltrados" class="text-xs font-bold text-slate-600 bg-slate-100 border border-slate-200 px-2.5 py-1 rounded-full whitespace-nowrap"></span>
                        <select id="abcFiltroSegmento" onchange="filtrarTablaABC()" class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm font-semibold text-slate-700 focus:ring-2 focus:ring-pink-500 focus:border-pink-500">
                            <option value="">Todos los segmentos</option>
                            <option value="A">Segmento A</option>
                            <option value="B">Segmento B</option>
                            <option value="C">Segmento C</option>
                            <option value="cero">Sin ventas (Cero)</option>
                        </select>
                        <label class="flex items-center gap-2 text-sm font-semibold text-slate-700 cursor-pointer">
                            <span>Solo con faltante:</span>
                            <input type="checkbox" id="abcSoloFaltante" onchange="filtrarTablaABC()" class="w-4 h-4 text-pink-600 rounded focus:ring-pink-500">
                        </label>
                        <button type="button" onclick="limpiarFiltrosABC()" title="Limpiar filtros" class="px-2.5 py-1.5 text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 border border-slate-300 rounded-lg transition flex items-center gap-1">
                            <i class="fa-solid fa-eraser"></i> Limpiar
                        </button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 text-slate-600 uppercase text-xs font-bold tracking-wide">
                            <tr>
                                <th class="px-4 py-3 text-left">Producto</th>
                                <th class="px-4 py-3 text-center">Ritmo de venta</th>
                                <th class="px-3 py-3 text-center">Bodega</th>
                                <th class="px-3 py-3 text-center">En prod.</th>
                                <th class="px-3 py-3 text-center">Pend. pedidos</th>
                                <th class="px-3 py-3 text-center">Stock mínimo</th>
                                <th class="px-4 py-3 text-left">Acción sugerida</th>
                            </tr>
                        </thead>
                        <tbody id="abcTablaBody">
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-slate-400">
                                    <i class="fa-solid fa-spinner fa-spin text-2xl mb-2"></i>
                                    <p>Cargando...</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Leyenda de segmentos -->
            <div class="mt-4 bg-slate-100 border border-slate-200 rounded-xl p-4">
                <h5 class="font-bold text-slate-800 text-sm mb-2 flex items-center gap-2">
                    <i class="fa-solid fa-circle-info text-slate-500"></i>
                    ¿Qué significa cada segmento?
                </h5>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-xs text-slate-600">
                    <div class="flex items-start gap-2">
                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800">A</span>
                        <span><strong>Vacas Sagradas:</strong> alta rotación. Nunca deben faltar. Se producen en lotes de 10 (base 10) con factor de seguridad 1.5.</span>
                    </div>
                    <div class="flex items-start gap-2">
                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800">B</span>
                        <span><strong>Atención:</strong> rotación media. Se producen en lotes de 5 (base 5) con factor de seguridad 1.2.</span>
                    </div>
                    <div class="flex items-start gap-2">
                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-bold bg-orange-100 text-orange-800">C</span>
                        <span><strong>Cola:</strong> baja rotación. Se producen en lotes de 3 (base 3) sin factor extra (1.0).</span>
                    </div>
                    <div class="flex items-start gap-2">
                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-bold bg-slate-100 text-slate-600">Cero</span>
                        <span><strong>Sin ventas:</strong> no se venden en el periodo. Se producen <strong>bajo pedido</strong>.</span>
                    </div>
                </div>
                <p class="mt-3 text-xs text-slate-500">
                    <strong>Nota:</strong> el stock mínimo sugerido se calcula como <em>ventas diarias × días de cobertura × factor de seguridad</em>. La acción sugerida indica cuántas piezas producir (redondeadas a la base del segmento) para cubrir ese mínimo.
                </p>
            </div>

            <!-- Pedidos atípicos excluidos (si hay) -->
            <div id="abcPedidosExcluidos" class="mt-6 hidden">
                <div class="bg-amber-50 border border-amber-200 rounded-xl p-4">
                    <h4 class="font-bold text-amber-800 mb-2 flex items-center gap-2">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        Pedidos atípicos excluidos del análisis
                    </h4>
                    <div id="abcPedidosExcluidosLista" class="text-sm text-amber-700 space-y-1">
                        <!-- Se llena con JS -->
                    </div>
                </div>
            </div>
        </div>

        <!-- Footer -->
        <div class="px-6 py-4 bg-white border-t border-slate-200 shrink-0 flex justify-end gap-3">
    <button onclick="exportarCSVABC()" class="px-6 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm rounded-xl transition shadow-sm flex items-center gap-2">
        <i class="fa-solid fa-file-csv"></i> Exportar CSV
    </button>
    <button onclick="imprimirABC()" class="px-6 py-2.5 bg-pink-600 hover:bg-pink-700 text-white font-bold text-sm rounded-xl transition shadow-sm flex items-center gap-2">
        <i class="fa-solid fa-print"></i> Imprimir / PDF
    </button>
    <button onclick="cerrarModalABC()" class="px-6 py-2.5 bg-slate-800 hover:bg-slate-900 text-white font-bold text-sm rounded-xl transition shadow-sm">
        Cerrar
    </button>
</div>
    </div>
</div>

<!-- El JS se carga aparte (modal_script.js) -->