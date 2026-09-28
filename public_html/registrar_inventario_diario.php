<?php
/**
 * Registra un snapshot del inventario actual.
 * 
 * Uso por CLI (cron):     php registrar_inventario_diario.php
 * Uso por HTTP (token):   https://pinatasbolita.com/registrar_inventario_diario.php?token=SECRET
 * 
 * Se puede ejecutar varias veces al día sin duplicar datos
 * (usa INSERT ... ON DUPLICATE KEY UPDATE).
 */

$TOKEN_SECRETO = 'bolita_inv_2026_xK9mPz2qL7wN4tB8';

// Detectar si es CLI o HTTP
$es_cli = (php_sapi_name() === 'cli');

if (!$es_cli) {
    // HTTP: validar token
    if (($_GET['token'] ?? '') !== $TOKEN_SECRETO) {
        http_response_code(403);
        die('Token inválido');
    }
    header('Content-Type: application/json; charset=UTF-8');
}

require_once __DIR__ . '/conexion.php';

try {
    // Capturar métricas actuales
    $r = $conexion->query("SELECT COUNT(*) AS n FROM productos WHERE deleted_at IS NULL AND cantidad_disponible > 0");
    $activos = intval($r->fetch_assoc()['n']);

    $r = $conexion->query("SELECT COUNT(*) AS n FROM productos WHERE deleted_at IS NULL AND cantidad_disponible = 0 AND bajo_pedido = 0");
    $sin_stock = intval($r->fetch_assoc()['n']);

    $r = $conexion->query("SELECT COUNT(*) AS n FROM productos WHERE deleted_at IS NULL AND cantidad_disponible BETWEEN 1 AND 2 AND bajo_pedido = 0");
    $criticos = intval($r->fetch_assoc()['n']);

    $r = $conexion->query("SELECT COALESCE(SUM(precio * cantidad_disponible), 0) AS v FROM productos WHERE deleted_at IS NULL");
    $valor = floatval($r->fetch_assoc()['v']);

    $r = $conexion->query("SELECT COALESCE(SUM(cantidad_disponible), 0) AS n FROM productos WHERE deleted_at IS NULL");
    $piezas_totales = intval($r->fetch_assoc()['n']);

    // Insertar/actualizar snapshot del día
    $stmt = $conexion->prepare("
        INSERT INTO inventario_snapshots 
            (fecha, productos_activos, productos_sin_stock, productos_criticos, piezas_totales, valor_inventario)
        VALUES (CURDATE(), ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            productos_activos   = VALUES(productos_activos),
            productos_sin_stock = VALUES(productos_sin_stock),
            productos_criticos  = VALUES(productos_criticos),
            piezas_totales      = VALUES(piezas_totales),
            valor_inventario    = VALUES(valor_inventario),
            updated_at          = NOW()
    ");
    $stmt->bind_param('iiiii', $activos, $sin_stock, $criticos, $piezas_totales, $valor);
    $stmt->execute();
    $stmt->close();
    $conexion->close();

    $resultado = [
        'ok' => true,
        'fecha' => date('Y-m-d'),
        'productos_activos' => $activos,
        'productos_sin_stock' => $sin_stock,
        'productos_criticos' => $criticos,
        'valor_inventario' => $valor,
    ];

    if ($es_cli) {
        echo "✅ Snapshot registrado (" . date('Y-m-d H:i:s') . ")\n";
        echo "  Activos: $activos\n";
        echo "  Sin stock: $sin_stock\n";
        echo "  Críticos: $criticos\n";
        echo "  Piezas totales: $piezas_totales\n";
        echo "  Valor: $" . number_format($valor, 2) . "\n";
    } else {
        echo json_encode($resultado);
    }

} catch (Exception $e) {
    if ($es_cli) {
        echo "❌ Error: " . $e->getMessage() . "\n";
        exit(1);
    } else {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
}
