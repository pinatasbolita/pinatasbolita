<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';
if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true
    || ($_SESSION['admin_rol'] ?? '') !== 'superadmin') {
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

// Si el form mandó volver_url y es una URL interna válida, respetarla
$volver_url = $_POST['volver_url'] ?? '';
if (preg_match('#^(admin_v2/|index\.php|admin_inventario\.php)#', $volver_url)) {
    $redir_base = $volver_url;
} else {
    $redir_base = $volver_v2 ? 'admin_v2/?modulo=empleados' : 'admin_inventario.php';
}
$sep = (strpos($redir_base, '?') !== false) ? '&' : '?';

// ═══════════════════════════════════════════════════════════
// ELIMINAR EMPLEADO (SOFT DELETE)
// ═══════════════════════════════════════════════════════════
if (isset($_POST['eliminar']) && intval($_POST['eliminar']) > 0) {
    $id_eliminar = intval($_POST['eliminar']);

    $stmt_antes = $conexion->prepare("SELECT id, nombre, apellido_paterno, apellido_materno, posicion_actual, salario FROM empleados WHERE id = ? AND deleted_at IS NULL");
    $stmt_antes->bind_param("i", $id_eliminar);
    $stmt_antes->execute();
    $datos_antes = $stmt_antes->get_result()->fetch_assoc();
    $stmt_antes->close();

    if ($datos_antes) {
        $stmt_del = $conexion->prepare("UPDATE empleados SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL");
        $stmt_del->bind_param("i", $id_eliminar);
        $stmt_del->execute();
        $stmt_del->close();

        registrar_auditoria($conexion, 'empleados', $id_eliminar, 'SOFT_DELETE', $datos_antes, null);
    }

    $conexion->close();
    header("Location: ../" . $redir_base . $sep . "exito=empleado_eliminado");
    exit();
}

// ═══════════════════════════════════════════════════════════
// DAR DE BAJA (proceso formal: tipo + motivo + desactivar login)
// ═══════════════════════════════════════════════════════════
if (($_POST['accion'] ?? '') === 'dar_baja') {
    if (($_SESSION['admin_rol'] ?? '') !== 'superadmin') {
        $conexion->close();
        http_response_code(403);
        die('Solo superadmin puede dar de baja');
    }

    $id_empleado  = intval($_POST['id_empleado'] ?? 0);
    $tipo_baja    = trim($_POST['tipo_baja'] ?? '');
    $motivo_baja  = trim($_POST['motivo_baja'] ?? '');
    $fecha_salida = trim($_POST['fecha_salida'] ?? '');

    $tipos_validos = ['voluntaria', 'cese', 'jubilacion', 'otro'];
    if (!in_array($tipo_baja, $tipos_validos, true)) {
        $conexion->close();
        header("Location: ../" . $redir_base . $sep . "error=tipo_baja_invalido");
        exit();
    }
    if ($motivo_baja === '') {
        $conexion->close();
        header("Location: ../" . $redir_base . $sep . "error=motivo_requerido");
        exit();
    }
    if ($fecha_salida === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_salida)) {
        $conexion->close();
        header("Location: ../" . $redir_base . $sep . "error=fecha_invalida");
        exit();
    }
    if ($id_empleado <= 0) {
        $conexion->close();
        header("Location: ../" . $redir_base . $sep . "error=id_invalido");
        exit();
    }

    $stmt = $conexion->prepare("SELECT id, nombre, apellido_paterno, apellido_materno, posicion_actual, fecha_salida, tipo_baja, motivo_baja FROM empleados WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id_empleado);
    $stmt->execute();
    $antes = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$antes) {
        $conexion->close();
        header("Location: ../" . $redir_base . $sep . "error=no_encontrado");
        exit();
    }
    if (!empty($antes['fecha_salida'])) {
        $conexion->close();
        header("Location: ../" . $redir_base . $sep . "error=ya_dado_de_baja");
        exit();
    }

    $conexion->begin_transaction();
    try {
        $stmt = $conexion->prepare("UPDATE empleados SET fecha_salida = ?, tipo_baja = ?, motivo_baja = ? WHERE id = ?");
        $stmt->bind_param('sssi', $fecha_salida, $tipo_baja, $motivo_baja, $id_empleado);
        $stmt->execute();
        $stmt->close();

        $stmt = $conexion->prepare("UPDATE usuarios SET activo = 0 WHERE empleado_id = ? AND activo = 1");
        $stmt->bind_param('i', $id_empleado);
        $stmt->execute();
        $usuarios_afectados = $stmt->affected_rows;
        $stmt->close();

        registrar_auditoria($conexion, 'empleados', $id_empleado, 'UPDATE', [
            'fecha_salida' => $antes['fecha_salida'],
            'tipo_baja'    => $antes['tipo_baja'],
            'motivo_baja'  => $antes['motivo_baja'],
        ], [
            'fecha_salida'          => $fecha_salida,
            'tipo_baja'             => $tipo_baja,
            'motivo_baja'           => $motivo_baja,
            'usuarios_desactivados' => $usuarios_afectados,
            'nota'                  => 'Proceso de baja formal',
        ]);

        $conexion->commit();
        $conexion->close();
        header("Location: ../" . $redir_base . $sep . "exito=empleado_baja");
        exit();

    } catch (Exception $e) {
        $conexion->rollback();
        error_log('Error en dar_baja: ' . $e->getMessage());
        $conexion->close();
        header("Location: ../" . $redir_base . $sep . "error=baja_fallida");
        exit();
    }
}
// ═══════════════════════════════════════════════════════════
// GUARDAR O ACTUALIZAR EMPLEADO
// ═══════════════════════════════════════════════════════════
$id                  = intval($_POST['id_empleado'] ?? 0);
$nombre              = trim($_POST['nombre'] ?? '');
$apellido_paterno    = trim($_POST['apellido_paterno'] ?? '');
$apellido_materno    = trim($_POST['apellido_materno'] ?? '');
$fecha_nacimiento    = !empty($_POST['fecha_nacimiento']) ? $_POST['fecha_nacimiento'] : null;
$fecha_ingreso       = !empty($_POST['fecha_ingreso']) ? $_POST['fecha_ingreso'] : null;
$posicion_inicial    = trim($_POST['posicion_inicial'] ?? '');
$posicion_actual     = trim($_POST['posicion_actual'] ?? '');
$salario             = floatval($_POST['salario'] ?? 0.00);
$fecha_salida        = !empty($_POST['fecha_salida']) ? $_POST['fecha_salida'] : null;
$numero_seguro       = trim($_POST['numero_seguro'] ?? '');
$rfc                 = trim($_POST['rfc'] ?? '');
$curp                = trim($_POST['curp'] ?? '');
$documentos_soporte  = trim($_POST['documentos_soporte'] ?? '');
$comentarios         = trim($_POST['comentarios'] ?? '');
$dias_trabajo_default = intval($_POST['dias_trabajo_default'] ?? 5);
if ($dias_trabajo_default < 1 || $dias_trabajo_default > 7) $dias_trabajo_default = 5;

$tipo_jornada = $_POST['tipo_jornada'] ?? 'completo';
if (!in_array($tipo_jornada, ['completo', 'parcial'], true)) $tipo_jornada = 'completo';

if (!empty($nombre) && !empty($apellido_paterno)) {
    if ($id > 0) {
        // Capturar antes
        $stmt_antes = $conexion->prepare("SELECT nombre, apellido_paterno, apellido_materno, posicion_actual, salario FROM empleados WHERE id = ?");
        $stmt_antes->bind_param("i", $id);
        $stmt_antes->execute();
        $datos_antes = $stmt_antes->get_result()->fetch_assoc();
        $stmt_antes->close();

        $stmt = $conexion->prepare("UPDATE empleados SET nombre = ?, apellido_paterno = ?, apellido_materno = ?, fecha_nacimiento = ?, fecha_ingreso = ?, posicion_inicial = ?, posicion_actual = ?, salario = ?, dias_trabajo_default = ?, tipo_jornada = ?, fecha_salida = ?, numero_seguro = ?, rfc = ?, curp = ?, documentos_soporte = ?, comentarios = ? WHERE id = ?");
        $stmt->bind_param("sssssssdisssssssi",
            $nombre, $apellido_paterno, $apellido_materno, $fecha_nacimiento, $fecha_ingreso,
            $posicion_inicial, $posicion_actual, $salario, $dias_trabajo_default, $tipo_jornada, $fecha_salida,
            $numero_seguro, $rfc, $curp, $documentos_soporte, $comentarios, $id);
        $stmt->execute();
        $stmt->close();

        $datos_despues = [
            'nombre'               => $nombre,
            'apellido_paterno'     => $apellido_paterno,
            'apellido_materno'     => $apellido_materno,
            'posicion_actual'      => $posicion_actual,
            'salario'              => $salario,
            'dias_trabajo_default' => $dias_trabajo_default,
        ];
        registrar_auditoria($conexion, 'empleados', $id, 'UPDATE', $datos_antes, $datos_despues);

        // Registrar cambio en empleado_salarios_historial si cambió el salario
        $salario_anterior = floatval($datos_antes['salario'] ?? 0);
        if ($salario > 0 && abs($salario - $salario_anterior) > 0.009) {
            $hoy_str = date('Y-m-d');
            $anio_actual = intval(date('Y'));
            $salario_diario_hist = round($salario / 7, 2);
            $motivo_hist = 'Actualización desde panel de empleados';

            $stmt_chk = $conexion->prepare("SELECT id FROM empleado_salarios_historial WHERE empleado_id = ? AND fecha_inicio = ? LIMIT 1");
            $stmt_chk->bind_param("is", $id, $hoy_str);
            $stmt_chk->execute();
            $row_chk = $stmt_chk->get_result()->fetch_assoc();
            $stmt_chk->close();

            if ($row_chk) {
                $stmt_up = $conexion->prepare("UPDATE empleado_salarios_historial SET salario_semanal = ?, salario_diario = ?, motivo = ? WHERE id = ?");
                $stmt_up->bind_param("ddsi", $salario, $salario_diario_hist, $motivo_hist, $row_chk['id']);
                $stmt_up->execute();
                $stmt_up->close();
            } else {
                $ayer_str = date('Y-m-d', strtotime('-1 day'));
                $stmt_cls = $conexion->prepare("UPDATE empleado_salarios_historial SET fecha_fin = ? WHERE empleado_id = ? AND fecha_inicio < ? AND fecha_fin IS NULL");
                $stmt_cls->bind_param("sis", $ayer_str, $id, $hoy_str);
                $stmt_cls->execute();
                $stmt_cls->close();

                $stmt_ins = $conexion->prepare("INSERT INTO empleado_salarios_historial (empleado_id, anio, salario_semanal, salario_diario, fecha_inicio, fecha_fin, motivo) VALUES (?, ?, ?, ?, ?, NULL, ?)");
                $stmt_ins->bind_param("iiddss", $id, $anio_actual, $salario, $salario_diario_hist, $hoy_str, $motivo_hist);
                $stmt_ins->execute();
                $stmt_ins->close();
            }
        }

    } else {
        $stmt = $conexion->prepare("INSERT INTO empleados (nombre, apellido_paterno, apellido_materno, fecha_nacimiento, fecha_ingreso, posicion_inicial, posicion_actual, salario, dias_trabajo_default, tipo_jornada, fecha_salida, numero_seguro, rfc, curp, documentos_soporte, comentarios) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssssdisssssss",
            $nombre, $apellido_paterno, $apellido_materno, $fecha_nacimiento, $fecha_ingreso,
            $posicion_inicial, $posicion_actual, $salario, $dias_trabajo_default, $tipo_jornada, $fecha_salida,
            $numero_seguro, $rfc, $curp, $documentos_soporte, $comentarios);
        $stmt->execute();
        $nuevo_id = $stmt->insert_id;
        $stmt->close();

        $datos_despues = [
            'id'                   => $nuevo_id,
            'nombre'               => $nombre,
            'apellido_paterno'     => $apellido_paterno,
            'posicion_actual'      => $posicion_actual,
            'salario'              => $salario,
            'dias_trabajo_default' => $dias_trabajo_default,
        ];
        registrar_auditoria($conexion, 'empleados', $nuevo_id, 'INSERT', null, $datos_despues);

        // Registrar salario inicial en empleado_salarios_historial
        if ($salario > 0 && $nuevo_id > 0) {
            $fecha_ini_hist = $fecha_ingreso ?: date('Y-m-d');
            $anio_hist = intval(substr($fecha_ini_hist, 0, 4));
            $salario_diario_hist = round($salario / 7, 2);
            $motivo_hist = 'Salario inicial';
            $stmt_ins = $conexion->prepare("INSERT INTO empleado_salarios_historial (empleado_id, anio, salario_semanal, salario_diario, fecha_inicio, fecha_fin, motivo) VALUES (?, ?, ?, ?, ?, NULL, ?)");
            $stmt_ins->bind_param("iiddss", $nuevo_id, $anio_hist, $salario, $salario_diario_hist, $fecha_ini_hist, $motivo_hist);
            $stmt_ins->execute();
            $stmt_ins->close();
        }
    }

    $conexion->close();
    header("Location: ../" . $redir_base . $sep . "exito=empleado_guardado");
    exit();
}

$conexion->close();
header("Location: ../" . $redir_base);
exit;
