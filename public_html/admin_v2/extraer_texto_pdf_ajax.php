<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
ini_set('max_execution_time', 15); // Timeout de 15 segundos

$modulo = 'inventario';
require_once __DIR__ . '/includes/guard.php';
header('Content-Type: application/json; charset=utf-8');

// 1. Verificar que se subió un archivo
if (!isset($_FILES['pdf']) || $_FILES['pdf']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['ok' => false, 'error' => 'No se recibió ningún archivo PDF.']);
    exit;
}

$archivo = $_FILES['pdf']['tmp_name'];
$nombre = $_FILES['pdf']['name'];
$tamano = $_FILES['pdf']['size'];

// 2. Validar tamaño (máximo 2MB para evitar DoS)
if ($tamano > 2 * 1024 * 1024) {
    echo json_encode(['ok' => false, 'error' => 'El archivo es demasiado grande (máximo 2MB).']);
    exit;
}

// 3. Validar que sea un PDF real
$mime = mime_content_type($archivo);
if ($mime !== 'application/pdf') {
    echo json_encode(['ok' => false, 'error' => 'El archivo no es un PDF válido.']);
    exit;
}

try {
    // 4. Cargar la librería (auto-carga manual que creamos)
    $autoload = '/home/pinatasb/staging.pinatasbolita.com/lib/autoload.php';
    if (!file_exists($autoload)) {
        throw new Exception('La librería PDFParser no está instalada.');
    }
    require_once $autoload;

    // 5. Extraer el texto
    $parser = new \Smalot\PdfParser\Parser();
    $pdf = $parser->parseFile($archivo);
    $texto = $pdf->getText();

    if (empty(trim($texto))) {
        echo json_encode(['ok' => false, 'error' => 'No se pudo extraer texto del PDF. Puede ser una imagen escaneada.']);
        exit;
    }

    echo json_encode(['ok' => true, 'texto' => $texto]);

} catch (Exception $e) {
    echo json_encode(['ok' => false, 'error' => 'Error al procesar el PDF: ' . $e->getMessage()]);
}
