<?php
session_start();

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: login_admin.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    die('Token CSRF inválido o expirado.');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once 'conexion.php';
require_once 'auditoria.php';

// admin_v2 puede pedir volver al nuevo panel
$volver_v2 = (($_POST['volver'] ?? '') === 'admin_v2');
$redir_base = $volver_v2 ? 'admin_v2/?modulo=ventas' : 'admin_inventario.php';
$sep = $volver_v2 ? '&' : '?';

$cliente_id        = intval($_POST['cliente_id'] ?? 0);
$cantidades_pedido = $_POST['cantidad_pedido'] ?? [];

if ($cliente_id <= 0) {
    header("Location: " . $redir_base . $sep . "error=cliente_no_valido");
    exit();
}

if (!is_array($cantidades_pedido) || empty($cantidades_pedido)) {
    header("Location: " . $redir_base . $sep . "error=sin_productos");
    exit();
}

$detalles_a_insertar    = [];
$total_piezas_global    = 0;
$precio_de_venta_global = 0.00;

foreach ($cantidades_pedido as $producto_id => $cantidad) {
    $cantidad = intval($cantidad);
    if ($cantidad > 0) {
        $p_id = intval($producto_id);

        $precio_unitario = 300.00;
        $subtotal        = $cantidad * $precio_unitario;

        $total_piezas_global    += $cantidad;
        $precio_de_venta_global += $subtotal;

        $detalles_a_insertar[] = [
            'producto_id'     => $p_id,
            'cantidad'        => $cantidad,
            'precio_unitario' => $precio_unitario,
            'subtotal'        => $subtotal
        ];
    }
}

if (empty($detalles_a_insertar)) {
    header("Location: " . $redir_base . $sep . "error=sin_productos");
    exit();
}

$folio_venta = 'PB-' . date('YmdHis');

$conexion->begin_transaction();

try {
    // 1. Verificar folio
    $stmt_check_folio = $conexion->prepare("SELECT 1 FROM ventas WHERE folio_venta = ?");
    $stmt_check_folio->bind_param("s", $folio_venta);
    $stmt_check_folio->execute();
    if ($stmt_check_folio->get_result()->num_rows > 0) {
        $folio_venta .= '-' . bin2hex(random_bytes(2));
    }
    $stmt_check_folio->close();

    // 2. Insertar encabezado
    $stmt_venta = $conexion->prepare("
        INSERT INTO ventas (folio_venta, cliente_id, total_piezas, precio_de_venta, fecha_venta)
        VALUES (?, ?, ?, ?, NOW())
    ");
    $stmt_venta->bind_param("siid", $folio_venta, $cliente_id, $total_piezas_global, $precio_de_venta_global);
    $stmt_venta->execute();

    $venta_id = $conexion->insert_id;
    $stmt_venta->close();

    if ($venta_id <= 0) {
        throw new Exception("No se pudo obtener el ID de la venta recién creada.");
    }

    // 3. Preparar statements
    $stmt_detalle = $conexion->prepare("
        INSERT INTO ventas_detalle (venta_id, producto_id, cantidad, precio_unitario, subtotal)
        VALUES (?, ?, ?, ?, ?)
    ");

    $stmt_stock_check = $conexion->prepare("
        SELECT cantidad_disponible, nombre FROM productos WHERE id = ? FOR UPDATE
    ");

    $stmt_stock_update = $conexion->prepare("
        UPDATE productos SET cantidad_disponible = cantidad_disponible - ? WHERE id = ?
    ");

    // 4. Insertar detalles
    foreach ($detalles_a_insertar as $det) {
        $p_id     = $det['producto_id'];
        $cant     = $det['cantidad'];
        $precio_u = $det['precio_unitario'];
        $sub      = $det['subtotal'];

        $stmt_stock_check->bind_param("i", $p_id);
        $stmt_stock_check->execute();
        $prod_row = $stmt_stock_check->get_result()->fetch_assoc();

        if (!$prod_row) {
            throw new Exception("Producto ID {$p_id} no encontrado.");
        }

        $stock_actual = intval($prod_row['cantidad_disponible']);
        $nombre_prod  = $prod_row['nombre'];

        if ($stock_actual < $cant) {
            throw new Exception("Stock insuficiente para '{$nombre_prod}'. Disponible: {$stock_actual}, solicitado: {$cant}.");
        }

        $stmt_detalle->bind_param("iiddd", $venta_id, $p_id, $cant, $precio_u, $sub);
        $stmt_detalle->execute();

        $stmt_stock_update->bind_param("ii", $cant, $p_id);
        $stmt_stock_update->execute();
    }

    $stmt_detalle->close();
    $stmt_stock_check->close();
    $stmt_stock_update->close();

    // 5. AUDITORÍA: registrar la venta completa
    $stmt_cli = $conexion->prepare("SELECT nombre_negocio FROM clientes WHERE id = ?");
    $stmt_cli->bind_param("i", $cliente_id);
    $stmt_cli->execute();
    $nombre_cliente = $stmt_cli->get_result()->fetch_assoc()['nombre_negocio'] ?? 'Desconocido';
    $stmt_cli->close();

    $resumen_venta = [
        'venta_id'        => $venta_id,
        'folio_venta'     => $folio_venta,
        'cliente_id'      => $cliente_id,
        'nombre_cliente'  => $nombre_cliente,
        'total_piezas'    => $total_piezas_global,
        'precio_de_venta' => $precio_de_venta_global,
        'num_productos'   => count($detalles_a_insertar),
    ];
    registrar_auditoria($conexion, 'ventas', $venta_id, 'INSERT', null, $resumen_venta);

    $conexion->commit();
    $conexion->close();

    header("Location: " . $redir_base . $sep . "exito=venta_registrada");
    exit();

} catch (Exception $e) {
    $conexion->rollback();
    error_log('Error en procesar_venta: ' . $e->getMessage());
    $conexion->close();

    header("Location: " . $redir_base . $sep . "error=" . urlencode($e->getMessage()));
    exit();
}
?>