<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';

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

$volver_v2  = (($_POST['volver'] ?? '') === 'admin_v2');
$redir_base = $volver_v2 ? '/admin_v2/?modulo=ventas' : '/admin_inventario.php';
$sep        = $volver_v2 ? '&' : '?';

$folio           = trim($_POST['folio'] ?? '');
$precio_unitario = floatval($_POST['precio_unitario'] ?? 300.00);
$items_json      = $_POST['items'] ?? '';

if (empty($folio) || empty($items_json)) {
    header("Location: " . $redir_base . $sep . "error=datos_incompletos");
    exit();
}

$items = json_decode($items_json, true);
if (!is_array($items) || count($items) === 0) {
    header("Location: " . $redir_base . $sep . "error=items_invalidos");
    exit();
}

$conexion->begin_transaction();

try {
    // Verificar folio
    $stmt = $conexion->prepare("SELECT id FROM ventas WHERE folio_venta = ? FOR UPDATE");
    $stmt->bind_param("s", $folio);
    $stmt->execute();
    $venta = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$venta) throw new Exception("Folio no encontrado.");
    $venta_id = intval($venta['id']);

    $insertados = 0;
    $actualizados = 0;
    $resumen_items = [];

    foreach ($items as $item) {
        $producto_id = intval($item['producto_id'] ?? 0);
        $cantidad    = intval($item['cantidad'] ?? 0);
        if ($producto_id <= 0 || $cantidad <= 0) continue;

        // Verificar producto + stock (bloqueo)
        $stmt = $conexion->prepare("SELECT nombre, cantidad_disponible FROM productos WHERE id = ? FOR UPDATE");
        $stmt->bind_param("i", $producto_id);
        $stmt->execute();
        $prod = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$prod) throw new Exception("Producto ID $producto_id no encontrado.");

        $stock = intval($prod['cantidad_disponible']);
        $nombre_prod = $prod['nombre'];

        if ($cantidad > $stock) {
            throw new Exception("Stock insuficiente para '$nombre_prod'. Disponible: $stock, solicitado: $cantidad.");
        }

        $subtotal = $cantidad * $precio_unitario;

        // ¿Ya existe en el folio?
        $stmt = $conexion->prepare("SELECT id FROM ventas_detalle WHERE venta_id = ? AND producto_id = ?");
        $stmt->bind_param("ii", $venta_id, $producto_id);
        $stmt->execute();
        $existente = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($existente) {
            $stmt = $conexion->prepare("UPDATE ventas_detalle SET cantidad = cantidad + ?, subtotal = subtotal + ? WHERE id = ?");
            $stmt->bind_param("idi", $cantidad, $subtotal, $existente['id']);
            $stmt->execute();
            $stmt->close();
            $actualizados++;
        } else {
            $stmt = $conexion->prepare("INSERT INTO ventas_detalle (venta_id, producto_id, cantidad, precio_unitario, subtotal) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("iiidd", $venta_id, $producto_id, $cantidad, $precio_unitario, $subtotal);
            $stmt->execute();
            $stmt->close();
            $insertados++;
        }

        // Descontar stock
        $stmt = $conexion->prepare("UPDATE productos SET cantidad_disponible = cantidad_disponible - ? WHERE id = ?");
        $stmt->bind_param("ii", $cantidad, $producto_id);
        $stmt->execute();
        $stmt->close();

        $resumen_items[] = "$nombre_prod x$cantidad";
    }

    // Recalcular totales del folio
    $stmt = $conexion->prepare("
        UPDATE ventas v
        SET v.total_piezas = (SELECT COALESCE(SUM(cantidad), 0) FROM ventas_detalle WHERE venta_id = v.id),
            v.precio_de_venta = (SELECT COALESCE(SUM(subtotal), 0) FROM ventas_detalle WHERE venta_id = v.id)
        WHERE v.id = ?
    ");
    $stmt->bind_param("i", $venta_id);
    $stmt->execute();
    $stmt->close();

    // Auditoría resumen
    registrar_auditoria($conexion, 'ventas_detalle', $venta_id, 'UPDATE', null, [
        'folio'        => $folio,
        'accion'       => 'agregar_multiples',
        'insertados'   => $insertados,
        'actualizados' => $actualizados,
        'items'        => $resumen_items,
    ]);

    $conexion->commit();
    $conexion->close();

    header("Location: " . $redir_base . $sep . "exito=productos_agregados");
    exit();

} catch (Exception $e) {
    $conexion->rollback();
    error_log('Error en agregar_multiples_folio: ' . $e->getMessage());
    $conexion->close();

    header("Location: " . $redir_base . $sep . "error=" . urlencode($e->getMessage()));
    exit();
}