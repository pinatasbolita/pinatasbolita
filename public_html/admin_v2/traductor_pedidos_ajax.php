<?php
// Activar errores solo para depuración en staging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Definir el módulo para el guard
$modulo = 'inventario';
require_once __DIR__ . '/includes/guard.php';

header('Content-Type: application/json; charset=utf-8');

$texto = $_POST['texto'] ?? '';

if (empty(trim($texto))) {
    echo json_encode(['ok' => false, 'error' => 'El texto está vacío.']);
    exit;
}

try {
    // 1. Normalizar texto: a minúsculas, quitar acentos
    $texto = mb_strtolower($texto, 'UTF-8');
    $texto = str_replace(
        ['á','é','í','ó','ú','ü','ñ'],
        ['a','e','i','o','u','u','n'],
        $texto
    );

    // 2. Dividir por saltos de línea y comas
    $lineas = preg_split('/[\r\n,]+/', $texto);

    // 3. Obtener todos los productos y alias de la BD
    $productos = [];
    $res = $conexion->query("SELECT id, nombre FROM productos WHERE deleted_at IS NULL");
    if (!$res) throw new Exception("Error en consulta de productos: " . $conexion->error);
    while ($row = $res->fetch_assoc()) {
        $productos[mb_strtolower($row['nombre'])] = (int)$row['id'];
    }

    $alias = [];
    $res = $conexion->query("SELECT alias, producto_id FROM productos_alias");
    if (!$res) throw new Exception("Error en consulta de alias: " . $conexion->error);
    while ($row = $res->fetch_assoc()) {
        $alias[mb_strtolower($row['alias'])] = (int)$row['producto_id'];
    }

    // 4. Procesar cada línea
    $detectados = [];
    $no_encontrados = [];

    foreach ($lineas as $linea) {
        $linea = trim($linea);
        if (empty($linea) || strlen($linea) < 3) continue;

        // Extraer cantidad (último número en la línea)
        $cantidad = 1;
        if (preg_match('/(\d+)\s*$/', $linea, $matches)) {
            $cantidad = (int)$matches[1];
            $linea = trim(preg_replace('/(\d+)\s*$/', '', $linea));
        }

        // Limpiar prefijos comunes
        $linea = preg_replace('/^[-•*\.]\s*/', '', $linea);
        $linea = trim($linea);

        // Buscar coincidencia exacta en productos o alias
        if (isset($productos[$linea])) {
            $id = $productos[$linea];
            $detectados[] = ['producto_id' => $id, 'nombre' => $linea, 'cantidad' => $cantidad, 'match' => 'exacto'];
            continue;
        }
        if (isset($alias[$linea])) {
            $id = $alias[$linea];
            $detectados[] = ['producto_id' => $id, 'nombre' => $linea, 'cantidad' => $cantidad, 'match' => 'alias'];
            continue;
        }

        // Buscar coincidencia parcial (que el nombre del producto esté dentro de la línea)
        $encontrado = false;
        foreach ($productos as $nombre_bd => $id) {
            if (strpos($linea, $nombre_bd) !== false) {
                $detectados[] = ['producto_id' => $id, 'nombre' => $nombre_bd, 'cantidad' => $cantidad, 'match' => 'parcial'];
                $encontrado = true;
                break;
            }
        }
        if ($encontrado) continue;

        // Buscar coincidencia parcial en alias
        foreach ($alias as $alias_bd => $id) {
            if (strpos($linea, $alias_bd) !== false) {
                $detectados[] = ['producto_id' => $id, 'nombre' => $alias_bd, 'cantidad' => $cantidad, 'match' => 'parcial_alias'];
                $encontrado = true;
                break;
            }
        }
        if (!$encontrado) {
            $no_encontrados[] = ['texto' => $linea, 'cantidad' => $cantidad];
        }
    }

    echo json_encode([
        'ok' => true,
        'detectados' => $detectados,
        'no_encontrados' => $no_encontrados,
        'total_lineas' => count($lineas)
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

} catch (Exception $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
