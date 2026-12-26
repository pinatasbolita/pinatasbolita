<?php
$modulo = 'inventario';
require_once __DIR__ . '/includes/guard.php';
require_once dirname(__DIR__) . '/conexion.php';

$db = $conn ?? $conexion ?? $mysqli;
$db->set_charset('utf8mb4');

// 1. Obtener categorías activas
$categorias = [];
$resCat = $db->query("SELECT id, slug, nombre_categoria FROM categorias WHERE deleted_at IS NULL ORDER BY id ASC");
if ($resCat) {
    while ($row = $resCat->fetch_assoc()) {
        $categorias[] = $row;
    }
}

// 2. Parámetros de configuración
$titulo       = trim($_GET['titulo'] ?? 'Catálogo General');
$subtitulo    = trim($_GET['subtitulo'] ?? 'Piñatas Artesanales');
$tipoPrecio   = $_GET['precio'] ?? 'sin_precio'; // sin_precio | precio | precio_mayoreo | precio_distribuidor
$catFiltro    = (int)($_GET['categoria'] ?? 0);
$filtroDisp   = $_GET['disp'] ?? 'visibles';     // visibles | stock | todos
$cols         = (int)($_GET['cols'] ?? 3);       // 3 (3x3) | 2 (2x3)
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

// 3. Top 20 piñatas más vendidas (últimos 12 meses)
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
    $resTop = $db->query($sqlTop);
    if ($resTop) {
        while ($row = $resTop->fetch_assoc()) {
            $topIds[(int)$row['producto_id']] = true;
        }
    }
}
$limiteNuevo = strtotime('-60 days');

// 4. Consulta de productos agrupados por categoría (orden alfabético estricto)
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
        c.slug AS cat_slug,
        c.nombre_categoria,
        p.id,
        p.nombre,
        p.codigo_interno,
        p.img,
        p.precio,
        p.precio_mayoreo,
        p.precio_distribuidor,
        p.cantidad_disponible,
        p.created_at
    FROM productos p
    INNER JOIN producto_categoria pc ON pc.producto_id = p.id
    INNER JOIN categorias c ON c.id = pc.categoria_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY c.id ASC, p.nombre ASC
";

$grupos = [];
$destacadas = [];
$totalModelos = 0;

$res = $db->query($sql);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $cid = (int)$row['cat_id'];
        if (!isset($grupos[$cid])) {
            $grupos[$cid] = [
                'nombre'    => $row['nombre_categoria'],
                'productos' => []
            ];
        }
        $grupos[$cid]['productos'][] = $row;
        $totalModelos++;
        if (count($destacadas) < 3 && !empty($row['img'])) {
            $destacadas[] = $row;
        }
    }
}

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($titulo) ?> - Piñatas Bolita</title>
    <style>
        :root {
            --morado: #6a0973;
            --rosa: #d90d98;
            --cyan: #09cddb;
            --oro: #c7990f;
            --texto: #1e293b;
            --gris: #64748b;
            --borde: #e2e8f0;
            --fondo-card: #f8fafc;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            color: var(--texto);
            background: #e2e8f0;
            line-height: 1.4;
        }

        /* Barra de configuración (solo pantalla) */
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: #ffffff;
            border-bottom: 3px solid var(--morado);
            padding: 12px 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        .toolbar-form {
            max-width: 1180px;
            margin: 0 auto;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: flex-end;
        }
        .field {
            display: flex;
            flex-direction: column;
            gap: 4px;
            font-size: 12px;
            font-weight: 600;
            color: var(--gris);
        }
        .field input[type="text"],
        .field select {
            height: 36px;
            padding: 0 10px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 13px;
            color: var(--texto);
            background: #fff;
        }
        .field-check {
            display: flex;
            align-items: center;
            gap: 6px;
            height: 36px;
            font-size: 13px;
            font-weight: 600;
            color: var(--texto);
            cursor: pointer;
        }
        .btn {
            height: 36px;
            padding: 0 16px;
            border: none;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-aplicar { background: var(--morado); color: #fff; }
        .btn-pdf     { background: var(--rosa); color: #fff; }
        .btn-volver  { background: #f1f5f9; color: var(--texto); border: 1px solid #cbd5e1; }
        .meta-info {
            max-width: 1180px;
            margin: 8px auto 0;
            font-size: 12px;
            color: var(--gris);
        }

        /* Contenedor del documento */
        .documento {
            max-width: 216mm;
            margin: 20px auto;
            background: #ffffff;
            box-shadow: 0 4px 20px rgba(0,0,0,0.12);
        }

        /* Portada */
        .portada {
            min-height: 265mm;
            padding: 22mm 18mm;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            border-top: 14px solid var(--morado);
            border-bottom: 10px solid var(--rosa);
            page-break-after: always;
        }
        .portada-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid var(--borde);
            padding-bottom: 14px;
        }
        .marca-badge {
            font-size: 24px;
            font-weight: 900;
            color: var(--morado);
            letter-spacing: -0.5px;
        }
        .marca-badge span { color: var(--rosa); }
        .anio-pill {
            background: var(--cyan);
            color: #0f172a;
            font-weight: 800;
            font-size: 13px;
            padding: 6px 14px;
            border-radius: 999px;
        }
        .portada-hero {
            text-align: center;
            margin: 20px 0;
        }
        .portada-hero h1 {
            font-size: 44px;
            font-weight: 900;
            color: var(--morado);
            line-height: 1.1;
            margin-bottom: 10px;
        }
        .portada-hero p {
            font-size: 17px;
            color: var(--gris);
            font-weight: 500;
        }
        .portada-galeria {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 14px;
            margin: 24px 0;
        }
        .portada-foto {
            background: var(--fondo-card);
            border: 1px solid var(--borde);
            border-radius: 10px;
            padding: 12px;
            aspect-ratio: 1 / 1;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .portada-foto img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        .portada-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: var(--morado);
            color: #fff;
            padding: 16px 20px;
            border-radius: 8px;
            font-size: 13px;
        }
        .portada-footer strong { color: var(--cyan); }

        /* Ficha técnica universal */
        .ficha-tecnica {
            padding: 18mm;
            page-break-after: always;
        }
        .ficha-titulo {
            font-size: 24px;
            font-weight: 900;
            color: var(--morado);
            border-left: 6px solid var(--rosa);
            padding-left: 12px;
            margin-bottom: 18px;
        }
        .specs-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 14px;
            margin-bottom: 20px;
        }
        .spec-box {
            background: var(--fondo-card);
            border: 1px solid var(--borde);
            border-radius: 8px;
            padding: 16px;
        }
        .spec-box h3 {
            font-size: 14px;
            color: var(--morado);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
        }
        .spec-box p {
            font-size: 13px;
            color: var(--texto);
        }
        .nota-ficha {
            background: #fdf2f8;
            border-left: 4px solid var(--rosa);
            padding: 14px 16px;
            border-radius: 6px;
            font-size: 13px;
            color: var(--texto);
        }

        /* Cuerpo del catálogo */
        .catalogo-cuerpo {
            padding: 12mm 14mm;
        }
        .cat-bloque {
            margin-bottom: 26px;
        }
        .cat-header {
            background: var(--morado);
            color: #ffffff;
            padding: 10px 16px;
            border-radius: 6px;
            border-left: 8px solid var(--cyan);
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 14px;
            break-after: avoid;
            page-break-after: avoid;
        }
        .cat-header h2 {
            font-size: 17px;
            font-weight: 800;
        }
        .cat-header span {
            font-size: 12px;
            background: rgba(255,255,255,0.18);
            padding: 3px 10px;
            border-radius: 999px;
        }

        .grid-productos {
            display: grid;
            gap: 12px;
        }
        .grid-cols-3 { grid-template-columns: repeat(3, 1fr); }
        .grid-cols-2 { grid-template-columns: repeat(2, 1fr); }

        .card {
            border: 1px solid var(--borde);
            border-radius: 8px;
            background: #ffffff;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .card-img-wrap {
            position: relative;
            background: var(--fondo-card);
            aspect-ratio: 1 / 1;
            padding: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-bottom: 1px solid var(--borde);
        }
        .card-img-wrap img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        .badge-top,
        .badge-nuevo {
            position: absolute;
            top: 8px;
            right: 8px;
            color: #ffffff;
            font-size: 10px;
            font-weight: 800;
            padding: 3px 8px;
            border-radius: 999px;
            letter-spacing: 0.2px;
            text-transform: uppercase;
        }
        .badge-top   { background: var(--oro); }
        .badge-nuevo { background: var(--rosa); }

        .card-body {
            padding: 8px 10px;
            display: flex;
            flex-direction: column;
            gap: 3px;
            text-align: center;
        }
        .card-nombre {
            font-size: 13px;
            font-weight: 700;
            color: var(--texto);
        }
        .card-sku {
            font-size: 11px;
            color: var(--gris);
        }
        .card-precio {
            margin-top: 4px;
            display: inline-block;
            align-self: center;
            background: var(--morado);
            color: #ffffff;
            font-size: 13px;
            font-weight: 800;
            padding: 2px 10px;
            border-radius: 999px;
        }

        /* Contraportada */
        .contraportada {
            padding: 22mm 18mm;
            text-align: center;
            border-top: 8px solid var(--cyan);
            page-break-before: always;
        }
        .contraportada h2 {
            font-size: 28px;
            color: var(--morado);
            font-weight: 900;
            margin-bottom: 10px;
        }
        .contraportada p {
            font-size: 14px;
            color: var(--gris);
            max-width: 500px;
            margin: 0 auto 18px;
        }
        .contacto-box {
            display: inline-block;
            background: var(--fondo-card);
            border: 2px solid var(--morado);
            border-radius: 10px;
            padding: 18px 28px;
            font-size: 15px;
            font-weight: 700;
            color: var(--texto);
        }

        @page {
            size: letter portrait;
            margin: 8mm;
        }
        @media print {
            body { background: #ffffff; }
            .toolbar { display: none !important; }
            .documento {
                max-width: none;
                margin: 0;
                box-shadow: none;
            }
            .catalogo-cuerpo { padding: 4mm 0; }
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
        }
    </style>
</head>
<body>

<div class="toolbar">
    <form method="GET" class="toolbar-form">
        <button type="button" class="btn btn-volver" onclick="cerrarCatalogo()">✕ Cerrar</button>

        <div class="field">
            <label>Título de portada</label>
            <input type="text" name="titulo" value="<?= h($titulo) ?>" style="width: 165px;">
        </div>

        <div class="field">
            <label>Categoría</label>
            <select name="categoria">
                <option value="0">Todas las activas</option>
                <?php foreach ($categorias as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $catFiltro === (int)$c['id'] ? 'selected' : '' ?>>
                        <?= h($c['nombre_categoria']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label>Precios</label>
            <select name="precio">
                <?php foreach ($etiquetasPrecio as $k => $lbl): ?>
                    <option value="<?= h($k) ?>" <?= $tipoPrecio === $k ? 'selected' : '' ?>><?= h($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label>Disponibilidad</label>
            <select name="disp">
                <option value="visibles" <?= $filtroDisp === 'visibles' ? 'selected' : '' ?>>Solo visibles</option>
                <option value="stock" <?= $filtroDisp === 'stock' ? 'selected' : '' ?>>Solo con stock</option>
                <option value="todos" <?= $filtroDisp === 'todos' ? 'selected' : '' ?>>Todo el catálogo</option>
            </select>
        </div>

        <div class="field">
            <label>Cuadrícula</label>
            <select name="cols">
                <option value="3" <?= $cols === 3 ? 'selected' : '' ?>>3 × 3 (9/hoja)</option>
                <option value="2" <?= $cols === 2 ? 'selected' : '' ?>>2 × 3 (6/hoja)</option>
            </select>
        </div>

        <label class="field-check">
            <input type="hidden" name="portada" value="0">
            <input type="checkbox" name="portada" value="1" <?= $conPortada ? 'checked' : '' ?>>
            Portada y Ficha
        </label>

        <label class="field-check">
            <input type="hidden" name="etiquetas" value="0">
            <input type="checkbox" name="etiquetas" value="1" <?= $conEtiquetas ? 'checked' : '' ?>>
            ★ Top y Nuevo
        </label>

        <button type="submit" class="btn btn-aplicar">Actualizar vista</button>
        <a href="catalogo_pdf_descargar.php?<?= h($_SERVER['QUERY_STRING'] ?? '') ?>" class="btn btn-pdf" style="text-decoration:none; display:inline-flex; align-items:center;">Descargar PDF a color</a>
        <button type="button" class="btn btn-volver" onclick="window.print()">Imprimir</button>
    </form>
    <div class="meta-info">
        Mostrando <strong><?= $totalModelos ?></strong> modelos · Lista: <strong><?= h($etiquetasPrecio[$tipoPrecio]) ?></strong><?php if ($conEtiquetas): ?> · Etiquetas activas: <strong>★ Más vendida (Top <?= count($topIds) ?>)</strong> y <strong>Nuevo</strong><?php endif; ?> · Tip: al guardar PDF activa <strong>Gráficos en segundo plano</strong>.
    </div>
</div>

<div class="documento">
    <?php if ($conPortada): ?>
        <section class="portada">
            <div class="portada-top">
                <img src="../logo-pinatas-bolita.png" alt="Piñatas Bolita" style="height: 74px; width: auto; object-fit: contain;">
                <?php if ($tipoPrecio !== "sin_precio"): ?><div class="anio-pill"><?= h($etiquetasPrecio[$tipoPrecio]) ?></div><?php endif; ?>
            </div>

            <div class="portada-hero">
                <h1><?= h($titulo) ?></h1>
                <p><?= h($subtitulo) ?></p>
            </div>

            <?php if (!empty($destacadas)): ?>
                <div class="portada-galeria">
                    <?php foreach ($destacadas as $d): ?>
                        <div class="portada-foto">
                            <img src="<?= h($d['img']) ?>" alt="<?= h($d['nombre']) ?>">
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="portada-footer">
                <div><strong>www.pinatasbolita.com</strong> · Fabricación artesanal mexicana</div>
                <div>Hecho en México</div>
            </div>
        </section>

        <section class="ficha-tecnica">
            <h2 class="ficha-titulo">Calidad y Especificaciones Estándar</h2>
            <div class="specs-grid">
                <div class="spec-box">
                    <h3>Dimensiones Estándar</h3>
                    <p>Estructura esférica artesanal de aprox. <strong>80 × 50 × 50 cm</strong>, diseñada para lucir en cualquier evento y resistir el juego.</p>
                </div>
                <div class="spec-box">
                    <h3>Materiales y Acabado</h3>
                    <p>Papel kraft y cartón reforzado con proceso artesanal, acabado en <strong>pintura vinílica, fomy y fieltro</strong> de alta nitidez.</p>
                </div>
                </div>
            <div class="nota-ficha">
                <strong>Nota:</strong> Todos los modelos se presentan en orden alfabético por categoría. Los diseños con <strong>★ Más vendida</strong> son nuestros modelos de mayor rotación y los marcados como <strong>Nuevo</strong> corresponden a lanzamientos recientes.
            </div>
        </section>
    <?php endif; ?>

    <main class="catalogo-cuerpo">
        <?php if (empty($grupos)): ?>
            <p style="text-align:center; padding: 40px; color: var(--gris);">No se encontraron modelos con los filtros seleccionados.</p>
        <?php else: ?>
            <?php foreach ($grupos as $g): ?>
                <section class="cat-bloque">
                    <div class="cat-header">
                        <h2><?= h($g['nombre']) ?></h2>
                        <span><?= count($g['productos']) ?> modelos</span>
                    </div>
                    <div class="grid-productos grid-cols-<?= $cols ?>">
                        <?php foreach ($g['productos'] as $p): ?>
                            <?php
                                $esTop   = $conEtiquetas && !empty($topIds[(int)$p['id']]);
                                $esNuevo = $conEtiquetas && !$esTop && (
                                    ($p['cat_slug'] === 'novedad') ||
                                    (!empty($p['created_at']) && strtotime($p['created_at']) >= $limiteNuevo)
                                );
                            ?>
                            <article class="card">
                                <div class="card-img-wrap">
                                    <?php if ($esTop): ?>
                                        <span class="badge-top">★ Más vendida</span>
                                    <?php elseif ($esNuevo): ?>
                                        <span class="badge-nuevo">Nuevo</span>
                                    <?php endif; ?>
                                    <img src="<?= h($p['img']) ?>" alt="<?= h($p['nombre']) ?>" loading="eager">
                                </div>
                                <div class="card-body">
                                    <div class="card-nombre"><?= h($p['nombre']) ?></div>
                                    <?php if (!empty($p['codigo_interno'])): ?>
                                        <div class="card-sku">SKU: <?= h($p['codigo_interno']) ?></div>
                                    <?php endif; ?>
                                    <?php if ($tipoPrecio !== 'sin_precio'): ?>
                                        <div class="card-precio">$<?= number_format(round((float)$p[$tipoPrecio]), 0, '.', ',') ?></div>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>

    <?php if ($conPortada): ?>
        <section class="contraportada">
            <img src="../logo-pinatas-bolita.png" alt="Piñatas Bolita" style="height: 83px; width: auto; object-fit: contain; margin-bottom: 18px;">
            <h2>¿Listo para hacer tu pedido?</h2>
            <p>Contáctanos para cotizar mayoreo, consultar disponibilidad inmediata o programar tu envío local o foráneo.</p>
            <div class="contacto-box">
                <div style="margin-bottom: 8px;">www.pinatasbolita.com</div>
                <div style="font-size: 16px; color: #6a0973;">
                    WhatsApp: <a href="https://wa.me/525551017159?text=Hola%2C%20vi%20el%20cat%C3%A1logo%20de%20Pi%C3%B1atas%20Bolita%20y%20quiero%20hacer%20un%20pedido." target="_blank" style="color: #6a0973; text-decoration: none;">55 5101 7159</a>
                </div>
            </div>
        </section>
    <?php endif; ?>
</div>


<script>
function cerrarCatalogo() {
    window.close();
    setTimeout(function() {
        if (!window.closed) { window.location.href = 'index.php?modulo=inventario'; }
    }, 120);
}
</script>
</body>
</html>
