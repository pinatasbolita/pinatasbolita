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
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --pb-purple: #6A0973;
            --pb-pink: #D90D98;
            --pb-turquoise: #3CDCEB;
            --pb-white: #FFFFFF;
        }
        body {
            font-family: 'Poppins', sans-serif !important;
        }
        .pb-brand-box {
            padding: 20px 24px 16px 24px;
            background-color: var(--pb-white);
        }
        .pb-logo {
            width: 176px;
            min-width: 152px;
            max-width: 100%;
            height: auto;
            display: block;
            margin: 0 auto 10px auto;
        }
        .pb-menu-active {
            background-color: var(--pb-pink);
            color: var(--pb-white);
        }
        .pb-menu-item {
            color: #475569;
        }
        .pb-menu-item:hover {
            background-color: #F8FAFC;
            color: var(--pb-purple);
        }
        .pb-title {
            color: var(--pb-purple);
        }
        .pb-subtitle {
            color: var(--pb-pink);
        }
        .pb-header-bar {
            border-bottom: 2px solid var(--pb-turquoise);
        }
        /* Clases reutilizables del Brand Book para módulos */
        .pb-btn-primary {
            background-color: var(--pb-pink);
            color: var(--pb-white);
        }
        .pb-btn-primary:hover {
            background-color: #b80b81;
        }
        .pb-btn-purple {
            background-color: var(--pb-purple);
            color: var(--pb-white);
        }
        .pb-btn-purple:hover {
            background-color: #53075a;
        }
        .pb-badge-turquoise {
            background-color: var(--pb-turquoise);
            color: var(--pb-purple);
        }
        .pb-table-head {
            background-color: var(--pb-purple);
            color: var(--pb-white);
        }
    </style>
</head>
<body class="bg-slate-50 text-slate-800">

<div class="flex min-h-screen">

    <aside id="sidebar" class="fixed lg:static inset-y-0 left-0 z-40 w-64 bg-white border-r border-slate-200 flex flex-col transition-transform -translate-x-full lg:translate-x-0">

        <div class="pb-brand-box flex flex-col justify-center items-center border-b border-slate-200 text-center">
            <img src="../logo-pinatas-bolita-final.png" alt="Piñatas Bolita" class="pb-logo">
            <div class="text-[11px] pb-subtitle font-bold uppercase tracking-wider">Sistema de Administración</div>
        </div>

        <nav class="flex-1 overflow-y-auto py-3 px-3 space-y-1">
            <?php
$roles_map = require __DIR__ . '/roles.php';

$menu_operacion = [
    ['inicio',   'Inicio',   'fa-house',        []],
    ['pedidos',  'Pedidos',  'fa-box-open',     $roles_map['pedidos']],
    ['ventas',   'Ventas',   'fa-cart-shopping', $roles_map['ventas']],
    ['clientes', 'Clientes', 'fa-address-book', $roles_map['clientes']],
];

$menu_taller_base = [
    ['inventario', 'Inventario', 'fa-boxes-stacked', $roles_map['inventario']],
    ['materiales', 'Materiales', 'fa-cubes-stacked', $roles_map['materiales']],
];

$menu_produccion_hijos = [
    ['produccion',     'Armado',           'fa-hammer',       $roles_map['produccion']],
    ['cortes_fieltro', 'Cortes y Fieltro', 'fa-scissors',     $roles_map['cortes_fieltro']],
    ['pintura',        'Pintura',          'fa-paint-roller', $roles_map['pintura']],
    ['empapelado',     'Empapelado',       'fa-layer-group',  $roles_map['empapelado']],
    ['montaje_bases',  'Montaje de Bases', 'fa-cubes',        $roles_map['montaje_bases']],
];

$menu_finanzas = [
    ['balance_inventario', 'Balance Diario', 'fa-scale-balanced',      $roles_map['balance_inventario']],
    ['pagos_clientes',     'Ingresos',       'fa-hand-holding-dollar', $roles_map['pagos_clientes']],
    ['empleados',          'Empleados',      'fa-id-badge',            $roles_map['empleados']],
];

$menu_analisis = [    ['reportes',          'Reportes',       'fa-chart-line',      $roles_map['reportes']],
    ['compras',           'Compras',        'fa-money-bill-wave', $roles_map['compras']],
    ['gastos_operativos', 'Gastos Op.',     'fa-receipt',         $roles_map['gastos_operativos']],
    ['auditoria',         'Auditoría',      'fa-history',         $roles_map['auditoria']],
    ['configuracion',     'Configuración',  'fa-gear',            $roles_map['configuracion']],
//     ['distribuidores',    'Distribuidores', 'fa-store',           $roles_map['distribuidores']], (unificado en Clientes -> Dónde Comprar Web)
];

function tienePermisoMenu($items, $rol_usuario) {
    foreach ($items as $item) {
        $roles = $item[3];
        if (empty($roles) || in_array($rol_usuario, $roles, true)) return true;
    }
    return false;
}

function pintarMenu($items, $modulo, $rol_usuario, $sub = false) {
    foreach ($items as $item) {
        [$slug, $label, $icon, $roles] = $item;
        if (!empty($roles) && !in_array($rol_usuario, $roles, true)) continue;
        $activo = ($modulo === $slug);
        $clase = $activo ? 'pb-menu-active shadow-sm' : 'pb-menu-item';
        $pad = $sub ? 'px-2.5 py-1.5 text-[13px]' : 'px-3 py-2 text-sm';
        echo '<a href="index.php?modulo=' . urlencode($slug) . '" class="flex items-center gap-3 ' . $pad . ' rounded-xl font-bold transition ' . $clase . '">';
        echo '<i class="fa-solid ' . $icon . ' w-4 text-center"></i>';
        echo '<span>' . htmlspecialchars($label) . '</span>';
        echo '</a>';
    }
}

$prod_slugs = array_column($menu_produccion_hijos, 0);
$prod_abierto = in_array($modulo, $prod_slugs, true);
?>

            <div class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider px-3 pt-3 pb-1">Operación</div>
            <?php pintarMenu($menu_operacion, $modulo, $rol_usuario); ?>

            <?php if (tienePermisoMenu($menu_taller_base, $rol_usuario) || tienePermisoMenu($menu_produccion_hijos, $rol_usuario)): ?>
                <div class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider px-3 pt-4 pb-1">Taller e Inventario</div>
                <?php pintarMenu($menu_taller_base, $modulo, $rol_usuario); ?>

                <?php if (tienePermisoMenu($menu_produccion_hijos, $rol_usuario)): ?>
                    <div class="pt-0.5">
                        <button id="prod-btn" type="button" onclick="toggleProdMenu()" class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-sm font-bold transition <?= $prod_abierto ? 'pb-menu-active shadow-sm' : 'pb-menu-item' ?>">
                            <span class="flex items-center gap-3">
                                <i class="fa-solid fa-industry w-4 text-center"></i>
                                <span>Producción</span>
                            </span>
                            <i id="prod-chevron" class="fa-solid fa-chevron-down text-[11px] transition-transform duration-200 <?= $prod_abierto ? 'rotate-180' : '' ?>"></i>
                        </button>
                        <div id="prod-submenu" class="<?= $prod_abierto ? '' : 'hidden' ?> mt-1 ml-4 pl-2.5 border-l-2 border-slate-200 space-y-1">
                            <?php pintarMenu($menu_produccion_hijos, $modulo, $rol_usuario, true); ?>
                        </div>
                    </div>
                    <script>
                    function toggleProdMenu(){var s=document.getElementById("prod-submenu"),c=document.getElementById("prod-chevron"),b=document.getElementById("prod-btn");if(!s)return;var abierto=s.classList.toggle("hidden")===false;if(c)c.classList.toggle("rotate-180",abierto);if(b){b.classList.toggle("pb-menu-active",abierto);b.classList.toggle("shadow-sm",abierto);b.classList.toggle("pb-menu-item",!abierto);}if(abierto){document.querySelectorAll("a.pb-menu-active").forEach(function(a){if(!s.contains(a)){a.setAttribute("data-prev-active","1");a.classList.remove("pb-menu-active","shadow-sm");a.classList.add("pb-menu-item");}});}else{document.querySelectorAll("a[data-prev-active='1']").forEach(function(a){a.removeAttribute("data-prev-active");a.classList.remove("pb-menu-item");a.classList.add("pb-menu-active","shadow-sm");});}}</script>
                <?php endif; ?>
            <?php endif; ?>

            <?php if (tienePermisoMenu($menu_finanzas, $rol_usuario)): ?>
                <div class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider px-3 pt-4 pb-1">Finanzas y Equipo</div>
                <?php pintarMenu($menu_finanzas, $modulo, $rol_usuario); ?>
            <?php endif; ?>

            <?php if (in_array($rol_usuario, ['superadmin', 'admin', 'inventario'], true)): ?>
                <div class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider px-3 pt-4 pb-1">Análisis</div>
                <?php pintarMenu($menu_analisis, $modulo, $rol_usuario); ?>
                <a href="catalogo_pdf.php" target="_blank" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-semibold text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition">
                    <i class="fa-solid fa-file-pdf w-5 text-center text-pink-600"></i>
                    <span>Catálogo PDF</span>
                </a>
            <?php endif; ?>

        </nav>

    </aside>

    <div id="sidebar-overlay" onclick="toggleSidebar()" class="hidden fixed inset-0 bg-slate-900/50 z-30 lg:hidden"></div>

    <div class="flex-1 flex flex-col min-w-0">

        <header class="h-16 bg-white pb-header-bar flex items-center justify-between px-4 lg:px-6 sticky top-0 z-20">

            <div class="flex items-center gap-3">
                <button onclick="toggleSidebar()" class="lg:hidden pb-title text-xl" aria-label="Menú">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <h1 class="text-base lg:text-lg font-bold pb-title capitalize">
                    <?= htmlspecialchars(['inicio' => 'Panel de control', 'pedidos' => 'Pedidos', 'ventas' => 'Ventas', 'objetivos' => 'Objetivos de Venta', 'inventario' => 'Inventario', 'balance_inventario' => 'Balance Diario de Inventario', 'materiales' => 'Materiales', 'produccion' => 'Producción', 'cortes_fieltro' => 'Cortes y Fieltro', 'empapelado' => 'Empapelado', 'montaje_bases' => 'Montaje de Bases', 'pintura' => 'Pintura', 'clientes' => 'Clientes', 'pagos_clientes' => 'Ingresos', 'empleados' => 'Empleados', 'reportes' => 'Reportes', 'compras' => 'Compras', 'gastos_operativos' => 'Gastos Operativos', 'auditoria' => 'Auditoría', 'configuracion' => 'Configuración', 'distribuidores' => 'Distribuidores'][$modulo] ?? ucfirst($modulo)) ?>
                </h1>
            </div>

            <div class="flex items-center gap-3">
                <div class="text-right leading-tight hidden sm:block">
                    <div class="text-sm font-bold pb-title"><?= htmlspecialchars($nombre_usuario) ?></div>
                    <div class="text-[10px] pb-subtitle font-bold uppercase tracking-wider"><?= strtoupper($rol_usuario) ?></div>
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
