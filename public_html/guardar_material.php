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
$redir_base = $volver_v2 ? 'admin_v2/?modulo=materiales' : 'admin_inventario.php';
$sep = $volver_v2 ? '&' : '?';


// ============================================================
// ELIMINAR MATERIAL (SOFT DELETE)
// ============================================================
if (isset($_POST['eliminar']) && intval($_POST['eliminar']) > 0 
    && ($_SESSION['admin_rol'] ?? '') === 'superadmin') {
    
    $id_eliminar = intval($_POST['eliminar']);

    // Capturar datos antes
    $stmt_antes = $conexion->prepare("SELECT id, categoria_id, nombre_material, nivel_stock, comprar, urgente FROM inventario_materiales WHERE id = ? AND deleted_at IS NULL");
    $stmt_antes->bind_param("i", $id_eliminar);
    $stmt_antes->execute();
    $datos_antes = $stmt_antes->get_result()->fetch_assoc();
    $stmt_antes->close();

    if ($datos_antes) {
        $stmt = $conexion->prepare("UPDATE inventario_materiales SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL");
        $stmt->bind_param("i", $id_eliminar);
        $stmt->execute();
        $stmt->close();

        registrar_auditoria($conexion, 'inventario_materiales', $id_eliminar, 'SOFT_DELETE', $datos_antes, null);
    }
    
    $conexion->close();
    header("Location: " . $redir_base . $sep . "exito=material_eliminado" . "#materiales");
    exit();
}

// ============================================================
// GUARDAR O EDITAR MATERIAL
// ============================================================
if (isset($_POST['guardar_material'])) {
    $id = intval($_POST['id'] ?? 0);
    $categoria_id = intval($_POST['categoria_id'] ?? 0);
    $nombre_material = trim($_POST['nombre_material'] ?? '');
    $nivel_stock = $_POST['nivel_stock'] ?? 'optimo';
    $comprar = isset($_POST['comprar']) ? 1 : 0;
    $urgente = isset($_POST['urgente']) ? 1 : 0;
    $cantidad_estimada = isset($_POST['cantidad_estimada']) && $_POST['cantidad_estimada'] !== ''
                       ? floatval($_POST['cantidad_estimada'])
                       : null;

    if (!in_array($nivel_stock, ['optimo', 'medio', 'critico', 'agotado'])) {
        $nivel_stock = 'optimo';
    }

    if (!empty($nombre_material) && $categoria_id > 0) {
        if ($id > 0) {
            // Capturar antes
            $stmt_antes = $conexion->prepare("SELECT categoria_id, nombre_material, nivel_stock, comprar, urgente FROM inventario_materiales WHERE id = ?");
            $stmt_antes->bind_param("i", $id);
            $stmt_antes->execute();
            $datos_antes = $stmt_antes->get_result()->fetch_assoc();
            $stmt_antes->close();

            $stmt = $conexion->prepare("UPDATE inventario_materiales SET categoria_id = ?, nombre_material = ?, nivel_stock = ?, cantidad_estimada = ?, comprar = ?, urgente = ? WHERE id = ?");
            $stmt->bind_param("issdiii", $categoria_id, $nombre_material, $nivel_stock, $cantidad_estimada, $comprar, $urgente, $id);
            $stmt->execute();
            $stmt->close();

            $datos_despues = [
                'categoria_id'    => $categoria_id,
                'nombre_material' => $nombre_material,
                'nivel_stock'     => $nivel_stock,
                'comprar'         => $comprar,
                'urgente'         => $urgente,
            ];
            registrar_auditoria($conexion, 'inventario_materiales', $id, 'UPDATE', $datos_antes, $datos_despues);

        } else {
            $stmt = $conexion->prepare("INSERT INTO inventario_materiales (categoria_id, nombre_material, nivel_stock, cantidad_estimada, comprar, urgente) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("issdii", $categoria_id, $nombre_material, $nivel_stock, $cantidad_estimada, $comprar, $urgente);
            $stmt->execute();
            $nuevo_id = $stmt->insert_id;
            $stmt->close();

            $datos_despues = [
                'id'              => $nuevo_id,
                'categoria_id'    => $categoria_id,
                'nombre_material' => $nombre_material,
                'nivel_stock'     => $nivel_stock,
                'comprar'         => $comprar,
                'urgente'         => $urgente,
            ];
            registrar_auditoria($conexion, 'inventario_materiales', $nuevo_id, 'INSERT', null, $datos_despues);
        }
    }
    $conexion->close();
    header("Location: " . $redir_base . $sep . "exito=material_guardado" . "#materiales");
    exit();
}

$conexion->close();
header("Location: " . ($volver_v2 ? "admin_v2/?modulo=materiales" : "admin_inventario.php"));
exit();