<?php
// catalogo.php — Catálogo completo HTML servido (SEO-friendly)
// URL: /catalogo (via .htaccess rewrite)
// Server-side rendering: Google lo indexa perfecto

require_once __DIR__ . '/conexion.php';

function cat_slugify($texto) {
    $texto = strtolower(trim($texto));
    $reemplazos = [
        'á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','ü'=>'u',
        'Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ú'=>'u','Ñ'=>'n','Ü'=>'u',
        'à'=>'a','è'=>'e','ì'=>'i','ò'=>'o','ù'=>'u',
    ];
    $texto = str_replace(array_keys($reemplazos), array_values($reemplazos), $texto);
    $texto = preg_replace('/[^a-z0-9-]+/', '-', $texto);
    $texto = preg_replace('/-+/', '-', $texto);
    return trim($texto, '-') ?: 'producto';
}

function cat_esc($s) {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

// ─── Filtro por categoría (opcional vía query string) ───
$cat_filtro = trim($_GET['cat'] ?? '');

// ─── Cargar categorías ───
$cats = [];
$r = $conexion->query("SELECT id, slug, nombre_categoria FROM categorias WHERE deleted_at IS NULL ORDER BY nombre_categoria");
while ($row = $r->fetch_assoc()) $cats[] = $row;

// ─── Cargar productos (con categorías) ───
$sql = "
    SELECT DISTINCT p.id, p.nombre, p.`desc`, p.img, p.bajo_pedido
    FROM productos p
    LEFT JOIN producto_categoria pc ON pc.producto_id = p.id
    LEFT JOIN categorias c ON c.id = pc.categoria_id
    WHERE p.visible = 1 AND p.deleted_at IS NULL
";
$params = [];
$types = '';
if ($cat_filtro !== '') {
    $sql .= " AND c.slug = ?";
    $params[] = $cat_filtro;
    $types .= 's';
}
$sql .= " ORDER BY p.nombre ASC";

$productos = [];
if (!empty($params)) {
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
} else {
    $res = $conexion->query($sql);
}
while ($row = $res->fetch_assoc()) {
    $row['slug'] = cat_slugify($row['nombre']);
    $productos[] = $row;
}

$site_url = 'https://pinatasbolita.com';
$site_name = 'Piñatas Bolita';
$titulo_pagina = 'Catálogo de Piñatas Artesanales — ' . count($productos) . ' diseños | ' . $site_name;
$descripcion_meta = 'Explora nuestro catálogo completo de piñatas artesanales hechas a mano en México. ' . count($productos) . ' diseños disponibles. Mayoreo y menudeo.';
$url_canonical = $site_url . '/catalogo' . ($cat_filtro ? '?cat=' . urlencode($cat_filtro) : '');
?><!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= cat_esc($titulo_pagina) ?></title>
    <meta name="description" content="<?= cat_esc($descripcion_meta) ?>">
    <link rel="canonical" href="<?= cat_esc($url_canonical) ?>">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= cat_esc($site_name) ?>">
    <meta property="og:title" content="<?= cat_esc($titulo_pagina) ?>">
    <meta property="og:description" content="<?= cat_esc($descripcion_meta) ?>">
    <meta property="og:image" content="<?= cat_esc($site_url) ?>/Logo%20Bolita%20WEB.webp">
    <meta property="og:url" content="<?= cat_esc($url_canonical) ?>">
    <meta property="og:locale" content="es_MX">

    <link rel="stylesheet" href="/css/tailwind.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        body { font-family: 'Inter', sans-serif; }
        .gradient-text { background: linear-gradient(to right, #D90D98, #9333ea, #f59e0b); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; }
    </style>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/icon-192.png" type="image/png" sizes="192x192">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
</head>
<body class="bg-slate-50 text-slate-800">

<header class="bg-white border-b border-slate-200 sticky top-0 z-30">
    <div class="max-w-7xl mx-auto px-4 py-3 flex items-center justify-between gap-4">
        <a href="/" class="flex items-center gap-2">
            <img src="/Logo%20Bolita%20WEB.webp" alt="Piñatas Bolita" style="height: 40px; width: auto;">
        </a>
        <nav class="flex items-center gap-4 text-sm font-bold">
            <a href="/#catalogo" class="text-slate-600 hover:text-[#D90D98] transition">Inicio</a>
            <a href="/#contacto" class="text-slate-600 hover:text-[#D90D98] transition hidden sm:inline">Contacto</a>
            <a href="https://wa.me/525551017159?text=<?= urlencode('Hola, me interesa conocer el catálogo') ?>" target="_blank" rel="noopener"
               class="px-4 py-2 bg-[#D90D98] hover:bg-pink-700 text-white rounded-xl transition">
                <i class="fa-brands fa-whatsapp mr-1"></i> WhatsApp
            </a>
        </nav>
    </div>
</header>

<main class="max-w-7xl mx-auto px-4 py-8">

    <!-- Breadcrumb + Título -->
    <nav class="text-xs text-slate-500 mb-4" aria-label="Breadcrumb">
        <ol class="flex items-center gap-2 flex-wrap">
            <li><a href="/" class="hover:text-[#D90D98]">Inicio</a></li>
            <li><i class="fa-solid fa-chevron-right text-[8px]"></i></li>
            <li class="font-bold text-slate-700">Catálogo</li>
            <?php if ($cat_filtro): ?>
                <?php
                $cat_actual = null;
                foreach ($cats as $c) if ($c['slug'] === $cat_filtro) $cat_actual = $c;
                ?>
                <?php if ($cat_actual): ?>
                <li><i class="fa-solid fa-chevron-right text-[8px]"></i></li>
                <li class="font-bold text-slate-700"><?= cat_esc($cat_actual['nombre_categoria']) ?></li>
                <?php endif; ?>
            <?php endif; ?>
        </ol>
    </nav>

    <div class="mb-8">
        <h1 class="text-3xl md:text-4xl font-black text-slate-900 mb-2">
            Catálogo de <span class="gradient-text">Piñatas Artesanales</span>
        </h1>
        <p class="text-slate-600">
            <?= count($productos) ?> diseños únicos · Hechas a mano en México · Mayoreo y menudeo
        </p>
    </div>

    <!-- Filtros por categoría -->
    <div class="mb-8 flex flex-wrap gap-2">
        <a href="/catalogo"
           class="px-4 py-2 rounded-xl text-xs font-bold transition <?= $cat_filtro === '' ? 'bg-[#D90D98] text-white shadow-sm' : 'bg-white border border-slate-200 text-slate-600 hover:border-[#D90D98] hover:text-[#D90D98]' ?>">
            Todos (<?= count($productos) + ($cat_filtro ? 1 : 0) ?>)
        </a>
        <?php foreach ($cats as $c): ?>
        <a href="/categoria/<?= cat_esc($c['slug']) ?>"
           class="px-4 py-2 rounded-xl text-xs font-bold transition <?= $cat_filtro === $c['slug'] ? 'bg-[#D90D98] text-white shadow-sm' : 'bg-white border border-slate-200 text-slate-600 hover:border-[#D90D98] hover:text-[#D90D98]' ?>">
            <?= cat_esc($c['nombre_categoria']) ?>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- Grid de productos -->
    <?php if (empty($productos)): ?>
        <div class="text-center py-16 bg-white rounded-3xl border border-slate-200">
            <i class="fa-solid fa-box-open text-4xl text-slate-300 mb-3"></i>
            <p class="text-slate-500">No hay productos en esta categoría todavía.</p>
            <a href="/catalogo" class="inline-block mt-4 px-4 py-2 bg-[#D90D98] text-white font-bold text-sm rounded-xl">
                Ver todo el catálogo
            </a>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4 md:gap-6">
            <?php foreach ($productos as $p): ?>
            <a href="/pinata/<?= cat_esc($p['slug']) ?>"
               class="group bg-white rounded-2xl border border-slate-100 overflow-hidden shadow-sm hover:shadow-xl transition-all duration-300 flex flex-col">
                <div class="aspect-square bg-slate-100 overflow-hidden">
                    <img src="<?= cat_esc($p['img']) ?>"
                         alt="Piñata de <?= cat_esc($p['nombre']) ?> — Hecha a mano"
                         class="w-full h-full object-cover group-hover:scale-105 transition duration-500"
                         loading="lazy" width="400" height="400">
                </div>
                <div class="p-3 md:p-4 flex-1 flex flex-col justify-between gap-2">
                    <div>
                        <h2 class="font-bold text-slate-900 group-hover:text-[#D90D98] transition text-sm leading-tight">
                            <?= cat_esc($p['nombre']) ?>
                        </h2>
                        <?php if (!empty($p['desc'])): ?>
                        <p class="text-[11px] text-slate-500 mt-1 line-clamp-2">
                            <?= cat_esc(mb_substr($p['desc'], 0, 80)) ?>...
                        </p>
                        <?php endif; ?>
                    </div>
                    <div class="text-[10px] font-bold text-[#D90D98] uppercase tracking-wider flex items-center gap-1">
                        Ver detalles <i class="fa-solid fa-arrow-right text-[8px]"></i>
                    </div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- CTA WhatsApp -->
    <div class="mt-12 bg-gradient-to-br from-pink-50 to-white rounded-3xl border border-pink-100 p-8 text-center">
        <h2 class="text-2xl font-black text-slate-900 mb-2">¿No encuentras lo que buscas?</h2>
        <p class="text-slate-600 mb-6">Podemos hacer piñatas personalizadas de cualquier personaje. Cotiza sin compromiso.</p>
        <a href="https://wa.me/525551017159?text=<?= urlencode('Hola, quiero cotizar una piñata personalizada') ?>"
           target="_blank" rel="noopener"
           class="inline-flex items-center gap-2 px-8 py-3.5 text-white font-black text-sm rounded-xl transition shadow-md"
           style="background-color: #25D366;">
            <i class="fa-brands fa-whatsapp text-lg"></i>
            Cotizar por WhatsApp
        </a>
    </div>

</main>

<footer class="bg-slate-900 text-slate-300 py-10 mt-12">
    <div class="max-w-7xl mx-auto px-4 grid grid-cols-1 md:grid-cols-3 gap-8 text-sm">
        <div>
            <img src="/Logo%20Bolita%20WEB.webp" alt="Piñatas Bolita" style="height: 50px; width: auto;" class="mb-3 brightness-0 invert opacity-80">
            <p class="text-xs text-slate-400">Piñatas artesanales hechas a mano en México. Mayoreo y menudeo.</p>
        </div>
        <div>
            <h3 class="font-black text-white mb-3 text-xs uppercase tracking-wider">Navegación</h3>
            <ul class="space-y-2 text-xs">
                <li><a href="/" class="hover:text-white transition">Inicio</a></li>
                <li><a href="/catalogo" class="hover:text-white transition">Catálogo completo</a></li>
                <?php foreach ($cats as $c): ?>
                <li><a href="/categoria/<?= cat_esc($c['slug']) ?>" class="hover:text-white transition"><?= cat_esc($c['nombre_categoria']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div>
            <h3 class="font-black text-white mb-3 text-xs uppercase tracking-wider">Contacto</h3>
            <ul class="space-y-2 text-xs">
                <li><i class="fa-brands fa-whatsapp mr-1 text-green-400"></i> 55 5101 7159</li>
                <li><i class="fa-solid fa-envelope mr-1 text-pink-400"></i> contacto@pinatasbolita.com</li>
                <li><i class="fa-solid fa-location-dot mr-1 text-amber-400"></i> Cuautitlán Izcalli, Edomex</li>
            </ul>
        </div>
    </div>
    <div class="max-w-7xl mx-auto px-4 mt-8 pt-6 border-t border-slate-800 text-center text-xs text-slate-400 space-y-1.5">
        <p>&copy; <?= date("Y") ?> Piñatas Bolita — Todos los derechos reservados.</p>
        <p>Página web desarrollada por <span class="font-bold text-slate-300">Comerbol</span>, para mayor información escriba a <a href="mailto:contacto@comerbol.com" class="font-bold text-pink-400 hover:underline">contacto@comerbol.com</a></p>
    </div>
</footer>

<?php $conexion->close(); ?>
</body>
</html>
