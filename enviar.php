<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // 1. Recoger las variables enviadas desde el formulario de forma segura
    // strip_tags() quita HTML, pero NO quita saltos de línea. Los quitamos
    // aparte (str_replace de \r y \n) porque $nombre se usa más abajo dentro
    // del Asunto del correo, y un salto de línea ahí permitiría inyectar
    // cabeceras de correo adicionales (header injection).
    $nombre = str_replace(["\r", "\n"], ' ', strip_tags(trim($_POST["nombre"] ?? "")));
    $telefono = str_replace(["\r", "\n"], ' ', strip_tags(trim($_POST["telefono"] ?? "")));
    $mensaje = strip_tags(trim($_POST["mensaje"] ?? ""));
    $tipo_formulario = trim($_POST["tipo_formulario"] ?? "contacto");
    $respuesta_usuario = intval(trim($_POST["respuesta_captcha"] ?? 0));

    // Límites de longitud para evitar abuso (mensajes gigantes / mail bombing)
    $nombre = mb_substr($nombre, 0, 150);
    $telefono = mb_substr($telefono, 0, 40);
    $mensaje = mb_substr($mensaje, 0, 3000);

    // Control de intentos de CAPTCHA por sesión: como la suma solo tiene un
    // rango de 2 a 20 (19 valores posibles), sin este límite un bot podría
    // adivinarla por fuerza bruta en pocas peticiones directas a este archivo.
    $intentos_captcha = $_SESSION['intentos_captcha'] ?? 0;
    if ($intentos_captcha >= 5) {
        echo json_encode(["success" => false, "mensaje" => "Demasiados intentos. Por favor, recarga la página e inténtalo de nuevo."]);
        exit;
    }

    // Validar CAPTCHA según el tipo de formulario
    if ($tipo_formulario === 'distribuidor') {
        $captcha_correcto = $_SESSION['captcha_distribuidor'] ?? -999;
    } else {
        $captcha_correcto = $_SESSION['captcha_soma'] ?? -999;
    }

    // Verificar expiración (10 minutos)
    $captcha_time_key = ($tipo_formulario === 'distribuidor') ? 'captcha_distribuidor_time' : 'captcha_soma_time';
    $captcha_time = $_SESSION[$captcha_time_key] ?? 0;
    if ((time() - $captcha_time) > 600) {
        echo json_encode(["success" => false, "mensaje" => "La verificación de seguridad expiró. Recarga la página e inténtalo de nuevo."]);
        exit;
    }

    if ($respuesta_usuario !== $captcha_correcto) {
        $_SESSION['intentos_captcha'] = $intentos_captcha + 1;
        echo json_encode(["success" => false, "mensaje" => "La verificación de seguridad (CAPTCHA) es incorrecta."]);
        exit;
    }

    // Captcha correcto: reiniciamos el contador de intentos
    $_SESSION['intentos_captcha'] = 0;

    // Invalidar el captcha para evitar replay del mismo valor
    unset($_SESSION['captcha_soma'], $_SESSION['captcha_soma_time']);
    unset($_SESSION['captcha_distribuidor'], $_SESSION['captcha_distribuidor_time']);

    // Validar campos obligatorios
    if (empty($nombre) || empty($telefono) || empty($mensaje)) {
        echo json_encode(["success" => false, "mensaje" => "Por favor, completa todos los campos obligatorios."]);
        exit;
    }

    // 2. Configurar el correo destino
    $destinatario = ($tipo_formulario === 'distribuidor')
        ? "contacto@pinatasbolita.com, pinatasbolitamx@gmail.com"
        : "manuel@pinatasbolita.com";
    $asunto = ($tipo_formulario === 'distribuidor') 
        ? "PEDIDO DE MAYOREO - " . $nombre 
        : "Mensaje de la Página Web - " . $nombre;

    // 3. Crear el cuerpo del correo de manera ordenada
    $contenido = "Has recibido una nueva solicitud desde el sitio web:\n\n";
    $contenido .= "Nombre / Negocio: " . $nombre . "\n";
    $contenido .= "Teléfono: " . $telefono . "\n\n";
    $contenido .= "Detalle / Mensaje:\n" . $mensaje . "\n";

    // 4. Cabeceras del correo (Soporte UTF-8 y remitente)
    $cabeceras = "From: no-reply@pinatasbolita.com\r\n";
    $cabeceras .= "Reply-To: no-reply@pinatasbolita.com\r\n";
    $cabeceras .= "MIME-Version: 1.0\r\n";
    $cabeceras .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $cabeceras .= "X-Mailer: PHP/" . phpversion();

    // 5. Enviar el correo usando la función nativa del servidor
    $lista_destinos = array_map("trim", explode(",", $destinatario));
    $enviado_alguno = false;
    foreach ($lista_destinos as $destino_ind) {
        if (mail($destino_ind, $asunto, $contenido, $cabeceras, "-f no-reply@pinatasbolita.com")) {
            $enviado_alguno = true;
        }
    }
    if ($enviado_alguno) {
        echo json_encode(["success" => true, "mensaje" => "Correo enviado con éxito."]);
    } else {
        echo json_encode(["success" => false, "mensaje" => "Error del servidor al intentar enviar el correo."]);
    }
} else {
    echo json_encode(["success" => false, "mensaje" => "Acceso no autorizado."]);
}
?>
