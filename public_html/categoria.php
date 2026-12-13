<?php
// categoria.php — Página de categoría (SEO-friendly)
// URL: /categoria/{slug}

require_once __DIR__ . '/conexion.php';

function c2_slugify($texto) {
    $texto = strtolower(trim($texto));
    $r = ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','ü'=>'u','Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ú'=>'u','Ñ'=>'n','Ü'=>'u'];
    $texto = str_replace(array_keys($r), array_values($r), $texto);
    $texto = preg_replace('/[^a-z0-9-]+/', '-', $texto);
    return trim(preg_replace('/-+/', '-', $texto), '-') ?: 'producto';
}

function c2_esc($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

$slug = $_GET['slug'] ?? '';
if ($slug === '') {
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
    if (preg_match('#/categoria/([a-z0-9-]+)/?$#i', $uri, $m)) $slug = strtolower($m[1]);
}
if ($slug === '') { header('Location: /catalogo'); exit; }

$cats = [];
$r = $conexion->query("SELECT id, slug, nombre_categoria FROM categorias WHERE deleted_at IS NULL ORDER BY nombre_categoria");
while ($row = $r->fetch_assoc()) $cats[] = $row;

$cat_actual = null;
foreach ($cats as $c) if ($c['slug'] === $slug) $cat_actual = $c;

if (!$cat_actual) {
    http_response_code(404);
    echo '<!DOCTYPE html><html><head><title>Categoria no encontrada</title></head><body style="font-family:sans-serif;text-align:center;padding:4rem;"><h1>Categoria no encontrada</h1><a href="/catalogo">Ver catalogo</a></body></html>';
    exit;
}

$stmt = $conexion->prepare("SELECT DISTINCT p.id, p.nombre, p.`desc`, p.img, p.bajo_pedido FROM productos p INNER JOIN producto_categoria pc ON pc.producto_id = p.id WHERE pc.categoria_id = ? AND p.visible = 1 AND p.deleted_at IS NULL ORDER BY p.nombre ASC");
$stmt->bind_param('i', $cat_actual['id']);
$stmt->execute();
$res = $stmt->get_result();
$productos = [];
while ($row = $res->fetch_assoc()) { $row['slug'] = c2_slugify($row['nombre']); $productos[] = $row; }
$stmt->close();

$site_url = 'https://pinatasbolita.com';
$site_name = 'Piñatas Bolita';
$titulo_pagina = $cat_actual['nombre_categoria'] . ' — Piñatas Artesanales | ' . $site_name;
$descripcion_meta = 'Piñatas artesanales de ' . $cat_actual['nombre_categoria'] . '. ' . count($productos) . ' diseños. Hechas a mano en México.';
$url_canonical = $site_url . '/categoria/' . $cat_actual['slug'];
?><!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= c2_esc($titulo_pagina) ?></title>
    <meta name="description" content="<?= c2_esc($descripcion_meta) ?>">
    <link rel="canonical" href="<?= c2_esc($url_canonical) ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= c2_esc($site_name) ?>">
    <meta property="og:title" content="<?= c2_esc($titulo_pagina) ?>">
    <meta property="og:description" content="<?= c2_esc($descripcion_meta) ?>">
    <meta property="og:url" content="<?= c2_esc($url_canonical) ?>">
    <meta property="og:image" content="<?= c2_esc($site_url) ?>/Logo%20Bolita%20WEB.webp">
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
            <a href="/catalogo" class="text-slate-600 hover:text-[#D90D98] transition">Catálogo</a>
            <a href="/#contacto" class="text-slate-600 hover:text-[#D90D98] transition hidden sm:inline">Contacto</a>
            <a href="https://wa.me/525551017159" target="_blank" rel="noopener"
               class="px-4 py-2 bg-[#D90D98] hover:bg-pink-700 text-white rounded-xl transition">
                <i class="fa-brands fa-whatsapp mr-1"></i> WhatsApp
            </a>
        </nav>
    </div>
</header>

<main class="max-w-7xl mx-auto px-4 py-8">

    <nav class="text-xs text-slate-500 mb-4" aria-label="Breadcrumb">
        <ol class="flex items-center gap-2 flex-wrap">
            <li><a href="/" class="hover:text-[#D90D98]">Inicio</a></li>
            <li><i class="fa-solid fa-chevron-right text-[8px]"></i></li>
            <li><a href="/catalogo" class="hover:text-[#D90D98]">Catálogo</a></li>
            <li><i class="fa-solid fa-chevron-right text-[8px]"></i></li>
            <li class="font-bold text-slate-700"><?= c2_esc($cat_actual['nombre_categoria']) ?></li>
        </ol>
    </nav>

    <div class="mb-8">
        <h1 class="text-3xl md:text-4xl font-black text-slate-900 mb-2">
            <?= c2_esc($cat_actual['nombre_categoria']) ?>
        </h1>
        <p class="text-slate-600">
            <?= count($productos) ?> diseño<?= count($productos) === 1 ? '' : 's' ?> · Hechas a mano en México · Mayoreo y menudeo
        </p>
    </div>

    <div class="mb-8 flex flex-wrap gap-2">
        <a href="/catalogo" class="px-4 py-2 rounded-xl text-xs font-bold transition bg-white border border-slate-200 text-slate-600 hover:border-[#D90D98] hover:text-[#D90D98]">Ver todos</a>
        <?php foreach ($cats as $c): ?>
        <a href="/categoria/<?= c2_esc($c['slug']) ?>" class="px-4 py-2 rounded-xl text-xs font-bold transition <?= $c['slug'] === $cat_actual['slug'] ? 'bg-[#D90D98] text-white shadow-sm' : 'bg-white border border-slate-200 text-slate-600 hover:border-[#D90D98] hover:text-[#D90D98]' ?>"><?= c2_esc($c['nombre_categoria']) ?></a>
        <?php endforeach; ?>
    </div>

    <?php if (empty($productos)): ?>
        <div class="text-center py-16 bg-white rounded-3xl border border-slate-200">
            <i class="fa-solid fa-box-open text-4xl text-slate-300 mb-3"></i>
            <p class="text-slate-500">No hay productos en esta categoría.</p>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4 md:gap-6">
            <?php foreach ($productos as $p): ?>
            <a href="/pinata/<?= c2_esc($p['slug']) ?>" class="group bg-white rounded-2xl border border-slate-100 overflow-hidden shadow-sm hover:shadow-xl transition-all duration-300 flex flex-col">
                <div class="aspect-square bg-slate-100 overflow-hidden">
                    <img src="<?= c2_esc($p['img']) ?>" alt="Piñata de <?= c2_esc($p['nombre']) ?>" class="w-full h-full object-cover group-hover:scale-105 transition duration-500" loading="lazy" width="400" height="400">
                </div>
                <div class="p-3 md:p-4 flex-1 flex flex-col justify-between gap-2">
                    <div>
                        <h2 class="font-bold text-slate-900 group-hover:text-[#D90D98] transition text-sm leading-tight"><?= c2_esc($p['nombre']) ?></h2>
                        <?php if (!empty($p['desc'])): ?>
                        <p class="text-[11px] text-slate-500 mt-1 line-clamp-2"><?= c2_esc(mb_substr($p['desc'], 0, 80)) ?>...</p>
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

    <div class="mt-12 bg-gradient-to-br from-pink-50 to-white rounded-3xl border border-pink-100 p-8 text-center">
        <h2 class="text-2xl font-black text-slate-900 mb-2">¿Buscas algo especial?</h2>
        <p class="text-slate-600 mb-6">Hacemos piñatas personalizadas de cualquier personaje.</p>
        <a href="https://wa.me/525551017159?text=<?= urlencode('Hola, quiero cotizar una piñata personalizada') ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-2 px-8 py-3.5 text-white font-black text-sm rounded-xl transition shadow-md" style="background-color: #25D366;">
            <i class="fa-brands fa-whatsapp text-lg"></i> Cotizar por WhatsApp
        </a>
    </div>

</main>

<footer class="bg-slate-900 text-slate-300 py-10 mt-12">
    <div class="max-w-7xl mx-auto px-4 text-center text-xs text-slate-500">
        &copy; <?= date('Y') ?> Piñatas Bolita — <a href="/catalogo" class="hover:text-white">Catálogo</a> · <a href="/" class="hover:text-white">Inicio</a>
    </div>
</footer>

<?php $conexion->close(); ?>
</body>
</html>
