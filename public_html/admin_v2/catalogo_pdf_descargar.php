<?php
@set_time_limit(180);
@ini_set('memory_limit', '512M');

$modulo = 'inventario';
require_once __DIR__ . '/includes/guard.php';
require_once dirname(__DIR__) . '/conexion.php';
require_once __DIR__ . '/libs/dompdf/autoload.inc.php';

use Dompdf\Dompdf;
use Dompdf\Options;

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

$db = $conn ?? $conexion ?? $mysqli;
$db->set_charset('utf8mb4');
$rootDir = dirname(__DIR__);

$titulo       = trim($_GET['titulo'] ?? 'Catálogo General');
$subtitulo    = trim($_GET['subtitulo'] ?? 'Piñatas Artesanales');
$tipoPrecio   = $_GET['precio'] ?? 'sin_precio';
$catFiltro    = (int)($_GET['categoria'] ?? 0);
$filtroDisp   = $_GET['disp'] ?? 'visibles';
$cols         = (int)($_GET['cols'] ?? 3);
if (!in_array($cols, [2, 3], true)) $cols = 3;
$conPortada   = !isset($_GET['portada']) || $_GET['portada'] === '1';
$conEtiquetas = !isset($_GET['etiquetas']) || $_GET['etiquetas'] === '1';

$etiquetasPrecio = [
    'sin_precio'          => 'Sin precios',
    'precio'              => 'Menudeo',
    'precio_mayoreo'      => 'Mayoreo',
    'precio_distribuidor' => 'Distribuidor',
];
if (!isset($etiquetasPrecio[$tipoPrecio])) $tipoPrecio = 'sin_precio';

$topIds = [];
if ($conEtiquetas) {
    $sqlTop = "
        SELECT producto_id, SUM(cantidad) AS total_vendido
        FROM ventas_detalle
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
        GROUP BY producto_id
        HAVING total_vendido > 0
        ORDER BY total_vendido DESC
        LIMIT 20
    ";
    if ($resTop = $db->query($sqlTop)) {
        while ($row = $resTop->fetch_assoc()) {
            $topIds[(int)$row['producto_id']] = true;
        }
    }
}
$limiteNuevo = strtotime('-60 days');

$where = ["p.deleted_at IS NULL", "c.deleted_at IS NULL"];
if ($filtroDisp === 'visibles') {
    $where[] = "p.visible = 1";
} elseif ($filtroDisp === 'stock') {
    $where[] = "p.visible = 1 AND p.cantidad_disponible > 0";
}
if ($catFiltro > 0) {
    $where[] = "c.id = " . $catFiltro;
}

$sql = "
    SELECT
        c.id AS cat_id,
        c.nombre_categoria,
        p.id,
        p.nombre,
        p.codigo_interno,
        p.img,
        p.precio,
        p.precio_mayoreo,
        p.precio_distribuidor,
        p.created_at
    FROM productos p
    INNER JOIN producto_categoria pc ON pc.producto_id = p.id
    INNER JOIN categorias c ON c.id = pc.categoria_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY c.id ASC, p.nombre ASC
";

$grupos = [];
$destacados = [];
if ($res = $db->query($sql)) {
    while ($row = $res->fetch_assoc()) {
        $cid = (int)$row['cat_id'];
        if (!isset($grupos[$cid])) {
            $grupos[$cid] = [
                'nombre'    => $row['nombre_categoria'],
                'productos' => [],
            ];
        }
        $grupos[$cid]['productos'][] = $row;
        if (count($destacados) < 3 && !empty($row['img'])) {
            $destacados[] = $row['img'];
        }
    }
}

function rutaImagenLocal($rootDir, $img) {
    $img = trim((string)$img);
    if ($img === '') return '';
    $path = parse_url($img, PHP_URL_PATH);
    if ($path !== null && $path !== false) {
        $img = $path;
    }
    $img = rawurldecode($img);
    $img = preg_replace('#^(\.\./|/)+#', '', $img);
    $base = basename($img);

    $candidatos = [
        $rootDir . '/' . $img,
        $rootDir . '/imagenes/' . $img,
        $rootDir . '/imagenes/' . $base,
        $rootDir . '/imagenes/' . $base . '.jpg',
        $rootDir . '/imagenes/' . $base . '.png',
    ];
    foreach ($candidatos as $abs) {
        if (preg_match('/\.webp$/i', $abs)) {
            $sinWebp = preg_replace('/\.webp$/i', '', $abs);
            if (is_file($sinWebp)) { $abs = $sinWebp; }
        }
        if (is_file($abs) && is_readable($abs)) {
            $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
            $mime = ($ext === 'png') ? 'image/png' : (($ext === 'gif') ? 'image/gif' : 'image/jpeg');
            $data = @file_get_contents($abs);
            if ($data !== false) {
                return 'data:' . $mime . ';base64,' . base64_encode($data);
            }
        }
    }
    return '';
}

$logoFile = $rootDir . '/logo-pinatas-bolita.png';
$logoPath = is_file($logoFile) ? ('data:image/png;base64,' . base64_encode(file_get_contents($logoFile))) : '';

$porPagina = $cols * 3;
$imgAltura = ($cols === 3) ? '160px' : '195px';

ob_start();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 12mm 12mm 12mm 12mm; }
    body {
        font-family: "DejaVu Sans", sans-serif;
        color: #1e293b;
        margin: 0;
        padding: 0;
        font-size: 11px;
    }
    .page-break { page-break-after: always; }

    /* ===== PORTADA EDITORIAL ===== */
    .cover-hero {
        background: #6a0973;
        color: #ffffff;
        margin: -12mm -12mm 0 -12mm;
        padding: 28px 34px 70px 34px;
        border-bottom: 6px solid #09cddb;
    }
    .cover-top-table { width: 100%; border-collapse: collapse; margin-bottom: 26px; }
    .logo-badge {
        display: inline-block;
        background: #ffffff;
        padding: 10px 18px;
        border-radius: 10px;
    }
    .pill-precio {
        display: inline-block;
        background: #09cddb;
        color: #0f172a;
        font-weight: bold;
        font-size: 11px;
        padding: 7px 16px;
        border-radius: 20px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .cover-kicker {
        color: #09cddb;
        font-size: 11px;
        font-weight: bold;
        text-transform: uppercase;
        letter-spacing: 2px;
        margin: 0 0 8px 0;
    }
    .cover-title {
        color: #ffffff;
        font-size: 36px;
        font-weight: bold;
        margin: 0 0 10px 0;
        line-height: 1.1;
    }
    .cover-sub {
        color: #f1f5f9;
        font-size: 14px;
        margin: 0;
    }
    .cover-thumbs-wrap {
        margin-top: -48px;
        margin-bottom: 26px;
    }
    .cover-thumbs {
        width: 100%;
        border-collapse: separate;
        border-spacing: 12px 0;
    }
    .cover-thumbs td {
        width: 33.33%;
        text-align: center;
        background: #ffffff;
        border: 2px solid #e2e8f0;
        border-radius: 12px;
        padding: 12px;
        height: 165px;
        vertical-align: middle;
    }
    .cover-thumbs img { max-width: 100%; max-height: 155px; }

    .ficha-box {
        background: #f8fafc;
        border-left: 6px solid #d90d98;
        border-top: 1px solid #e2e8f0;
        border-right: 1px solid #e2e8f0;
        border-bottom: 1px solid #e2e8f0;
        padding: 16px 20px;
        border-radius: 8px;
        margin: 0 12px 24px 12px;
    }
    .ficha-box h3 {
        color: #6a0973;
        margin: 0 0 10px 0;
        font-size: 13px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .ficha-box p { margin: 5px 0; color: #334155; font-size: 11px; line-height: 1.45; }

    .cover-footer {
        background: #0f172a;
        color: #ffffff;
        text-align: center;
        padding: 11px;
        font-size: 11px;
        font-weight: bold;
        border-radius: 6px;
        margin: 0 12px;
    }
    .cover-footer span { color: #09cddb; }

    /* ===== ENCABEZADO DE CATEGORÍA ===== */
    .cat-header-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 10px;
        border-bottom: 3px solid #6a0973;
    }
    .cat-header-accent {
        width: 8px;
        background: #d90d98;
    }
    .cat-header-title {
        padding: 6px 12px;
        font-size: 16px;
        font-weight: bold;
        color: #6a0973;
        text-transform: uppercase;
        letter-spacing: 0.4px;
    }
    .cat-header-meta {
        text-align: right;
        padding: 6px 8px;
        font-size: 9.5px;
        color: #64748b;
        vertical-align: bottom;
    }

    /* ===== TARJETAS ESTILO GALERÍA ===== */
    .grid-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 8px;
        table-layout: fixed;
    }
    .card {
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 8px;
        text-align: center;
        vertical-align: top;
        background: #ffffff;
    }
    .img-stage {
        background: #f8fafc;
        border-radius: 8px;
        padding: 6px;
        margin-bottom: 7px;
    }
    .badge-row { height: 17px; text-align: right; margin-bottom: 2px; }
    .badge-top {
        display: inline-block;
        background: #c7990f;
        color: #ffffff;
        font-size: 8.5px;
        font-weight: bold;
        padding: 2px 8px;
        border-radius: 10px;
    }
    .badge-new {
        display: inline-block;
        background: #09cddb;
        color: #0f172a;
        font-size: 8.5px;
        font-weight: bold;
        padding: 2px 8px;
        border-radius: 10px;
    }
    .img-wrap {
        height: <?= $imgAltura ?>;
        text-align: center;
        vertical-align: middle;
    }
    .img-wrap img {
        max-width: 100%;
        max-height: <?= $imgAltura ?>;
    }
    .prod-name {
        font-size: 11.5px;
        font-weight: bold;
        color: #0f172a;
        margin: 2px 0 2px 0;
    }
    .prod-code {
        font-size: 9px;
        color: #64748b;
        margin: 0 0 4px 0;
    }
    .prod-price {
        display: inline-block;
        background: #d90d98;
        color: #ffffff;
        font-size: 11px;
        font-weight: bold;
        padding: 3px 12px;
        border-radius: 12px;
        margin-top: 2px;
    }

    /* ===== PIE DE PÁGINA EDITORIAL ===== */
    .cat-footer {
        margin-top: 8px;
        border-top: 1px solid #e2e8f0;
        padding-top: 5px;
        width: 100%;
        font-size: 9px;
        color: #64748b;
    }
    .cat-footer a { color: #6a0973; font-weight: bold; text-decoration: none; }

    /* ===== CONTRAPORTADA A COLOR COMPLETO ===== */
    .back-full {
        background: #6a0973;
        color: #ffffff;
        margin: -12mm -12mm -12mm -12mm;
        padding: 150px 40px 180px 40px;
        text-align: center;
    }
    .back-logo-badge {
        display: inline-block;
        background: #ffffff;
        padding: 14px 26px;
        border-radius: 14px;
        margin-bottom: 28px;
    }
    .back-title {
        color: #ffffff;
        font-size: 30px;
        font-weight: bold;
        margin: 0 0 12px 0;
    }
    .back-text {
        color: #e2e8f0;
        font-size: 13.5px;
        margin: 0 0 34px 0;
        line-height: 1.5;
    }
    .back-cta {
        display: inline-block;
        background: #09cddb;
        color: #0f172a;
        font-size: 17px;
        font-weight: bold;
        padding: 14px 34px;
        border-radius: 30px;
        text-decoration: none;
        margin-bottom: 22px;
    }
    .back-web {
        color: #ffffff;
        font-size: 14px;
        font-weight: bold;
        letter-spacing: 1px;
        margin-top: 10px;
    }
    .back-bar {
        width: 70px;
        height: 4px;
        background: #d90d98;
        margin: 22px auto 0 auto;
    }
</style>
</head>
<body>

<?php if ($conPortada): ?>
<div class="page-break">
    <div class="cover-hero">
        <table class="cover-top-table">
            <tr>
                <td style="text-align: left;">
                    <?php if (!empty($logoPath)): ?>
                        <div class="logo-badge"><img src="<?= h($logoPath) ?>" style="height: 66px;"></div>
                    <?php endif; ?>
                </td>
                <td style="text-align: right; vertical-align: middle;">
                    <?php if ($tipoPrecio !== 'sin_precio'): ?>
                        <span class="pill-precio">Lista: <?= h($etiquetasPrecio[$tipoPrecio]) ?></span>
                    <?php endif; ?>
                </td>
            </tr>
        </table>
        <div class="cover-kicker">Piñatas Bolita · Hecho en México</div>
        <h1 class="cover-title"><?= h($titulo) ?></h1>
        <p class="cover-sub"><?= h($subtitulo) ?></p>
    </div>

    <?php if (!empty($destacados)): ?>
    <div class="cover-thumbs-wrap">
        <table class="cover-thumbs">
            <tr>
                <?php foreach ($destacados as $imgD): $pD = rutaImagenLocal($rootDir, $imgD); ?>
                <td><?php if ($pD): ?><img src="<?= h($pD) ?>"><?php endif; ?></td>
                <?php endforeach; ?>
            </tr>
        </table>
    </div>
    <?php endif; ?>

    <div class="ficha-box">
        <h3>Ficha Técnica · Piñata Bolita Artesanal</h3>
        <p><strong>Medidas aproximadas:</strong> 80 cm de alto × 50 cm de ancho × 50 cm de fondo.</p>
        <p><strong>Elaboración:</strong> Estructura esférica artesanal en papel maché reforzado, acabado en pintura vinílica y detalles en fomy y fieltro.</p>
        <p><strong>Ventas con Distribuidores Autorizados.</strong></p>
    </div>

    <div class="cover-footer">www.pinatasbolita.com &nbsp;<span>•</span>&nbsp; WhatsApp: 55 5101 7159</div>
</div>
<?php endif; ?>

<?php foreach ($grupos as $grupo): ?>
    <?php
    $totalCat = count($grupo['productos']);
    $chunks = array_chunk($grupo['productos'], $porPagina);
    $totalPagCat = count($chunks);
    foreach ($chunks as $idx => $pagina):
    ?>
    <div class="page-break">
        <table class="cat-header-table">
            <tr>
                <td class="cat-header-accent"></td>
                <td class="cat-header-title"><?= h($grupo['nombre']) ?></td>
                <td class="cat-header-meta"><?= $totalCat ?> modelos &nbsp;|&nbsp; Página <?= ($idx + 1) ?> de <?= $totalPagCat ?></td>
            </tr>
        </table>

        <table class="grid-table">
            <?php
            $filas = array_chunk($pagina, $cols);
            foreach ($filas as $fila):
            ?>
            <tr>
                <?php for ($i = 0; $i < $cols; $i++): ?>
                    <?php if (isset($fila[$i])):
                        $p = $fila[$i];
                        $imgLocal = rutaImagenLocal($rootDir, $p['img']);
                        $esTop = $conEtiquetas && isset($topIds[(int)$p['id']]);
                        $esNuevo = $conEtiquetas && !$esTop && !empty($p['created_at']) && strtotime($p['created_at']) >= $limiteNuevo;
                    ?>
                    <td class="card">
                        <div class="img-stage">
                            <div class="badge-row">
                                <?php if ($esTop): ?><span class="badge-top">★ Más vendida</span>
                                <?php elseif ($esNuevo): ?><span class="badge-new">Nuevo</span><?php endif; ?>
                            </div>
                            <div class="img-wrap">
                                <?php if ($imgLocal): ?><img src="<?= h($imgLocal) ?>">
                                <?php else: ?><span style="color:#94a3b8; font-size:10px;">Sin imagen</span><?php endif; ?>
                            </div>
                        </div>
                        <div class="prod-name"><?= h($p['nombre']) ?></div>
                        <?php if (!empty($p['codigo_interno'])): ?><div class="prod-code">Cód: <?= h($p['codigo_interno']) ?></div><?php endif; ?>
                        <?php if ($tipoPrecio !== 'sin_precio'): ?><div class="prod-price">$<?= number_format((float)$p[$tipoPrecio], 2) ?></div><?php endif; ?>
                    </td>
                    <?php else: ?>
                    <td style="border:none;"></td>
                    <?php endif; ?>
                <?php endfor; ?>
            </tr>
            <?php endforeach; ?>
        </table>

        <table class="cat-footer">
            <tr>
                <td style="text-align: left;">Piñatas Bolita · Artesanales Hechas en México</td>
                <td style="text-align: right;">
                    www.pinatasbolita.com &nbsp;|&nbsp;
                    WhatsApp: <a href="https://wa.me/525551017159?text=Hola%2C%20vi%20el%20cat%C3%A1logo%20de%20Pi%C3%B1atas%20Bolita%20y%20quiero%20informaci%C3%B3n.">55 5101 7159</a>
                </td>
            </tr>
        </table>
    </div>
    <?php endforeach; ?>
<?php endforeach; ?>

<?php if ($conPortada): ?>
<div class="back-full">
    <?php if (!empty($logoPath)): ?>
        <div class="back-logo-badge"><img src="<?= h($logoPath) ?>" style="height: 80px;"></div>
    <?php endif; ?>
    <div class="back-title">¿Listo para hacer tu pedido?</div>
    <p class="back-text">Envíanos el nombre o código de tus modelos favoritos y con gusto te atendemos.</p>
    <div>
        <a class="back-cta" href="https://wa.me/525551017159?text=Hola%2C%20vi%20el%20cat%C3%A1logo%20de%20Pi%C3%B1atas%20Bolita%20y%20quiero%20hacer%20un%20pedido.">WhatsApp: 55 5101 7159</a>
    </div>
    <div class="back-web">www.pinatasbolita.com</div>
    <div class="back-bar"></div>
</div>
<?php endif; ?>

</body>
</html>
<?php
$html = ob_get_clean();

$options = new Options();
$options->set('chroot', $rootDir);
$options->set('isRemoteEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('letter', 'portrait');
$dompdf->render();

$dompdf->stream('Catalogo_Pinatas_Bolita.pdf', ['Attachment' => true]);
