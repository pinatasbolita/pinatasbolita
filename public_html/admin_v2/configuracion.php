<?php
require_once __DIR__ . '/includes/guard.php';
// Módulo Configuración — admin_v2
// Espera: $conexion, $rol_usuario, $nombre_usuario, $modulo


if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// ─── Sección activa ─────────────────────────────────────────
$seccion = $_GET['seccion'] ?? 'categorias_materiales';

$secciones_disponibles = [
    'categorias_materiales' => ['label' => 'Categorías de Materiales', 'icon' => 'fa-cubes-stacked'],
    'categorias_productos'  => ['label' => 'Categorías de Productos',  'icon' => 'fa-boxes-stacked'],
    'proveedores'           => ['label' => 'Proveedores',              'icon' => 'fa-truck'],
    'roles_permisos'        => ['label' => 'Usuarios y Permisos',         'icon' => 'fa-users-gear'],
    // Próximamente:
    // 'categorias_productos'  => ['label' => 'Categorías de Productos', 'icon' => 'fa-boxes-stacked'],
    // 'roles'                 => ['label' => 'Usuarios y Permisos',        'icon' => 'fa-users-gear'],
];

// Si el rol no permite la sección, redirigir a la primera disponible
if (!isset($secciones_disponibles[$seccion])) {
    $seccion = 'categorias_materiales';
}

// Solo superadmin ve todas las secciones (hoy solo hay una, pero por si crece)
if ($rol_usuario !== 'superadmin' && $seccion === 'roles_permisos') {
    header('Location: index.php?modulo=configuracion&seccion=categorias_materiales');
    exit;
}

// ─── Datos según sección ────────────────────────────────────
$categorias_mat = [];
if ($seccion === 'categorias_materiales') {
    $sql = "
        SELECT c.id, c.nombre, c.created_at,
               COUNT(m.id) AS total_materiales,
               SUM(CASE WHEN m.urgente = 1 THEN 1 ELSE 0 END) AS urgentes,
               SUM(CASE WHEN m.nivel_stock IN ('critico','agotado') THEN 1 ELSE 0 END) AS criticos
        FROM categorias_materiales c
        LEFT JOIN inventario_materiales m
               ON m.categoria_id = c.id AND m.deleted_at IS NULL
        WHERE c.deleted_at IS NULL
        GROUP BY c.id, c.nombre, c.created_at
        ORDER BY c.nombre ASC
    ";
    $r = $conexion->query($sql);
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $categorias_mat[] = $row;
        }
    }
}

// Categorías (para selector de proveedores)
$cats_list = [];
$r_cats = $conexion->query("SELECT id, nombre FROM categorias_materiales WHERE deleted_at IS NULL ORDER BY nombre ASC");
if ($r_cats) { while ($cc = $r_cats->fetch_assoc()) $cats_list[] = $cc; }

$kpi = [
    'total_categorias' => count($categorias_mat),
    'total_materiales' => 0,
    'sin_materiales'   => 0,
];
foreach ($categorias_mat as $c) {
    $kpi['total_materiales'] += intval($c['total_materiales']);
    if (intval($c['total_materiales']) === 0) $kpi['sin_materiales']++;
}

// ─── Proveedores ────────────────────────────────────────────
$proveedores_list = [];
$kpi_prov = ['total' => 0, 'activos' => 0, 'con_compras' => 0];
if ($seccion === 'proveedores') {
    $sql = "
        SELECT p.*,
               COUNT(c.id) AS total_compras,
               COALESCE(SUM(c.subtotal), 0) AS total_gastado,
               (SELECT GROUP_CONCAT(cat.nombre SEPARATOR ', ')
                FROM proveedor_categoria pc
                LEFT JOIN categorias_materiales cat ON cat.id = pc.categoria_id
                WHERE pc.proveedor_id = p.id) AS categorias_texto,
               (SELECT GROUP_CONCAT(pc.categoria_id SEPARATOR ',')
                FROM proveedor_categoria pc
                WHERE pc.proveedor_id = p.id) AS categorias_ids
        FROM proveedores p
        LEFT JOIN material_compras c ON c.proveedor_id = p.id
        WHERE p.deleted_at IS NULL
        GROUP BY p.id
        ORDER BY p.nombre ASC
    ";
    $r = $conexion->query($sql);
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $proveedores_list[] = $row;
            $kpi_prov['total']++;
            if (intval($row['activo']) === 1) $kpi_prov['activos']++;
            if (intval($row['total_compras']) > 0) $kpi_prov['con_compras']++;
        }
    }
}

// ─── Categorías de Productos ────────────────────────────────
$categorias_prod = [];
$kpi_prod = ['total' => 0, 'con_productos' => 0, 'vacias' => 0];
if ($seccion === 'categorias_productos') {
    $sql = "
        SELECT c.id, c.nombre_categoria, c.slug, c.created_at,
               COUNT(pc.producto_id) AS total_productos
        FROM categorias c
        LEFT JOIN producto_categoria pc ON pc.categoria_id = c.id
        WHERE c.deleted_at IS NULL
        GROUP BY c.id
        ORDER BY c.nombre_categoria ASC
    ";
    $r = $conexion->query($sql);
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $categorias_prod[] = $row;
            $kpi_prod['total']++;
            if (intval($row['total_productos']) > 0) $kpi_prod['con_productos']++;
            else $kpi_prod['vacias']++;
        }
    }
}

// ─── Usuarios (Roles y Permisos) ────────────────────────────
$usuarios_list = [];
$kpi_roles = ['total' => 0, 'activos' => 0, 'superadmins' => 0];
if ($seccion === 'roles_permisos') {
    $sql = "SELECT id, nombre, email, rol, activo, fecha_creacion
            FROM usuarios
            WHERE deleted_at IS NULL
            ORDER BY FIELD(rol, 'superadmin', 'admin', 'inventario', 'armador'), nombre ASC";
    $r = $conexion->query($sql);
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $usuarios_list[] = $row;
            $kpi_roles['total']++;
            if (intval($row['activo']) === 1) $kpi_roles['activos']++;
            if ($row['rol'] === 'superadmin') $kpi_roles['superadmins']++;
        }
    }
}

$usuario_actual_id = intval($_SESSION['admin_id'] ?? 0);

$exito = $_GET['exito'] ?? '';
$error = $_GET['error'] ?? '';
$nombre_param = $_GET['nombre'] ?? '';
$n_param = intval($_GET['n'] ?? 0);
?>

<?php if ($exito === 'categoria_creada'): ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i>
        <div class="text-sm font-semibold">
            Categoría creada<?= $nombre_param !== '' ? ': <strong>' . htmlspecialchars($nombre_param) . '</strong>' : '' ?>
        </div>
    </div>
<?php elseif ($exito === 'categoria_editada'): ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i>
        <div class="text-sm font-semibold">Categoría actualizada correctamente.</div>
    </div>
<?php elseif ($exito === 'usuario_creado'): ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i>
        <div class="text-sm font-semibold">Usuario creado<?= $nombre_param !== '' ? ': <strong>' . htmlspecialchars($nombre_param) . '</strong>' : '' ?></div>
    </div>
<?php elseif ($exito === 'usuario_editado'): ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i>
        <div class="text-sm font-semibold">Usuario actualizado correctamente.</div>
    </div>
<?php elseif ($exito === 'usuario_eliminado'): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-trash text-amber-600 text-xl"></i>
        <div class="text-sm font-semibold">Usuario eliminado.</div>
    </div>
<?php elseif ($exito === 'proveedor_creado'): ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i>
        <div class="text-sm font-semibold">Proveedor creado<?= $nombre_param !== '' ? ': <strong>' . htmlspecialchars($nombre_param) . '</strong>' : '' ?></div>
    </div>
<?php elseif ($exito === 'proveedor_editado'): ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i>
        <div class="text-sm font-semibold">Proveedor actualizado correctamente.</div>
    </div>
<?php elseif ($exito === 'proveedor_eliminado'): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-trash text-amber-600 text-xl"></i>
        <div class="text-sm font-semibold">Proveedor eliminado.</div>
    </div>
<?php elseif ($exito === 'categoria_eliminada'): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-trash text-amber-600 text-xl"></i>
        <div class="text-sm font-semibold">Categoría eliminada.</div>
    </div>
<?php elseif ($error !== ''):
    $errores = [
        'nombre_vacio'     => 'El nombre de la categoría es obligatorio.',
        'nombre_muy_largo' => 'El nombre no puede tener más de 100 caracteres.',
        'duplicada'        => 'Ya existe una categoría con ese nombre.',
        'id_invalido'      => 'ID inválido.',
        'no_encontrada'    => 'Categoría no encontrada.',
        'accion_invalida'  => 'Acción no válida.',
        'solo_superadmin'  => 'Solo el superadmin puede eliminar categorías.',
        'con_materiales'   => 'No se puede eliminar: la categoría tiene ' . $n_param . ' material' . ($n_param === 1 ? '' : 'es') . ' asignado' . ($n_param === 1 ? '' : 's') . '. Muévelos a otra categoría primero.',
        'duplicado'        => 'Ya existe un registro con ese nombre.',
        'datos_invalidos'  => 'Datos inválidos.',
        'no_encontrado'    => 'No se encontró el registro.',
        'nombre_muy_largo' => 'El nombre es demasiado largo (máx. 150 caracteres).',
        'con_productos'    => 'No se puede eliminar: la categoría tiene ' . $n_param . ' producto' . ($n_param === 1 ? '' : 's') . ' asignado' . ($n_param === 1 ? '' : 's') . '. Muévelos a otra categoría primero.',
        'datos_incompletos'   => 'Por favor llena todos los campos requeridos.',
        'email_invalido'      => 'El email no tiene un formato válido.',
        'email_duplicado'     => 'Ya existe un usuario con ese email.',
        'password_corto'      => 'La contraseña debe tener al menos 6 caracteres.',
        'no_auto_degradar'    => 'No puedes quitarte a ti mismo el rol de superadmin.',
        'no_auto_desactivar'  => 'No puedes desactivar tu propia cuenta.',
        'no_auto_eliminar'    => 'No puedes eliminar tu propia cuenta.',
        'ultimo_superadmin'   => 'No se puede completar: quedaría el sistema sin ningún superadmin activo.',
    ];
    $msg = $errores[$error] ?? 'Error al procesar la solicitud.';
?>
    <div class="bg-red-50 border border-red-200 text-red-800 p-4 rounded-2xl mb-5 flex items-start gap-3">
        <i class="fa-solid fa-circle-exclamation text-red-600 text-xl mt-0.5"></i>
        <div class="text-sm font-semibold"><?= htmlspecialchars($msg) ?></div>
    </div>
<?php endif; ?>

<!-- Encabezado -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
    <div>
        <h2 class="text-xl font-black text-slate-900 flex items-center gap-2">
            <i class="fa-solid fa-gear text-slate-500"></i>
            Configuración
        </h2>
        <p class="text-xs text-slate-500 mt-0.5">Administra las categorías y parámetros del sistema</p>
    </div>
</div>

<!-- Layout: sidebar interno + contenido -->
<div class="grid grid-cols-1 lg:grid-cols-4 gap-5">

    <!-- Sidebar interno -->
    <aside class="lg:col-span-1">
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-2 sticky top-24">
            <div class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider px-3 pt-2 pb-2">Secciones</div>
            <nav class="space-y-0.5">
                <?php foreach ($secciones_disponibles as $slug => $info):
                    $activo = ($seccion === $slug);
                    $clase = $activo
                        ? 'bg-pink-600 text-white shadow-sm'
                        : 'text-slate-600 hover:bg-slate-100';
                ?>
                    <a href="index.php?modulo=configuracion&seccion=<?= urlencode($slug) ?>"
                       class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-xs font-bold transition <?= $clase ?>">
                        <i class="fa-solid <?= $info['icon'] ?> w-4 text-center"></i>
                        <span><?= htmlspecialchars($info['label']) ?></span>
                    </a>
                <?php endforeach; ?>

            </nav>
        </div>
    </aside>

    <!-- Contenido principal -->
    <div class="lg:col-span-3 space-y-5">

        <?php if ($seccion === 'categorias_materiales'): ?>

            <!-- KPIs -->
            <div class="grid grid-cols-3 gap-3">
                <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Categorías</span>
                        <i class="fa-solid fa-tags text-pink-500"></i>
                    </div>
                    <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format($kpi['total_categorias']) ?></div>
                </div>
                <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Materiales</span>
                        <i class="fa-solid fa-cubes-stacked text-emerald-500"></i>
                    </div>
                    <div class="text-xl md:text-2xl font-black text-emerald-600 num"><?= number_format($kpi['total_materiales']) ?></div>
                </div>
                <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Vacías</span>
                        <i class="fa-solid fa-inbox text-amber-500"></i>
                    </div>
                    <div class="text-xl md:text-2xl font-black text-amber-600 num"><?= number_format($kpi['sin_materiales']) ?></div>
                </div>
            </div>

            <!-- Encabezado de la sección -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h3 class="font-black text-slate-900">Categorías de Materiales</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Estas categorías agrupan los materiales del inventario</p>
                </div>
                <button onclick="abrirModalCategoria()"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-pink-600 hover:bg-pink-700 text-white font-bold text-xs rounded-xl shadow-sm transition">
                    <i class="fa-solid fa-plus"></i>
                    Nueva categoría
                </button>
            </div>

            <!-- Tabla de categorías -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 border-b border-slate-200">
                        <tr class="text-left text-[10px] font-extrabold text-slate-500 uppercase tracking-wider">
                            <th class="px-4 py-3">Categoría</th>
                            <th class="px-4 py-3 text-center">Materiales</th>
                            <th class="px-4 py-3 text-center hidden sm:table-cell">Alertas</th>
                            <th class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (!empty($categorias_mat)): ?>
                            <?php foreach ($categorias_mat as $c):
                                $total = intval($c['total_materiales']);
                                $urg = intval($c['urgentes']);
                                $cri = intval($c['criticos']);
                            ?>
                                <tr class="hover:bg-slate-50 transition">
                                    <td class="px-4 py-3">
                                        <div class="font-bold text-slate-800"><?= htmlspecialchars($c['nombre']) ?></div>
                                        <div class="text-[10px] text-slate-400">ID <?= intval($c['id']) ?></div>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <?php if ($total === 0): ?>
                                            <span class="inline-flex px-2 py-0.5 rounded-lg text-[10px] font-bold bg-slate-100 text-slate-500">
                                                Vacía
                                            </span>
                                        <?php else: ?>
                                            <a href="index.php?modulo=materiales&cat_id=<?= intval($c['id']) ?>"
                                               class="font-bold text-pink-600 hover:underline num" title="Ver materiales">
                                                <?= $total ?>
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3 text-center hidden sm:table-cell">
                                        <?php if ($urg === 0 && $cri === 0): ?>
                                            <span class="text-slate-300">—</span>
                                        <?php else: ?>
                                            <div class="flex justify-center gap-1">
                                                <?php if ($cri > 0): ?>
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-orange-100 text-orange-700 text-[10px] font-bold">
                                                        <i class="fa-solid fa-triangle-exclamation"></i> <?= $cri ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if ($urg > 0): ?>
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-red-100 text-red-700 text-[10px] font-bold">
                                                        <i class="fa-solid fa-fire"></i> <?= $urg ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <div class="flex justify-end gap-1">
                                            <button type="button"
                                                    onclick='abrirModalEditarCategoria(<?= intval($c["id"]) ?>, <?= json_encode($c["nombre"], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                                    class="inline-flex w-8 h-8 items-center justify-center rounded-lg bg-slate-100 hover:bg-blue-100 text-slate-500 hover:text-blue-600 transition"
                                                    title="Editar">
                                                <i class="fa-solid fa-pen text-xs"></i>
                                            </button>
                                            <?php if ($rol_usuario === 'superadmin'): ?>
                                                <form method="POST" action="guardar_categoria.php" class="inline"
                                                      onsubmit="return confirm('¿Eliminar la categoría &quot;<?= htmlspecialchars(addslashes($c['nombre'])) ?>&quot;?');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                                    <input type="hidden" name="volver" value="configuracion">
                                                    <input type="hidden" name="accion" value="eliminar">
                                                    <input type="hidden" name="id" value="<?= intval($c['id']) ?>">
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
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="px-4 py-12 text-center text-slate-400">
                                    <i class="fa-solid fa-tags text-3xl mb-2 block"></i>
                                    No hay categorías registradas. Crea la primera con el botón de arriba.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="bg-blue-50 border border-blue-200 text-blue-800 p-3 rounded-2xl text-xs flex items-start gap-2">
                <i class="fa-solid fa-circle-info text-blue-600 mt-0.5"></i>
                <div>
                    <strong>Nota:</strong> Para eliminar una categoría, primero mueve sus materiales a otra categoría.
                    Solo el <strong>superadmin</strong> puede eliminar.
                </div>
            </div>

        <?php elseif ($seccion === 'categorias_productos'): ?>

            <!-- KPIs Categorías Productos -->
            <div class="grid grid-cols-3 gap-3">
                <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Categorías</span>
                        <i class="fa-solid fa-tags text-pink-500"></i>
                    </div>
                    <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format($kpi_prod['total']) ?></div>
                </div>
                <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Con productos</span>
                        <i class="fa-solid fa-box text-emerald-500"></i>
                    </div>
                    <div class="text-xl md:text-2xl font-black text-emerald-600 num"><?= number_format($kpi_prod['con_productos']) ?></div>
                </div>
                <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Vacías</span>
                        <i class="fa-solid fa-inbox text-amber-500"></i>
                    </div>
                    <div class="text-xl md:text-2xl font-black text-amber-600 num"><?= number_format($kpi_prod['vacias']) ?></div>
                </div>
            </div>

            <!-- Encabezado -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h3 class="font-black text-slate-900">Categorías de Productos</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Estas categorías agrupan los productos del catálogo web</p>
                </div>
                <button onclick="abrirModalCatProd()"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-pink-600 hover:bg-pink-700 text-white font-bold text-xs rounded-xl shadow-sm transition">
                    <i class="fa-solid fa-plus"></i>
                    Nueva categoría
                </button>
            </div>

            <!-- Tabla -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 border-b border-slate-200">
                            <tr class="text-left text-[10px] font-extrabold text-slate-500 uppercase tracking-wider">
                                <th class="px-4 py-3">Categoría</th>
                                <th class="px-4 py-3 hidden sm:table-cell">Slug (URL)</th>
                                <th class="px-4 py-3 text-center">Productos</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (!empty($categorias_prod)): ?>
                                <?php foreach ($categorias_prod as $cp):
                                    $total_p = intval($cp['total_productos']);
                                ?>
                                    <tr class="hover:bg-slate-50 transition">
                                        <td class="px-4 py-3">
                                            <div class="font-bold text-slate-800"><?= htmlspecialchars($cp['nombre_categoria']) ?></div>
                                            <div class="text-[10px] text-slate-400">ID <?= intval($cp['id']) ?></div>
                                        </td>
                                        <td class="px-4 py-3 hidden sm:table-cell">
                                            <code class="text-[11px] bg-slate-100 px-1.5 py-0.5 rounded text-slate-600"><?= htmlspecialchars($cp['slug']) ?></code>
                                        </td>
                                        <td class="px-4 py-3 text-center">
                                            <?php if ($total_p === 0): ?>
                                                <span class="inline-flex px-2 py-0.5 rounded-lg text-[10px] font-bold bg-slate-100 text-slate-500">Vacía</span>
                                            <?php else: ?>
                                                <span class="font-bold text-pink-600 num"><?= $total_p ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 text-right">
                                            <div class="flex justify-end gap-1">
                                                <button type="button"
                                                        onclick='abrirModalEditarCatProd(<?= intval($cp["id"]) ?>, <?= json_encode($cp["nombre_categoria"], JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode($cp["slug"], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                                        class="inline-flex w-8 h-8 items-center justify-center rounded-lg bg-slate-100 hover:bg-blue-100 text-slate-500 hover:text-blue-600 transition"
                                                        title="Editar">
                                                    <i class="fa-solid fa-pen text-xs"></i>
                                                </button>
                                                <?php if ($rol_usuario === 'superadmin'): ?>
                                                    <form method="POST" action="guardar_categoria_producto.php" class="inline"
                                                          onsubmit="return confirm('¿Eliminar la categoría &quot;<?= htmlspecialchars(addslashes($cp['nombre_categoria'])) ?>&quot;?');">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                                        <input type="hidden" name="accion" value="eliminar">
                                                        <input type="hidden" name="id" value="<?= intval($cp['id']) ?>">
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
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="px-4 py-12 text-center text-slate-400">
                                        <i class="fa-solid fa-tags text-3xl mb-2 block"></i>
                                        No hay categorías registradas. Crea la primera con el botón de arriba.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-blue-50 border border-blue-200 text-blue-800 p-3 rounded-2xl text-xs flex items-start gap-2">
                <i class="fa-solid fa-circle-info text-blue-600 mt-0.5"></i>
                <div>
                    <strong>Nota:</strong> El <strong>slug</strong> es la URL amigable (ej: <code class="bg-white px-1 rounded">/categoria/halloween</code>).
                    Se genera automáticamente desde el nombre, pero puedes editarlo.
                    Solo el <strong>superadmin</strong> puede eliminar.
                </div>
            </div>

        <?php elseif ($seccion === 'proveedores'): ?>

            <!-- KPIs Proveedores -->
            <div class="grid grid-cols-3 gap-3">
                <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Proveedores</span>
                        <i class="fa-solid fa-truck text-pink-500"></i>
                    </div>
                    <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format($kpi_prov['total']) ?></div>
                </div>
                <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Activos</span>
                        <i class="fa-solid fa-circle-check text-emerald-500"></i>
                    </div>
                    <div class="text-xl md:text-2xl font-black text-emerald-600 num"><?= number_format($kpi_prov['activos']) ?></div>
                </div>
                <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Con compras</span>
                        <i class="fa-solid fa-receipt text-indigo-500"></i>
                    </div>
                    <div class="text-xl md:text-2xl font-black text-indigo-600 num"><?= number_format($kpi_prov['con_compras']) ?></div>
                </div>
            </div>

            <!-- Encabezado -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h3 class="font-black text-slate-900">Proveedores</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Catálogo de proveedores para registrar compras</p>
                </div>
                <button onclick="abrirModalProveedor()"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-pink-600 hover:bg-pink-700 text-white font-bold text-xs rounded-xl shadow-sm transition">
                    <i class="fa-solid fa-plus"></i>
                    Nuevo proveedor
                </button>
            </div>

            <!-- Tabla -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 border-b border-slate-200">
                            <tr class="text-left text-[10px] font-extrabold text-slate-500 uppercase tracking-wider">
                                <th class="px-4 py-3">Proveedor</th>
                                <th class="px-4 py-3 hidden sm:table-cell">Contacto</th>
                                <th class="px-4 py-3 hidden md:table-cell">Categorías</th>
                                <th class="px-4 py-3 text-center">Compras</th>
                                <th class="px-4 py-3 text-right hidden md:table-cell">Gastado</th>
                                <th class="px-4 py-3 text-center">Estado</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (!empty($proveedores_list)): ?>
                                <?php foreach ($proveedores_list as $pr):
                                    $total_c = intval($pr['total_compras']);
                                    $gastado = floatval($pr['total_gastado']);
                                    $activo = intval($pr['activo']) === 1;
                                ?>
                                    <tr class="hover:bg-slate-50 transition">
                                        <td class="px-4 py-3">
                                            <div class="font-bold text-slate-800"><?= htmlspecialchars($pr['nombre']) ?></div>
                                            <?php if (!empty($pr['telefono']) || !empty($pr['email'])): ?>
                                                <div class="text-[10px] text-slate-400 sm:hidden">
                                                    <?= htmlspecialchars($pr['telefono'] ?? '') ?>
                                                    <?= !empty($pr['telefono']) && !empty($pr['email']) ? ' · ' : '' ?>
                                                    <?= htmlspecialchars($pr['email'] ?? '') ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 hidden sm:table-cell">
                                            <?php if (!empty($pr['contacto'])): ?>
                                                <div class="text-xs text-slate-700"><?= htmlspecialchars($pr['contacto']) ?></div>
                                            <?php endif; ?>
                                            <?php if (!empty($pr['telefono'])): ?>
                                                <div class="text-[10px] text-slate-500"><i class="fa-solid fa-phone"></i> <?= htmlspecialchars($pr['telefono']) ?></div>
                                            <?php endif; ?>
                                            <?php if (!empty($pr['email'])): ?>
                                                <div class="text-[10px] text-slate-500 truncate max-w-[200px]"><i class="fa-solid fa-envelope"></i> <?= htmlspecialchars($pr['email']) ?></div>
                                            <?php endif; ?>
                                            <?php if (empty($pr['contacto']) && empty($pr['telefono']) && empty($pr['email'])): ?>
                                                <span class="text-slate-300">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 hidden md:table-cell">
                                            <?php if (intval($pr['sirve_todas']) === 1): ?>
                                                <span class="inline-flex px-2 py-0.5 rounded-md bg-purple-100 text-purple-700 text-[10px] font-bold">
                                                    <i class="fa-solid fa-star mr-1"></i> Todas
                                                </span>
                                            <?php elseif (!empty($pr['categorias_texto'])): ?>
                                                <div class="flex flex-wrap gap-1 max-w-[220px]">
                                                    <?php foreach (explode(', ', $pr['categorias_texto']) as $cat_nombre): ?>
                                                        <span class="inline-flex px-1.5 py-0.5 rounded-md bg-pink-50 text-pink-700 text-[9px] font-bold">
                                                            <?= htmlspecialchars(trim($cat_nombre)) ?>
                                                        </span>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-slate-300 text-xs">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 text-center">
                                            <?php if ($total_c === 0): ?>
                                                <span class="inline-flex px-2 py-0.5 rounded-lg text-[10px] font-bold bg-slate-100 text-slate-500">Sin compras</span>
                                            <?php else: ?>
                                                <a href="index.php?modulo=compras&proveedor=<?= urlencode($pr['nombre']) ?>"
                                                   class="font-bold text-pink-600 hover:underline num" title="Ver compras">
                                                    <?= $total_c ?>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 text-right hidden md:table-cell">
                                            <?php if ($gastado > 0): ?>
                                                <span class="font-extrabold text-emerald-600 num">$<?= number_format($gastado, 2) ?></span>
                                            <?php else: ?>
                                                <span class="text-slate-300">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 text-center">
                                            <?php if ($activo): ?>
                                                <span class="inline-flex px-2 py-0.5 rounded-lg text-[10px] font-bold bg-emerald-100 text-emerald-700">Activo</span>
                                            <?php else: ?>
                                                <span class="inline-flex px-2 py-0.5 rounded-lg text-[10px] font-bold bg-slate-200 text-slate-600">Inactivo</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 text-right">
                                            <div class="flex justify-end gap-1">
                                                <button type="button"
                                                        onclick='abrirModalEditarProveedor(<?= htmlspecialchars(json_encode([
                                                            "id" => intval($pr["id"]),
                                                            "nombre" => $pr["nombre"],
                                                            "contacto" => $pr["contacto"],
                                                            "telefono" => $pr["telefono"],
                                                            "email" => $pr["email"],
                                                            "direccion" => $pr["direccion"],
                                                            "notas" => $pr["notas"],
                                                            "activo" => intval($pr["activo"]),
                                                            "sirve_todas" => intval($pr["sirve_todas"]),
                                                            "categorias" => array_map(function($cid) {
                                                                global $conexion;
                                                                $s = $conexion->prepare("SELECT id, nombre FROM categorias_materiales WHERE id = ?");
                                                                $s->bind_param("i", $cid);
                                                                $s->execute();
                                                                $r = $s->get_result()->fetch_assoc();
                                                                $s->close();
                                                                return $r ?: ["id" => $cid, "nombre" => "?"];
                                                            }, array_filter(explode(",", $pr["categorias_ids"] ?? ""))),
                                                        ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)'
                                                        class="inline-flex w-8 h-8 items-center justify-center rounded-lg bg-slate-100 hover:bg-blue-100 text-slate-500 hover:text-blue-600 transition"
                                                        title="Editar">
                                                    <i class="fa-solid fa-pen text-xs"></i>
                                                </button>
                                                <?php if ($rol_usuario === 'superadmin'): ?>
                                                    <form method="POST" action="guardar_proveedor.php" class="inline"
                                                          onsubmit="return confirm('¿Eliminar proveedor &quot;<?= htmlspecialchars(addslashes($pr['nombre'])) ?>&quot;?');">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                                        <input type="hidden" name="accion" value="eliminar">
                                                        <input type="hidden" name="id" value="<?= intval($pr['id']) ?>">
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
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="px-4 py-12 text-center text-slate-400">
                                        <i class="fa-solid fa-truck text-3xl mb-2 block"></i>
                                        No hay proveedores registrados. Crea el primero con el botón de arriba.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-blue-50 border border-blue-200 text-blue-800 p-3 rounded-2xl text-xs flex items-start gap-2">
                <i class="fa-solid fa-circle-info text-blue-600 mt-0.5"></i>
                <div>
                    <strong>Nota:</strong> Los proveedores sirven para llenar rápido el campo "Proveedor" al registrar compras.
                    Solo el <strong>superadmin</strong> puede eliminar.
                </div>
            </div>

        <?php elseif ($seccion === 'roles_permisos'): ?>

            <div class="grid grid-cols-3 gap-3">
                <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Usuarios</span>
                        <i class="fa-solid fa-users text-pink-500"></i>
                    </div>
                    <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format($kpi_roles['total']) ?></div>
                </div>
                <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Activos</span>
                        <i class="fa-solid fa-circle-check text-emerald-500"></i>
                    </div>
                    <div class="text-xl md:text-2xl font-black text-emerald-600 num"><?= number_format($kpi_roles['activos']) ?></div>
                </div>
                <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Superadmins</span>
                        <i class="fa-solid fa-crown text-amber-500"></i>
                    </div>
                    <div class="text-xl md:text-2xl font-black text-amber-600 num"><?= number_format($kpi_roles['superadmins']) ?></div>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h3 class="font-black text-slate-900">Usuarios y Permisos</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Gestiona los usuarios del sistema y sus roles</p>
                </div>
                <button onclick="abrirModalUsuario()"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-pink-600 hover:bg-pink-700 text-white font-bold text-xs rounded-xl shadow-sm transition">
                    <i class="fa-solid fa-user-plus"></i>
                    Nuevo usuario
                </button>
            </div>

            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 border-b border-slate-200">
                            <tr class="text-left text-[10px] font-extrabold text-slate-500 uppercase tracking-wider">
                                <th class="px-4 py-3">Usuario</th>
                                <th class="px-4 py-3 hidden sm:table-cell">Rol</th>
                                <th class="px-4 py-3 text-center">Estado</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (!empty($usuarios_list)): ?>
                                <?php foreach ($usuarios_list as $u):
                                    $es_actual = (intval($u['id']) === $usuario_actual_id);
                                    $es_activo = intval($u['activo']) === 1;
                                    $roles_badge = [
                                        'superadmin' => ['bg-amber-100 text-amber-700', 'fa-crown',    'Superadmin'],
                                        'admin'      => ['bg-pink-100 text-pink-700',   'fa-user-tie', 'Admin'],
                                        'inventario' => ['bg-indigo-100 text-indigo-700','fa-boxes-stacked','Inventario'],
                                        'armador'    => ['bg-emerald-100 text-emerald-700','fa-hammer','Armador'],
                                    ];
                                    $badge = $roles_badge[$u['rol']] ?? ['bg-slate-100 text-slate-600','fa-user','?'];
                                ?>
                                    <tr class="hover:bg-slate-50 transition <?= $es_actual ? 'bg-pink-50/30' : '' ?>">
                                        <td class="px-4 py-3">
                                            <div class="font-bold text-slate-800">
                                                <?= htmlspecialchars($u['nombre']) ?>
                                                <?php if ($es_actual): ?>
                                                    <span class="inline-flex ml-1 px-1.5 py-0.5 rounded text-[9px] font-bold bg-pink-200 text-pink-800">TÚ</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-[10px] text-slate-400">
                                                <i class="fa-solid fa-envelope"></i> <?= htmlspecialchars($u['email']) ?>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 hidden sm:table-cell">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold <?= $badge[0] ?>">
                                                <i class="fa-solid <?= $badge[1] ?>"></i>
                                                <?= $badge[2] ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-center">
                                            <?php if ($es_activo): ?>
                                                <span class="inline-flex px-2 py-0.5 rounded-lg text-[10px] font-bold bg-emerald-100 text-emerald-700">Activo</span>
                                            <?php else: ?>
                                                <span class="inline-flex px-2 py-0.5 rounded-lg text-[10px] font-bold bg-slate-200 text-slate-600">Inactivo</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 text-right">
                                            <div class="flex justify-end gap-1">
                                                <button type="button"
                                                        onclick='abrirModalEditarUsuario(<?= htmlspecialchars(json_encode([
                                                            "id" => intval($u["id"]),
                                                            "nombre" => $u["nombre"],
                                                            "email" => $u["email"],
                                                            "rol" => $u["rol"],
                                                            "activo" => intval($u["activo"]),
                                                            "es_actual" => $es_actual,
                                                        ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>) '
                                                        class="inline-flex w-8 h-8 items-center justify-center rounded-lg bg-slate-100 hover:bg-blue-100 text-slate-500 hover:text-blue-600 transition"
                                                        title="Editar">
                                                    <i class="fa-solid fa-pen text-xs"></i>
                                                </button>
                                                <?php if (!$es_actual): ?>
                                                    <form method="POST" action="guardar_usuario_admin.php" class="inline"
                                                          onsubmit="return confirm('¿Eliminar al usuario &quot;<?= htmlspecialchars(addslashes($u['nombre'])) ?>&quot;?');">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                                        <input type="hidden" name="accion" value="eliminar">
                                                        <input type="hidden" name="id" value="<?= intval($u['id']) ?>">
                                                        <button type="submit"
                                                                class="inline-flex w-8 h-8 items-center justify-center rounded-lg bg-slate-100 hover:bg-red-100 text-slate-500 hover:text-red-600 transition"
                                                                title="Eliminar">
                                                            <i class="fa-solid fa-trash text-xs"></i>
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="inline-flex w-8 h-8 items-center justify-center rounded-lg bg-slate-50 text-slate-300 cursor-not-allowed"
                                                          title="No puedes eliminarte a ti mismo">
                                                        <i class="fa-solid fa-lock text-xs"></i>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="px-4 py-12 text-center text-slate-400">
                                        <i class="fa-solid fa-users text-3xl mb-2 block"></i>
                                        No hay usuarios registrados.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-amber-50 border border-amber-200 text-amber-800 p-3 rounded-2xl text-xs flex items-start gap-2">
                <i class="fa-solid fa-shield-halved text-amber-600 mt-0.5"></i>
                <div>
                    <strong>Reglas de seguridad:</strong>
                    <ul class="list-disc ml-4 mt-1 space-y-0.5">
                        <li>Solo el <strong>superadmin</strong> puede gestionar usuarios</li>
                        <li>No puedes eliminarte, desactivarte ni degradarte a ti mismo</li>
                        <li>El sistema siempre requiere al menos 1 superadmin activo</li>
                        <li>Al cambiar contraseña, se guarda con hash seguro (bcrypt)</li>
                    </ul>
                </div>
            </div>

        <?php endif; ?>

    </div><!-- /contenido principal -->
</div><!-- /grid layout -->

<!-- Modal: Crear/Editar categoría -->
<div id="modal-categoria" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalCategoria()"></div>
    <div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md pointer-events-auto">

            <div class="h-14 px-5 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h3 id="cat-modal-titulo" class="font-black text-slate-900 text-base">Nueva categoría</h3>
                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Categorías de materiales</p>
                </div>
                <button onclick="cerrarModalCategoria()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form method="POST" action="guardar_categoria.php" class="p-5 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="volver" value="configuracion">
                <input type="hidden" name="accion" id="cat-accion" value="crear">
                <input type="hidden" name="id" id="cat-id" value="">

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Nombre de la categoría *</label>
                    <input type="text" name="nombre" id="cat-nombre" required maxlength="100"
                           placeholder="Ej. Adhesivos, Papel, Botones, Envase..."
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <div class="flex gap-2 pt-2">
                    <button type="button" onclick="cerrarModalCategoria()"
                            class="px-5 py-2.5 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">
                        Cancelar
                    </button>
                    <button type="submit"
                            class="flex-1 py-2.5 bg-gradient-to-r from-pink-600 to-purple-600 hover:from-pink-700 hover:to-purple-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                        <i class="fa-solid fa-floppy-disk"></i>
                        <span id="cat-modal-btn-texto">Crear categoría</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: Crear/Editar proveedor -->
<div id="modal-proveedor" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalProveedor()"></div>
    <div class="absolute right-0 top-0 h-full w-full max-w-lg bg-white shadow-2xl flex flex-col">

        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 id="prov-modal-titulo" class="font-black text-slate-900 text-base">Nuevo proveedor</h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Solo el nombre es obligatorio</p>
            </div>
            <button onclick="cerrarModalProveedor()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" action="guardar_proveedor.php" class="flex flex-col flex-1 min-h-0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="accion" id="prov-accion" value="crear">
            <input type="hidden" name="id" id="prov-id" value="">

            <div class="flex-1 overflow-y-auto p-5 space-y-4 text-sm">

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Nombre *</label>
                    <input type="text" name="nombre" id="prov-nombre" required maxlength="150"
                           placeholder="Ej. Distribuidora La Loba"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Contacto</label>
                        <input type="text" name="contacto" id="prov-contacto"
                               placeholder="Nombre del vendedor"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Teléfono</label>
                        <input type="tel" name="telefono" id="prov-telefono"
                               placeholder="55 1234 5678"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Email</label>
                    <input type="email" name="email" id="prov-email"
                           placeholder="ventas@proveedor.com"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Dirección</label>
                    <textarea name="direccion" id="prov-direccion" rows="2"
                              placeholder="Calle, colonia, ciudad..."
                              class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none"></textarea>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Notas</label>
                    <textarea name="notas" id="prov-notas" rows="2"
                              placeholder="Días de entrega, condiciones, etc."
                              class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none"></textarea>
                </div>

                <!-- Categorías que surte -->
                <div class="border border-slate-200 rounded-xl p-3 bg-slate-50 space-y-3">
                    <div>
                        <div class="text-[10px] font-extrabold text-slate-500 uppercase tracking-wider mb-2">
                            Categorías que surte
                        </div>
                        <label class="flex items-center gap-2 cursor-pointer bg-white p-2 rounded-lg border border-slate-200">
                            <input type="checkbox" name="sirve_todas" id="prov-sirve-todas" value="1"
                                   onchange="toggleCategoriasProveedor()"
                                   class="rounded border-slate-300 text-purple-500 w-4 h-4">
                            <span class="font-bold text-xs text-purple-900">
                                <i class="fa-solid fa-star"></i>
                                Sirve a todas las categorías
                            </span>
                        </label>
                    </div>

                    <div id="prov-categorias-lista" class="grid grid-cols-2 gap-1.5 text-xs">
                        <?php foreach ($cats_list as $cat): ?>
                            <label class="flex items-center gap-1.5 cursor-pointer p-1.5 rounded-md hover:bg-white transition">
                                <input type="checkbox" name="categorias[]" value="<?= intval($cat['id']) ?>"
                                       class="prov-cat-check rounded border-slate-300 text-pink-500 w-3.5 h-3.5">
                                <span class="text-slate-700 text-[11px]"><?= htmlspecialchars($cat['nombre']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="text-[10px] text-slate-400 italic">
                        Si no marcas ninguna y no activas "Sirve a todas", no aparecerá en el dropdown de compras.
                    </div>
                </div>

                <div class="bg-emerald-50/50 p-3 rounded-xl border border-emerald-100">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="activo" id="prov-activo" value="1" checked
                               class="rounded border-slate-300 text-emerald-500 w-4 h-4">
                        <span class="font-bold text-xs text-emerald-900">Proveedor activo</span>
                    </label>
                </div>

            </div>

            <div class="border-t border-slate-200 p-4 shrink-0 bg-slate-50 flex gap-2">
                <button type="button" onclick="cerrarModalProveedor()"
                        class="px-5 py-3 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">
                    Cancelar
                </button>
                <button type="submit"
                        class="flex-1 py-3 bg-gradient-to-r from-pink-600 to-purple-600 hover:from-pink-700 hover:to-purple-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span id="prov-modal-btn-texto">Crear proveedor</span>
                </button>
            </div>
        </form>
    </div>
</div>
<!-- Modal: Crear/Editar categoría de producto -->
<div id="modal-cat-prod" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalCatProd()"></div>
    <div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md pointer-events-auto">

            <div class="h-14 px-5 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h3 id="cp-modal-titulo" class="font-black text-slate-900 text-base">Nueva categoría de producto</h3>
                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Catálogo web</p>
                </div>
                <button onclick="cerrarModalCatProd()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form method="POST" action="guardar_categoria_producto.php" class="p-5 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="accion" id="cp-accion" value="crear">
                <input type="hidden" name="id" id="cp-id" value="">

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Nombre de la categoría *</label>
                    <input type="text" name="nombre" id="cp-nombre" required maxlength="100"
                           placeholder="Ej. Superhéroes, Princesas, Animales..."
                           oninput="autogenerarSlug()"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">
                        Slug <span class="text-slate-400 font-normal">(URL amigable)</span>
                    </label>
                    <input type="text" name="slug" id="cp-slug" maxlength="50"
                           placeholder="se-genera-automatico"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm font-mono text-xs focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    <div class="text-[10px] text-slate-400 mt-1 italic">
                        Se genera automáticamente. Puedes editarlo. Ejemplo: <code>superheroes</code>
                    </div>
                </div>

                <div class="flex gap-2 pt-2">
                    <button type="button" onclick="cerrarModalCatProd()"
                            class="px-5 py-2.5 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">
                        Cancelar
                    </button>
                    <button type="submit"
                            class="flex-1 py-2.5 bg-gradient-to-r from-pink-600 to-purple-600 hover:from-pink-700 hover:to-purple-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                        <i class="fa-solid fa-floppy-disk"></i>
                        <span id="cp-modal-btn-texto">Crear categoría</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<!-- Modal: Crear/Editar usuario -->
<div id="modal-usuario" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalUsuario()"></div>
    <div class="absolute right-0 top-0 h-full w-full max-w-md bg-white shadow-2xl flex flex-col">

        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 id="u-modal-titulo" class="font-black text-slate-900 text-base">Nuevo usuario</h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Todos los campos con * son obligatorios</p>
            </div>
            <button onclick="cerrarModalUsuario()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" action="guardar_usuario_admin.php" class="flex flex-col flex-1 min-h-0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="accion" id="u-accion" value="crear">
            <input type="hidden" name="id" id="u-id" value="">

            <div class="flex-1 overflow-y-auto p-5 space-y-4 text-sm">

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Nombre *</label>
                    <input type="text" name="nombre" id="u-nombre" required maxlength="100"
                           placeholder="Ej. Juan Pérez"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Email *</label>
                    <input type="email" name="email" id="u-email" required maxlength="100"
                           placeholder="usuario@pinatasbolita.com"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">
                        Contraseña
                        <span id="u-pass-hint" class="text-slate-400 font-normal">(mínimo 6 caracteres)</span>
                    </label>
                    <input type="password" name="password" id="u-password" autocomplete="new-password"
                           placeholder=""
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    <div id="u-pass-nota" class="text-[10px] text-slate-400 mt-1 italic hidden">
                        Dejar vacío para conservar la contraseña actual.
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Rol *</label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="cursor-pointer">
                            <input type="radio" name="rol" value="superadmin" class="peer sr-only">
                            <div class="px-3 py-2 rounded-xl border-2 border-slate-200 peer-checked:border-amber-500 peer-checked:bg-amber-50 transition text-center">
                                <i class="fa-solid fa-crown text-amber-500 text-xs"></i>
                                <div class="text-[10px] font-bold text-amber-700 mt-0.5">Superadmin</div>
                            </div>
                        </label>
                        <label class="cursor-pointer">
                            <input type="radio" name="rol" value="admin" class="peer sr-only">
                            <div class="px-3 py-2 rounded-xl border-2 border-slate-200 peer-checked:border-pink-500 peer-checked:bg-pink-50 transition text-center">
                                <i class="fa-solid fa-user-tie text-pink-500 text-xs"></i>
                                <div class="text-[10px] font-bold text-pink-700 mt-0.5">Admin</div>
                            </div>
                        </label>
                        <label class="cursor-pointer">
                            <input type="radio" name="rol" value="inventario" class="peer sr-only">
                            <div class="px-3 py-2 rounded-xl border-2 border-slate-200 peer-checked:border-indigo-500 peer-checked:bg-indigo-50 transition text-center">
                                <i class="fa-solid fa-boxes-stacked text-indigo-500 text-xs"></i>
                                <div class="text-[10px] font-bold text-indigo-700 mt-0.5">Inventario</div>
                            </div>
                        </label>
                        <label class="cursor-pointer">
                            <input type="radio" name="rol" value="armador" class="peer sr-only" checked>
                            <div class="px-3 py-2 rounded-xl border-2 border-slate-200 peer-checked:border-emerald-500 peer-checked:bg-emerald-50 transition text-center">
                                <i class="fa-solid fa-hammer text-emerald-500 text-xs"></i>
                                <div class="text-[10px] font-bold text-emerald-700 mt-0.5">Armador</div>
                            </div>
                        </label>
                    </div>
                </div>

                <div class="bg-emerald-50/50 p-3 rounded-xl border border-emerald-100">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="activo" id="u-activo" value="1" checked
                               class="rounded border-slate-300 text-emerald-500 w-4 h-4">
                        <span class="font-bold text-xs text-emerald-900">Usuario activo</span>
                    </label>
                </div>

                <div id="u-aviso-auto" class="hidden bg-amber-50 border border-amber-200 text-amber-800 p-3 rounded-xl text-xs">
                    <i class="fa-solid fa-circle-info"></i>
                    Este eres tú. No puedes desactivarte ni quitarte el rol de superadmin.
                </div>

            </div>

            <div class="border-t border-slate-200 p-4 shrink-0 bg-slate-50 flex gap-2">
                <button type="button" onclick="cerrarModalUsuario()"
                        class="px-5 py-3 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">
                    Cancelar
                </button>
                <button type="submit"
                        class="flex-1 py-3 bg-gradient-to-r from-pink-600 to-purple-600 hover:from-pink-700 hover:to-purple-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span id="u-modal-btn-texto">Crear usuario</span>
                </button>
            </div>
        </form>
    </div>
</div>
<script>
    function abrirModalCategoria() {
        document.getElementById('cat-modal-titulo').textContent = 'Nueva categoría';
        document.getElementById('cat-modal-btn-texto').textContent = 'Crear categoría';
        document.getElementById('cat-accion').value = 'crear';
        document.getElementById('cat-id').value = '';
        document.getElementById('cat-nombre').value = '';
        document.getElementById('modal-categoria').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('cat-nombre').focus(), 100);
    }

    function abrirModalEditarCategoria(id, nombre) {
        document.getElementById('cat-modal-titulo').textContent = 'Editar categoría';
        document.getElementById('cat-modal-btn-texto').textContent = 'Guardar cambios';
        document.getElementById('cat-accion').value = 'editar';
        document.getElementById('cat-id').value = id;
        document.getElementById('cat-nombre').value = nombre;
        document.getElementById('modal-categoria').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => {
            const input = document.getElementById('cat-nombre');
            input.focus();
            input.select();
        }, 100);
    }

    function cerrarModalCategoria() {
        document.getElementById('modal-categoria').classList.add('hidden');
        document.body.style.overflow = '';
    }

    // ─── Modal Proveedor ──────────────────────────────────
    function abrirModalProveedor() {
        document.getElementById('prov-modal-titulo').textContent = 'Nuevo proveedor';
        document.getElementById('prov-modal-btn-texto').textContent = 'Crear proveedor';
        document.getElementById('prov-accion').value = 'crear';
        document.getElementById('prov-id').value = '';
        document.getElementById('prov-nombre').value = '';
        document.getElementById('prov-contacto').value = '';
        document.getElementById('prov-telefono').value = '';
        document.getElementById('prov-email').value = '';
        document.getElementById('prov-direccion').value = '';
        document.getElementById('prov-notas').value = '';
        document.getElementById('prov-activo').checked = true;
        document.getElementById('prov-sirve-todas').checked = false;
        document.querySelectorAll('.prov-cat-check').forEach(cb => cb.checked = false);
        toggleCategoriasProveedor();
        document.getElementById('modal-proveedor').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('prov-nombre').focus(), 100);
    }

    function abrirModalEditarProveedor(p) {
        document.getElementById('prov-modal-titulo').textContent = 'Editar proveedor';
        document.getElementById('prov-modal-btn-texto').textContent = 'Guardar cambios';
        document.getElementById('prov-accion').value = 'editar';
        document.getElementById('prov-id').value = p.id || '';
        document.getElementById('prov-nombre').value = p.nombre || '';
        document.getElementById('prov-contacto').value = p.contacto || '';
        document.getElementById('prov-telefono').value = p.telefono || '';
        document.getElementById('prov-email').value = p.email || '';
        document.getElementById('prov-direccion').value = p.direccion || '';
        document.getElementById('prov-notas').value = p.notas || '';
        document.getElementById('prov-activo').checked = parseInt(p.activo) === 1;
        document.getElementById('prov-sirve-todas').checked = parseInt(p.sirve_todas || 0) === 1;

        // Marcar categorías asignadas
        const catsAsignadas = (p.categorias || []).map(c => String(c.id));
        document.querySelectorAll('.prov-cat-check').forEach(cb => {
            cb.checked = catsAsignadas.includes(cb.value);
        });

        toggleCategoriasProveedor();

        document.getElementById('modal-proveedor').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('prov-nombre').focus(), 100);
    }

    function toggleCategoriasProveedor() {
        const sirveTodas = document.getElementById('prov-sirve-todas').checked;
        const lista = document.getElementById('prov-categorias-lista');
        const checks = lista.querySelectorAll('.prov-cat-check');
        checks.forEach(cb => {
            cb.disabled = sirveTodas;
            if (sirveTodas) cb.checked = false;
        });
        lista.style.opacity = sirveTodas ? '0.4' : '1';
        lista.style.pointerEvents = sirveTodas ? 'none' : 'auto';
    }

    function cerrarModalProveedor() {
        document.getElementById('modal-proveedor').classList.add('hidden');
        document.body.style.overflow = '';
    }

    // ─── Modal Categoría Producto ──────────────────────────
    function abrirModalCatProd() {
        document.getElementById('cp-modal-titulo').textContent = 'Nueva categoría de producto';
        document.getElementById('cp-modal-btn-texto').textContent = 'Crear categoría';
        document.getElementById('cp-accion').value = 'crear';
        document.getElementById('cp-id').value = '';
        document.getElementById('cp-nombre').value = '';
        document.getElementById('cp-slug').value = '';
        document.getElementById('modal-cat-prod').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('cp-nombre').focus(), 100);
    }

    function abrirModalEditarCatProd(id, nombre, slug) {
        document.getElementById('cp-modal-titulo').textContent = 'Editar categoría de producto';
        document.getElementById('cp-modal-btn-texto').textContent = 'Guardar cambios';
        document.getElementById('cp-accion').value = 'editar';
        document.getElementById('cp-id').value = id;
        document.getElementById('cp-nombre').value = nombre;
        document.getElementById('cp-slug').value = slug;
        document.getElementById('modal-cat-prod').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => {
            const input = document.getElementById('cp-nombre');
            input.focus();
            input.select();
        }, 100);
    }

    function cerrarModalCatProd() {
        document.getElementById('modal-cat-prod').classList.add('hidden');
        document.body.style.overflow = '';
    }

    // Generar slug automático desde el nombre (solo si el slug está vacío)
    function autogenerarSlug() {
        const slugInput = document.getElementById('cp-slug');
        // Solo autogenerar si está vacío (para no sobrescribir al editar)
        if (slugInput.dataset.tocado === '1') return;

        const nombre = document.getElementById('cp-nombre').value;
        const buscar = ['á','é','í','ó','ú','Á','É','Í','Ó','Ú','ñ','Ñ','ü','Ü'];
        const reempl = ['a','e','i','o','u','A','E','I','O','U','n','N','u','U'];
        let slug = nombre;
        buscar.forEach((ch, i) => slug = slug.split(ch).join(reempl[i]));
        slug = slug.toLowerCase()
                   .replace(/[^a-z0-9]+/g, '-')
                   .replace(/^-+|-+$/g, '')
                   .replace(/-+/g, '-');
        slugInput.value = slug;
    }

    // Marcar el slug como tocado si el usuario lo edita manualmente
    document.addEventListener('DOMContentLoaded', () => {
        const slugInput = document.getElementById('cp-slug');
        if (slugInput) {
            slugInput.addEventListener('input', () => {
                slugInput.dataset.tocado = '1';
            });
        }
    });

    // ─── Modal Usuario ─────────────────────────────────────
    function abrirModalUsuario() {
        document.getElementById('u-modal-titulo').textContent = 'Nuevo usuario';
        document.getElementById('u-modal-btn-texto').textContent = 'Crear usuario';
        document.getElementById('u-accion').value = 'crear';
        document.getElementById('u-id').value = '';
        document.getElementById('u-nombre').value = '';
        document.getElementById('u-email').value = '';
        document.getElementById('u-password').value = '';
        document.getElementById('u-password').placeholder = 'Mínimo 6 caracteres';
        document.getElementById('u-pass-hint').textContent = '(mínimo 6 caracteres)';
        document.getElementById('u-pass-nota').classList.add('hidden');
        document.querySelector('input[name="rol"][value="armador"]').checked = true;
        document.getElementById('u-activo').checked = true;
        document.getElementById('u-aviso-auto').classList.add('hidden');
        document.getElementById('modal-usuario').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('u-nombre').focus(), 100);
    }

    function abrirModalEditarUsuario(u) {
        document.getElementById('u-modal-titulo').textContent = 'Editar usuario';
        document.getElementById('u-modal-btn-texto').textContent = 'Guardar cambios';
        document.getElementById('u-accion').value = 'editar';
        document.getElementById('u-id').value = u.id || '';
        document.getElementById('u-nombre').value = u.nombre || '';
        document.getElementById('u-email').value = u.email || '';
        document.getElementById('u-password').value = '';
        document.getElementById('u-password').placeholder = 'Dejar vacío para no cambiar';
        document.getElementById('u-pass-hint').textContent = '(solo si quieres cambiarla)';
        document.getElementById('u-pass-nota').classList.remove('hidden');

        const radio = document.querySelector('input[name="rol"][value="' + (u.rol || 'armador') + '"]');
        if (radio) radio.checked = true;

        document.getElementById('u-activo').checked = parseInt(u.activo) === 1;

        // Aviso si es el usuario actual
        if (u.es_actual) {
            document.getElementById('u-aviso-auto').classList.remove('hidden');
            document.getElementById('u-activo').disabled = true;
        } else {
            document.getElementById('u-aviso-auto').classList.add('hidden');
            document.getElementById('u-activo').disabled = false;
        }

        document.getElementById('modal-usuario').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => {
            const input = document.getElementById('u-nombre');
            input.focus();
            input.select();
        }, 100);
    }

    function cerrarModalUsuario() {
        document.getElementById('modal-usuario').classList.add('hidden');
        document.body.style.overflow = '';
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            cerrarModalCategoria();
            cerrarModalProveedor();
            cerrarModalCatProd();
            cerrarModalUsuario();
        }
    });
</script>
