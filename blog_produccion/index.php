<?php
// blog/index.php — Lista de artículos
// URL: /blog

require_once __DIR__ . '/../conexion.php';

function blog_slugify($texto) {
    $texto = strtolower(trim($texto));
    $r = ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','ü'=>'u','Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ú'=>'u','Ñ'=>'n'];
    $texto = str_replace(array_keys($r), array_values($r), $texto);
    $texto = preg_replace('/[^a-z0-9-]+/', '-', $texto);
    return trim(preg_replace('/-+/', '-', $texto), '-') ?: 'articulo';
}

function blog_esc($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

// ─── Cargar todos los artículos ───
$posts_dir = __DIR__ . '/posts';
$articulos = [];
foreach (glob($posts_dir . '/*.php') as $file) {
    $post = require $file;
    if (is_array($post)) {
        if (empty($post['slug'])) $post['slug'] = blog_slugify($post['titulo']);
        $articulos[] = $post;
    }
}
usort($articulos, fn($a, $b) => strtotime($b['fecha'] ?? 'now') <=> strtotime($a['fecha'] ?? 'now'));

$site_url = 'https://pinatasbolita.com';
$site_name = 'Piñatas Bolita';
$titulo_pagina = 'Blog — Consejos, tradiciones y cultura de las piñatas | ' . $site_name;
$descripcion_meta = 'Artículos sobre piñatas mexicanas: cómo elegir la ideal para tu fiesta, tipos tradicionales, historia y más.';
$url_canonical = $site_url . '/blog';

?><!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= blog_esc($titulo_pagina) ?></title>
    <meta name="description" content="<?= blog_esc($descripcion_meta) ?>">
    <link rel="canonical" href="<?= blog_esc($url_canonical) ?>">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= blog_esc($site_name) ?>">
    <meta property="og:title" content="<?= blog_esc($titulo_pagina) ?>">
    <meta property="og:description" content="<?= blog_esc($descripcion_meta) ?>">
    <meta property="og:url" content="<?= blog_esc($url_canonical) ?>">
    <meta property="og:image" content="<?= blog_esc($site_url) ?>/Logo%20Bolita%20WEB.webp">

    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/icon-192.png" type="image/png" sizes="192x192">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="stylesheet" href="/css/tailwind.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        body { font-family: 'Poppins', sans-serif; }
        .gradient-text { background: linear-gradient(to right, #D90D98, #9333ea, #f59e0b); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800">

<header class="bg-white border-b border-slate-200 sticky top-0 z-30">
    <div class="max-w-7xl mx-auto px-4 py-3 flex items-center justify-between gap-4">
        <a href="/" class="flex items-center gap-2">
            <img src="/Logo%20Bolita%20WEB.webp" alt="Piñatas Bolita" style="height: 40px; width: auto;">
        </a>
        <nav class="flex items-center gap-4 text-sm font-bold">
            <a href="/catalogo" class="text-slate-600 hover:text-[#D90D98] transition">Catálogo</a>
            <a href="/blog" class="text-[#D90D98] transition">Blog</a>
            <a href="https://wa.me/525551017159" target="_blank" rel="noopener"
               class="px-4 py-2 bg-[#D90D98] hover:bg-pink-700 text-white rounded-xl transition">
                <i class="fa-brands fa-whatsapp mr-1"></i> WhatsApp
            </a>
        </nav>
    </div>
</header>

<main class="max-w-5xl mx-auto px-4 py-10 md:py-16">

    <nav class="text-xs text-slate-500 mb-4" aria-label="Breadcrumb">
        <ol class="flex items-center gap-2">
            <li><a href="/" class="hover:text-[#D90D98]">Inicio</a></li>
            <li><i class="fa-solid fa-chevron-right text-[8px]"></i></li>
            <li class="font-bold text-slate-700">Blog</li>
        </ol>
    </nav>

    <div class="mb-10">
        <h1 class="text-3xl md:text-5xl font-black text-slate-900 mb-3">
            <span class="gradient-text">Blog Piñatas Bolita</span>
        </h1>
        <p class="text-lg text-slate-600 max-w-2xl">
            Consejos, tradiciones mexicanas y todo sobre el arte de las piñatas artesanales.
        </p>
    </div>

    <?php if (empty($articulos)): ?>
        <div class="text-center py-16 bg-white rounded-3xl border border-slate-200">
            <i class="fa-solid fa-newspaper text-4xl text-slate-300 mb-3"></i>
            <p class="text-slate-500">Próximamente publicaremos artículos aquí.</p>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <?php foreach ($articulos as $a): ?>
            <a href="/blog/<?= blog_esc($a['slug']) ?>" class="group bg-white rounded-3xl border border-slate-200 overflow-hidden hover:shadow-2xl hover:border-[#D90D98] transition flex flex-col">
                <?php if (!empty($a['imagen'])): ?>
                <div class="aspect-[16/9] bg-slate-100 overflow-hidden">
                    <img src="<?= blog_esc($a['imagen']) ?>" alt="<?= blog_esc($a['titulo']) ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition duration-500">
                </div>
                <?php endif; ?>
                <div class="p-6 flex-1 flex flex-col justify-between">
                    <div>
                        <div class="text-[10px] text-slate-400 font-bold uppercase tracking-wider mb-3">
                            <i class="fa-regular fa-calendar mr-1"></i>
                            <?= blog_esc(date('d M Y', strtotime($a['fecha'] ?? 'now'))) ?>
                        </div>
                        <h2 class="text-xl font-black text-slate-900 group-hover:text-[#D90D98] transition mb-3 leading-tight">
                            <?= blog_esc($a['titulo']) ?>
                        </h2>
                        <p class="text-sm text-slate-500 leading-relaxed line-clamp-3">
                            <?= blog_esc($a['resumen'] ?? mb_substr(strip_tags($a['contenido'] ?? ''), 0, 150)) ?>...
                        </p>
                    </div>
                    <div class="mt-5 text-xs font-black text-[#D90D98] uppercase tracking-wider flex items-center gap-2">
                        Leer artículo <i class="fa-solid fa-arrow-right transition group-hover:translate-x-1"></i>
                    </div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="mt-16 bg-gradient-to-br from-pink-50 to-white rounded-3xl border border-pink-100 p-8 text-center">
        <h2 class="text-2xl font-black text-slate-900 mb-2">¿Listo para tu próxima fiesta?</h2>
        <p class="text-slate-600 mb-6">Cotiza tu piñata personalizada o explora nuestro catálogo completo.</p>
        <div class="flex flex-wrap gap-3 justify-center">
            <a href="/catalogo" class="px-6 py-3 bg-[#D90D98] hover:bg-pink-700 text-white font-black text-sm rounded-xl transition">
                <i class="fa-solid fa-box-open mr-1"></i> Ver catálogo
            </a>
            <a href="https://wa.me/525551017159" target="_blank" rel="noopener"
               class="px-6 py-3 text-white font-black text-sm rounded-xl transition"
               style="background-color: #25D366;">
                <i class="fa-brands fa-whatsapp mr-1"></i> WhatsApp
            </a>
        </div>
    </div>

</main>

<footer class="bg-slate-900 text-slate-300 py-8 mt-12 text-center text-xs">
    <div class="max-w-7xl mx-auto px-4">
        <p>&copy; <?= date('Y') ?> Piñatas Bolita — Hechas a mano en México</p>
        <p class="mt-2">
            <a href="/" class="hover:text-white">Inicio</a> ·
            <a href="/catalogo" class="hover:text-white">Catálogo</a> ·
            <a href="/blog" class="hover:text-white">Blog</a>
        </p>
    </div>
</footer>

<?php $conexion->close(); ?>
</body>
</html>
