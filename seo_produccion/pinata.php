<?php
// pinata.php — Página individual de producto (SEO-friendly)
// URL: /pinata/{slug} (via .htaccess rewrite)

require_once __DIR__ . '/conexion.php';

// ─── Helpers ───────────────────────────────────────
function pb_slugify($texto) {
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

function pb_esc($s) {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

// ─── Obtener slug de la URL ───────────────────────
$slug = $_GET['slug'] ?? '';
if ($slug === '') {
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
    if (preg_match('#/pinata/([a-z0-9-]+)/?$#i', $uri, $m)) {
        $slug = strtolower($m[1]);
    }
}

if ($slug === '') {
    header('Location: /#catalogo');
    exit;
}

// ─── Buscar producto por slug ─────────────────────
$producto = null;
$todos = [];
$r = $conexion->query("SELECT id, nombre, `desc`, img, bajo_pedido FROM productos WHERE visible = 1 AND deleted_at IS NULL");
while ($row = $r->fetch_assoc()) {
    $row['slug'] = pb_slugify($row['nombre']);
    $todos[] = $row;
    if ($row['slug'] === $slug && $producto === null) {
        $producto = $row;
    }
}

if (!$producto) {
    http_response_code(404);
    $titulo_pagina = 'Producto no encontrado';
    $descripcion_meta = 'Este producto no existe o fue retirado.';
    include __DIR__ . '/pinata_404.php';
    exit;
}

// ─── Categorías del producto ──────────────────────
$stmt = $conexion->prepare("
    SELECT c.id, c.slug, c.nombre_categoria
    FROM producto_categoria pc
    INNER JOIN categorias c ON c.id = pc.categoria_id
    WHERE pc.producto_id = ? AND c.deleted_at IS NULL
");
$stmt->bind_param('i', $producto['id']);
$stmt->execute();
$res = $stmt->get_result();
$cats_producto = [];
$cat_ids = [];
while ($row = $res->fetch_assoc()) {
    $cats_producto[] = $row;
    $cat_ids[] = $row['id'];
}
$stmt->close();

// ─── Productos relacionados (misma categoría, distintos) ───
$relacionados = [];
if (!empty($cat_ids)) {
    $placeholders = implode(',', array_fill(0, count($cat_ids), '?'));
    $sql = "
        SELECT DISTINCT p.id, p.nombre, p.`desc`, p.img
        FROM productos p
        INNER JOIN producto_categoria pc ON pc.producto_id = p.id
        WHERE pc.categoria_id IN ($placeholders)
          AND p.id != ?
          AND p.visible = 1
          AND p.deleted_at IS NULL
        LIMIT 8
    ";
    $stmt = $conexion->prepare($sql);
    $types = str_repeat('i', count($cat_ids)) . 'i';
    $params = array_merge($cat_ids, [$producto['id']]);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $row['slug'] = pb_slugify($row['nombre']);
        $relacionados[] = $row;
    }
    $stmt->close();
}

// ─── Meta datos para SEO ──────────────────────────
$site_url = 'https://pinatasbolita.com';  // Cambiar a producción después
$site_name = 'Piñatas Bolita';

$titulo_pagina = 'Piñata de ' . $producto['nombre'] . ' — Hecha a mano | ' . $site_name;
$descripcion_meta = !empty($producto['desc'])
    ? mb_substr($producto['desc'], 0, 155)
    : 'Piñata artesanal de ' . $producto['nombre'] . ' hecha a mano en México. Mayoreo y menudeo.';
$url_canonical = $site_url . '/pinata/' . $producto['slug'];
$imagen_og = $producto['img'];
$whatsapp = '525551017159';
$mensaje_wa = 'Hola, me interesa la piñata de ' . $producto['nombre'];
$link_wa = 'https://wa.me/' . $whatsapp . '?text=' . urlencode($mensaje_wa);

?><!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= pb_esc($titulo_pagina) ?></title>
    <meta name="description" content="<?= pb_esc($descripcion_meta) ?>">
    <link rel="canonical" href="<?= pb_esc($url_canonical) ?>">

    <!-- Open Graph (WhatsApp, Facebook, etc.) -->
    <meta property="og:type" content="product">
    <meta property="og:site_name" content="<?= pb_esc($site_name) ?>">
    <meta property="og:title" content="<?= pb_esc($titulo_pagina) ?>">
    <meta property="og:description" content="<?= pb_esc($descripcion_meta) ?>">
    <meta property="og:image" content="<?= pb_esc($imagen_og) ?>">
    <meta property="og:url" content="<?= pb_esc($url_canonical) ?>">
    <meta property="og:locale" content="es_MX">

    <!-- Twitter Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= pb_esc($titulo_pagina) ?>">
    <meta name="twitter:description" content="<?= pb_esc($descripcion_meta) ?>">
    <meta name="twitter:image" content="<?= pb_esc($imagen_og) ?>">

    <link rel="stylesheet" href="/css/tailwind.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- Schema.org Product -->
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "Product",
        "name": "Piñata de <?= pb_esc($producto['nombre']) ?>",
        "image": "<?= pb_esc($imagen_og) ?>",
        "description": "<?= pb_esc($descripcion_meta) ?>",
        "brand": { "@type": "Brand", "name": "<?= pb_esc($site_name) ?>" },
        "category": <?= json_encode(array_column($cats_producto, 'nombre_categoria')) ?>,
        "offers": {
            "@type": "Offer",
            "url": "<?= pb_esc($url_canonical) ?>",
            "availability": "https://schema.org/InStock",
            "priceCurrency": "MXN",
            "seller": { "@type": "Organization", "name": "<?= pb_esc($site_name) ?>" }
        }
    }
    </script>

    <style>
        body { font-family: 'Inter', sans-serif; }
        .gradient-text { background: linear-gradient(to right, #D90D98, #9333ea, #f59e0b); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; }
    </style>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/icon-192.png" type="image/png" sizes="192x192">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
</head>
<body class="bg-slate-50 text-slate-800">

<!-- Header simple -->
<header class="bg-white border-b border-slate-200 sticky top-0 z-30">
    <div class="max-w-7xl mx-auto px-4 py-3 flex items-center justify-between gap-4">
        <a href="/" class="flex items-center gap-2">
            <img src="/Logo%20Bolita%20WEB.webp" alt="Piñatas Bolita" style="height: 40px; width: auto;">
        </a>
        <nav class="flex items-center gap-4 text-sm font-bold">
            <a href="/#catalogo" class="text-slate-600 hover:text-[#D90D98] transition">Catálogo</a>
            <a href="/#contacto" class="text-slate-600 hover:text-[#D90D98] transition hidden sm:inline">Contacto</a>
            <a href="<?= pb_esc($link_wa) ?>" target="_blank" rel="noopener"
               class="px-4 py-2 bg-[#D90D98] hover:bg-pink-700 text-white rounded-xl transition">
                <i class="fa-brands fa-whatsapp mr-1"></i> WhatsApp
            </a>
        </nav>
    </div>
</header>

<!-- Breadcrumb -->
<nav class="max-w-7xl mx-auto px-4 py-4 text-xs text-slate-500" aria-label="Breadcrumb">
    <ol class="flex items-center gap-2 flex-wrap">
        <li><a href="/" class="hover:text-[#D90D98]">Inicio</a></li>
        <li><i class="fa-solid fa-chevron-right text-[8px]"></i></li>
        <li><a href="/#catalogo" class="hover:text-[#D90D98]">Catálogo</a></li>
        <?php foreach ($cats_producto as $cat): ?>
        <li><i class="fa-solid fa-chevron-right text-[8px]"></i></li>
        <li><a href="/categoria/<?= pb_esc($cat['slug']) ?>" class="hover:text-[#D90D98]"><?= pb_esc($cat['nombre_categoria']) ?></a></li>
        <?php endforeach; ?>
        <li><i class="fa-solid fa-chevron-right text-[8px]"></i></li>
        <li class="font-bold text-slate-700"><?= pb_esc($producto['nombre']) ?></li>
    </ol>
</nav>

<!-- Contenido principal -->
<main class="max-w-7xl mx-auto px-4 pb-16">

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-12">

        <!-- Imagen -->
        <div class="bg-white rounded-3xl border border-slate-200 overflow-hidden shadow-sm">
            <div class="aspect-square bg-slate-100 flex items-center justify-center">
                <img src="<?= pb_esc($producto['img']) ?>"
                     alt="Piñata de <?= pb_esc($producto['nombre']) ?> - Hecha a mano"
                     class="w-full h-full object-contain p-6"
                     loading="eager"
                     width="800" height="800">
            </div>
        </div>

        <!-- Info -->
        <div class="space-y-6">
            <div>
                <h1 class="text-3xl md:text-4xl font-black text-slate-900 leading-tight">
                    Piñata de <span class="gradient-text"><?= pb_esc($producto['nombre']) ?></span>
                </h1>
                <?php if ($producto['bajo_pedido']): ?>
                <div class="mt-3 inline-flex items-center gap-2 text-xs font-bold text-amber-700 bg-amber-50 px-3 py-1.5 rounded-full">
                    <i class="fa-solid fa-clock"></i> Hecha bajo pedido
                </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($producto['desc'])): ?>
            <p class="text-base text-slate-600 leading-relaxed">
                <?= pb_esc($producto['desc']) ?>
            </p>
            <?php endif; ?>

            <!-- Características -->
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                <h2 class="text-xs font-black text-slate-400 uppercase tracking-wider">Detalles</h2>
                <ul class="space-y-2 text-sm text-slate-700">
                    <li class="flex items-start gap-3">
                        <i class="fa-solid fa-hand-sparkles text-[#D90D98] mt-1"></i>
                        <span>Hecha a mano en México — técnica artesanal tradicional</span>
                    </li>
                    <li class="flex items-start gap-3">
                        <i class="fa-solid fa-palette text-[#D90D98] mt-1"></i>
                        <span>Colores y acabados personalizables según tu evento</span>
                    </li>
                    <li class="flex items-start gap-3">
                        <i class="fa-solid fa-weight-hanging text-[#D90D98] mt-1"></i>
                        <span>Capacidad de carga aproximada: 6 kg</span>
                    </li>
                    <li class="flex items-start gap-3">
                        <i class="fa-solid fa-truck-fast text-[#D90D98] mt-1"></i>
                        <span>Mayoreo y menudeo — envíos a todo México y USA</span>
                    </li>
                </ul>
            </div>

            <!-- CTA WhatsApp -->
            <div class="bg-gradient-to-br from-pink-50 to-white rounded-2xl border border-pink-100 p-5">
                <p class="text-sm font-bold text-slate-800 mb-3">
                    ¿Te interesa esta piñata? Cotiza directo por WhatsApp
                </p>
                <a href="<?= pb_esc($link_wa) ?>" target="_blank" rel="noopener"
                   class="flex items-center justify-center gap-2 w-full py-3.5 text-white font-black text-sm rounded-xl transition shadow-md" style="background-color: #25D366;">
                    <i class="fa-brands fa-whatsapp text-lg"></i>
                    Cotizar por WhatsApp
                </a>
                <p class="text-[10px] text-slate-500 text-center mt-3">
                    Respuesta en minutos · Mayoreo y menudeo
                </p>
            </div>

            <!-- Compartir -->
            <div class="flex items-center gap-3">
                <span class="text-xs font-bold text-slate-500">Compartir:</span>
                <a href="https://wa.me/?text=<?= urlencode('Mira esta piñata: ' . $url_canonical) ?>"
                   target="_blank" rel="noopener"
                   class="w-9 h-9 rounded-full bg-green-50 hover:bg-green-500 text-green-600 hover:text-white flex items-center justify-center transition">
                    <i class="fa-brands fa-whatsapp"></i>
                </a>
                <button onclick="navigator.clipboard.writeText('<?= pb_esc($url_canonical) ?>'); this.innerHTML='<i class=\'fa-solid fa-check\'></i>'; setTimeout(()=>this.innerHTML='<i class=\'fa-solid fa-link\'></i>',1500)"
                        class="w-9 h-9 rounded-full bg-slate-100 hover:bg-slate-800 text-slate-600 hover:text-white flex items-center justify-center transition">
                    <i class="fa-solid fa-link"></i>
                </button>
            </div>
        </div>
    </div>

    <?php if (!empty($relacionados)): ?>
    <!-- Relacionados -->
    <section class="mt-16">
        <h2 class="text-2xl font-black text-slate-900 mb-6">También te puede interesar</h2>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <?php foreach ($relacionados as $rel): ?>
            <a href="/pinata/<?= pb_esc($rel['slug']) ?>"
               class="group bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm hover:shadow-lg transition">
                <div class="aspect-square bg-slate-100 overflow-hidden">
                    <img src="<?= pb_esc($rel['img']) ?>"
                         alt="Piñata de <?= pb_esc($rel['nombre']) ?>"
                         class="w-full h-full object-cover group-hover:scale-105 transition duration-300"
                         loading="lazy" width="300" height="300">
                </div>
                <div class="p-3">
                    <h3 class="text-sm font-bold text-slate-800 group-hover:text-[#D90D98] transition line-clamp-2">
                        <?= pb_esc($rel['nombre']) ?>
                    </h3>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

</main>

<!-- Footer simple -->
<footer class="bg-slate-900 text-slate-300 py-8 text-center text-xs">
    <div class="max-w-7xl mx-auto px-4">
        <p>&copy; <?= date('Y') ?> Piñatas Bolita — Hechas a mano en México</p>
        <p class="mt-2">
            <a href="/" class="hover:text-white transition">Inicio</a> ·
            <a href="/#catalogo" class="hover:text-white transition">Catálogo</a> ·
            <a href="/#contacto" class="hover:text-white transition">Contacto</a>
        </p>
    </div>
</footer>

<?php $conexion->close(); ?>
</body>
</html>
