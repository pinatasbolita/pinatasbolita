<?php
if (!isset($modulo))         $modulo = 'inicio';
if (!isset($rol_usuario))    $rol_usuario = 'armador';
if (!isset($nombre_usuario)) $nombre_usuario = 'Usuario';
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin v2 | Piñatas Bolita</title>
    <link rel="stylesheet" href="../css/tailwind.css">
    <link rel="stylesheet" href="assets/css/admin.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-slate-50 text-slate-800">

<div class="flex min-h-screen">

    <aside id="sidebar" class="fixed lg:static inset-y-0 left-0 z-40 w-64 bg-white border-r border-slate-200 flex flex-col transition-transform -translate-x-full lg:translate-x-0">

        <div class="py-4 px-4 border-b border-slate-200 flex flex-col items-center gap-2">
            <img src="../../Logo%20Bolita%20WEB.webp" alt="Piñatas Bolita" style="height: 60px; width: auto;">
            <div class="text-[11px] text-[#D90D98] font-bold uppercase tracking-wider text-center leading-tight">Sistema de Administración</div>
        </div>

        <nav class="flex-1 overflow-y-auto py-3 px-3 space-y-1">

            <?php
$roles_map = require __DIR__ . '/roles.php';

$menu_items = [
    ['inicio',     'Inicio',     'fa-house',         []],
    ['ventas',     'Ventas',     'fa-cart-shopping', $roles_map['ventas']],
    ['inventario', 'Inventario', 'fa-boxes-stacked', $roles_map['inventario']],
    ['materiales', 'Materiales', 'fa-cubes-stacked', $roles_map['materiales']],
    ['produccion', 'Producción', 'fa-hammer',        $roles_map['produccion']],
    ['clientes',   'Clientes',   'fa-address-book',  $roles_map['clientes']],
    ['pagos_clientes', 'Ingresos', 'fa-hand-holding-dollar', $roles_map['pagos_clientes']],
    ['empleados',  'Empleados',  'fa-id-badge',      $roles_map['empleados']],
];

$menu_analisis = [
    ['reportes',      'Reportes',      'fa-chart-line',     $roles_map['reportes']],
    ['compras',       'Compras',       'fa-money-bill-wave', $roles_map['compras']],
    ['gastos_operativos','Gastos Op.','fa-receipt',        $roles_map['gastos_operativos']],
    ['auditoria',     'Auditoría',     'fa-history',        $roles_map['auditoria']],
    ['configuracion', 'Configuración', 'fa-gear',           $roles_map['configuracion']],
    ['distribuidores','Distribuidores','fa-store',         $roles_map['distribuidores']],
];

            function pintarMenu($items, $modulo, $rol_usuario) {
                foreach ($items as $item) {
                    [$slug, $label, $icon, $roles] = $item;
                    if (!empty($roles) && !in_array($rol_usuario, $roles, true)) continue;
                    $activo = ($modulo === $slug);
                    $clase = $activo
                        ? 'bg-pink-600 text-white shadow-sm'
                        : 'text-slate-600 hover:bg-slate-100';
                    echo '<a href="index.php?modulo=' . urlencode($slug) . '" class="flex items-center gap-3 px-3 py-2 rounded-xl text-sm font-bold transition ' . $clase . '">';
                    echo '<i class="fa-solid ' . $icon . ' w-4 text-center"></i>';
                    echo '<span>' . htmlspecialchars($label) . '</span>';
                    echo '</a>';
                }
            }
            ?>

            <div class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider px-3 pt-3 pb-1">Operación</div>
            <?php pintarMenu($menu_items, $modulo, $rol_usuario); ?>

            <?php if (in_array($rol_usuario, ['superadmin', 'admin', 'inventario'], true)): ?>
                <div class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider px-3 pt-4 pb-1">Análisis</div>
                <?php pintarMenu($menu_analisis, $modulo, $rol_usuario); ?>
            <?php endif; ?>

        </nav>

    </aside>

    <div id="sidebar-overlay" onclick="toggleSidebar()" class="hidden fixed inset-0 bg-slate-900/50 z-30 lg:hidden"></div>

    <div class="flex-1 flex flex-col min-w-0">

        <header class="h-16 bg-white border-b border-slate-200 flex items-center justify-between px-4 lg:px-6 sticky top-0 z-20">

            <div class="flex items-center gap-3">
                <button onclick="toggleSidebar()" class="lg:hidden text-slate-600 text-xl" aria-label="Menú">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <h1 class="text-xl lg:text-2xl font-black text-[#D90D98]">
                    <?php
                    $titulos = [
                        'inicio'            => 'Panel de Control',
                        'ventas'            => 'Ventas',
                        'inventario'        => 'Inventario',
                        'materiales'        => 'Materiales',
                        'produccion'        => 'Producción',
                        'clientes'          => 'Clientes',
                        'pagos_clientes'    => 'Ingresos',
                        'empleados'         => 'Empleados',
                        'reportes'          => 'Reportes',
                        'compras'           => 'Compras',
                        'gastos_operativos' => 'Gastos Operativos',
                        'auditoria'         => 'Auditoría',
                        'configuracion'     => 'Configuración',
                        'distribuidores'    => 'Distribuidores',
                        'armadores'         => 'Armadores',
                    ];
                    echo htmlspecialchars($titulos[$modulo] ?? ucfirst($modulo));
                    ?>
                </h1>
            </div>

            <div class="flex items-center gap-3">
                <div class="text-right leading-tight hidden sm:block">
                    <div class="text-sm font-bold text-slate-800"><?= htmlspecialchars($nombre_usuario) ?></div>
                    <div class="text-[10px] text-slate-400 font-bold uppercase tracking-wider"><?= strtoupper($rol_usuario) ?></div>
                </div>
                <form method="POST" action="../login_admin.php" class="inline m-0 p-0">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_login'] ?? '') ?>">
                    <input type="hidden" name="accion" value="logout">
                    <button type="submit" class="w-10 h-10 flex items-center justify-center rounded-xl bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition" title="Salir">
                        <i class="fa-solid fa-arrow-right-from-bracket"></i>
                    </button>
                </form>
            </div>
        </header>

        <main class="flex-1 p-4 lg:p-6">
