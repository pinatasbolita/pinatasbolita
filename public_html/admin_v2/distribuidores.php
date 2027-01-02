<?php
// Módulo Distribuidores — admin_v2
if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    echo '<div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded-xl">No tienes permiso para ver este módulo.</div>';
    return;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$exito = $_GET['exito'] ?? '';
$error = $_GET['error'] ?? '';

$flash_ok = [
    'creado'    => 'Distribuidor creado correctamente.',
    'editado'   => 'Distribuidor actualizado correctamente.',
    'eliminado' => 'Distribuidor eliminado correctamente.',
    'reordenado'=> 'Orden actualizado.',
    'toggle'    => 'Estado actualizado.',
];
$flash_err = [
    'nombre_vacio'   => 'El nombre es obligatorio.',
    'nombre_largo'   => 'El nombre es demasiado largo (máx 150).',
    'duplicado'      => 'Ya existe un distribuidor con ese nombre.',
    'no_encontrado'  => 'Distribuidor no encontrado.',
    'datos_invalidos'=> 'Datos inválidos.',
    'upload_fallo'   => 'Error al subir el logo.',
    'upload_tipo'    => 'Formato de logo no permitido (usa jpg/png/webp/svg).',
    'upload_size'    => 'El logo supera el tamaño máximo (2MB).',
    'solo_superadmin'=> 'Solo superadmin puede eliminar.',
];

$r = $conexion->query("SELECT * FROM distribuidores WHERE deleted_at IS NULL ORDER BY orden ASC, id ASC");
$distribuidores = $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
$rCli = $conexion->query("SELECT id, nombre_negocio, nombre_responsable, telefono, direccion FROM clientes WHERE deleted_at IS NULL ORDER BY COALESCE(NULLIF(TRIM(nombre_negocio),''), nombre_responsable) ASC");
$clientes_catalogo = $rCli ? $rCli->fetch_all(MYSQLI_ASSOC) : [];
$total = count($distribuidores);
$activos = 0; $inactivos = 0;
foreach ($distribuidores as $d) { if ($d['activo']) $activos++; else $inactivos++; }
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-black text-slate-900">Distribuidores</h1>
        <p class="text-sm text-slate-500 mt-1">Gestiona los distribuidores que aparecen en el sitio público. Arrastra ↑↓ para cambiar el orden.</p>
    </div>
    <div class="flex items-center gap-3">
        <div class="text-xs text-slate-500">
            <span class="inline-flex items-center gap-1 px-2 py-1 bg-emerald-50 text-emerald-700 rounded-lg font-bold">
                <i class="fa-solid fa-circle-check"></i> <?= $activos ?> activos
            </span>
            <?php if ($inactivos > 0): ?>
            <span class="inline-flex items-center gap-1 px-2 py-1 bg-slate-100 text-slate-600 rounded-lg font-bold ml-1">
                <i class="fa-solid fa-eye-slash"></i> <?= $inactivos ?> ocultos
            </span>
            <?php endif; ?>
        </div>
        <button onclick="abrirModal()" class="inline-flex items-center gap-2 px-4 py-2 bg-pink-600 hover:bg-pink-700 text-white font-bold text-sm rounded-xl transition shadow-sm">
            <i class="fa-solid fa-plus"></i> Nuevo distribuidor
        </button>
    </div>
</div>

<?php if ($exito && isset($flash_ok[$exito])): ?>
<div class="mb-4 bg-emerald-50 border border-emerald-200 text-emerald-800 p-3 rounded-xl text-sm flex items-center gap-2">
    <i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($flash_ok[$exito]) ?>
</div>
<?php endif; ?>
<?php if ($error && isset($flash_err[$error])): ?>
<div class="mb-4 bg-red-50 border border-red-200 text-red-700 p-3 rounded-xl text-sm flex items-center gap-2">
    <i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($flash_err[$error]) ?>
</div>
<?php endif; ?>

<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 border-b border-slate-200">
            <tr class="text-left text-xs font-extrabold text-slate-500 uppercase tracking-wider">
                <th class="px-3 py-3 w-20 text-center">Orden</th>
                <th class="px-3 py-3 w-20">Logo</th>
                <th class="px-3 py-3">Nombre</th>
                <th class="px-3 py-3">Contacto</th>
                <th class="px-3 py-3 w-24 text-center">Estado</th>
                <th class="px-3 py-3 w-32 text-right">Acciones</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php if (empty($distribuidores)): ?>
            <tr><td colspan="6" class="p-12 text-center text-slate-400">
                <i class="fa-solid fa-store text-3xl mb-2 block"></i>
                No hay distribuidores. <button onclick="abrirModal()" class="text-pink-600 font-bold underline">Crea el primero</button>.
            </td></tr>
            <?php else: ?>
            <?php foreach ($distribuidores as $i => $d): ?>
            <tr class="hover:bg-slate-50/70 transition" data-id="<?= (int)$d['id'] ?>">
                <td class="px-3 py-3 text-center">
                    <div class="inline-flex flex-col gap-0.5">
                        <button onclick="mover(<?= (int)$d['id'] ?>, -1)" <?= $i === 0 ? 'disabled' : '' ?> class="w-6 h-6 rounded hover:bg-pink-100 hover:text-pink-600 text-slate-400 disabled:opacity-30 disabled:cursor-not-allowed transition" title="Subir">
                            <i class="fa-solid fa-chevron-up text-xs"></i>
                        </button>
                        <button onclick="mover(<?= (int)$d['id'] ?>, 1)" <?= $i === count($distribuidores) - 1 ? 'disabled' : '' ?> class="w-6 h-6 rounded hover:bg-pink-100 hover:text-pink-600 text-slate-400 disabled:opacity-30 disabled:cursor-not-allowed transition" title="Bajar">
                            <i class="fa-solid fa-chevron-down text-xs"></i>
                        </button>
                    </div>
                </td>
                <td class="px-3 py-3">
                    <?php if (!empty($d['logo'])): ?>
                    <img src="https://www.pinatasbolita.com/<?= htmlspecialchars($d['logo']) ?>" alt="" class="h-10 w-14 object-contain bg-white rounded-lg border border-slate-100 p-1">
                    <?php else: ?>
                    <div class="h-10 w-14 flex items-center justify-center bg-slate-100 rounded-lg text-slate-300 text-xs">
                        <i class="fa-regular fa-image"></i>
                    </div>
                    <?php endif; ?>
                </td>
                <td class="px-3 py-3">
                    <div class="font-bold text-slate-800"><?= htmlspecialchars($d['nombre']) ?></div>
                    <?php if (!empty($d['direccion'])): ?>
                    <div class="text-xs text-slate-500 mt-0.5 line-clamp-1" style="max-width:360px"><?= htmlspecialchars(mb_substr($d['direccion'], 0, 100)) ?></div>
                    <?php endif; ?>
                </td>
                <td class="px-3 py-3 text-xs text-slate-600">
                    <?php if (!empty($d['telefono'])): ?>
                    <div><i class="fa-solid fa-phone text-amber-500 w-3"></i> <?= htmlspecialchars($d['telefono']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($d['whatsapp'])): ?>
                    <div><i class="fa-brands fa-whatsapp text-green-500 w-3"></i> <?= htmlspecialchars($d['whatsapp']) ?></div>
                    <?php endif; ?>
                    <?php if (empty($d['telefono']) && empty($d['whatsapp'])): ?>
                    <span class="text-slate-300">—</span>
                    <?php endif; ?>
                </td>
                <td class="px-3 py-3 text-center">
                    <button onclick="toggleActivo(<?= (int)$d['id'] ?>)" class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-xs font-bold transition <?= $d['activo'] ? 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' : 'bg-slate-100 text-slate-500 hover:bg-slate-200' ?>">
                        <i class="fa-solid <?= $d['activo'] ? 'fa-circle-check' : 'fa-eye-slash' ?>"></i>
                        <?= $d['activo'] ? 'Visible' : 'Oculto' ?>
                    </button>
                </td>
                <td class="px-3 py-3 text-right">
                    <button onclick='abrirModal(<?= json_encode($d, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>)' class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-xs font-bold transition mr-1">
                        <i class="fa-solid fa-pen"></i> Editar
                    </button>
                    <?php if ($rol_usuario === 'superadmin'): ?>
                    <button onclick="confirmarEliminar(<?= (int)$d['id'] ?>, <?= htmlspecialchars(json_encode($d['nombre'])) ?>)" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-red-50 hover:bg-red-100 text-red-600 rounded-lg text-xs font-bold transition">
                        <i class="fa-solid fa-trash"></i>
                    </button>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Modal Crear/Editar -->
<div id="modal-dist" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-slate-900/50 backdrop-blur-sm" onclick="cerrarModal()"></div>
    <div class="absolute inset-0 flex items-center justify-center p-4 overflow-y-auto">
        <div class="bg-white rounded-2xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
            <form method="POST" action="guardar_distribuidor.php" enctype="multipart/form-data" class="p-6 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="accion" id="form-accion" value="crear">
                <input type="hidden" name="id" id="form-id" value="">

                <div class="flex items-center justify-between mb-2">
                    <h3 id="modal-titulo" class="text-lg font-black text-slate-900">Nuevo distribuidor</h3>
                    <button type="button" onclick="cerrarModal()" class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-500 transition"><i class="fa-solid fa-xmark"></i></button>
                </div>

                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3">
                    <label class="block text-xs font-bold text-slate-700 mb-1">Vincular con Cliente (opcional)</label>
                    <div class="flex gap-2">
                        <select name="cliente_id" id="f-cliente-id" class="flex-1 px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:border-pink-500 focus:outline-none">
                            <option value="">— Sin vincular —</option>
                            <?php foreach ($clientes_catalogo as $cli):
                                $cli_nom = trim($cli['nombre_negocio'] ?: $cli['nombre_responsable']);
                            ?>
                                <option value="<?= (int)$cli['id'] ?>"
                                        data-nombre="<?= htmlspecialchars($cli_nom) ?>"
                                        data-telefono="<?= htmlspecialchars($cli['telefono'] ?? '') ?>"
                                        data-direccion="<?= htmlspecialchars($cli['direccion'] ?? '') ?>">
                                    <?= htmlspecialchars($cli_nom) ?> (ID #<?= (int)$cli['id'] ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" onclick="autocompletarDesdeCliente()" class="px-3 py-2 bg-[#09cddb] hover:opacity-90 text-slate-900 font-bold text-xs rounded-xl transition whitespace-nowrap">
                            <i class="fa-solid fa-wand-magic-sparkles mr-1"></i>Autocompletar
                        </button>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Nombre *</label>
                    <input type="text" name="nombre" id="f-nombre" required maxlength="150" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:border-pink-500 focus:outline-none focus:ring-2 focus:ring-pink-500/20">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Dirección</label>
                    <textarea name="direccion" id="f-direccion" rows="2" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:border-pink-500 focus:outline-none focus:ring-2 focus:ring-pink-500/20"></textarea>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Descripción (texto completo que aparece en la tarjeta)</label>
                    <textarea name="descripcion" id="f-descripcion" rows="3" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:border-pink-500 focus:outline-none focus:ring-2 focus:ring-pink-500/20" placeholder="Si lo dejas vacío, se usa la dirección"></textarea>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Subtítulo (línea en gris debajo)</label>
                    <input type="text" name="subtitulo" id="f-subtitulo" maxlength="255" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:border-pink-500 focus:outline-none focus:ring-2 focus:ring-pink-500/20" placeholder="Distribuidor autorizado de piñatas originales Piñatas Bolita.">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Teléfono</label>
                        <input type="text" name="telefono" id="f-telefono" maxlength="50" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:border-pink-500 focus:outline-none focus:ring-2 focus:ring-pink-500/20">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">WhatsApp</label>
                        <input type="text" name="whatsapp" id="f-whatsapp" maxlength="50" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:border-pink-500 focus:outline-none focus:ring-2 focus:ring-pink-500/20">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Botones (JSON)</label>
                    <textarea name="botones_json" id="f-botones" rows="3" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm font-mono text-xs focus:border-pink-500 focus:outline-none focus:ring-2 focus:ring-pink-500/20" placeholder='[["Más información","https://wa.me/..."]]'></textarea>
                    <p class="text-[11px] text-slate-400 mt-1">Formato: <code>[["Texto botón","URL"],["Otro","URL"]]</code>. Si lo dejas vacío, se usa el link principal de abajo.</p>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Logo (máx 2MB — jpg/png/webp/svg)</label>
                    <input type="file" name="logo_archivo" accept="image/jpeg,image/png,image/webp,image/svg+xml" class="w-full text-xs file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:bg-pink-50 file:text-pink-700 file:font-bold hover:file:bg-pink-100">
                    <input type="hidden" name="logo_actual" id="f-logo-actual" value="">
                    <div id="f-logo-preview" class="mt-2"></div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Link "Más información" (si no usas botones JSON)</label>
                    <input type="url" name="link_mas_info" id="f-link" maxlength="255" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:border-pink-500 focus:outline-none focus:ring-2 focus:ring-pink-500/20">
                </div>

                <label class="flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                    <input type="checkbox" name="activo" id="f-activo" value="1" checked class="rounded border-slate-300 text-pink-600 focus:ring-pink-500">
                    <span class="font-bold">Visible en el sitio público</span>
                </label>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="cerrarModal()" class="px-4 py-2 text-slate-600 font-bold text-sm rounded-xl hover:bg-slate-100 transition">Cancelar</button>
                    <button type="submit" class="px-5 py-2 bg-pink-600 hover:bg-pink-700 text-white font-bold text-sm rounded-xl transition shadow-sm">
                        <i class="fa-solid fa-floppy-disk mr-1"></i> Guardar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Confirmar Eliminar -->
<div id="modal-eliminar" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-slate-900/50 backdrop-blur-sm" onclick="cerrarEliminar()"></div>
    <div class="absolute inset-0 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-6">
            <div class="w-12 h-12 bg-red-100 text-red-600 rounded-full flex items-center justify-center text-xl mx-auto mb-3">
                <i class="fa-solid fa-triangle-exclamation"></i>
            </div>
            <h3 class="text-lg font-black text-slate-900 text-center mb-2">¿Eliminar distribuidor?</h3>
            <p class="text-sm text-slate-500 text-center mb-5">Vas a eliminar <strong id="elim-nombre" class="text-slate-800"></strong>. Se ocultará del sitio público. Puedes reactivarlo desde la base de datos si fue un error.</p>
            <form method="POST" action="eliminar_distribuidor.php" class="flex gap-2">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="id" id="elim-id" value="">
                <button type="button" onclick="cerrarEliminar()" class="flex-1 px-4 py-2 text-slate-600 font-bold text-sm rounded-xl hover:bg-slate-100 transition">Cancelar</button>
                <button type="submit" class="flex-1 px-4 py-2 bg-red-600 hover:bg-red-700 text-white font-bold text-sm rounded-xl transition shadow-sm">
                    Sí, eliminar
                </button>
            </form>
        </div>
    </div>
</div>

<script>
function autocompletarDesdeCliente() {
    const sel = document.getElementById('f-cliente-id');
    const opt = sel ? sel.options[sel.selectedIndex] : null;
    if (!opt || !opt.value) return;
    if (opt.dataset.nombre)    document.getElementById('f-nombre').value    = opt.dataset.nombre;
    if (opt.dataset.telefono)  {
        document.getElementById('f-telefono').value = opt.dataset.telefono;
        if (!document.getElementById('f-whatsapp').value) {
            document.getElementById('f-whatsapp').value = opt.dataset.telefono;
        }
    }
    if (opt.dataset.direccion) document.getElementById('f-direccion').value = opt.dataset.direccion;
}

function abrirModal(d) {
    const esEditar = !!d;
    document.getElementById('modal-titulo').textContent = esEditar ? 'Editar distribuidor' : 'Nuevo distribuidor';
    document.getElementById('f-cliente-id').value = (d && d.cliente_id) ? String(d.cliente_id) : '';
    document.getElementById('form-accion').value = esEditar ? 'editar' : 'crear';
    document.getElementById('form-id').value = esEditar ? d.id : '';
    document.getElementById('f-nombre').value = esEditar ? (d.nombre || '') : '';
    document.getElementById('f-direccion').value = esEditar ? (d.direccion || '') : '';
    document.getElementById('f-descripcion').value = esEditar ? (d.descripcion || '') : '';
    document.getElementById('f-subtitulo').value = esEditar ? (d.subtitulo || '') : '';
    document.getElementById('f-telefono').value = esEditar ? (d.telefono || '') : '';
    document.getElementById('f-whatsapp').value = esEditar ? (d.whatsapp || '') : '';
    document.getElementById('f-botones').value = esEditar ? (d.botones_json || '') : '';
    document.getElementById('f-link').value = esEditar ? (d.link_mas_info || '') : '';
    document.getElementById('f-logo-actual').value = esEditar ? (d.logo || '') : '';
    document.getElementById('f-activo').checked = esEditar ? (parseInt(d.activo) === 1) : true;
    const preview = document.getElementById('f-logo-preview');
    if (esEditar && d.logo) {
        preview.innerHTML = '<div class="text-xs text-slate-500">Logo actual: <img src="https://www.pinatasbolita.com/' + d.logo + '" class="inline-block h-10 ml-2 align-middle bg-white border border-slate-200 rounded"></div>';
    } else { preview.innerHTML = ''; }
    document.getElementById('modal-dist').classList.remove('hidden');
}
function cerrarModal() { document.getElementById('modal-dist').classList.add('hidden'); }

function confirmarEliminar(id, nombre) {
    document.getElementById('elim-id').value = id;
    document.getElementById('elim-nombre').textContent = nombre;
    document.getElementById('modal-eliminar').classList.remove('hidden');
}
function cerrarEliminar() { document.getElementById('modal-eliminar').classList.add('hidden'); }

function toggleActivo(id) {
    fetch('reordenar_distribuidor.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'accion=toggle&id=' + id + '&csrf_token=' + encodeURIComponent('<?= htmlspecialchars($csrf_token) ?>')
    }).then(r => r.json()).then(res => {
        if (res.ok) location.reload();
        else alert('Error: ' + (res.error || 'desconocido'));
    }).catch(() => alert('Error de red'));
}

function mover(id, dir) {
    fetch('reordenar_distribuidor.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'accion=mover&id=' + id + '&dir=' + dir + '&csrf_token=' + encodeURIComponent('<?= htmlspecialchars($csrf_token) ?>')
    }).then(r => r.json()).then(res => {
        if (res.ok) location.reload();
        else alert('Error: ' + (res.error || 'desconocido'));
    }).catch(() => alert('Error de red'));
}
</script>
