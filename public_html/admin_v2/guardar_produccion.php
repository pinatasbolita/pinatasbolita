<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: ../login_admin.php");
    exit();
}

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../auditoria.php';

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    http_response_code(403);
    die('Sin permiso');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    die('Token CSRF inválido');
}

$redir = 'admin_v2/?modulo=produccion';

$accion = $_POST['accion'] ?? '';
$id     = intval($_POST['id'] ?? 0);
$volver = $_POST['volver'] ?? '';

// ═══ CREAR / EDITAR ═══
if ($accion === 'crear' || $accion === 'editar') {
    $usuario_id  = intval($_POST['usuario_id'] ?? 0);
    $producto_id = intval($_POST['producto_id'] ?? 0);
    $cantidad    = intval($_POST['cantidad'] ?? 0);
    $prioridad   = trim($_POST['prioridad'] ?? 'Normal');
    $motivo_asig = trim($_POST['motivo_asignacion'] ?? 'resurtido');
    if (!in_array($motivo_asig, ['demanda', 'stock_cero_rotacion', 'resurtido'], true)) {
        $motivo_asig = 'resurtido';
    }
    $hoy_str     = date('Y-m-d');

    // Capturar fecha de asignación (por defecto el día de hoy)
    $fecha_input = trim($_POST['fecha_asignacion'] ?? '');
    if ($fecha_input === '') {
        $fecha_input = $hoy_str;
    }

    // Validar formato válido YYYY-MM-DD
    $dt_check = DateTime::createFromFormat('Y-m-d', $fecha_input);
    if (!$dt_check || $dt_check->format('Y-m-d') !== $fecha_input) {
        $conexion->close();
        header("Location: ../$redir&error=fecha_invalida");
        exit();
    }

    // CANDADO ESTRICTO: Ninguna fecha anterior al día en que se asigna/edita
    if ($fecha_input < $hoy_str) {
        $conexion->close();
        header("Location: ../$redir&error=fecha_pasada");
        exit();
    }

    if (!in_array($prioridad, ['Normal', 'Urgente', 'Baja'], true)) {
        $prioridad = 'Normal';
    }

    if ($usuario_id <= 0 || $producto_id <= 0 || $cantidad <= 0) {
        $conexion->close();
        header("Location: ../$redir&error=datos_invalidos");
        exit();
    }

    if ($accion === 'crear') {
        $fecha_asignacion = $fecha_input . ' ' . date('H:i:s');

        $stmt = $conexion->prepare("INSERT INTO produccion_asignaciones (usuario_id, producto_id, cantidad, prioridad, motivo_asignacion, fecha_asignacion, estatus) VALUES (?, ?, ?, ?, ?, ?, 'Pendiente')");
        $stmt->bind_param('iiisss', $usuario_id, $producto_id, $cantidad, $prioridad, $motivo_asig, $fecha_asignacion);
        $stmt->execute();
        $nuevo_id = $stmt->insert_id;
        $stmt->close();

        registrar_auditoria($conexion, 'produccion_asignaciones', $nuevo_id, 'INSERT', null, [
            'usuario_id'       => $usuario_id,
            'producto_id'      => $producto_id,
            'cantidad'         => $cantidad,
            'prioridad'        => $prioridad,
            'fecha_asignacion' => $fecha_asignacion
        ]);

        $conexion->close();
        header("Location: ../$redir&exito=asignacion_creada");
        exit();

    } else {
        // editar
        $stmt = $conexion->prepare("SELECT usuario_id, producto_id, cantidad, prioridad, fecha_asignacion FROM produccion_asignaciones WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $antes = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$antes) {
            $conexion->close();
            header("Location: ../$redir&error=no_encontrada");
            exit();
        }

        $fecha_original_dia = date('Y-m-d', strtotime($antes['fecha_asignacion']));
        $hora_conservar     = ($fecha_input === $fecha_original_dia) ? date('H:i:s', strtotime($antes['fecha_asignacion'])) : date('H:i:s');
        $fecha_asignacion   = $fecha_input . ' ' . $hora_conservar;

        $stmt = $conexion->prepare("UPDATE produccion_asignaciones SET usuario_id = ?, producto_id = ?, cantidad = ?, prioridad = ?, motivo_asignacion = ?, fecha_asignacion = ? WHERE id = ?");
        $stmt->bind_param('iiisssi', $usuario_id, $producto_id, $cantidad, $prioridad, $motivo_asig, $fecha_asignacion, $id);
        $stmt->execute();
        $stmt->close();

        registrar_auditoria($conexion, 'produccion_asignaciones', $id, 'UPDATE', $antes, [
            'usuario_id'       => $usuario_id,
            'producto_id'      => $producto_id,
            'cantidad'         => $cantidad,
            'prioridad'        => $prioridad,
            'fecha_asignacion' => $fecha_asignacion
        ]);

        $conexion->close();
        header("Location: ../$redir&exito=asignacion_editada");
        exit();
    }
}

// ═══ ELIMINAR (SOFT DELETE con motivo) ═══
if ($accion === 'eliminar') {
    if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
        $conexion->close();
        http_response_code(403);
        die('Solo superadmin puede eliminar');
    }

    $motivo = trim($_POST['motivo_eliminacion'] ?? '');
    $nota   = trim($_POST['nota_eliminacion'] ?? '');

    $motivos_validos = ['Cancelación de asignación', 'Cambio en la producción'];
    if (!in_array($motivo, $motivos_validos, true)) {
        $conexion->close();
        header("Location: ../$redir&error=motivo_invalido");
        exit();
    }

    $stmt = $conexion->prepare("SELECT id, producto_id, usuario_id, cantidad FROM produccion_asignaciones WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $antes = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$antes) {
        $conexion->close();
        header("Location: ../$redir&error=no_encontrada");
        exit();
    }

    $usuario_actual = intval($_SESSION['admin_id'] ?? 0);

    $stmt = $conexion->prepare("
        UPDATE produccion_asignaciones
        SET deleted_at = NOW(),
            motivo_eliminacion = ?,
            nota_eliminacion = ?,
            eliminado_por = ?,
            fecha_eliminacion = NOW()
        WHERE id = ?
    ");
    $stmt->bind_param('ssii', $motivo, $nota, $usuario_actual, $id);
    $stmt->execute();
    $stmt->close();

    registrar_auditoria($conexion, 'produccion_asignaciones', $id, 'SOFT_DELETE', $antes, [
        'motivo_eliminacion' => $motivo,
        'nota_eliminacion'   => $nota,
        'eliminado_por'      => $usuario_actual,
    ]);

    $conexion->close();
    header("Location: ../$redir&exito=asignacion_eliminada");
    exit();
}

$conexion->close();
header("Location: ../$redir");
exit;