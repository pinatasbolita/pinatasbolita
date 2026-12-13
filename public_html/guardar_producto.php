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

require_once 'conexion.php';
require_once 'auditoria.php';
// admin_v2 puede pedir volver al nuevo panel
$volver_v2 = (($_POST['volver'] ?? '') === 'admin_v2');
$redir_base = $volver_v2 ? 'admin_v2/?modulo=inventario' : 'admin_inventario.php';
$sep = $volver_v2 ? '&' : '?';


// ============================================================
// ELIMINAR PRODUCTO (SOFT DELETE)
// ============================================================
if (isset($_POST['eliminar']) && intval($_POST['eliminar']) > 0) {

    if (($_SESSION['admin_rol'] ?? '') !== 'superadmin') {
        $conexion->close();
        http_response_code(403);
        die('Solo el superadmin puede eliminar productos.');
    }

    $id_eliminar = intval($_POST['eliminar']);

    // Capturar datos antes del soft delete
    $stmt_datos = $conexion->prepare("SELECT id, nombre, precio, cantidad_disponible, visible FROM productos WHERE id = ? AND deleted_at IS NULL");
    $stmt_datos->bind_param("i", $id_eliminar);
    $stmt_datos->execute();
    $datos_antes = $stmt_datos->get_result()->fetch_assoc();
    $stmt_datos->close();

    if ($datos_antes) {
        $stmt_del = $conexion->prepare("UPDATE productos SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL");
        $stmt_del->bind_param("i", $id_eliminar);
        $stmt_del->execute();
        $stmt_del->close();

        // Auditoría
        registrar_auditoria($conexion, 'productos', $id_eliminar, 'SOFT_DELETE', $datos_antes, null);
    }

    $conexion->close();
    header("Location: " . $redir_base . $sep . "exito=1");
    exit();
}

// ============================================================
// GUARDAR O ACTUALIZAR PRODUCTO
// ============================================================
$id                  = intval($_POST['id'] ?? 0);
$nombre              = trim($_POST['nombre'] ?? '');
$desc                = trim($_POST['desc'] ?? '') ?: 'Piñata artesanal hecha a mano, ideal para tu fiesta o evento.';
$codigo_interno      = trim($_POST['codigo_interno'] ?? '');
$codigo_comercial    = trim($_POST['codigo_comercial'] ?? '');
$codigo_barras       = trim($_POST['codigo_barras'] ?? '');
$img                 = trim($_POST['img'] ?? '');
$precio              = floatval($_POST['precio'] ?? 300.00);
$cantidad_disponible = intval($_POST['cantidad_disponible'] ?? 0);
$categorias          = $_POST['categorias'] ?? [];
$visible             = isset($_POST['visible']) ? 1 : 0;

if (empty($nombre)) {
    $conexion->close();
    header("Location: " . $redir_base . $sep . "error=nombre_vacio");
    exit();
}

$conexion->begin_transaction();
try {
    if ($id > 0) {
        // Capturar datos antes
        $stmt_antes = $conexion->prepare("SELECT nombre, `desc`, codigo_interno, codigo_comercial, codigo_barras, img, precio, cantidad_disponible, visible FROM productos WHERE id = ?");
        $stmt_antes->bind_param("i", $id);
        $stmt_antes->execute();
        $datos_antes = $stmt_antes->get_result()->fetch_assoc();
        $stmt_antes->close();

        // ACTUALIZAR
        $stmt = $conexion->prepare("UPDATE productos SET nombre = ?, `desc` = ?, codigo_interno = ?, codigo_comercial = ?, codigo_barras = ?, img = ?, precio = ?, cantidad_disponible = ?, visible = ? WHERE id = ?");
        $stmt->bind_param("ssssssdsii", $nombre, $desc, $codigo_interno, $codigo_comercial, $codigo_barras, $img, $precio, $cantidad_disponible, $visible, $id);
        $stmt->execute();
        $stmt->close();
        $producto_id = $id;

        // Limpiar categorías previas
        $stmt_limpiar = $conexion->prepare("DELETE FROM producto_categoria WHERE producto_id = ?");
        $stmt_limpiar->bind_param("i", $producto_id);
        $stmt_limpiar->execute();
        $stmt_limpiar->close();

        // Auditoría
        $datos_despues = [
            'nombre'              => $nombre,
            'desc'                => $desc,
            'codigo_interno'      => $codigo_interno,
            'codigo_comercial'    => $codigo_comercial,
            'codigo_barras'       => $codigo_barras,
            'img'                 => $img,
            'precio'              => $precio,
            'cantidad_disponible' => $cantidad_disponible,
            'visible'             => $visible,
        ];
        registrar_auditoria($conexion, 'productos', $producto_id, 'UPDATE', $datos_antes, $datos_despues);

    } else {
        // INSERTAR NUEVO
        $temp_codigo = "";
        $stmt = $conexion->prepare("INSERT INTO productos (nombre, `desc`, codigo_interno, codigo_comercial, codigo_barras, img, precio, cantidad_disponible, visible) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssssdsi", $nombre, $desc, $temp_codigo, $codigo_comercial, $codigo_barras, $img, $precio, $cantidad_disponible, $visible);
        $stmt->execute();
        $producto_id = $stmt->insert_id;
        $stmt->close();

        if (empty($codigo_interno)) {
            $codigo_interno = 'PB-' . str_pad($producto_id, 5, '0', STR_PAD_LEFT);
        } else {
            $codigo_interno = mb_strtoupper($codigo_interno, 'UTF-8');
        }

        $stmt_act = $conexion->prepare("UPDATE productos SET codigo_interno = ? WHERE id = ?");
        $stmt_act->bind_param("si", $codigo_interno, $producto_id);
        $stmt_act->execute();
        $stmt_act->close();

        // Auditoría
        $datos_despues = [
            'id'                  => $producto_id,
            'nombre'              => $nombre,
            'codigo_interno'      => $codigo_interno,
            'precio'              => $precio,
            'cantidad_disponible' => $cantidad_disponible,
            'visible'             => $visible,
        ];
        registrar_auditoria($conexion, 'productos', $producto_id, 'INSERT', null, $datos_despues);
    }

    // PRECIOS ADICIONALES (admin_v2)
    if (isset($_POST['precio_mayoreo']) && $producto_id > 0) {
        $pm = floatval($_POST['precio_mayoreo']);
        $stmt_pm = $conexion->prepare("UPDATE productos SET precio_mayoreo = ? WHERE id = ?");
        $stmt_pm->bind_param("di", $pm, $producto_id);
        $stmt_pm->execute();
        $stmt_pm->close();
    }
    if (isset($_POST['precio_distribuidor']) && $producto_id > 0) {
        $pd = floatval($_POST['precio_distribuidor']);
        $stmt_pd = $conexion->prepare("UPDATE productos SET precio_distribuidor = ? WHERE id = ?");
        $stmt_pd->bind_param("di", $pd, $producto_id);
        $stmt_pd->execute();
        $stmt_pd->close();
    }

    // ASIGNAR CATEGORÍAS
    if (!empty($categorias) && $producto_id > 0) {
        $stmt_cat = $conexion->prepare("INSERT INTO producto_categoria (producto_id, categoria_id) VALUES (?, ?)");
        foreach ($categorias as $cat_id) {
            $c_id = intval($cat_id);
            if ($c_id > 0) {
                $stmt_cat->bind_param("ii", $producto_id, $c_id);
                $stmt_cat->execute();
            }
        }
        $stmt_cat->close();
    }

    $conexion->commit();
    $conexion->close();
    header("Location: " . $redir_base . $sep . "exito=1");
    exit();

} catch (Exception $e) {
    $conexion->rollback();
    $conexion->close();
    die("Error al guardar producto: " . $e->getMessage());
}