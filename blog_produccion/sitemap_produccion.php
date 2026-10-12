<?php
// sitemap.php — Sitemap XML dinámico para Google
// URL: /sitemap.xml (via .htaccess rewrite)
// Se actualiza automáticamente cuando agregas/quitas productos

require_once __DIR__ . '/conexion.php';

// Detectar dominio (staging vs producción automáticamente)
$site_url = (strpos($_SERVER['HTTP_HOST'] ?? '', 'staging') !== false)
    ? 'https://staging.pinatasbolita.com'
    : 'https://pinatasbolita.com';

function sitemap_slugify($texto) {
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

header('Content-Type: application/xml; charset=UTF-8');
header('Cache-Control: public, max-age=3600'); // Cache 1 hora

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

// ─── 1. HOME ─────────────────────────────────────
echo "  <url>\n";
echo "    <loc>{$site_url}/</loc>\n";
echo "    <changefreq>weekly</changefreq>\n";
echo "    <priority>1.0</priority>\n";
echo "  </url>\n";

// ─── 2. CATÁLOGO ─────────────────────────────────
echo "  <url>\n";
echo "    <loc>{$site_url}/catalogo</loc>\n";
echo "    <changefreq>weekly</changefreq>\n";
echo "    <priority>0.9</priority>\n";
echo "  </url>\n";

// ─── 3. CATEGORÍAS ───────────────────────────────
$r = $conexion->query("SELECT slug, updated_at FROM categorias WHERE deleted_at IS NULL ORDER BY id");
while ($cat = $r->fetch_assoc()) {
    $slug = htmlspecialchars($cat['slug'], ENT_XML1);
    $fecha = date('Y-m-d', strtotime($cat['updated_at'] ?? 'now'));
    echo "  <url>\n";
    echo "    <loc>{$site_url}/categoria/{$slug}</loc>\n";
    echo "    <lastmod>{$fecha}</lastmod>\n";
    echo "    <changefreq>weekly</changefreq>\n";
    echo "    <priority>0.8</priority>\n";
    echo "  </url>\n";
}

// ─── 3.5. BLOG (articulos) ───────────────────────
$posts_dir = __DIR__ . "/blog/posts";
if (is_dir($posts_dir)) {
    foreach (glob($posts_dir . "/*.php") as $file) {
        $post = require $file;
        if (!is_array($post) || empty($post["titulo"])) continue;
        if (!empty($post["slug"])) {
            $slug = $post["slug"];
        } else {
            $slug = sitemap_slugify($post["titulo"]);
        }
        $slug = htmlspecialchars($slug, ENT_XML1);
        $fecha = date("Y-m-d", strtotime($post["fecha"] ?? "now"));
        echo "  <url>\n";
        echo "    <loc>{$site_url}/blog/{$slug}</loc>\n";
        echo "    <lastmod>{$fecha}</lastmod>\n";
        echo "    <changefreq>monthly</changefreq>\n";
        echo "    <priority>0.6</priority>\n";
        echo "  </url>\n";
    }
}

// ─── 4. PRODUCTOS ────────────────────────────────
$r = $conexion->query("SELECT nombre, updated_at FROM productos WHERE visible = 1 AND deleted_at IS NULL ORDER BY id");
while ($p = $r->fetch_assoc()) {
    $slug = htmlspecialchars(sitemap_slugify($p['nombre']), ENT_XML1);
    $fecha = date('Y-m-d', strtotime($p['updated_at'] ?? 'now'));
    echo "  <url>\n";
    echo "    <loc>{$site_url}/pinata/{$slug}</loc>\n";
    echo "    <lastmod>{$fecha}</lastmod>\n";
    echo "    <changefreq>monthly</changefreq>\n";
    echo "    <priority>0.7</priority>\n";
    echo "  </url>\n";
}

echo '</urlset>';
$conexion->close();
