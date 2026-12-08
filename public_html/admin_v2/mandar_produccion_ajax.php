<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$modulo = 'inventario';
require_once __DIR__ . '/includes/guard.php';
header('Content-Type: application/json; charset=utf-8');

$producto_id = (int)($_POST['producto_id'] ?? 0);
$cantidad_pendiente = (int)($_POST['cantidad'] ?? 0);
$usuario_id = (int)($_POST['usuario_id'] ?? 0);

if ($producto_id === 0 || $cantidad_pendiente <= 0 || $usuario_id === 0) {
    echo json_encode(['ok' => false, 'error' => 'Datos incompletos para producción.']);
    exit;
}

try {
    // 1. Obtener el ritmo de venta del producto para saber su segmento (A, B o C)
    //    Usamos la misma lógica del ABC: ventas de los últimos 30 días
    $fecha_limite = date('Y-m-d', strtotime('-30 days'));
    
    $stmt_ventas = $conexion->prepare("
        SELECT COALESCE(SUM(vd.cantidad), 0) AS piezas_vendidas
        FROM ventas_detalle vd
        JOIN ventas v ON vd.venta_id = v.id
        WHERE vd.producto_id = ? 
          AND v.fecha_venta >= ?
          
    ");
    $stmt_ventas->bind_param("is", $producto_id, $fecha_limite);
    $stmt_ventas->execute();
    $res_ventas = $stmt_ventas->get_result();
    $row_ventas = $res_ventas->fetch_assoc();
    $piezas_vendidas = (int)($row_ventas['piezas_vendidas'] ?? 0);
    $stmt_ventas->close();

    // 2. Determinar el segmento y la base de producción
    //    (Misma lógica que el ABC: si vendió > 50 en 30 días es A, > 15 es B, si no es C)
    if ($piezas_vendidas >= 50) {
        $segmento = 'A';
        $base = 10;
    } elseif ($piezas_vendidas >= 15) {
        $segmento = 'B';
        $base = 5;
    } else {
        $segmento = 'C';
        $base = 3;
    }

    // 3. Calcular cuántas bases se necesitan para cubrir el faltante
    $bases_necesarias = (int)ceil($cantidad_pendiente / $base);
    $cantidad_a_producir = $bases_necesarias * $base;

    // 4. Insertar en la tabla de producción con la cantidad redondeada
    $stmt = $conexion->prepare("
        INSERT INTO produccion_asignaciones (usuario_id, producto_id, cantidad, prioridad, estatus) 
        VALUES (?, ?, ?, 'Alta', 'Pendiente')
    ");
    $stmt->bind_param("iii", $usuario_id, $producto_id, $cantidad_a_producir);
    $stmt->execute();
    $stmt->close();

    echo json_encode([
        'ok' => true, 
        'mensaje' => 'Tarea creada en el Kanban',
        'detalle' => [
            'faltante_solicitado' => $cantidad_pendiente,
            'segmento' => $segmento,
            'base' => $base,
            'bases_necesarias' => $bases_necesarias,
            'cantidad_producir' => $cantidad_a_producir
        ]
    ]);

} catch (Exception $e) {
    echo json_encode(['ok' => false, 'error' => 'Error en BD: ' . $e->getMessage()]);
}
