<?php
session_start();

// Generamos los números aleatorios de la CAPTCHA de Contacto en el servidor
// random_int() es criptográficamente seguro (a diferencia de rand())
$num1 = random_int(1, 10);
$num2 = random_int(1, 10);
$_SESSION['captcha_soma'] = $num1 + $num2;
$_SESSION['captcha_soma_time'] = time();

// Generamos también los números para la CAPTCHA de Distribuidores
$d_num1 = random_int(1, 10);
$d_num2 = random_int(1, 10);
$_SESSION['captcha_distribuidor'] = $d_num1 + $d_num2;
$_SESSION['captcha_distribuidor_time'] = time();

// 1. INCLUIR CONEXIÓN SEGURA DESDE ARCHIVO EXTERNO
require_once 'conexion.php';

// 2. OBTENER PRODUCTOS ACTIVOS Y SUS CATEGORÍAS (OPTIMIZADO)
$query = "SELECT p.id, p.nombre, p.`desc`, p.img, c.slug as cat 
          FROM productos p
          JOIN producto_categoria pc ON p.id = pc.producto_id
          JOIN categorias c ON pc.categoria_id = c.id
          WHERE p.visible = 1 AND p.deleted_at IS NULL
          GROUP BY p.id, c.slug";
          
$resultado = $conexion->query($query);
$bd_productos = [];

if ($resultado && $resultado->num_rows > 0) {
    while ($row = $resultado->fetch_assoc()) {
        // No escapamos comillas manualmente: json_encode() ya se encarga
        // de escapar comillas, backslashes y caracteres especiales de forma
        // correcta. Escaparlas aquí antes generaba JSON corrupto (doble escape).
        $bd_productos[] = [
            'id' => intval($row['id']),
            'cat' => $row['cat'],
            'nombre' => $row['nombre'],
            'desc' => $row['desc'],
            'img' => $row['img']
        ];
    }
} elseif (!$resultado) {
    // Si la consulta falla, lo registramos en el log del servidor en vez
    // de fallar en silencio con un catálogo vacío.
    error_log('Error consultando productos: ' . $conexion->error);
}
$conexion->close();

// Convertimos el arreglo PHP a un formato JSON que el script de JavaScript de abajo pueda leer
$json_productos = json_encode($bd_productos, JSON_UNESCAPED_UNICODE);
?>
<!DOCTYPE html>
<html lang="es-MX" class="scroll-smooth">
<head>
    <!-- Google Tag Manager -->
    <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
    new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
    j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
    'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
    })(window,document,'script','dataLayer','GTM-KHFQR7R');</script>
    <!-- End Google Tag Manager -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
    <!-- SEO PRINCIPAL Y POTENTE -->
    <title>Piñatas Bolita | Las Mejores Piñatas y Más Bonitas de México y USA</title>
    <meta name="description" content="Piñatas artesanales de alta calidad en México. Venta al público y mayoreo para tiendas de fiestas y distribuidores. Cobertura en CDMX, Edomex, Querétaro, Puebla, Aguascalientes y USA.">
    <meta name="keywords" content="piñatas bolita, mejores piñatas, piñatas bonitas, piñatas originales, piñatas artesanales, piñatas mexicanas, piñatas para fiestas, comprar piñatas, mayoreo de piñatas, distribuidores de piñatas, negocio de piñatas, piñatas cdmx, piñatas estado de méxico, piñatas querétaro, piñatas puebla, piñatas aguascalientes, piñatas en usa, artículos para fiestas infantiles">
    <meta name="author" content="Piñatas Bolita">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="https://pinatasbolita.com/">

    <!-- GEOLOCALIZACIÓN AVANZADA -->
    <meta name="geo.region" content="MX-CMX; MX-MEX; MX-QUE; MX-PUE; MX-AGU; US">
    <meta name="geo.placename" content="Ciudad de México, Estado de México, Querétaro, Puebla, Aguascalientes, Estados Unidos">
    <meta name="geo.position" content="19.4326;-99.1332">
    <meta name="ICBM" content="19.4326, -99.1332">

    <!-- OPEN GRAPH / REDES SOCIALES Y WHATSAPP -->
    <meta property="og:type" content="website">
    <meta property="og:url" content="https://pinatasbolita.com/">
    <meta property="og:title" content="Piñatas Bolita | Las Piñatas Más Bonitas y Al Mayoreo en México y USA">
    <meta property="og:description" content="¿Buscas las mejores piñatas para tu evento o quieres ser distribuidor? Diseños únicos en CDMX, Edomex, Querétaro, Puebla, Aguascalientes y USA. ¡Potencia tu negocio con Piñatas Bolita!">
    <meta property="og:image" content="https://www.pinatasbolita.com/imagenes/Lele1.jpg">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:site_name" content="Piñatas Bolita">
    <meta property="og:locale" content="es_MX">

    <!-- TWITTER CARDS -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:url" content="https://pinatasbolita.com/">
    <meta name="twitter:title" content="Piñatas Bolita | Las Piñatas Más Bonitas y Al Mayoreo">
    <meta name="twitter:description" content="Venta de piñatas artesanales en México y USA. Oportunidad de negocio para emprendedores y tiendas de fiestas.">
    <meta name="twitter:image" content="https://www.pinatasbolita.com/imagenes/Lele1.jpg">

    <!-- DATOS ESTRUCTURADOS SCHEMA.ORG (SEO LOCAL AVANZADO) -->
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "LocalBusiness",
      "name": "Piñatas Bolita",
      "image": "https://www.pinatasbolita.com/Logo%20Pi%C3%B1atas%20Bolita%20Final.jpg",
      "@id": "https://pinatasbolita.com/",
      "url": "https://pinatasbolita.com/",
      "telephone": "+525551017159",
      "email": "contacto@pinatasbolita.com",
      "address": [
        {
          "@type": "PostalAddress",
          "streetAddress": "Calle Espiga #135, Colonia El Sol",
          "addressLocality": "Querétaro",
          "addressRegion": "Qro.",
          "postalCode": "76113",
          "addressCountry": "MX"
        },
        {
          "@type": "PostalAddress",
          "streetAddress": "Cuautitlán Izcalli",
          "addressLocality": "Cuautitlán Izcalli",
          "addressRegion": "Estado de México",
          "addressCountry": "MX"
        }
      ],
      "sameAs": [
        "https://www.facebook.com/share/1AzJCevaqL/",
        "https://www.instagram.com/pinatas_bolita",
        "https://www.youtube.com/@Pinatas.Bolita"
      ]
    }
    </script>

    <link rel="stylesheet" href="css/tailwind.css">
    <link rel="icon" type="image/png" href="Logo Icono PB.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="image" href="https://www.pinatasbolita.com/imagenes/Lele.jpeg" fetchpriority="high">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(180deg, #09cddb 0%, #a4eff5 80%, #cef7fa 100%);
            background-attachment: fixed;
        }
        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }
        .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
        section {
            scroll-margin-top: 96px;
        }
    </style>
</head>
<body class="text-slate-800">
    <!-- Google Tag Manager (noscript) -->
    <noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-KHFQR7R"
    height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
    <!-- End Google Tag Manager (noscript) -->

    <!-- HEADER -->
    <header class="bg-white backdrop-blur-md sticky top-0 z-50 shadow-sm border-b border-slate-100">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-24 flex items-center justify-between">
            <div class="flex items-center flex-1">
                <a href="#inicio" class="flex items-center space-x-3 group">
                    <img src="Logo Piñatas Bolita_A.png" alt="Piñatas Bolita" width="200" height="56" class="h-14 w-auto object-contain transform group-hover:scale-105 transition duration-300">
                </a>

                <nav class="hidden lg:flex space-x-5 text-sm font-bold ml-10">
                    <a href="#inicio" class="text-[#D90D98] hover:text-[#6a0973] transition duration-300">Inicio</a>
                    <a href="#nosotros" class="text-[#D90D98] hover:text-[#6a0973] transition duration-300">Quiénes Somos</a>
                    <a href="#catalogo" class="text-[#D90D98] hover:text-[#6a0973] transition duration-300">Catálogo</a>
                    <a href="#distribuidor" class="text-[#D90D98] hover:text-[#6a0973] transition duration-300">Ser Distribuidor</a>
                    <a href="#soy-distribuidor" class="text-[#D90D98] hover:text-[#6a0973] transition duration-300">Soy Distribuidor</a>
                    <a href="#donde-comprar" class="text-[#D90D98] hover:text-[#6a0973] transition duration-300">Dónde Comprar</a>
                    <a href="#contacto" class="text-[#D90D98] hover:text-[#6a0973] transition duration-300">Contacto</a>
                </nav>
            </div>

            <div class="lg:hidden">
                <button id="btn-menu" class="text-[#D90D98] focus:outline-none text-2xl" aria-label="Menu">
                    <i class="fa-solid fa-bars"></i>
                </button>
            </div>
        </div>

        <!-- Menú Móvil -->
        <div id="menu-movil" class="hidden lg:hidden bg-white backdrop-blur-md border-b border-slate-100 px-4 pt-2 pb-4 space-y-3 text-base">
            <a href="#inicio" class="block text-[#D90D98] font-bold hover:text-[#6a0973] transition duration-200">Inicio</a>
            <a href="#nosotros" class="block text-[#D90D98] font-bold hover:text-[#6a0973] transition duration-200">Quiénes Somos</a>
            <a href="#catalogo" class="block text-[#D90D98] font-bold hover:text-[#6a0973] transition duration-200">Catálogo</a>
            <a href="#distribuidor" class="block text-[#D90D98] font-bold hover:text-[#6a0973] transition duration-200">Ser Distribuidor</a>
            <a href="#soy-distribuidor" class="block text-[#D90D98] font-bold hover:text-[#6a0973] transition duration-200">Soy Distribuidor</a>
            <a href="#donde-comprar" class="block text-[#D90D98] font-bold hover:text-[#6a0973] transition duration-200">Dónde Comprar</a>
            <a href="#contacto" class="block text-[#D90D98] font-bold hover:text-[#6a0973] transition duration-200">Contacto</a>
        </div>
    </header>

    <!-- SECCIÓN INICIO -->
    <section id="inicio" class="relative overflow-hidden pt-12 pb-20 lg:pt-20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-2 gap-12 items-center">
            <div class="space-y-6 text-center lg:text-left">
                <span class="inline-block px-4 py-1.5 bg-[#D90D98] text-white font-semibold text-xs rounded-full uppercase tracking-wider">Piñatas 100% Artesanales</span>
                <h1 class="text-4xl sm:text-5xl lg:text-6xl font-extrabold tracking-tight leading-none">
                    <span class="text-transparent bg-clip-text bg-gradient-to-r from-pink-600 via-purple-600 to-amber-500">Piñatas artesanales que dan vida a tus fiestas</span>
                </h1>
                <p class="text-lg text-[#6a0973] font-medium max-w-xl mx-auto lg:mx-0">
                    En <strong class="text-[#D90D98]">Piñatas Bolita</strong> creamos diseños de alta calidad para toda ocasión y momentos inolvidables como tu cumpleaños o cualquier evento especial y temporadas del año. <strong class="text-[#D90D98]">Son orgullosamente hechas en México.</strong>
                </p>
                <div class="flex flex-col sm:flex-row justify-center lg:justify-start gap-4 pt-2">
                    <a href="#catalogo" class="px-8 py-4 bg-pink-500 hover:bg-pink-600 text-white font-semibold rounded-2xl shadow-lg transition text-center transform hover:-translate-y-0.5">
                        Ver Catálogo Completo
                    </a>
                    <a href="#contacto" class="px-8 py-4 bg-white hover:bg-slate-50 text-slate-800 font-semibold rounded-2xl shadow-sm transition text-center transform hover:-translate-y-0.5">
                        Contacto Directo
                    </a>
                </div>
            </div>
            <div class="relative mx-auto lg:ml-auto max-w-md lg:max-w-none">
                <div class="absolute -top-4 -left-4 w-72 h-72 bg-yellow-300 rounded-full mix-blend-multiply filter blur-2xl opacity-30"></div>
                <div class="absolute -bottom-10 -right-4 w-72 h-72 bg-pink-300 rounded-full mix-blend-multiply filter blur-2xl opacity-30"></div>    
                <img src="https://www.pinatasbolita.com/imagenes/Lele.jpeg" alt="Piñata de fiesta infantil - Piñatas Bolita" width="600" height="450" fetchpriority="high" class="rounded-3xl shadow-2xl border-4 border-white object-cover w-full h-[450px] relative z-10">
            </div>
        </div>
    </section>

    <!-- SECCIÓN QUIÉNES SOMOS -->
    <section id="nosotros" class="py-20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-center">
                <div class="order-2 lg:order-1 flex justify-center">
                    <img src="https://www.pinatasbolita.com/imagenes/Forongo2.jpg" alt="Detalle artesanal de piñata - Piñatas Bolita" width="500" height="450" loading="lazy" class="rounded-3xl shadow-2xl border-4 border-white object-cover w-full max-w-md h-auto lg:h-[450px]">
                </div>
                
                <div class="order-1 lg:order-2 space-y-6">
                    <h2 class="text-3xl font-bold sm:text-4xl text-transparent bg-clip-text bg-gradient-to-r from-pink-600 via-purple-600 to-amber-500">¿Quiénes Somos?</h2>
                    <div class="h-1 w-20 bg-yellow-400 rounded-full"></div>

                    <p class="text-lg text-[#6a0973] font-medium leading-relaxed">
                        En <strong class="text-[#D90D98]">Piñatas Bolita</strong> somos artesanos apasionados dedicados al diseño y fabricación de piñatas excepcionales para ti...
                    </p>

                    <p class="text-lg text-[#6a0973] font-medium leading-relaxed">
                        Nuestra misión es ser el alma de tu celebración, ofreciendo diseños de personajes tradicionales más queridos hasta espectaculares colecciones de temporada...
                    </p>
                    <div class="pt-2 grid grid-cols-3 gap-4 text-center">
                        <div class="p-3 bg-white/40 backdrop-blur-sm rounded-xl border border-white/40 shadow-sm">
                            <span class="block text-2xl font-bold text-[#D90D98]">100%</span>
                            <span class="text-xs text-[#6a0973] font-semibold">Hecho a mano</span>
                        </div>
                        <div class="p-3 bg-white/40 backdrop-blur-sm rounded-xl border border-white/40 shadow-sm">
                            <span class="block text-2xl font-bold text-[#D90D98]">Óptima</span>
                            <span class="text-xs text-[#6a0973] font-semibold">Resistencia</span>
                        </div>
                        <div class="p-3 bg-white/40 backdrop-blur-sm rounded-xl border border-white/40 shadow-sm">
                            <span class="block text-2xl font-bold text-[#D90D98]">Especiales</span>
                            <span class="text-xs text-[#6a0973] font-semibold">Temporadas</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

<!-- SECCIÓN CARACTERÍSTICAS -->
<section id="caracteristicas" class="py-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-center">
            <div class="order-2 lg:order-1 flex justify-center">
                <img src="https://www.pinatasbolita.com/imagenes/Caracteristicas.png" alt="Características de la Piñata Bolita" width="500" height="450" loading="lazy" class="rounded-3xl shadow-2xl border-4 border-white object-cover w-full max-w-md h-auto lg:h-[450px]">
            </div>
            <div class="order-1 lg:order-2 space-y-6">
                <h2 class="text-3xl font-bold sm:text-4xl text-transparent bg-clip-text bg-gradient-to-r from-pink-600 via-purple-600 to-amber-500">Características de la Piñata Bolita</h2>
                <div class="h-1 w-20 bg-yellow-400 rounded-full"></div>
                <p class="text-lg text-[#6a0973] font-medium leading-relaxed">
                    En <strong class="text-[#D90D98]">Piñatas Bolita</strong>, donde la tradición se encuentra con el diseño, creamos piñatas de la más alta calidad para que tus celebraciones sean inolvidables.
                </p>
                <div class="space-y-3">
                    <div class="p-4 bg-white/40 backdrop-blur-sm rounded-xl border border-white/40 shadow-sm">
                        <p class="text-sm text-[#6a0973] font-medium"><strong class="text-[#D90D98]">Estructura Reforzada:</strong> base de papel kraft de alta resistencia y cartón reforzado que mantiene su forma y resiste la emoción del juego.</p>
                    </div>
                    <div class="p-4 bg-white/40 backdrop-blur-sm rounded-xl border border-white/40 shadow-sm">
                        <p class="text-sm text-[#6a0973] font-medium"><strong class="text-[#D90D98]">Colores Vibrantes y Seguros:</strong> pinturas acrílicas-vinílicas de primera calidad, intensas y seguras para los niños.</p>
                    </div>
                    <div class="p-4 bg-white/40 backdrop-blur-sm rounded-xl border border-white/40 shadow-sm">
                        <p class="text-sm text-[#6a0973] font-medium"><strong class="text-[#D90D98]">Proceso Artesanal:</strong> pintura 100% manual aplicada con técnicas de precisión para un acabado perfecto y uniforme.</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="pt-16">
            <p class="text-center text-lg text-[#6a0973] font-medium leading-relaxed mb-8 mt-12">
                <strong class="text-[#D90D98]">Tamaño Ideal:</strong> pensada para ser el punto focal de cualquier evento.
            </p>
            <div class="grid grid-cols-3 gap-4 max-w-3xl mx-auto">
                <div class="p-3 bg-white/40 backdrop-blur-sm rounded-xl border border-white/40 shadow-sm text-center">
                    <span class="block text-2xl font-bold text-[#D90D98]">80 cm</span>
                    <span class="text-xs text-[#6a0973] font-semibold">Alto</span>
                </div>
                <div class="p-3 bg-white/40 backdrop-blur-sm rounded-xl border border-white/40 shadow-sm text-center">
                    <span class="block text-2xl font-bold text-[#D90D98]">50 cm</span>
                    <span class="text-xs text-[#6a0973] font-semibold">Ancho</span>
                </div>
                <div class="p-3 bg-white/40 backdrop-blur-sm rounded-xl border border-white/40 shadow-sm text-center">
                    <span class="block text-2xl font-bold text-[#D90D98]">50 cm</span>
                    <span class="text-xs text-[#6a0973] font-semibold">Largo</span>
                </div>
            </div>
            <p class="text-center text-sm text-[#6a0973] font-medium mt-6 max-w-2xl mx-auto">
                <strong class="text-[#D90D98]">Detalles de Lujo:</strong> foami y fieltro de primera calidad para caritas, ojos y boca, con acabados suaves y amigables.
            </p>
        </div>

        <div class="text-center max-w-2xl mx-auto mt-20">
            <p class="text-lg text-[#D90D98] font-bold leading-relaxed">
                Piñatas Bolita: Donde la Tradición se Encuentra con el Diseño.
            </p>
        </div>

    </div>
</section>

    <!-- SECCIÓN CATÁLOGO -->
    <section id="catalogo" class="py-20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col md:flex-row md:items-end justify-between mb-12 gap-6">
                <div>
                    <h2 class="text-3xl font-bold sm:text-4xl text-transparent bg-clip-text bg-gradient-to-r from-pink-600 via-purple-600 to-amber-500">Nuestro Catálogo</h2>
                    <p class="text-lg text-[#6a0973] font-medium leading-relaxed">Explora nuestras colecciones exclusivas. Usa las flechas para navegar en cada sección.</p>
                </div>
                <div class="relative w-full md:w-80">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </span>
                    <input type="text" id="buscador" placeholder="Buscar piñata... (ej. Unicornio, Lele)" class="w-full pl-10 pr-4 py-3 bg-white border border-slate-200 rounded-2xl focus:outline-none focus:ring-2 focus:ring-pink-500 focus:border-transparent shadow-sm text-sm transition text-slate-800">
                </div>
            </div>

            <!-- Contenedor Resultados de Búsqueda -->
            <div id="resultados-busqueda" class="hidden mb-12 bg-white/30 backdrop-blur-md p-6 rounded-3xl border border-white/40 shadow-sm">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-bold text-xl text-[#6a0973]">Resultados de búsqueda</h3>
                    <button id="limpiar-busqueda" class="text-sm text-pink-600 font-semibold hover:underline">Ver todo el catálogo</button>
                </div>
                <div id="grid-busqueda" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6"></div>
            </div>

            <div id="bloques-catalogo" class="space-y-16">
                <noscript>
                    <div class="text-center py-12 px-6 bg-white/60 rounded-3xl border border-white/50">
                        <p class="text-[#6a0973] font-semibold">Activa JavaScript en tu navegador para ver nuestro catálogo completo de piñatas, o contáctanos directo por WhatsApp para conocer nuestros diseños disponibles.</p>
                    </div>
                </noscript>
                <!-- Novedades -->
                <div class="section-carrusel" data-categoria="novedad">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center space-x-3">
                            <span class="text-2xl">✨</span>
                            <h3 class="text-2xl font-bold sm:text-3xl text-transparent bg-clip-text bg-gradient-to-r from-pink-600 via-purple-600 to-amber-500">Nuevos Lanzamientos</h3>
                        </div>
                        <div class="flex space-x-2">
                            <button class="btn-prev w-10 h-10 rounded-full border border-pink-500/30 bg-white/60 hover:bg-white text-pink-600 flex items-center justify-center transition shadow-sm">
                                <i class="fa-solid fa-chevron-left"></i>
                            </button>
                            <button class="btn-next w-10 h-10 rounded-full border border-pink-500/30 bg-white/60 hover:bg-white text-pink-600 flex items-center justify-center transition shadow-sm">
                                <i class="fa-solid fa-chevron-right"></i>
                            </button>
                        </div>
                    </div>
                    <div class="wrapper-cards flex gap-6 overflow-x-auto no-scrollbar scroll-smooth snap-x pb-4"></div>
                </div>

                <!-- Línea -->
                <div class="section-carrusel" data-categoria="linea">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center space-x-3">
                            <span class="text-2xl">🎈</span>
                            <h3 class="text-2xl font-bold sm:text-3xl text-transparent bg-clip-text bg-gradient-to-r from-pink-600 via-purple-600 to-amber-500">Piñatas que nos piden</h3>
                        </div>
                        <div class="flex space-x-2">
                            <button class="btn-prev w-10 h-10 rounded-full border border-pink-500/30 bg-white/60 hover:bg-white text-pink-600 flex items-center justify-center transition shadow-sm">
                                <i class="fa-solid fa-chevron-left"></i>
                            </button>
                            <button class="btn-next w-10 h-10 rounded-full border border-pink-500/30 bg-white/60 hover:bg-white text-pink-600 flex items-center justify-center transition shadow-sm">
                                <i class="fa-solid fa-chevron-right"></i>
                            </button>
                        </div>
                    </div>
                    <div class="wrapper-cards flex gap-6 overflow-x-auto no-scrollbar scroll-smooth snap-x pb-4"></div>
                </div>

                <!-- Fiestas Patrias -->
                <div class="section-carrusel" data-categoria="patrias">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center space-x-3">
                            <span class="text-2xl">🇲🇽</span>
                            <h3 class="text-2xl font-bold sm:text-3xl text-transparent bg-clip-text bg-gradient-to-r from-pink-600 via-purple-600 to-amber-500">Temporada: Fiestas Patrias</h3>
                        </div>
                        <div class="flex space-x-2">
                            <button class="btn-prev w-10 h-10 rounded-full border border-pink-500/30 bg-white/60 hover:bg-white text-pink-600 flex items-center justify-center transition shadow-sm">
                                <i class="fa-solid fa-chevron-left"></i>
                            </button>
                            <button class="btn-next w-10 h-10 rounded-full border border-pink-500/30 bg-white/60 hover:bg-white text-pink-600 flex items-center justify-center transition shadow-sm">
                                <i class="fa-solid fa-chevron-right"></i>
                            </button>
                        </div>
                    </div>
                    <div class="wrapper-cards flex gap-6 overflow-x-auto no-scrollbar scroll-smooth snap-x pb-4"></div>
                </div>

                <!-- Halloween -->
                <div class="section-carrusel" data-categoria="halloween">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center space-x-3">
                            <span class="text-2xl">🎃</span>
                            <h3 class="text-2xl font-bold sm:text-3xl text-transparent bg-clip-text bg-gradient-to-r from-pink-600 via-purple-600 to-amber-500">Día de Muertos y Halloween</h3>
                        </div>
                        <div class="flex space-x-2">
                            <button class="btn-prev w-10 h-10 rounded-full border border-pink-500/30 bg-white/60 hover:bg-white text-pink-600 flex items-center justify-center transition shadow-sm">
                                <i class="fa-solid fa-chevron-left"></i>
                            </button>
                            <button class="btn-next w-10 h-10 rounded-full border border-pink-500/30 bg-white/60 hover:bg-white text-pink-600 flex items-center justify-center transition shadow-sm">
                                <i class="fa-solid fa-chevron-right"></i>
                            </button>
                        </div>
                    </div>
                    <div class="wrapper-cards flex gap-6 overflow-x-auto no-scrollbar scroll-smooth snap-x pb-4"></div>
                </div>

                <!-- Navideñas -->
                <div class="section-carrusel" data-categoria="navidad">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center space-x-3">
                            <span class="text-2xl">🎄</span>
                            <h3 class="text-2xl font-bold sm:text-3xl text-transparent bg-clip-text bg-gradient-to-r from-pink-600 via-purple-600 to-amber-500">Temporada: Navideñas</h3>
                        </div>
                        <div class="flex space-x-2">
                            <button class="btn-prev w-10 h-10 rounded-full border border-pink-500/30 bg-white/60 hover:bg-white text-pink-600 flex items-center justify-center transition shadow-sm">
                                <i class="fa-solid fa-chevron-left"></i>
                            </button>
                            <button class="btn-next w-10 h-10 rounded-full border border-pink-500/30 bg-white/60 hover:bg-white text-pink-600 flex items-center justify-center transition shadow-sm">
                                <i class="fa-solid fa-chevron-right"></i>
                            </button>
                        </div>
                    </div>
                    <div class="wrapper-cards flex gap-6 overflow-x-auto no-scrollbar scroll-smooth snap-x pb-4"></div>
                </div>
            </div>
        </div>
    </section>

    <!-- SECCIÓN: QUIERO SER DISTRIBUIDOR -->
    <section id="distribuidor" class="py-20 bg-white/20 backdrop-blur-md border-y border-white/30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center max-w-3xl mx-auto mb-16">
                <span class="inline-block px-4 py-1.5 bg-amber-500 text-white font-semibold text-xs rounded-full uppercase tracking-wider mb-3">Crece con Nosotros</span>
                <h2 class="text-3xl font-bold sm:text-4xl text-transparent bg-clip-text bg-gradient-to-r from-pink-600 via-purple-600 to-amber-500">¿Quieres ser Distribuidor?</h2>
                <p class="text-lg text-[#6a0973] font-medium mt-4">
                    Forma parte de nuestra red comercial y lleva la alegría y calidad artesanal de <strong class="text-[#D90D98]">Piñatas Bolita</strong> a tu negocio o ciudad.
                </p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-start">
                <!-- Beneficios -->
                <div class="bg-white/60 backdrop-blur-md p-8 rounded-3xl border border-white/50 shadow-xl space-y-6">
                    <h3 class="text-2xl font-bold text-[#6a0973] flex items-center gap-3">
                        <i class="fa-solid fa-star text-amber-500"></i> Beneficios para Distribuidores
                    </h3>
                    <ul class="space-y-4 text-slate-700">
                        <li class="flex items-start gap-3">
                            <i class="fa-solid fa-check-circle text-pink-600 text-xl mt-0.5"></i>
                            <div>
                                <strong class="text-[#6a0973]">Precios especiales de mayoreo:</strong> 
                                <p class="text-sm text-slate-600">Accede a márgenes de ganancia altamente atractivos para tu negocio.</p>
                            </div>
                        </li>
                        <li class="flex items-start gap-3">
                            <i class="fa-solid fa-check-circle text-pink-600 text-xl mt-0.5"></i>
                            <div>
                                <strong class="text-[#6a0973]">Exclusividad de zona:</strong> 
                                <p class="text-sm text-slate-600">Protección territorial sujeta a volumen de venta y cobertura.</p>
                            </div>
                        </li>
                        <li class="flex items-start gap-3">
                            <i class="fa-solid fa-check-circle text-pink-600 text-xl mt-0.5"></i>
                            <div>
                                <strong class="text-[#6a0973]">Soporte y publicidad:</strong> 
                                <p class="text-sm text-slate-600">Aparecerás en nuestra sección oficial "Dónde Comprar" recomendando tu local.</p>
                            </div>
                        </li>
                        <li class="flex items-start gap-3">
                            <i class="fa-solid fa-check-circle text-pink-600 text-xl mt-0.5"></i>
                            <div>
                                <strong class="text-[#6a0973]">Catálogos y colecciones de temporada:</strong> 
                                <p class="text-sm text-slate-600">Surtido constante adaptado a Fiestas Patrias, Halloween y Navidad.</p>
                            </div>
                        </li>
                    </ul>
                </div>

                <!-- Requisitos y Formulario Rápido -->
                <div class="bg-white/60 backdrop-blur-md p-8 rounded-3xl border border-white/50 shadow-xl space-y-6">
                    <h3 class="text-2xl font-bold text-[#6a0973] flex items-center gap-3">
                        <i class="fa-solid fa-clipboard-list text-pink-600"></i> Requisitos Básicos
                    </h3>
                    <ul class="space-y-3 text-slate-700 text-sm">
                        <li class="flex items-center gap-2">
                            <i class="fa-solid fa-arrow-right text-pink-600"></i> Contar con local comercial establecido o negocio afín (fiestas, regalos, tiendas de autoservicio).
                        </li>
                        <li class="flex items-center gap-2">
                            <i class="fa-solid fa-arrow-right text-pink-600"></i> Realizar un pedido mínimo inicial de mayoreo.
                        </li>
                        <li class="flex items-center gap-2">
                            <i class="fa-solid fa-arrow-right text-pink-600"></i> Compromiso de mantener los estándares de calidad y presentación de la marca.
                        </li>
                    </ul>

                    <div class="pt-4 border-t border-slate-200/60">
                        <p class="text-sm text-[#6a0973] font-bold mb-3">¿Cumples los requisitos? ¡Contáctanos directo por WhatsApp!</p>
                        <a href="https://wa.me/525551017159?text=Hola,%20me%20interesa%20ser%20distribuidor%20autorizado%20de%20Pi%C3%B1atas%20Bolita." 
                           target="_blank" 
                           rel="noopener noreferrer" 
                           class="w-full py-3.5 bg-green-500 hover:bg-green-600 text-white font-bold rounded-xl shadow-md transition flex items-center justify-center gap-2 text-sm uppercase tracking-wider">
                            <i class="fa-brands fa-whatsapp text-lg"></i> Solicitar Distribución por WhatsApp
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- SECCIÓN: SOY DISTRIBUIDOR (PEDIDOS POR CORREO CON CAPTCHA) -->
    <section id="soy-distribuidor" class="py-20 bg-white/30 backdrop-blur-md border-b border-white/30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center max-w-3xl mx-auto mb-12">
                <span class="inline-block px-4 py-1.5 bg-pink-600 text-white font-semibold text-xs rounded-full uppercase tracking-wider mb-3">Portal de Pedidos</span>
                <h2 class="text-3xl font-bold sm:text-4xl text-transparent bg-clip-text bg-gradient-to-r from-pink-600 via-purple-600 to-amber-500">Soy Distribuidor: Quiero hacer un pedido</h2>
                <p class="text-lg text-[#6a0973] font-medium mt-4">
                    Selecciona las cantidades que requieres de cada modelo y envía tu pedido directamente a <strong class="text-[#D90D98]">Piñatas Bolita</strong>.
                </p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Lista de productos para solicitar -->
                <div class="lg:col-span-2 bg-white/80 backdrop-blur-md p-6 sm:p-8 rounded-3xl border border-white/60 shadow-xl space-y-6">
                    <h3 class="text-xl font-bold text-[#6a0973] flex items-center gap-2">
                        <i class="fa-solid fa-list-check text-pink-600"></i> Selecciona tus cantidades por modelo
                    </h3>
                    <div id="lista-pedido-distribuidor" class="space-y-4 max-h-[500px] overflow-y-auto pr-2">
                        <!-- Se llena dinámicamente con JavaScript -->
                    </div>
                </div>

                <!-- Formulario y Botón de Envío por Correo con CAPTCHA -->
                <div class="bg-white/80 backdrop-blur-md p-6 sm:p-8 rounded-3xl border border-white/60 shadow-xl space-y-6 h-fit sticky top-28">
                    <h3 class="text-xl font-bold text-[#6a0973] flex items-center gap-2">
                        <i class="fa-solid fa-paper-plane text-amber-500"></i> Enviar Pedido
                    </h3>
                    <form id="form-pedido-distribuidor" class="space-y-4 text-sm">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Nombre del Negocio/Distribuidor</label>
                            <input type="text" id="pedido-negocio" required placeholder="Ej. Fiesta Express" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-slate-800 focus:outline-none focus:ring-2 focus:ring-pink-500">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Nombre del Responsable</label>
                            <input type="text" id="pedido-responsable" required placeholder="Tu nombre" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-slate-800 focus:outline-none focus:ring-2 focus:ring-pink-500">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Teléfono / WhatsApp</label>
                            <input type="tel" id="pedido-telefono" required inputmode="numeric" pattern="[0-9]{10}" maxlength="10" placeholder="10 dígitos" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-slate-800 focus:outline-none focus:ring-2 focus:ring-pink-500">
                        </div>

                        <!-- CAPTCHA Matemático para Distribuidores (Generado por PHP) -->
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Verificación de seguridad</label>
                            <div class="flex items-center gap-3">
                                <span id="pregunta-captcha-distribuidor" class="bg-pink-100 text-pink-700 font-bold px-4 py-2.5 rounded-xl border border-pink-200 select-none text-sm">
                                    ¿Cuánto es <?php echo $d_num1; ?> + <?php echo $d_num2; ?>?
                                </span>
                                <input type="number" id="respuesta-captcha-distribuidor" required placeholder="Resultado" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-slate-800 focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm transition shadow-sm">
                            </div>
                        </div>

                        <div class="pt-2 border-t border-slate-200 flex justify-between items-center font-bold text-base text-[#6a0973]">
                            <span>Total de piezas:</span>
                            <span id="total-piezas" class="text-pink-600 text-xl">0</span>
                        </div>
                        <button type="submit" class="w-full py-4 bg-gradient-to-r from-pink-500 to-purple-600 hover:from-pink-600 hover:to-purple-700 text-white font-bold rounded-xl shadow-lg transition flex items-center justify-center gap-2 text-sm uppercase tracking-wider transform hover:-translate-y-0.5">
                            <i class="fa-solid fa-envelope text-lg"></i> Enviar Pedido por Correo
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <!-- SECCIÓN: DÓNDE COMPRAR -->
    <section id="donde-comprar" class="py-20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center max-w-3xl mx-auto mb-16">
                <span class="inline-block px-4 py-1.5 bg-pink-600 text-white font-semibold text-xs rounded-full uppercase tracking-wider mb-3">Puntos de Venta</span>
                <h2 class="text-3xl font-bold sm:text-4xl text-transparent bg-clip-text bg-gradient-to-r from-pink-600 via-purple-600 to-amber-500">¿Dónde Comprar?</h2>
                <p class="text-lg text-[#6a0973] font-medium mt-4">
                    Encuentra nuestras piñatas originales con nuestros distribuidores autorizados.
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                <!-- Distribuidor 1: Navifiesta -->
                <div class="bg-white/70 backdrop-blur-md p-6 rounded-3xl border border-white/60 shadow-lg flex flex-col justify-between hover:shadow-2xl transition">
                    <div class="space-y-4">
                        <div class="h-20 bg-white rounded-2xl p-2 flex items-center justify-center border border-slate-100 shadow-sm">
                            <img src="https://www.pinatasbolita.com/imagenes/Navifiesta.jpg" alt="Navifiesta" loading="lazy" class="max-h-full max-w-full object-contain">
                        </div>
                        <div>
                            <h4 class="font-bold text-[#6a0973] text-lg">Navifiesta</h4>
                            <p class="text-xs text-slate-500 flex items-start gap-1 mt-1">
                                <i class="fa-solid fa-location-dot text-amber-500 mt-0.5"></i> 
                                <span>La tienda de Navifiesta esta ubicada en: Fray Servando Teresa de Mier 443, CP 15810, CDMX. Tel. 55 5552 5721.</span>
                            </p>
                            <p class="text-xs text-slate-600 mt-2">Distribuidor autorizado de piñatas originales Piñatas Bolita.</p>
                        </div>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100">
                        <a href="https://wa.me/525551017159?text=Hola,%20quiero%20saber%20más%20sobre%20Navifiesta." target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2.5 bg-pink-50 hover:bg-pink-500 text-pink-600 hover:text-white font-semibold text-xs rounded-xl transition">
                            Más información
                        </a>
                    </div>
                </div>

                <!-- Distribuidor 2: Somos Fiesta -->
                <div class="bg-white/70 backdrop-blur-md p-6 rounded-3xl border border-white/60 shadow-lg flex flex-col justify-between hover:shadow-2xl transition">
                    <div class="space-y-4">
                        <div class="h-20 bg-white rounded-2xl p-2 flex items-center justify-center border border-slate-100 shadow-sm">
                            <img src="https://www.pinatasbolita.com/imagenes/Somos%20Fiesta.png" alt="Somos Fiesta" loading="lazy" class="max-h-full max-w-full object-contain">
                        </div>
                        <div>
                            <h4 class="font-bold text-[#6a0973] text-lg">Somos Fiesta</h4>
                            <p class="text-xs text-slate-500 flex items-start gap-1 mt-1">
                                <i class="fa-solid fa-location-dot text-amber-500 mt-0.5"></i> 
                                <span>La tienda de Somos Fiesta esta ubicada en: Ave. Anillo de Circunvalación 1006, Local A, Col. Merced Balbuena, Venustiano Carranza, CP 15810, CDMX. Tel. 55 5339 6604. WhatsApp: 56 1126 2515.</span>
                            </p>
                            <p class="text-xs text-slate-600 mt-2">Distribuidor autorizado de piñatas originales Piñatas Bolita.</p>
                        </div>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100">
                        <a href="https://wa.me/525551017159?text=Hola,%20quiero%20saber%20más%20sobre%20Somos%20Fiesta." target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2.5 bg-pink-50 hover:bg-pink-500 text-pink-600 hover:text-white font-semibold text-xs rounded-xl transition">
                            Más información
                        </a>
                    </div>
                </div>

                <!-- Distribuidor 3: Party Day -->
                <div class="bg-white/70 backdrop-blur-md p-6 rounded-3xl border border-white/60 shadow-lg flex flex-col justify-between hover:shadow-2xl transition">
                    <div class="space-y-4">
                        <div class="h-20 bg-white rounded-2xl p-2 flex items-center justify-center border border-slate-100 shadow-sm">
                            <img src="https://www.pinatasbolita.com/imagenes/Party%20Day.png" alt="Party Day" loading="lazy" class="max-h-full max-w-full object-contain">
                        </div>
                        <div>
                            <h4 class="font-bold text-[#6a0973] text-lg">Party Day</h4>
                            <p class="text-xs text-slate-500 flex items-start gap-1 mt-1">
                                <i class="fa-solid fa-location-dot text-amber-500 mt-0.5"></i> 
                                <span>La tienda de Party Day esta ubicada en: Carretera México Toluca 3028 Local 6, El Molinito, Cuajimalpa, CDMX. Tel. 55 1028 2028. WhatsApp: 55 1028 2028.</span>
                            </p>
                            <p class="text-xs text-slate-600 mt-2">Distribuidor autorizado de piñatas originales Piñatas Bolita.</p>
                        </div>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100">
                        <a href="https://wa.me/525551017159?text=Hola,%20quiero%20saber%20más%20sobre%20Party%20Day." target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2.5 bg-pink-50 hover:bg-pink-500 text-pink-600 hover:text-white font-semibold text-xs rounded-xl transition">
                            Más información
                        </a>
                    </div>
                </div>

                <!-- Distribuidor 4: Piñatas Sedi -->
                <div class="bg-white/70 backdrop-blur-md p-6 rounded-3xl border border-white/60 shadow-lg flex flex-col justify-between hover:shadow-2xl transition">
                    <div class="space-y-4">
                        <div class="h-20 bg-white rounded-2xl p-2 flex items-center justify-center border border-slate-100 shadow-sm">
                            <img src="https://www.pinatasbolita.com/imagenes/Pi%C3%B1atas%20Sedi.jpg" alt="Piñatas Sedi" loading="lazy" class="max-h-full max-w-full object-contain">
                        </div>
                        <div>
                            <h4 class="font-bold text-[#6a0973] text-lg">Piñatas Sedi</h4>
                            <p class="text-xs text-slate-500 flex items-start gap-1 mt-1">
                                <i class="fa-solid fa-location-dot text-amber-500 mt-0.5"></i> 
                                <span>La tienda de Piñatas Sedi esta ubicada en: Av. Gustavo Baz #19, Col. Tequesquinahuac, Tlalnepantla , Estado de México City, México Tel. 55 1665 8130.</span>
                            </p>
                            <p class="text-xs text-slate-600 mt-2">Distribuidor autorizado de piñatas originales Piñatas Bolita.</p>
                        </div>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100">
                        <a href="https://wa.me/525551017159?text=Hola,%20quiero%20saber%20más%20sobre%20Pi%C3%B1atas%20Sedi." target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2.5 bg-pink-50 hover:bg-pink-500 text-pink-600 hover:text-white font-semibold text-xs rounded-xl transition">
                            Más información
                        </a>
                    </div>
                </div>

                <!-- Distribuidor 5: Caromelocos -->
                <div class="bg-white/70 backdrop-blur-md p-6 rounded-3xl border border-white/60 shadow-lg flex flex-col justify-between hover:shadow-2xl transition">
                    <div class="space-y-4">
                        <div class="h-20 bg-white rounded-2xl p-2 flex items-center justify-center border border-slate-100 shadow-sm">
                            <img src="https://www.pinatasbolita.com/imagenes/Caromelocos.jpg" alt="Caromelocos" loading="lazy" class="max-h-full max-w-full object-contain">
                        </div>
                        <div>
                            <h4 class="font-bold text-[#6a0973] text-lg">Caromelocos</h4>
                            <p class="text-xs text-slate-500 flex items-start gap-1 mt-1">
                                <i class="fa-solid fa-location-dot text-amber-500 mt-0.5"></i> 
                                <span>La tienda de Caromelocos esta ubicada en: Ave. Victoria Ote. 3613, Faja de Oro, Gustavo A. Madero, 07850, CDMX., WhatsApp: 55 4182 0681.</span>
                            </p>
                            <p class="text-xs text-slate-600 mt-2">Distribuidor autorizado de piñatas originales Piñatas Bolita.</p>
                        </div>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100">
                        <a href="https://wa.me/525551017159?text=Hola,%20quiero%20saber%20más%20sobre%20Caromelocos." target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2.5 bg-pink-50 hover:bg-pink-500 text-pink-600 hover:text-white font-semibold text-xs rounded-xl transition">
                            Más información
                        </a>
                    </div>
                </div>

                <!-- Distribuidor 6: Dulcería El Túcan -->
                <div class="bg-white/70 backdrop-blur-md p-6 rounded-3xl border border-white/60 shadow-lg flex flex-col justify-between hover:shadow-2xl transition">
                    <div class="space-y-4">
                        <div class="h-20 bg-white rounded-2xl p-2 flex items-center justify-center border border-slate-100 shadow-sm">
                            <img src="https://www.pinatasbolita.com/imagenes/Tucan.jpg" alt="Dulcería El Túcan" loading="lazy" class="max-h-full max-w-full object-contain">
                        </div>
                        <div>
                            <h4 class="font-bold text-[#6a0973] text-lg">Dulcería El Túcan</h4>
                            <p class="text-xs text-slate-500 flex items-start gap-1 mt-1">
                                <i class="fa-solid fa-location-dot text-amber-500 mt-0.5"></i> 
                                <span>La tienda de Dulcería El Túcan esta ubicada en: Ave. Ignacio Zaragoza 1218, Iztacalco, CDMX., Tel: 55 3958 1609.</span>
                            </p>
                            <p class="text-xs text-slate-600 mt-2">Distribuidor autorizado de piñatas originales Piñatas Bolita.</p>
                        </div>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100">
                        <a href="https://wa.me/525551017159?text=Hola,%20quiero%20saber%20más%20sobre%20Dulcería%20El%20Túcan." target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2.5 bg-pink-50 hover:bg-pink-500 text-pink-600 hover:text-white font-semibold text-xs rounded-xl transition">
                            Más información
                        </a>
                    </div>
                </div>

                <!-- Distribuidor 7: Party Store Del Valle -->
                <div class="bg-white/70 backdrop-blur-md p-6 rounded-3xl border border-white/60 shadow-lg flex flex-col justify-between hover:shadow-2xl transition">
                    <div class="space-y-4">
                        <div class="h-20 bg-white rounded-2xl p-2 flex items-center justify-center border border-slate-100 shadow-sm">
                            <img src="https://www.pinatasbolita.com/imagenes/PartyStore.png" alt="Party Store Del Valle" loading="lazy" class="max-h-full max-w-full object-contain">
                        </div>
                        <div>
                            <h4 class="font-bold text-[#6a0973] text-lg">Party Store Del Valle</h4>
                            <p class="text-xs text-slate-500 flex items-start gap-1 mt-1">
                                <i class="fa-solid fa-location-dot text-amber-500 mt-0.5"></i> 
                                <span>La tienda de Party Store Del Valle esta ubicada en: San Francisco 1701-Loc E, Colonia del Valle Centro, Benito Juárez, C.P. 03100, CDMX., Tel: 55 5524 9737.</span>
                            </p>
                            <p class="text-xs text-slate-600 mt-2">Distribuidor autorizado de piñatas originales Piñatas Bolita.</p>
                        </div>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100">
                        <a href="https://wa.me/525551017159?text=Hola,%20quiero%20saber%20más%20sobre%20Party%20Store%20Del%20Valle." target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2.5 bg-pink-50 hover:bg-pink-500 text-pink-600 hover:text-white font-semibold text-xs rounded-xl transition">
                            Más información
                        </a>
                    </div>
                </div>

                <!-- Distribuidor 8: Party Store Lomas Verdes -->
                <div class="bg-white/70 backdrop-blur-md p-6 rounded-3xl border border-white/60 shadow-lg flex flex-col justify-between hover:shadow-2xl transition">
                    <div class="space-y-4">
                        <div class="h-20 bg-white rounded-2xl p-2 flex items-center justify-center border border-slate-100 shadow-sm">
                            <img src="https://www.pinatasbolita.com/imagenes/PartyStore.png" alt="Party Store Lomas Verdes" loading="lazy" class="max-h-full max-w-full object-contain">
                        </div>
                        <div>
                            <h4 class="font-bold text-[#6a0973] text-lg">Party Store Lomas Verdes</h4>
                            <p class="text-xs text-slate-500 flex items-start gap-1 mt-1">
                                <i class="fa-solid fa-location-dot text-amber-500 mt-0.5"></i> 
                                <span>La tienda de Party Store Lomas Verdes esta ubicada en: Ave. Lomas Verdes 375. Lomas Verdes Alteña II, C.P. 53127, Naucalpan de Juárez Estado de México., Tel: 55 1735 5143.</span>
                            </p>
                            <p class="text-xs text-slate-600 mt-2">Distribuidor autorizado de piñatas originales Piñatas Bolita.</p>
                        </div>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100">
                        <a href="https://wa.me/525551017159?text=Hola,%20quiero%20saber%20más%20sobre%20Party%20Store%20Lomas%20Verdes." target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2.5 bg-pink-50 hover:bg-pink-500 text-pink-600 hover:text-white font-semibold text-xs rounded-xl transition">
                            Más información
                        </a>
                    </div>
                </div>
                <!-- Distribuidor 9: Somos Fiesta Sucursal Regina -->
                <div class="bg-white/70 backdrop-blur-md p-6 rounded-3xl border border-white/60 shadow-lg flex flex-col justify-between hover:shadow-2xl transition">
                    <div class="space-y-4">
                        <div class="h-20 bg-white rounded-2xl p-2 flex items-center justify-center border border-slate-100 shadow-sm">
                            <img src="https://www.pinatasbolita.com/imagenes/Somos%20Fiesta.png" alt="Somos Fiesta" loading="lazy" class="max-h-full max-w-full object-contain">
                        </div>
                        <div>
                            <h4 class="font-bold text-[#6a0973] text-lg">Somos Fiesta Sucursal Regina Centro Histórico CDMX</h4>
                            <p class="text-xs text-slate-500 flex items-start gap-1 mt-1">
                                <i class="fa-solid fa-location-dot text-amber-500 mt-0.5"></i> 
                                <span>La tienda de Somos Fiesta esta ubicada en: Regina 129, Local D, Col. Centro Histórico, Cuauhtémoc, CP 06000, CDMX. Tel. 55 5862 8632.</span>
                            </p>
                            <p class="text-xs text-slate-600 mt-2">Distribuidor autorizado de piñatas originales Piñatas Bolita.</p>
                        </div>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100">
                        <a href="https://wa.me/525551017159?text=Hola,%20quiero%20saber%20más%20sobre%20Somos%20Fiesta%20Regina." target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2.5 bg-pink-50 hover:bg-pink-500 text-pink-600 hover:text-white font-semibold text-xs rounded-xl transition">
                            Más información
                        </a>
                    </div>
                </div>

                <!-- Distribuidor 10: Mundo Bolita -->
                <div class="bg-white/70 backdrop-blur-md p-6 rounded-3xl border border-white/60 shadow-lg flex flex-col justify-between hover:shadow-2xl transition">
                    <div class="space-y-4">
                        <div class="h-20 bg-white rounded-2xl p-2 flex items-center justify-center border border-slate-100 shadow-sm">
                            <img src="https://www.pinatasbolita.com/imagenes/Mundo%20Bolita.jpg" alt="Mundo Bolita" loading="lazy" class="max-h-full max-w-full object-contain">
                        </div>
                        <div>
                            <h4 class="font-bold text-[#6a0973] text-lg">Mundo Bolita</h4>
                            <p class="text-xs text-slate-500 flex items-start gap-1 mt-1">
                                <i class="fa-solid fa-location-dot text-amber-500 mt-0.5"></i> 
                                <span>La tienda de Mundo Bolita esta ubicada en: Andador España, Col. Centro Urbano, Cuautitlan Izcalli, CP 54700, Estado de México. Tel. 55 5868 9360.</span>
                            </p>
                            <p class="text-xs text-slate-600 mt-2">Distribuidor autorizado de piñatas originales Piñatas Bolita.</p>
                        </div>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100">
                        <a href="https://wa.me/525551017159?text=Hola,%20quiero%20saber%20más%20sobre%20Mundo%20Bolita." target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2.5 bg-pink-50 hover:bg-pink-500 text-pink-600 hover:text-white font-semibold text-xs rounded-xl transition">
                            Más información
                        </a>
                    </div>
                </div>

                <!-- Distribuidor 11: Gallery Fiesta -->
                <div class="bg-white/70 backdrop-blur-md p-6 rounded-3xl border border-white/60 shadow-lg flex flex-col justify-between hover:shadow-2xl transition">
                    <div class="space-y-4">
                        <div class="h-20 bg-white rounded-2xl p-2 flex items-center justify-center border border-slate-100 shadow-sm">
                            <img src="https://www.pinatasbolita.com/imagenes/Gallery%20Fiesta.jpg" alt="Gallery Fiesta" loading="lazy" class="max-h-full max-w-full object-contain">
                        </div>
                        <div>
                            <h4 class="font-bold text-[#6a0973] text-lg">Gallery Fiesta</h4>
                            <p class="text-xs text-slate-500 flex items-start gap-1 mt-1">
                                <i class="fa-solid fa-location-dot text-amber-500 mt-0.5"></i> 
                                <span>La tienda de Gallery Fiesta esta ubicada en: Calzada Melchor Ocampo 342, Cuauhtémoc, CP 06500, CDMX. Tel. 55 6505 2330.</span>
                            </p>
                            <p class="text-xs text-slate-600 mt-2">Distribuidor autorizado de piñatas originales Piñatas Bolita.</p>
                        </div>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100">
                        <a href="https://wa.me/525551017159?text=Hola,%20quiero%20saber%20más%20sobre%20Gallery%20Fiesta." target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2.5 bg-pink-50 hover:bg-pink-500 text-pink-600 hover:text-white font-semibold text-xs rounded-xl transition">
                            Más información
                        </a>
                    </div>
                </div>

                <!-- Distribuidor 12: Mercado de Jamaica -->
                <div class="bg-white/70 backdrop-blur-md p-6 rounded-3xl border border-white/60 shadow-lg flex flex-col justify-between hover:shadow-2xl transition">
                    <div class="space-y-4">
                        <div class="h-20 bg-white rounded-2xl p-2 flex items-center justify-center border border-slate-100 shadow-sm">
                            <img src="https://www.pinatasbolita.com/imagenes/Mercado%20Jamaica.svg" alt="Mercado de Jamaica" loading="lazy" class="max-h-full max-w-full object-contain">
                        </div>
                        <div>
                            <h4 class="font-bold text-[#6a0973] text-lg">Mercado de Jamaica</h4>
                            <p class="text-xs text-slate-500 flex items-start gap-1 mt-1">
                                <i class="fa-solid fa-location-dot text-amber-500 mt-0.5"></i> 
                                <span>El distribuidor esta dentro del Mercado de Jamaica ubicado en: Ave. Congreso de la Unión y la Ave. Morelos, Colonia Jamaica, Venustiano Carranza, al sureste del Centro Histórico, CDMX.</span>
                            </p>
                            <p class="text-xs text-slate-600 mt-2">Distribuidor autorizado de piñatas originales Piñatas Bolita.</p>
                        </div>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100">
                        <a href="https://wa.me/525551017159?text=Hola,%20quiero%20saber%20más%20sobre%20Mercado%20Jamaica." target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2.5 bg-pink-50 hover:bg-pink-500 text-pink-600 hover:text-white font-semibold text-xs rounded-xl transition">
                            Más información
                        </a>
                    </div>
                </div>

                <!-- Distribuidor 13: Somos Fiesta Sucursal Aguascalientes -->
                <div class="bg-white/70 backdrop-blur-md p-6 rounded-3xl border border-white/60 shadow-lg flex flex-col justify-between hover:shadow-2xl transition">
                    <div class="space-y-4">
                        <div class="h-20 bg-white rounded-2xl p-2 flex items-center justify-center border border-slate-100 shadow-sm">
                            <img src="https://www.pinatasbolita.com/imagenes/Somos%20Fiesta.png" alt="Somos Fiesta" loading="lazy" class="max-h-full max-w-full object-contain">
                        </div>
                        <div>
                            <h4 class="font-bold text-[#6a0973] text-lg">Somos Fiesta Sucursal Aguascalientes</h4>
                            <p class="text-xs text-slate-500 flex items-start gap-1 mt-1">
                                <i class="fa-solid fa-location-dot text-amber-500 mt-0.5"></i> 
                                <span>La tienda de Somos Fiesta esta ubicada en: Ave. José María Chávez 446-A, Col. Centro, CP 20000, Aguascalientes, Aguascalientes. Tel. 449 9155 980.</span>
                            </p>
                            <p class="text-xs text-slate-600 mt-2">Distribuidor autorizado de piñatas originales Piñatas Bolita.</p>
                        </div>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100">
                        <a href="https://wa.me/525551017159?text=Hola,%20quiero%20saber%20más%20sobre%20Somos%20Fiesta%20Aguascalientes." target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2.5 bg-pink-50 hover:bg-pink-500 text-pink-600 hover:text-white font-semibold text-xs rounded-xl transition">
                            Más información
                        </a>
                    </div>
                </div>

                <!-- Distribuidor 14: Pippo´s Party Puebla -->
                <div class="bg-white/70 backdrop-blur-md p-6 rounded-3xl border border-white/60 shadow-lg flex flex-col justify-between hover:shadow-2xl transition">
                    <div class="space-y-4">
                        <div class="h-20 bg-white rounded-2xl p-2 flex items-center justify-center border border-slate-100 shadow-sm">
                            <img src="https://www.pinatasbolita.com/imagenes/Pippos.avif" alt="Pippo´s Party Puebla" loading="lazy" class="max-h-full max-w-full object-contain">
                        </div>
                        <div>
                            <h4 class="font-bold text-[#6a0973] text-lg">Pippo´s Party Puebla</h4>
                            <p class="text-xs text-slate-500 flex items-start gap-1 mt-1">
                                <i class="fa-solid fa-location-dot text-amber-500 mt-0.5"></i> 
                                <span>La tienda de Pippo´s Party Puebla esta ubicada en: Blvd de los Reyes #6244, C.P. 72821 San Andrés Cholula, Puebla , Puebla, México, Tel. 221 355 4423.</span>
                            </p>
                            <p class="text-xs text-slate-600 mt-2">Distribuidor autorizado de piñatas originales Piñatas Bolita.</p>
                        </div>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100">
                        <a href="https://wa.me/522213554423?text=Hola,%20quiero%20saber%20más%20sobre%20Pippos%20Party%20Puebla." target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2.5 bg-pink-50 hover:bg-pink-500 text-pink-600 hover:text-white font-semibold text-xs rounded-xl transition">
                            Más información
                        </a>
                    </div>
                </div>


                <!-- Distribuidor 15: En USA - M&B Master Distributors LLC -->
                <div class="bg-white/70 backdrop-blur-md p-6 rounded-3xl border border-white/60 shadow-lg flex flex-col justify-between hover:shadow-2xl transition">
                    <div class="space-y-4">
                        <div class="h-20 bg-white rounded-2xl p-2 flex items-center justify-center border border-slate-100 shadow-sm">
                            <img src="https://www.pinatasbolita.com/imagenes/Master.jpg" alt="M&B Master Distributors" loading="lazy" class="max-h-full max-w-full object-contain">
                        </div>
                        <div>
                            <h4 class="font-bold text-[#6a0973] text-lg">M&amp;B Master Distributors LLC</h4>
                            <p class="text-xs text-slate-500 flex items-start gap-1 mt-1">
                                <i class="fa-solid fa-location-dot text-amber-500 mt-0.5"></i> 
                                <span>El representante en USA se ubica en: 6830 N Eldridge Pkwy Ste 406 / Houston Texas, 77041, Estado Unidos de America, USA Tel. (832)-6003787 / (832) 7975056 / (832) 433 4092.</span>
                            </p>
                            <p class="text-xs text-slate-600 mt-2">Representante de Piñatas Bolita en USA.</p>
                        </div>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100">
                        <a href="https://wa.me/18326003787?text=Hola,%20quiero%20saber%20más%20sobre%20M%26B%20Master%20Distributors." target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2.5 bg-pink-50 hover:bg-pink-500 text-pink-600 hover:text-white font-semibold text-xs rounded-xl transition">
                            Más información
                        </a>
                    </div>
                </div>

                <!-- Sucursal Querétaro -->
                <div class="bg-white/70 backdrop-blur-md p-6 rounded-3xl border border-white/60 shadow-lg flex flex-col justify-between hover:shadow-2xl transition">
                    <div class="space-y-3">
                        <div class="h-20 bg-white rounded-2xl p-2 flex items-center justify-center border border-slate-100 shadow-sm">
                            <img src="https://www.pinatasbolita.com/Logo%20Pi%C3%B1atas%20Bolita%20Final.jpg" alt="Piñatas Bolita" loading="lazy" class="max-h-full max-w-full object-contain">
                        </div>
                        <div>
                            <h4 class="font-bold text-[#6a0973] text-lg">Piñatas Bolita (Querétaro)</h4>
                            <p class="text-xs text-slate-500 flex items-start gap-1">
                                <i class="fa-solid fa-location-dot text-amber-500 mt-0.5"></i> 
                                <span>Calle Espiga #135, Colonia El Sol, Querétaro, Qro. CP. 76113</span>
                            </p>
                            <p class="text-xs text-slate-600 mt-2">Nuestra ubicación en Querétaro para atención y pedidos directos.</p>
                        </div>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100 flex flex-col gap-2">
                        <a href="https://maps.app.goo.gl/9oYT8Xh7g8Y5AwXP9" target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2 bg-amber-50 hover:bg-amber-500 text-amber-700 hover:text-white font-semibold text-xs rounded-xl transition">
                            Ver en Google Maps
                        </a>
                        <a href="https://g.co/kgs/DjM3t5T" target="_blank" rel="noopener noreferrer" class="block text-center w-full py-2 bg-slate-50 hover:bg-slate-200 text-slate-700 font-semibold text-xs rounded-xl transition">
                            Sitio Web Querétaro
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- SECCIÓN CONTACTO -->
    <section id="contacto" class="py-20 relative overflow-hidden">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-12">
                <div class="space-y-6">
                    <h2 class="text-3xl font-bold sm:text-4xl text-transparent bg-clip-text bg-gradient-to-r from-pink-600 via-purple-600 to-amber-500">¿Quieres contactarnos?</h2>
                    <p class="text-lg text-[#6a0973] font-medium leading-relaxed">
                        Escríbenos para darte información, cotizar las piñatas que deseas o tus pedidos de mayoreo. <strong class="text-[#D90D98]">¡Con gusto estamos para servirte!</strong>
                    </p>
                    <div class="space-y-4 pt-4">
                        <!-- WhatsApp Directo -->
                        <div class="flex items-center space-x-4">
                            <div class="w-12 h-12 rounded-xl bg-white/40 backdrop-blur-sm flex items-center justify-center text-green-600 text-xl border border-white/40 shadow-sm">
                                <i class="fa-brands fa-whatsapp"></i>
                            </div>
                            <div>
                                <p class="text-sm text-[#6a0973] font-bold">WhatsApp Directo</p>
                                <a href="https://wa.me/525551017159?text=Hola,%20me%20gustaría%20información%20sobre%20sus%20piñatas." target="_blank" rel="noopener noreferrer" class="text-lg text-pink-600 hover:text-[#6a0973] transition font-semibold">55 5101 7159</a>
                            </div>
                        </div>

                        <!-- Correo -->
                        <div class="flex items-center space-x-4">
                            <div class="w-12 h-12 rounded-xl bg-white/40 backdrop-blur-sm flex items-center justify-center text-pink-600 text-xl border border-white/40 shadow-sm">
                                <i class="fa-solid fa-envelope"></i>
                            </div>
                            <div>
                                <p class="text-sm text-[#6a0973] font-bold">Correo Electrónico</p>
                                <a href="mailto:contacto@pinatasbolita.com" class="text-lg text-pink-600 hover:text-[#6a0973] transition font-semibold">contacto@pinatasbolita.com</a>
                            </div>
                        </div>

                        <!-- Ubicación 1: Estado de México -->
                        <div class="flex items-start space-x-4">
                            <div class="w-12 h-12 rounded-xl bg-white/40 backdrop-blur-sm flex items-center justify-center text-amber-600 text-xl border border-white/40 shadow-sm mt-1">
                                <i class="fa-solid fa-location-dot"></i>
                            </div>
                            <div>
                                <p class="text-sm text-[#6a0973] font-bold">Ubicación de la Planta en el Edo. de México</p>
                                <p class="text-base text-pink-600 font-semibold">Cuautitlán Izcalli, Estado de México, México</p>
                            </div>
                        </div>

                        <!-- Ubicación 2: Querétaro -->
                        <div class="flex items-start space-x-4">
                            <div class="w-12 h-12 rounded-xl bg-white/40 backdrop-blur-sm flex items-center justify-center text-pink-600 text-xl border border-white/40 shadow-sm mt-1">
                                <i class="fa-solid fa-map-pin"></i>
                            </div>
                            <div>
                                <p class="text-sm text-[#6a0973] font-bold">Ubicación en Querétaro</p>
                                <p class="text-base text-pink-600 font-semibold">Calle Espiga #135, Colonia El Sol, Querétaro, Qro. CP. 76113</p>
                                <div class="flex flex-wrap gap-2 mt-2">
                                    <a href="https://maps.app.goo.gl/9oYT8Xh7g8Y5AwXP9" target="_blank" rel="noopener noreferrer" class="text-xs font-bold text-pink-600 hover:underline flex items-center gap-1">
                                        <i class="fa-solid fa-map-location-dot"></i> Abrir en Google Maps
                                    </a>
                                    <span class="text-slate-300">|</span>
                                    <a href="https://g.co/kgs/DjM3t5T" target="_blank" rel="noopener noreferrer" class="text-xs font-bold text-pink-600 hover:underline flex items-center gap-1">
                                        <i class="fa-brands fa-google"></i> Sitio Web Querétaro
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- MAPA DE UBICACIÓN -->
                    <div class="mt-6 overflow-hidden rounded-2xl border-4 border-white shadow-xl h-64 w-full">
                        <iframe 
                            src="https://maps.google.com/maps?q=19.662459,-99.226686&z=15&output=embed" 
                            width="100%" 
                            height="100%" 
                            style="border:0;" 
                            allowfullscreen="" 
                            loading="lazy" 
                            referrerpolicy="no-referrer-when-downgrade"
                            title="Ubicación de Piñatas Bolita">
                        </iframe>
                    </div>

                    <div class="pt-6">
                        <p class="text-sm font-bold text-[#6a0973] mb-3">Síguenos en nuestras redes:</p>
                        <div class="flex space-x-4">
                            <!-- Facebook -->
                            <a href="https://www.facebook.com/share/1AzJCevaqL/" target="_blank" rel="noopener noreferrer" class="w-10 h-10 rounded-xl bg-white/60 flex items-center justify-center text-[#6a0973] hover:bg-pink-500 hover:text-white transition shadow-sm" aria-label="Facebook">
                                <i class="fa-brands fa-facebook-f"></i>
                            </a>
                            <!-- Instagram -->
                            <a href="https://www.instagram.com/pinatas_bolita?igsh=eWN6cWljdWs1b21l" target="_blank" rel="noopener noreferrer" class="w-10 h-10 rounded-xl bg-white/60 flex items-center justify-center text-[#6a0973] hover:bg-pink-500 hover:text-white transition shadow-sm" aria-label="Instagram">
                                <i class="fa-brands fa-instagram"></i>
                            </a>
                            <!-- YouTube -->
                            <a href="https://www.youtube.com/@Pinatas.Bolita" target="_blank" rel="noopener noreferrer" class="w-10 h-10 rounded-xl bg-white/60 flex items-center justify-center text-[#6a0973] hover:bg-pink-500 hover:text-white transition shadow-sm" aria-label="YouTube">
                                <i class="fa-brands fa-youtube"></i>
                            </a>
                            <!-- Pinterest -->
                            <a href="https://pin.it/Tft4eWojf" target="_blank" rel="noopener noreferrer" class="w-10 h-10 rounded-xl bg-white/60 flex items-center justify-center text-[#6a0973] hover:bg-pink-500 hover:text-white transition shadow-sm" aria-label="Pinterest">
                                <i class="fa-brands fa-pinterest-p"></i>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Formulario -->
                <div class="bg-white/40 backdrop-blur-md p-8 rounded-3xl border border-white/40 shadow-xl">
                    <h3 class="text-2xl font-bold mb-4 text-[#6a0973] flex items-center gap-2">
                        <i class="fa-solid fa-paper-plane text-amber-500 text-lg"></i> Envíanos un Mensaje
                    </h3>
                    <form id="form-contacto" class="space-y-4">
                        <div>
                            <label class="block text-sm font-bold text-[#6a0973] mb-1">Nombre Completo</label>
                            <input type="text" id="nombre" required class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm transition shadow-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-bold text-[#6a0973] mb-1">WhatsApp / Teléfono</label>
                            <input type="tel" id="telefono" required inputmode="numeric" pattern="[0-9]{10}" maxlength="10" title="Por favor, ingresa un número telefónico de 10 dígitos." class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm transition shadow-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-bold text-[#6a0973] mb-1">¿Qué piñata necesitas?</label>
                            <textarea id="mensaje" rows="3" required placeholder="Cuéntanos el personaje, tamaño o idea..." class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm transition shadow-sm"></textarea>
                        </div>

                        <!-- CAPTCHA Matemático (Generado por PHP) -->
                        <div>
                            <label class="block text-sm font-bold text-[#6a0973] mb-1">Verificación de seguridad</label>
                            <div class="flex items-center gap-3">
                                <span id="pregunta-captcha" class="bg-pink-100 text-pink-700 font-bold px-4 py-2.5 rounded-xl border border-pink-200 select-none text-sm">
                                    ¿Cuánto es <?php echo $num1; ?> + <?php echo $num2; ?>?
                                </span>
                                <input type="number" id="respuesta-captcha" required placeholder="Resultado" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-slate-800 focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm transition shadow-sm">
                            </div>
                        </div>

                        <button type="submit" class="w-full py-4 bg-gradient-to-r from-pink-500 to-purple-600 hover:from-pink-600 hover:to-purple-700 text-white font-bold rounded-xl shadow-md transition transform hover:-translate-y-0.5 text-sm uppercase tracking-wider">
                            Enviar Solicitud
                        </button>
                    </form>
                </div>
            </div>

            <div class="mt-16 pt-8 border-t border-slate-300 text-center text-xs flex flex-col sm:flex-row items-center justify-between gap-4">
                <p class="text-[#6a0973] font-medium">&copy; 2026 Piñatas Bolita. Todos los derechos reservados.</p>
            </div>
        </div>
    </section>

    <!-- BOTÓN FLOTANTE DE WHATSAPP -->
    <a href="https://wa.me/525551017159?text=Hola,%20me%20interesa%20cotizar%20una%20piñata%20de%20su%20catálogo." 
       target="_blank" 
       rel="noopener noreferrer" 
       class="fixed bottom-6 right-6 z-50 bg-green-500 hover:bg-green-600 text-white w-14 h-14 rounded-full flex items-center justify-center text-3xl shadow-2xl transition transform hover:scale-110"
       aria-label="Contactar por WhatsApp">
        <i class="fa-brands fa-whatsapp"></i>
    </a>

    <!-- SYSTEM SCRIPT -->
    <script>
        // 3. INYECTAR LA BASE DE DATOS REAL DESDE PHP
        const BD_PRODUCTOS = <?php echo $json_productos; ?>;

        // Escapa texto antes de insertarlo como HTML, para evitar XSS si un
        // nombre/descripción de producto llegara a contener < > " ' &
        function escapeHTML(str) {
            const div = document.createElement('div');
            div.textContent = str ?? '';
            return div.innerHTML;
        }

        function crearTarjetaHtml(item) {
            const urlActual = window.location.origin + window.location.pathname;
            const textoCompartir = encodeURIComponent(`¡Mira esta hermosa piñata "${item.nombre}" de Piñatas Bolita! Descúbrela aquí: ${urlActual}`);
            const linkWhatsapp = `https://api.whatsapp.com/send?text=${textoCompartir}`;

            return `
                <div class="flex-none w-72 sm:w-[calc(50%-12px)] md:w-[calc(33.333%-16px)] lg:w-[calc(25%-18px)] snap-start bg-white rounded-2xl border border-slate-100 overflow-hidden shadow-sm group hover:shadow-xl transition-all duration-300 flex flex-col justify-between">
                     <div class="relative overflow-hidden h-64 bg-slate-100">
                         <img src="${item.img}" alt="Piñata de ${escapeHTML(item.nombre)} - Piñatas Bolita" class="w-full h-full object-cover transform group-hover:scale-105 transition duration-500" loading="lazy">
                     </div>
                     <div class="p-5 flex-1 flex flex-col justify-between space-y-3">
                        <div>
                            <div class="flex items-center justify-between">
                                <h4 class="font-bold text-slate-900 group-hover:text-pink-600 transition text-base leading-tight">${escapeHTML(item.nombre)}</h4>
                                <a href="${linkWhatsapp}" target="_blank" rel="noopener noreferrer" title="Compartir imagen" class="text-slate-400 hover:text-green-500 transition text-sm px-2 py-1 bg-slate-50 hover:bg-green-50 rounded-lg">
                                    <i class="fa-solid fa-share-nodes"></i>
                                </a>
                            </div>
                            <p class="text-xs text-slate-500 mt-1 line-clamp-2">${escapeHTML(item.desc)}</p>
                        </div>
                         <a href="#contacto" class="block text-center w-full py-2.5 bg-[#09cddb]/20 hover:bg-pink-500 text-[#D90D98] hover:text-white font-semibold text-xs rounded-xl transition">
                            Cotizar Piñata
                         </a>
                     </div>
                </div>
               `;
        }

        function inyectarSchemaProductos() {
            const itemListElement = BD_PRODUCTOS
                .filter((item, index, self) => index === self.findIndex(t => t.img === item.img))
                .map((item, i) => ({
                    "@type": "ListItem",
                    "position": i + 1,
                    "item": {
                        "@type": "Product",
                        "name": `Piñata de ${item.nombre}`,
                        "description": item.desc,
                        "image": item.img,
                        "brand": { "@type": "Brand", "name": "Piñatas Bolita" }
                    }
                }));

            const schema = {
                "@context": "https://schema.org",
                "@type": "ItemList",
                "name": "Catálogo de Piñatas Bolita",
                "itemListElement": itemListElement
            };

            const script = document.createElement('script');
            script.type = 'application/ld+json';
            script.id = 'schema-catalogo';
            script.textContent = JSON.stringify(schema);
            document.head.appendChild(script);
        }

        function inicializarCatalogo() {
            document.querySelectorAll('.section-carrusel').forEach(section => {
                const categoria = section.getAttribute('data-categoria');
                const wrapper = section.querySelector('.wrapper-cards');
                const productosFiltrados = BD_PRODUCTOS.filter(p => p.cat === categoria);
                
                if (productosFiltrados.length === 0) {
                    section.style.display = 'none';
                } else {
                    section.style.display = 'block';
                    wrapper.innerHTML = productosFiltrados.map(crearTarjetaHtml).join('');
                }
            });
            inyectarSchemaProductos();
        }

        function vincularCarruseles() {
            document.querySelectorAll('.section-carrusel').forEach(section => {
                const wrapper = section.querySelector('.wrapper-cards');
                const btnPrev = section.querySelector('.btn-prev');
                const btnNext = section.querySelector('.btn-next');

                btnNext.addEventListener('click', () => {
                    wrapper.scrollLeft += wrapper.offsetWidth - 50;
                });

                btnPrev.addEventListener('click', () => {
                    wrapper.scrollLeft -= wrapper.offsetWidth - 50;
                });
            });
        }

        function inicializarGeneradorPedidos() {
            const contenedorLista = document.getElementById('lista-pedido-distribuidor');
            if (!contenedorLista) return;

            const productosUnicos = Array.from(new Map(BD_PRODUCTOS.map(item => [`${item.nombre}|${item.img}`, item])).values());
            productosUnicos.sort((a, b) => a.nombre.localeCompare(b.nombre, 'es', { sensitivity: 'accent' }));

            contenedorLista.innerHTML = productosUnicos.map(item => `
                <div class="flex items-center justify-between gap-4 p-3 bg-white rounded-xl border border-slate-100 shadow-sm">
                    <div class="flex items-center space-x-3 flex-1">
                        <img src="${item.img}" alt="${escapeHTML(item.nombre)}" width="62" height="62" class="w-[62.4px] h-[62.4px] object-cover rounded-lg" loading="lazy">
                        <div>
                            <h4 class="font-bold text-slate-900 text-sm">${escapeHTML(item.nombre)}</h4>
                            <span class="text-[10px] text-pink-600 uppercase font-semibold tracking-wider">Mayoreo</span>
                        </div>
                    </div>
                    <div class="w-24">
                        <input type="number" min="0" value="0" data-nombre="${escapeHTML(item.nombre)}" class="input-cantidad-pedido w-full bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-center font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-pink-500 text-sm" onchange="calcularTotalPiezas()" oninput="calcularTotalPiezas()">
                    </div>
                </div>
            `).join('');
        }

        function calcularTotalPiezas() {
            const inputs = document.querySelectorAll('.input-cantidad-pedido');
            let total = 0;
            inputs.forEach(input => {
                const val = parseInt(input.value) || 0;
                if (val > 0) total += val;
            });
            document.getElementById('total-piezas').textContent = total;
        }

        document.getElementById('form-pedido-distribuidor').addEventListener('submit', async (e) => {
            e.preventDefault();

            const negocio = document.getElementById('pedido-negocio').value.trim();
            const responsable = document.getElementById('pedido-responsable').value.trim();
            const telefono = document.getElementById('pedido-telefono').value.trim();
            const respuestaCaptcha = document.getElementById('respuesta-captcha-distribuidor').value.trim();

            const btnSubmit = e.target.querySelector('button[type="submit"]');
            const textoOriginalBtn = btnSubmit.innerHTML;

            const inputs = document.querySelectorAll('.input-cantidad-pedido');
            let itemsSeleccionados = [];
            let totalPiezas = 0;

            inputs.forEach(input => {
                const cantidad = parseInt(input.value) || 0;
                if (cantidad > 0) {
                    const nombrePiñata = input.getAttribute('data-nombre');
                    itemsSeleccionados.push({ nombre: nombrePiñata, cantidad: cantidad });
                    totalPiezas += cantidad;
                }
            });

            if (totalPiezas === 0) {
                alert('Por favor, selecciona al menos una piñata para tu pedido de mayoreo.');
                return;
            }

            // Deshabilitar botón y mostrar estado de carga
            btnSubmit.disabled = true;
            btnSubmit.innerHTML = `<i class="fa-solid fa-spinner fa-spin text-lg"></i> Enviando pedido...`;

            itemsSeleccionados.sort((a, b) => a.nombre.localeCompare(b.nombre, 'es', { sensitivity: 'accent' }));

            let detallePedido = "";
            itemsSeleccionados.forEach(item => {
                detallePedido += `- ${item.cantidad} piezas de: ${item.nombre}\n`;
            });

            const mensajeCompleto = `PEDIDO DE MAYOREO - DISTRIBUIDOR\n\nNegocio: ${negocio}\nResponsable: ${responsable}\nTeléfono / WhatsApp: ${telefono}\nTotal de piezas: ${totalPiezas}\n\nDetalle:\n${detallePedido}`;

            const datos = new FormData();
            datos.append('nombre', `${responsable} (${negocio})`);
            datos.append('telefono', telefono);
            datos.append('mensaje', mensajeCompleto);
            datos.append('tipo_formulario', 'distribuidor'); 
            datos.append('respuesta_captcha', respuestaCaptcha);

            try {
                const respuesta = await fetch('enviar.php', {
                    method: 'POST',
                    body: datos
                });

                const resultado = await respuesta.json();

                if (resultado.success) {
                    alert('¡Pedido enviado con éxito! Tu solicitud ha sido enviada correctamente a contacto@pinatasbolita.com.');
                    e.target.reset();
                    location.reload(); 
                } else {
                    alert(resultado.mensaje || 'Hubo un problema con la verificación de seguridad.');
                    btnSubmit.disabled = false;
                    btnSubmit.innerHTML = textoOriginalBtn;
                }
            } catch (error) {
                alert('Error de conexión con el servidor. Inténtalo más tarde.');
                btnSubmit.disabled = false;
                btnSubmit.innerHTML = textoOriginalBtn;
            }
        });

        const buscador = document.getElementById('buscador');
        const resultadosBusqueda = document.getElementById('resultados-busqueda');
        const gridBusqueda = document.getElementById('grid-busqueda');
        const bloquesCatalogo = document.getElementById('bloques-catalogo');
        const limpiarBusqueda = document.getElementById('limpiar-busqueda');

        buscador.addEventListener('input', (e) => {
            const termino = e.target.value.toLowerCase().trim();

            if (termino === '') {
                restablecerVistaCatalogo();
                return;
            }

            const coincidentes = BD_PRODUCTOS.filter(p => 
                p.nombre.toLowerCase().includes(termino) || 
                p.desc.toLowerCase().includes(termino)
            );

            const filtrados = coincidentes.filter((item, index, self) =>
                index === self.findIndex((t) => t.nombre === item.nombre)
            );

            bloquesCatalogo.classList.add('hidden');
            resultadosBusqueda.classList.remove('hidden');

            if (filtrados.length === 0) {
                gridBusqueda.innerHTML = `
                    <div class="col-span-full text-center py-12 text-[#6a0973]/60">
                        <i class="fa-solid fa-face-frown text-4xl mb-2 text-[#6a0973]/40"></i>
                        <p class="text-sm">No encontramos piñatas que coincidan con tu búsqueda.</p>
                    </div>
                `;
            } else {
                gridBusqueda.innerHTML = filtrados.map(item => {
                    const urlActual = window.location.origin + window.location.pathname;
                    const textoCompartir = encodeURIComponent(`¡Mira esta hermosa piñata "${item.nombre}" de Piñatas Bolita! Descúbrela aquí: ${urlActual}`);
                    const linkWhatsapp = `https://api.whatsapp.com/send?text=${textoCompartir}`;

                    return `
                    <div class="bg-white rounded-2xl border border-slate-100 overflow-hidden shadow-sm group hover:shadow-xl transition flex flex-col justify-between">
                        <div class="relative overflow-hidden h-56 bg-slate-100">
                            <img src="${item.img}" alt="Piñata de ${escapeHTML(item.nombre)} - Piñatas Bolita" loading="lazy" class="w-full h-full object-cover">
                        </div>
                        <div class="p-4 flex-1 flex flex-col justify-between space-y-3">
                            <div>
                                <div class="flex items-center justify-between">
                                    <h4 class="font-bold text-slate-900 text-sm">${escapeHTML(item.nombre)}</h4>
                                    <a href="${linkWhatsapp}" target="_blank" rel="noopener noreferrer" title="Compartir imagen" class="text-slate-400 hover:text-green-500 transition text-sm px-2 py-1 bg-slate-50 hover:bg-green-50 rounded-lg">
                                        <i class="fa-solid fa-share-nodes"></i>
                                    </a>
                                </div>
                                <p class="text-xs text-slate-500 mt-1">${escapeHTML(item.desc)}</p>
                            </div>
                            <a href="#contacto" class="block text-center w-full py-2 bg-pink-50 hover:bg-pink-500 text-pink-600 hover:text-white font-semibold text-xs rounded-xl transition">
                                Cotizar ahora
                            </a>
                        </div>
                    </div>
                    `;
                }).join('');
            }
        });

        function restablecerVistaCatalogo() {
            buscador.value = '';
            resultadosBusqueda.classList.add('hidden');
            bloquesCatalogo.classList.remove('hidden');
        }

        limpiarBusqueda.addEventListener('click', restablecerVistaCatalogo);

        const btnMenu = document.getElementById('btn-menu');
        const menuMovil = document.getElementById('menu-movil');

        btnMenu.addEventListener('click', () => {
            menuMovil.classList.toggle('hidden');
        });

        menuMovil.querySelectorAll('a').forEach(link => {
            link.addEventListener('click', () => menuMovil.classList.add('hidden'));
        });

        document.getElementById('form-contacto').addEventListener('submit', async (e) => {
            e.preventDefault();
            
            const nombre = document.getElementById('nombre').value;
            const telefono = document.getElementById('telefono').value;
            const mensaje = document.getElementById('mensaje').value;
            const respuestaCaptcha = document.getElementById('respuesta-captcha').value;

            const btnSubmit = e.target.querySelector('button[type="submit"]');
            const textoOriginalBtn = btnSubmit.innerHTML;

            // Estado de carga
            btnSubmit.disabled = true;
            btnSubmit.innerHTML = `<i class="fa-solid fa-spinner fa-spin text-lg"></i> Enviando...`;

            const datos = new FormData();
            datos.append('nombre', nombre);
            datos.append('telefono', telefono);
            datos.append('mensaje', mensaje);
            datos.append('respuesta_captcha', respuestaCaptcha);

            try {
                const respuesta = await fetch('enviar.php', {
                    method: 'POST',
                    body: datos
                });

                const resultado = await respuesta.json();

                if (resultado.success) {
                    alert('¡Gracias por comunicarte con Piñatas Bolita! Tu mensaje ha sido enviado con éxito.');
                    e.target.reset(); 
                    location.reload(); 
                } else {
                    alert(resultado.mensaje || 'Hubo un problema con la verificación de seguridad.');
                    btnSubmit.disabled = false;
                    btnSubmit.innerHTML = textoOriginalBtn;
                }
            } catch (error) {
                alert('Error de conexión. Inténtalo más tarde.');
                btnSubmit.disabled = false;
                btnSubmit.innerHTML = textoOriginalBtn;
            }
        });

        document.addEventListener('DOMContentLoaded', () => {
            inicializarCatalogo();
            vincularCarruseles();
            inicializarGeneradorPedidos();
        });
    </script>
</body>
</html>
