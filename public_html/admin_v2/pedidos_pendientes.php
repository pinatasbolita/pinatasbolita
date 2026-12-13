<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$modulo = 'inventario';
require_once __DIR__ . '/includes/guard.php';

// Calcular métricas del dashboard
$metricas = [
    "pedidos_pendientes" => 0,
    "piezas_pendientes" => 0,
    "completados_mes" => 0,
    "en_produccion" => 0
];

// Pedidos pendientes o parciales
$res = $conexion->query("SELECT COUNT(*) as total, COALESCE(SUM(total_pendientes), 0) as piezas FROM pedidos WHERE estado IN ('pendiente', 'parcial') AND deleted_at IS NULL");
if ($row = $res->fetch_assoc()) {
    $metricas["pedidos_pendientes"] = (int)$row["total"];
    $metricas["piezas_pendientes"] = (int)$row["piezas"];
}

// Pedidos completados este mes
$res = $conexion->query("SELECT COUNT(*) as total FROM pedidos WHERE estado = 'completado' AND MONTH(updated_at) = MONTH(CURRENT_DATE()) AND YEAR(updated_at) = YEAR(CURRENT_DATE()) AND deleted_at IS NULL");
if ($row = $res->fetch_assoc()) {
    $metricas["completados_mes"] = (int)$row["total"];
}

// Productos en producción (del detalle de pedidos abiertos)
$res = $conexion->query("SELECT COUNT(*) as total FROM pedido_detalle pd JOIN pedidos p ON pd.pedido_id = p.id WHERE pd.estado_produccion = 'en_produccion' AND p.estado IN ('pendiente', 'parcial') AND p.deleted_at IS NULL");
if ($row = $res->fetch_assoc()) {
    $metricas["en_produccion"] = (int)$row["total"];
}

// Consulta para obtener pedidos con estado 'pendiente' o 'parcial' junto con el nombre del cliente
$sql = "
    SELECT p.id, p.folio_pedido, p.estado, p.total_piezas, p.total_pendientes, p.created_at,
           c.nombre_negocio AS cliente,
           (SELECT COUNT(*) FROM pedido_detalle pd 
            WHERE pd.pedido_id = p.id 
              AND pd.cantidad_pendiente > 0
              AND (SELECT cantidad_disponible FROM productos WHERE id = pd.producto_id) < pd.cantidad_pendiente
           ) AS productos_sin_stock
    FROM pedidos p
    LEFT JOIN clientes c ON p.cliente_id = c.id
    WHERE p.estado IN ('pendiente', 'parcial')
    ORDER BY p.created_at ASC
";
$resultado = $conexion->query($sql);
$pedidos = [];
if ($resultado) {
    while ($row = $resultado->fetch_assoc()) {
        $pedidos[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pedidos Pendientes — Piñatas Bolita (STAGING)</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Poppins', sans-serif; background: #f8fafc; color: #1e293b; }
    </style>
</head>
<body class="p-4 md:p-8">

<div class="max-w-7xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-black text-slate-900"><i class="fa-solid fa-clipboard-list text-pink-600"></i> Pedidos Pendientes</h1>
            <p class="text-sm text-slate-500 mt-1">Control de backorders (lo que queda por entregar a los clientes).</p>
        </div>
        <div class="flex gap-2">
            <a href="index.php?modulo=pedidos" class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold text-sm rounded-xl transition">
                <i class="fa-solid fa-arrow-left"></i> Volver a Pedidos
            </a>
        </div>
    </div>

    <!-- DASHBOARD DE PEDIDOS -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <!-- Tarjeta 1: Pedidos Pendientes -->
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold text-slate-500 uppercase tracking-wide">Pedidos Pendientes</span>
                <div class="w-8 h-8 bg-pink-100 rounded-full flex items-center justify-center">
                    <i class="fa-solid fa-clipboard-list text-pink-600"></i>
                </div>
            </div>
            <p class="text-3xl font-black text-slate-900"><?= $metricas['pedidos_pendientes'] ?></p>
            <p class="text-xs text-slate-500 mt-1">pedidos abiertos</p>
        </div>

        <!-- Tarjeta 2: Piezas por Entregar -->
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold text-slate-500 uppercase tracking-wide">Piezas por Entregar</span>
                <div class="w-8 h-8 bg-amber-100 rounded-full flex items-center justify-center">
                    <i class="fa-solid fa-box text-amber-600"></i>
                </div>
            </div>
            <p class="text-3xl font-black text-slate-900"><?= $metricas['piezas_pendientes'] ?></p>
            <p class="text-xs text-slate-500 mt-1">piezas pendientes</p>
        </div>

        <!-- Tarjeta 3: Completados este Mes -->
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold text-slate-500 uppercase tracking-wide">Completados (Mes)</span>
                <div class="w-8 h-8 bg-emerald-100 rounded-full flex items-center justify-center">
                    <i class="fa-solid fa-check-circle text-emerald-600"></i>
                </div>
            </div>
            <p class="text-3xl font-black text-slate-900"><?= $metricas['completados_mes'] ?></p>
            <p class="text-xs text-slate-500 mt-1">pedidos este mes</p>
        </div>

        <!-- Tarjeta 4: En Producción -->
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold text-slate-500 uppercase tracking-wide">En Producción</span>
                <div class="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center">
                    <i class="fa-solid fa-hammer text-blue-600"></i>
                </div>
            </div>
            <p class="text-3xl font-black text-slate-900"><?= $metricas['en_produccion'] ?></p>
            <p class="text-xs text-slate-500 mt-1">productos en Kanban</p>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-600 uppercase text-xs font-bold tracking-wide">
                    <tr>
                        <th class="px-4 py-3 text-left">Folio</th>
                        <th class="px-4 py-3 text-left">Cliente</th>
                        <th class="px-4 py-3 text-center">Fecha</th>
                        <th class="px-4 py-3 text-center">Total Piezas</th>
                        <th class="px-4 py-3 text-center">Pendientes</th>
                        <th class="px-4 py-3 text-center">Estado</th>
                        <th class="px-4 py-3 text-center">Acción</th>
                    </tr>
                </thead>
                <tbody id="tablaPedidos">
                    <?php if (empty($pedidos)): ?>
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-slate-400">
                                <i class="fa-solid fa-check-circle text-4xl mb-2 text-emerald-500"></i>
                                <p>No hay pedidos pendientes. ¡Todo está al día!</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($pedidos as $p): ?>
                            <tr class="border-b border-slate-100 hover:bg-slate-50 transition">
                                <td class="px-4 py-3 font-bold text-slate-800"><?= htmlspecialchars($p['folio_pedido']) ?></td>
                                <td class="px-4 py-3 font-semibold"><?= htmlspecialchars($p['cliente'] ?? 'Desconocido') ?></td>
                                <td class="px-4 py-3 text-center text-xs"><?= date('d/m/Y', strtotime($p['created_at'])) ?></td>
                                <td class="px-4 py-3 text-center"><?= $p['total_piezas'] ?></td>
                                <td class="px-4 py-3 text-center font-bold text-rose-600"><?= $p['total_pendientes'] ?></td>
                                <td class="px-4 py-3 text-center">
                                    <?php if ($p['productos_sin_stock'] == 0 && $p['total_pendientes'] > 0): ?>
                                        <span class="inline-block px-2 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800">
                                            <i class="fa-solid fa-check-circle"></i> Listo para Entregar
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-block px-2 py-1 rounded-full text-xs font-bold 
                                            <?= $p['estado'] === 'pendiente' ? 'bg-amber-100 text-amber-800' : 'bg-blue-100 text-blue-800' ?>">
                                            <?= ucfirst($p['estado']) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <div class="flex justify-center gap-2">
                                        <button onclick="verDetalle(<?= $p['id'] ?>)" class="text-pink-600 hover:text-pink-800 font-bold text-xs" title="Ver detalle">
                                            <i class="fa-solid fa-eye"></i>
                                        </button>
                                        <button onclick="imprimirDesdeTabla(<?= $p['id'] ?>)" class="text-slate-600 hover:text-slate-800 font-bold text-xs" title="Imprimir pedido">
                                            <i class="fa-solid fa-print"></i>
                                        </button>
                                    </div>
                                </td>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    let pedidoActualId = 0;
    let htmlCeldaOriginal = "";
    let htmlBotonesOriginal = "";

    function verDetalle(pedidoId) {
        pedidoActualId = pedidoId;
        document.getElementById("modalDetalle").classList.remove("hidden");
        document.getElementById("contenidoDetalle").innerHTML = "<p class=\"text-center text-slate-400 py-8\"><i class=\"fa-solid fa-spinner fa-spin text-2xl mb-2\"></i><br>Cargando detalle...</p>";
        
        fetch("detalle_pedido_ajax.php?id=" + pedidoId)
            .then(r => r.json())
            .then(data => {
                if (!data.ok) throw new Error(data.error || "Error al cargar");
                
                // Cálculo de totales para las tarjetas
                let totalPedidas = 0;
                let totalDisponibles = 0;
                let totalPendientes = 0;
                
                // Ordenar alfabéticamente por nombre del producto
                data.detalle.sort((a, b) => a.nombre_producto.localeCompare(b.nombre_producto));

                data.detalle.forEach(d => {
                    let pedido = parseInt(d.cantidad_pedida);
                    let stock = parseInt(d.stock_actual);
                    
                    totalPedidas += pedido;
                    
                    // Lo que se puede entregar de este producto es el mínimo entre lo pedido y el stock
                    let aEntregar = Math.min(pedido, stock);
                    // El faltante es lo que sobra del pedido
                    let faltante = Math.max(0, pedido - stock);
                    
                    totalDisponibles += aEntregar;
                    totalPendientes += faltante;
                });

                let html = `<div class="mb-4"><strong class="text-blue-700">Cliente:</strong> <span class="font-bold text-slate-800">${data.pedido.cliente}</span></div>`;
                html += `<div class="mb-4"><strong>Folio:</strong> <span class="font-mono text-sm">${data.pedido.folio_pedido}</span></div>`;
                
                // Tarjetas de totales
                html += `<div class="grid grid-cols-3 gap-2 mb-4 text-center">
                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-2">
                        <p class="text-[10px] uppercase font-bold text-blue-500">Total Pedidas</p>
                        <p class="text-lg font-black text-blue-700">${totalPedidas}</p>
                    </div>
                    <div class="bg-emerald-50 border border-emerald-200 rounded-lg p-2">
                        <p class="text-[10px] uppercase font-bold text-emerald-500">Disponibles (Stock)</p>
                        <p class="text-lg font-black text-emerald-700">${totalDisponibles}</p>
                    </div>
                    <div class="bg-rose-50 border border-rose-200 rounded-lg p-2">
                        <p class="text-[10px] uppercase font-bold text-rose-500">Pendientes / Producir</p>
                        <p class="text-lg font-black text-rose-700">${totalPendientes}</p>
                    </div>
                </div>`;

                // Tabla de productos
                html += `<table class="w-full text-sm mb-6">
                    <thead class="bg-slate-50 text-slate-600 uppercase text-xs font-bold">
                        <tr>
                            <th class="px-2 py-2 text-left">Producto</th>
                            <th class="px-2 py-2 text-center">Pedido</th>
                            <th class="px-2 py-2 text-center">Disponible</th>
                            <th class="px-2 py-2 text-center">Pendiente</th>
                            <th class="px-2 py-2 text-center">Acción</th>
                            <th class="px-2 py-2 text-center">Editar</th>
                        </tr>
                    </thead>
                    <tbody>`;
                data.detalle.forEach(d => {
                    let faltanteReal = d.cantidad_pendiente - d.stock_actual;
                    if (faltanteReal < 0) faltanteReal = 0;

                    let prodStatus = "";

                    if (faltanteReal > 0) {
                        if (d.en_produccion) {
                            prodStatus = `<span class="inline-block px-2 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800"><i class="fa-solid fa-check-circle"></i> En Producción (${d.armador})</span>`;
                        } else {
                            prodStatus = `<button onclick="mandarAProducir(${d.producto_id}, ${faltanteReal}, event)" class="text-[10px] font-bold bg-slate-800 hover:bg-slate-900 text-white py-1.5 px-3 rounded-lg transition shadow-sm w-full">
                                <i class="fa-solid fa-hammer mr-1"></i> Mandar a Producir
                            </button>`;
                        }
                    } else {
                        prodStatus = `<span class="text-xs text-emerald-600"><i class="fa-solid fa-check"></i> Listo</span>`;
                    }
                    
                    // Si la cantidad entregada es mayor a 0, está bloqueado (Entregado).
                    // Si es 0, está libre y muestra su estado real.
                    const accionFinal = (parseInt(d.cantidad_entregada) > 0)
                        ? `<span class="text-xs text-slate-400 font-bold"><i class="fa-solid fa-check-double"></i> Entregado</span>`
                        : prodStatus;

                    let botonesEdicion = '';
                    if (d.cantidad_entregada > 0) {
                        botonesEdicion = `<span class="text-slate-300" title="Vendido, no editable"><i class="fa-solid fa-lock"></i></span>`;
                    } else {
                        botonesEdicion = `
                            <button onclick="editarProducto(${d.id}, ${d.cantidad_pedida}, ${d.producto_id})" class="text-blue-500 hover:text-blue-700 mx-1" title="Editar producto">
                                <i class="fa-solid fa-pen"></i>
                            </button>
                            <button onclick="eliminarProducto(${d.id}, '${d.nombre_producto}')" class="text-rose-500 hover:text-rose-700 mx-1" title="Eliminar">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        `;
                    }

                    html += `
                        <tr class="border-b border-slate-100 hover:bg-slate-50" id="fila-${d.id}">
                            <td class="px-4 py-3 font-semibold text-slate-800">${d.nombre_producto}</td>
                            <td class="px-4 py-3 text-center" id="cant-pedida-${d.id}">${d.cantidad_pedida}</td>
                            <td class="px-4 py-3 text-center text-slate-600">${d.stock_actual}</td>
                            <td class="px-4 py-3 text-center font-bold ${d.cantidad_pendiente > 0 ? 'text-rose-600' : 'text-emerald-600'}">${d.cantidad_pendiente}</td>
                            <td class="px-4 py-3 text-center">${accionFinal}</td>
                            <td class="px-4 py-3 text-center">${botonesEdicion}</td>
                        </tr>
                    `;
                });
                html += `</tbody></table>`;
                
                // Botón Rosa de Agregar
                if (data.pedido.estado !== 'completado' && data.pedido.estado !== 'cancelado') {
                    html += `
                        <div class="mb-6">
                            <button onclick="mostrarFormularioAgregar()" class="bg-pink-100 text-pink-700 hover:bg-pink-200 font-bold py-2 px-4 rounded-lg transition w-full sm:w-auto">
                                <i class="fa-solid fa-plus mr-1"></i> Agregar más piñatas a este pedido
                            </button>
                            <div id="formAgregar" class="hidden mt-3 p-3 bg-slate-50 rounded-lg border border-slate-200">
                                <div class="flex flex-col sm:flex-row gap-2 items-end">
                                    <div class="flex-1 w-full">
                                        <label class="text-xs font-bold text-slate-600 mb-1 block">Buscar producto</label>
                                        <input list="listaProductosModal" id="inputProductoAgregar" class="w-full border border-slate-300 rounded p-2 text-sm" placeholder="Escribe para buscar...">
                                    </div>
                                    <div class="w-24">
                                        <label class="text-xs font-bold text-slate-600 mb-1 block">Cantidad</label>
                                        <input type="number" id="inputCantidadAgregar" class="w-full border border-slate-300 rounded p-2 text-sm text-center" value="1" min="1">
                                    </div>
                                    <div class="flex gap-2">
                                        <button onclick="agregarProducto()" class="bg-emerald-600 text-white font-bold py-2 px-4 rounded hover:bg-emerald-700"><i class="fa-solid fa-check"></i></button>
                                        <button onclick="ocultarFormularioAgregar()" class="bg-slate-300 text-slate-700 font-bold py-2 px-4 rounded hover:bg-slate-400"><i class="fa-solid fa-times"></i></button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;
                }

                // Footer con botones de Cerrar/Cancelar/Procesar Venta/Imprimir
                if (data.pedido.estado !== 'completado' && data.pedido.estado !== 'cancelado') {
                    html += `
                        <div class="flex justify-end gap-2 mt-4 pt-4 border-t border-slate-200">
                            <button onclick="imprimirPedido(${pedidoId})" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold rounded-lg shadow-sm">
                                <i class="fa-solid fa-print mr-1"></i> Imprimir
                            </button>
                            <button onclick="cerrarModal()" class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold rounded-lg">Cerrar</button>
                            <button onclick="cancelarPedido(${pedidoId})" class="px-4 py-2 bg-rose-100 hover:bg-rose-200 text-rose-700 font-bold rounded-lg shadow-sm">
                                <i class="fa-solid fa-ban mr-1"></i> Cancelar Pedido
                            </button>
                            <button onclick="procesarVentaPedido(${pedidoId})" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-lg shadow-sm">
                                <i class="fa-solid fa-cash-register mr-1"></i> Procesar Venta (Stock Disponible)
                            </button>
                        </div>
                    `;
                } else {
                    html += `<div class="flex justify-end gap-2 mt-4 pt-4 border-t border-slate-200">
                        <button onclick="imprimirPedido(${pedidoId})" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold rounded-lg shadow-sm">
                            <i class="fa-solid fa-print mr-1"></i> Imprimir
                        </button>
                        <button onclick="cerrarModal()" class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold rounded-lg">Cerrar</button>
                    </div>`;
                }
                
                document.getElementById("contenidoDetalle").innerHTML = html;
            })
            .catch(e => {
                document.getElementById("contenidoDetalle").innerHTML = `<p class="text-center text-rose-600 py-8">Error: ${e.message}</p>`;
            });
    }
    
    function cerrarModal() {
        document.getElementById("modalDetalle").classList.add("hidden");
    }

    function procesarVentaPedido(pedidoId) {
        const btn = event.target.closest('button');
        const textoOriginal = btn.innerHTML;
        
        btn.disabled = true;
        btn.style.opacity = '0.5';
        btn.style.cursor = 'not-allowed';

        if (!confirm("¿Generar venta con todo el stock disponible de este pedido?\n\nSe descontará del inventario y se actualizará el pedido.")) {
            btn.disabled = false;
            btn.style.opacity = '1';
            btn.style.cursor = 'pointer';
            return;
        }

        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Procesando...';

        const formData = new URLSearchParams();
        formData.append('pedido_id', pedidoId);

        fetch('procesar_venta_pedido_ajax.php', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (!data.ok) throw new Error(data.error);
            alert("¡Venta generada con éxito!\n\nFolio: " + data.folio + "\n\nPuedes consultarla en el módulo de Ventas.");
            location.reload();
        })
        .catch(e => {
            alert("Error: " + e.message);
            btn.innerHTML = textoOriginal;
            btn.disabled = false;
            btn.style.opacity = '1';
            btn.style.cursor = 'pointer';
        });
    }
    
    function cancelarPedido(pedidoId) {
        if (!confirm("¿Estás seguro de cancelar TODO lo que queda pendiente en este pedido?\n\nEsta acción no se puede deshacer y servirá para estadísticas de ventas perdidas.")) return;

        const btn = event.target.closest('button');
        const textoOriginal = btn.innerHTML;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Cancelando...';
        btn.disabled = true;

        const formData = new URLSearchParams();
        formData.append('pedido_id', pedidoId);

        fetch('cancelar_pedido_ajax.php', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (!data.ok) throw new Error(data.error);
            alert("¡Pedido cancelado con éxito!");
            location.reload();
        })
        .catch(e => {
            alert("Error: " + e.message);
            btn.innerHTML = textoOriginal;
            btn.disabled = false;
        });
    }
    
    function mandarAProducir(productoId, cantidad, event) {
        document.getElementById("prod_id_asignar").value = productoId;
        document.getElementById("prod_cant_asignar").value = cantidad;
        document.getElementById("modalAsignar").classList.remove("hidden");
        
        const select = document.getElementById("selectArmador");
        select.innerHTML = "<option value=\"\">Cargando armadores...</option>";
        
        fetch("obtener_armadores_ajax.php")
            .then(r => r.json())
            .then(data => {
                if (!data.ok) throw new Error(data.error);
                select.innerHTML = "";
                data.armadores.forEach(a => {
                    const opt = document.createElement("option");
                    opt.value = a.id;
                    opt.textContent = a.nombre;
                    select.appendChild(opt);
                });
            })
            .catch(e => {
                select.innerHTML = "<option value=\"\">Error al cargar</option>";
                alert("Error: " + e.message);
            });
    }
    
    function cerrarModalAsignar() {
        document.getElementById("modalAsignar").classList.add("hidden");
    }
    
    function confirmarAsignacion() {
        const productoId = document.getElementById("prod_id_asignar").value;
        const cantidad = document.getElementById("prod_cant_asignar").value;
        const usuarioId = document.getElementById("selectArmador").value;
        
        if (!usuarioId) return alert("Selecciona un armador.");
        
        const btn = document.querySelector("#modalAsignar button:last-child");
        btn.innerHTML = "<i class=\"fa-solid fa-spinner fa-spin\"></i> Asignando...";
        btn.disabled = true;
        
        const formData = new URLSearchParams();
        formData.append("producto_id", productoId);
        formData.append("cantidad", cantidad);
        formData.append("usuario_id", usuarioId);
        
        fetch("mandar_produccion_ajax.php", {
            method: "POST",
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (!data.ok) throw new Error(data.error);
            const d = data.detalle;
            alert("¡Tarea creada en el Kanban!\n\n" +
                  "Faltante solicitado: " + d.faltante_solicitado + " piezas\n" +
                  "Segmento ABC: " + d.segmento + "\n" +
                  "Base de producción: " + d.base + " piezas\n" +
                  "Cantidad a producir: " + d.cantidad_producir + " piezas (" + d.bases_necesarias + " base(s))");
            location.reload();
        })
        .catch(e => {
            alert("Error: " + e.message);
            btn.innerHTML = "Asignar";
            btn.disabled = false;
        });
    }

    function completarPedido(pedidoId) {
        if (!confirm("¿Estás seguro de marcar este pedido como COMPLETADO?\n\nEsto asumirá que todas las piezas pendientes ya fueron entregadas.")) return;
        
        fetch("completar_pedido_ajax.php", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: "id=" + pedidoId
        })
        .then(r => r.json())
        .then(data => {
            if (!data.ok) throw new Error(data.error);
            alert("¡Pedido marcado como completado!");
            location.reload();
        })
        .catch(e => alert("Error: " + e.message));
    }

    // --- FUNCIONES DE EDICIÓN ---

    let detalleEditando = null;

    function editarProducto(detalleId, cantidadActual, productoActualId) {
        // Si ya hay otra fila en edición, la cancelamos
        if (detalleEditando !== null) {
            cancelarEdicionProducto(detalleEditando);
        }
        detalleEditando = detalleId;

        const fila = document.getElementById(`fila-${detalleId}`);
        const celdaProducto = fila.cells[0];
        const celdaCantidad = fila.cells[1];
        const celdaBotones = fila.cells[5];

        // Guardamos el HTML original
        htmlCeldaOriginal = celdaProducto.innerHTML;
        htmlBotonesOriginal = celdaBotones.innerHTML;
        let htmlCantidadOriginal = celdaCantidad.innerHTML;

        // Creamos el select con todos los productos del catálogo
        let opciones = '';
        catalogo.forEach(p => {
            let seleccionado = (p.id == productoActualId) ? 'selected' : '';
            opciones += `<option value="${p.id}" ${seleccionado}>${p.nombre}</option>`;
        });

        // Reemplazamos la celda del producto con el select
        celdaProducto.innerHTML = `
            <select id="edit-prod-${detalleId}" class="w-full border border-blue-500 rounded p-1 text-sm">
                ${opciones}
            </select>
        `;

        // Reemplazamos la celda de la cantidad con un input
        celdaCantidad.innerHTML = `
            <input type="number" id="edit-cant-${detalleId}" value="${cantidadActual}" min="1" class="w-16 border border-blue-500 rounded p-1 text-center">
        `;

        // Reemplazamos los botones por Guardar/Cancelar
        celdaBotones.innerHTML = `
            <button onclick="guardarEdicionProducto(${detalleId})" class="text-emerald-500 hover:text-emerald-700 mx-1" title="Guardar">
                <i class="fa-solid fa-check"></i>
            </button>
            <button onclick="cancelarEdicionProducto(${detalleId})" class="text-slate-500 hover:text-slate-700 mx-1" title="Cancelar">
                <i class="fa-solid fa-times"></i>
            </button>
        `;
    }

    function guardarEdicionProducto(detalleId) {
        const nuevoProductoId = document.getElementById(`edit-prod-${detalleId}`).value;
        const nuevaCant = document.getElementById(`edit-cant-${detalleId}`).value;

        if (nuevaCant <= 0) return alert('La cantidad debe ser mayor a 0.');

        const formData = new URLSearchParams();
        formData.append('accion', 'editar_producto'); // Nueva acción en el backend
        formData.append('pedido_id', pedidoActualId);
        formData.append('detalle_id', detalleId);
        formData.append('producto_id', nuevoProductoId);
        formData.append('cantidad', nuevaCant);

        fetch('editar_pedido_ajax.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (!data.ok) throw new Error(data.error);
                detalleEditando = null;
                verDetalle(pedidoActualId);
            })
            .catch(e => alert('Error al editar: ' + e.message));
    }

    function cancelarEdicionProducto(detalleId) {
        const fila = document.getElementById(`fila-${detalleId}`);
        if (!fila) return;
        
        fila.cells[0].innerHTML = htmlCeldaOriginal;
        fila.cells[1].innerHTML = '<span id="cant-pedida-' + detalleId + '">' + (htmlCeldaOriginal ? '' : '') + '</span>'; // Simplificado
        fila.cells[5].innerHTML = htmlBotonesOriginal;
        detalleEditando = null;
        verDetalle(pedidoActualId); // Recarga el modal para restaurar todo
    }

    function guardarEdicionCantidad(detalleId) {
        const nuevaCant = document.getElementById(`edit-cant-${detalleId}`).value;
        if (nuevaCant <= 0) return alert('La cantidad debe ser mayor a 0.');

        const formData = new URLSearchParams();
        formData.append('accion', 'editar');
        formData.append('pedido_id', pedidoActualId);
        formData.append('detalle_id', detalleId);
        formData.append('cantidad', nuevaCant);

        fetch('editar_pedido_ajax.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (!data.ok) throw new Error(data.error);
                verDetalle(pedidoActualId);
            })
            .catch(e => alert('Error al editar: ' + e.message));
    }

    function eliminarProducto(detalleId, nombreProducto) {
        if (!confirm(`¿Estás seguro de eliminar "${nombreProducto}" de este pedido?`)) return;

        const formData = new URLSearchParams();
        formData.append('accion', 'eliminar');
        formData.append('pedido_id', pedidoActualId);
        formData.append('detalle_id', detalleId);

        fetch('editar_pedido_ajax.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (!data.ok) throw new Error(data.error);
                verDetalle(pedidoActualId);
            })
            .catch(e => alert('Error al eliminar: ' + e.message));
    }

    function mostrarFormularioAgregar() {
        document.getElementById('formAgregar').classList.remove('hidden');
        document.getElementById('inputProductoAgregar').focus();
    }

    function ocultarFormularioAgregar() {
        document.getElementById('formAgregar').classList.add('hidden');
        document.getElementById('inputProductoAgregar').value = '';
        document.getElementById('inputCantidadAgregar').value = '1';
    }

    function agregarProducto() {
        const inputProd = document.getElementById('inputProductoAgregar').value;
        const cantidad = document.getElementById('inputCantidadAgregar').value;

        const producto = catalogo.find(p => p.nombre.toLowerCase() === inputProd.toLowerCase());
        
        if (!producto) {
            alert('Producto no válido. Por favor, selecciona uno de la lista.');
            return;
        }

        const formData = new URLSearchParams();
        formData.append('accion', 'agregar');
        formData.append('pedido_id', pedidoActualId);
        formData.append('producto_id', producto.id);
        formData.append('cantidad', cantidad);

        fetch('editar_pedido_ajax.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (!data.ok) throw new Error(data.error);
                verDetalle(pedidoActualId);
            })
            .catch(e => alert('Error al agregar: ' + e.message));
    }

    function imprimirDesdeTabla(pedidoId) {
        // Abrimos el modal para que cargue los datos del pedido
        verDetalle(pedidoId);
        
        // Esperamos un momento a que la petición fetch del modal termine y luego imprimimos
        setTimeout(() => {
            // Verificamos que el contenido ya se haya cargado (que no diga "Cargando detalle...")
            const contenido = document.getElementById('contenidoDetalle').innerText;
            if (!contenido.includes('Cargando detalle')) {
                imprimirPedido(pedidoId);
                // Opcional: Cerrar el modal automáticamente después de lanzar la impresión
                // cerrarModal(); 
            } else {
                // Si por alguna razón tardó más de lo normal, reintentamos en 500ms
                setTimeout(() => imprimirDesdeTabla(pedidoId), 500);
            }
        }, 800); // 800ms suele ser suficiente para que el servidor responda
    }


    // --- FUNCIÓN DE IMPRESIÓN ---
    function imprimirPedido(pedidoId) {
        const ventanaImpresion = window.open('', '_blank');
        
        // Extraer datos del modal
        const cliente = document.querySelector('#contenidoDetalle div:nth-child(1) span').innerText;
        const folio = document.querySelector('#contenidoDetalle div:nth-child(2) span').innerText;
        const fecha = new Date().toLocaleDateString('es-MX');
        
        // Extraer los totales de las tarjetas
        const totalPedidas = document.querySelector('#contenidoDetalle .grid .bg-blue-50 p:last-child').innerText;
        const totalDisponibles = document.querySelector('#contenidoDetalle .grid .bg-emerald-50 p:last-child').innerText;
        const totalPendientes = document.querySelector('#contenidoDetalle .grid .bg-rose-50 p:last-child').innerText;

        let html = `
            <html>
            <head>
                <title>Pedido ${folio}</title>
                <style>
                    body { font-family: Arial, sans-serif; font-size: 12px; margin: 20px; }
                    h1 { font-size: 16px; text-align: center; margin-bottom: 5px; }
                    .header { text-align: center; margin-bottom: 20px; }
                    .info { margin-bottom: 15px; }
                    .totales-print { display: flex; justify-content: space-between; margin-bottom: 15px; border: 1px solid #ccc; padding: 10px; background: #f9f9f9; }
                    .totales-print div { text-align: center; font-weight: bold; }
                    .totales-print span { display: block; font-size: 14px; margin-top: 5px; }
                    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
                    th, td { border: 1px solid #000; padding: 4px; text-align: left; }
                    th { background-color: #eee; }
                    .footer { margin-top: 30px; font-size: 10px; text-align: center; color: #555; }
                </style>
            </head>
            <body>
                <div class="header">
                    <h1>PIÑATAS BOLITA</h1>
                    <p>Pedido: ${folio}</p>
                    <p>Fecha de impresión: ${fecha}</p>
                </div>
                <div class="info">
                    <p><strong>Cliente:</strong> ${cliente}</p>
                </div>

                <div class="totales-print">
                    <div>Total Pedidas: <span>${totalPedidas}</span></div>
                    <div>Disponibles (Stock): <span>${totalDisponibles}</span></div>
                    <div>Pendientes / Producir: <span>${totalPendientes}</span></div>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th>Pedido</th>
                            <th>Stock</th>
                            <th>Piñatas Listas para Entregar</th>
                        </tr>
                    </thead>
                    <tbody>
        `;
        
        // Recorrer las filas de la tabla del modal
        const filas = document.querySelectorAll('#contenidoDetalle tbody tr');
        filas.forEach(fila => {
            const celdas = fila.querySelectorAll('td');
            if (celdas.length >= 4) {
                // Extraemos los valores numéricos de la tabla del modal
                let pedido = parseInt(celdas[1].innerText) || 0;
                let stock = parseInt(celdas[2].innerText) || 0;
                
                // La cantidad a entregar es el mínimo entre lo pedido y el stock
                let aEntregar = Math.min(pedido, stock);

                html += `
                    <tr>
                        <td>${celdas[0].innerText}</td>
                        <td>${pedido}</td>
                        <td>${stock}</td>
                        <td>${aEntregar}</td>
                    </tr>
                `;
            }
        });
        
        html += `
                    </tbody>
                </table>
                <div class="footer">
                    Generado por Piñatas Bolita - Sistema de Pedidos
                </div>
            </body>
            </html>
        `;
        
        ventanaImpresion.document.write(html);
        ventanaImpresion.document.close();
        ventanaImpresion.print();
        
        // Cerrar la pestaña automáticamente después de imprimir
        setTimeout(function() {
            ventanaImpresion.close();
        }, 1);
    }


    // Catálogo para el buscador (necesario para agregar productos)
    const catalogo = [
        <?php 
        // Agregamos ORDER BY nombre ASC para que salga ordenado alfabéticamente
        $res_cat = $conexion->query("SELECT id, nombre FROM productos WHERE deleted_at IS NULL ORDER BY nombre ASC");
        $cats = [];
        while($row = $res_cat->fetch_assoc()) {
            $cats[] = "{ id: " . $row['id'] . ", nombre: '" . addslashes($row['nombre']) . "' }";
        }
        echo implode(",\n", $cats);
        ?>
    ];
</script>

<!-- MODAL DE DETALLE -->
<div id="modalDetalle" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
        <div class="px-6 py-4 border-b border-slate-200 flex justify-between items-center sticky top-0 bg-white rounded-t-xl">
            <h3 class="text-lg font-bold text-slate-900">Detalle del Pedido</h3>
            <button onclick="cerrarModal()" class="text-slate-400 hover:text-slate-600 text-2xl">&times;</button>
        </div>
        <div id="contenidoDetalle" class="p-6">
            <p class="text-center text-slate-400 py-8">Cargando detalle...</p>
        </div>
    </div>
</div>

<!-- MODAL DE ASIGNACIÓN DE PRODUCCIÓN -->
<div id="modalAsignar" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-xl shadow-2xl max-w-md w-full">
        <div class="px-6 py-4 border-b border-slate-200 flex justify-between items-center">
            <h3 class="text-lg font-bold text-slate-900">Asignar a Producción</h3>
            <button onclick="cerrarModalAsignar()" class="text-slate-400 hover:text-slate-600 text-2xl">&times;</button>
        </div>
        <div class="p-6">
            <p class="text-sm text-slate-600 mb-4">Selecciona el armador para esta tarea:</p>
            <select id="selectArmador" class="w-full border border-slate-300 rounded-lg p-2 text-sm mb-4">
                <option value="">Cargando armadores...</option>
            </select>
            <input type="hidden" id="prod_id_asignar" value="0">
            <input type="hidden" id="prod_cant_asignar" value="0">
            <div class="flex justify-end gap-2">
                <button onclick="cerrarModalAsignar()" class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold rounded-lg">Cancelar</button>
                <button onclick="confirmarAsignacion()" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-lg">Asignar</button>
            </div>
        </div>
    </div>
</div>

<!-- Datalist para autocompletado de productos en el modal -->
<datalist id="listaProductosModal">
    <?php 
    $res_prod_modal = $conexion->query("SELECT nombre FROM productos WHERE deleted_at IS NULL ORDER BY nombre ASC");
    while($p = $res_prod_modal->fetch_assoc()) {
        echo "<option value=\"" . htmlspecialchars($p['nombre']) . "\"></option>";
    }
    ?>
</datalist>

</body>
</html>