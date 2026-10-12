<?php
// blog/articulo.php — Handler dinámico de artículos
// URL: /blog/{slug}

require_once __DIR__ . '/../conexion.php';

function blog_slugify($texto) {
    $texto = strtolower(trim($texto));
    $r = ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','ü'=>'u','Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ú'=>'u','Ñ'=>'n'];
    $texto = str_replace(array_keys($r), array_values($r), $texto);
    $texto = preg_replace('/[^a-z0-9-]+/', '-', $texto);
    return trim(preg_replace('/-+/', '-', $texto), '-') ?: 'articulo';
}

function blog_esc($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

// ─── Obtener slug de URL o query ───
$slug = $_GET['slug'] ?? '';
if ($slug === '') {
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
    if (preg_match('#/blog/([a-z0-9-]+)/?$#i', $uri, $m)) {
        $slug = strtolower($m[1]);
    }
}
if ($slug === '') { header('Location: /blog'); exit; }

// ─── Cargar artículos ───
$posts_dir = __DIR__ . '/posts';
$articulos = [];
foreach (glob($posts_dir . '/*.php') as $file) {
    $post = require $file;
    if (is_array($post)) {
        if (empty($post['slug'])) $post['slug'] = blog_slugify($post['titulo']);
        $post['archivo'] = basename($file);
        $articulos[] = $post;
    }
}
usort($articulos, fn($a, $b) => strtotime($b['fecha'] ?? 'now') <=> strtotime($a['fecha'] ?? 'now'));

// ─── Buscar el artículo por slug ───
$articulo_actual = null;
foreach ($articulos as $a) {
    if ($a['slug'] === $slug) { $articulo_actual = $a; break; }
}

if (!$articulo_actual) {
    http_response_code(404);
    echo '<!DOCTYPE html><html><head><title>Artículo no encontrado</title></head><body style="font-family:sans-serif;text-align:center;padding:4rem;"><h1>Artículo no encontrado</h1><a href="/blog">Volver al blog</a></body></html>';
    exit;
}

// ─── Meta datos para SEO ───
$site_url = 'https://pinatasbolita.com';
$site_name = 'Piñatas Bolita';
$titulo_pagina = $articulo_actual['titulo'] . ' | Blog ' . $site_name;
$descripcion_meta = $articulo_actual['resumen'] ?? mb_substr(strip_tags($articulo_actual['contenido'] ?? ''), 0, 155);
$url_canonical = $site_url . '/blog/' . $articulo_actual['slug'];
$fecha_iso = date('c', strtotime($articulo_actual['fecha'] ?? 'now'));
$fecha_humana = date('d \d\e F \d\e Y', strtotime($articulo_actual['fecha'] ?? 'now'));

?><!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= blog_esc($titulo_pagina) ?></title>
    <meta name="description" content="<?= blog_esc($descripcion_meta) ?>">
    <link rel="canonical" href="<?= blog_esc($url_canonical) ?>">

    <meta property="og:type" content="article">
    <meta property="og:site_name" content="<?= blog_esc($site_name) ?>">
    <meta property="og:title" content="<?= blog_esc($articulo_actual['titulo']) ?>">
    <meta property="og:description" content="<?= blog_esc($descripcion_meta) ?>">
    <meta property="og:url" content="<?= blog_esc($url_canonical) ?>">
    <meta property="og:image" content="<?= blog_esc($articulo_actual['imagen'] ?? $site_url . '/Logo Bolita WEB.webp') ?>">
    <meta property="article:published_time" content="<?= blog_esc($fecha_iso) ?>">

    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/icon-192.png" type="image/png" sizes="192x192">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="stylesheet" href="/css/tailwind.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "BlogPosting",
        "headline": "<?= blog_esc($articulo_actual['titulo']) ?>",
        "description": "<?= blog_esc($descripcion_meta) ?>",
        "datePublished": "<?= blog_esc($fecha_iso) ?>",
        "author": { "@type": "Organization", "name": "<?= blog_esc($site_name) ?>" },
        "publisher": {
            "@type": "Organization",
            "name": "<?= blog_esc($site_name) ?>",
            "logo": { "@type": "ImageObject", "url": "<?= blog_esc($site_url) ?>/Logo Bolita WEB.webp" }
        },
        "mainEntityOfPage": { "@type": "WebPage", "@id": "<?= blog_esc($url_canonical) ?>" }
    }
    </script>

    <style>
        body { font-family: 'Poppins', sans-serif; }
        .prose-blog h2 { font-size: 1.5rem; font-weight: 800; margin: 2rem 0 1rem; color: #1e293b; }
        .prose-blog h3 { font-size: 1.25rem; font-weight: 700; margin: 1.5rem 0 0.75rem; color: #334155; }
        .prose-blog p { margin-bottom: 1.25rem; line-height: 1.75; color: #475569; }
        .prose-blog ul { list-style: disc; padding-left: 1.5rem; margin-bottom: 1.25rem; color: #475569; }
        .prose-blog li { margin-bottom: 0.5rem; line-height: 1.75; }
        .prose-blog strong { color: #D90D98; font-weight: 700; }
        .prose-blog a { color: #D90D98; text-decoration: underline; font-weight: 600; }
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

<main class="max-w-3xl mx-auto px-4 py-8 md:py-12">

    <nav class="text-xs text-slate-500 mb-6" aria-label="Breadcrumb">
        <ol class="flex items-center gap-2 flex-wrap">
            <li><a href="/" class="hover:text-[#D90D98]">Inicio</a></li>
            <li><i class="fa-solid fa-chevron-right text-[8px]"></i></li>
            <li><a href="/blog" class="hover:text-[#D90D98]">Blog</a></li>
        </ol>
    </nav>

    <article>
        <header class="mb-8">
            <div class="text-xs text-slate-500 font-bold uppercase tracking-wider mb-3">
                <i class="fa-regular fa-calendar mr-1"></i>
                <?= blog_esc($fecha_humana) ?>
            </div>
            <h1 class="text-3xl md:text-4xl font-black text-slate-900 leading-tight mb-4">
                <?= blog_esc($articulo_actual['titulo']) ?>
            </h1>
            <?php if (!empty($articulo_actual['resumen'])): ?>
            <p class="text-lg text-slate-600 leading-relaxed">
                <?= blog_esc($articulo_actual['resumen']) ?>
            </p>
            <?php endif; ?>
        </header>

        <div class="prose-blog">
            <?= $articulo_actual['contenido'] ?>
        </div>
    </article>

    <div class="mt-12 pt-8 border-t border-slate-200">
        <h3 class="text-xl font-black text-slate-900 mb-4">¿Te gustó este artículo?</h3>
        <p class="text-slate-600 mb-6">Cotiza tu piñata personalizada o explora nuestro catálogo completo.</p>
        <div class="flex flex-wrap gap-3">
            <a href="/catalogo" class="px-6 py-3 bg-[#D90D98] hover:bg-pink-700 text-white font-black text-sm rounded-xl transition">
                <i class="fa-solid fa-box-open mr-1"></i> Ver catálogo
            </a>
            <a href="https://wa.me/525551017159?text=<?= urlencode('Hola, leí el artículo sobre ' . $articulo_actual['titulo']) ?>"
               target="_blank" rel="noopener"
               class="px-6 py-3 text-white font-black text-sm rounded-xl transition"
               style="background-color: #25D366;">
                <i class="fa-brands fa-whatsapp mr-1"></i> Cotizar por WhatsApp
            </a>
        </div>
    </div>

    <?php if (count($articulos) > 1): ?>
    <section class="mt-16">
        <h3 class="text-xl font-black text-slate-900 mb-6">Otros artículos</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <?php foreach ($articulos as $a): if ($a['slug'] === $articulo_actual['slug']) continue; ?>
            <a href="/blog/<?= blog_esc($a['slug']) ?>" class="block p-5 bg-white rounded-2xl border border-slate-200 hover:border-[#D90D98] hover:shadow-lg transition">
                <div class="text-[10px] text-slate-400 font-bold uppercase tracking-wider mb-2">
                    <?= blog_esc(date('d/m/Y', strtotime($a['fecha'] ?? 'now'))) ?>
                </div>
                <h4 class="font-bold text-slate-900 mb-1"><?= blog_esc($a['titulo']) ?></h4>
                <p class="text-xs text-slate-500 line-clamp-2"><?= blog_esc(mb_substr($a['resumen'] ?? '', 0, 100)) ?>...</p>
            </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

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
