<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'No autorizado']);
    exit;
}

if (($_SESSION['admin_rol'] ?? 'armador') !== 'superadmin') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Sin permiso']);
    exit;
}

require_once __DIR__ . '/../conexion.php';

$hoy = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $empleado_id = intval($_GET['empleado_id'] ?? 0);
    if ($empleado_id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'ID inválido']);
        exit;
    }

    $stmt = $conexion->prepare("SELECT id, nombre, apellido_paterno, apellido_materno, tipo_jornada, salario FROM empleados WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $empleado_id);
    $stmt->execute();
    $emp = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$emp) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Empleado no encontrado']);
        exit;
    }

    $stmt = $conexion->prepare("
        SELECT id, anio, salario_semanal, salario_diario, fecha_inicio, fecha_fin, motivo, created_at
        FROM empleado_salarios_historial
        WHERE empleado_id = ?
        ORDER BY fecha_inicio DESC, id DESC
    ");
    $stmt->bind_param('i', $empleado_id);
    $stmt->execute();
    $res = $stmt->get_result();

    $es_parcial = ($emp['tipo_jornada'] === 'parcial');
    $vigente_encontrado = false;
    $registros = [];

    while ($r = $res->fetch_assoc()) {
        $estado = 'historico';
        if ($r['fecha_inicio'] > $hoy) {
            $estado = 'programado';
        } elseif (!$vigente_encontrado) {
            $estado = 'vigente';
            $vigente_encontrado = true;
        }
        $diario = floatval($r['salario_diario']);
        $registros[] = [
            'id' => intval($r['id']),
            'anio' => intval($r['anio']),
            'salario_semanal' => floatval($r['salario_semanal']),
            'salario_diario' => $diario,
            'salario_diario_efectivo' => $es_parcial ? round($diario * 0.5, 2) : $diario,
            'fecha_inicio' => $r['fecha_inicio'],
            'fecha_fin' => $r['fecha_fin'],
            'motivo' => $r['motivo'] ?? '',
            'estado' => $estado,
        ];
    }
    $stmt->close();

    echo json_encode([
        'ok' => true,
        'empleado' => [
            'id' => intval($emp['id']),
            'nombre' => trim($emp['nombre'] . ' ' . $emp['apellido_paterno'] . ' ' . ($emp['apellido_materno'] ?? '')),
            'tipo_jornada' => $emp['tipo_jornada'],
            'es_parcial' => $es_parcial,
        ],
        'registros' => $registros,
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Token CSRF inválido']);
        exit;
    }

    $accion = $_POST['accion'] ?? 'agregar';
    $empleado_id = intval($_POST['empleado_id'] ?? 0);
    if ($empleado_id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Empleado inválido']);
        exit;
    }

    if ($accion === 'agregar') {
        $fecha_inicio = trim($_POST['fecha_inicio'] ?? '');
        $salario_diario = round(floatval($_POST['salario_diario'] ?? 0), 2);
        $motivo = trim($_POST['motivo'] ?? 'Ajuste salarial');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_inicio) || $salario_diario <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Fecha o salario diario inválido']);
            exit;
        }

        $salario_semanal = round($salario_diario * 7, 2);
        $anio = intval(substr($fecha_inicio, 0, 4));
        if ($motivo === '') $motivo = 'Ajuste salarial ' . $anio;

        $conexion->begin_transaction();
        try {
            $stmt = $conexion->prepare("SELECT id FROM empleado_salarios_historial WHERE empleado_id = ? AND fecha_inicio = ? LIMIT 1");
            $stmt->bind_param('is', $empleado_id, $fecha_inicio);
            $stmt->execute();
            $existe = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($existe) {
                $stmt = $conexion->prepare("UPDATE empleado_salarios_historial SET anio = ?, salario_semanal = ?, salario_diario = ?, motivo = ? WHERE id = ?");
                $stmt->bind_param('iddsi', $anio, $salario_semanal, $salario_diario, $motivo, $existe['id']);
                $stmt->execute();
                $stmt->close();
            } else {
                $dia_anterior = date('Y-m-d', strtotime($fecha_inicio . ' -1 day'));
                $stmt = $conexion->prepare("
                    UPDATE empleado_salarios_historial
                    SET fecha_fin = ?
                    WHERE empleado_id = ? AND fecha_inicio < ? AND (fecha_fin IS NULL OR fecha_fin >= ?)
                ");
                $stmt->bind_param('siss', $dia_anterior, $empleado_id, $fecha_inicio, $fecha_inicio);
                $stmt->execute();
                $stmt->close();

                $stmt = $conexion->prepare("
                    INSERT INTO empleado_salarios_historial (empleado_id, anio, salario_semanal, salario_diario, fecha_inicio, fecha_fin, motivo)
                    VALUES (?, ?, ?, ?, ?, NULL, ?)
                ");
                $stmt->bind_param('iiddss', $empleado_id, $anio, $salario_semanal, $salario_diario, $fecha_inicio, $motivo);
                $stmt->execute();
                $stmt->close();
            }

            if ($fecha_inicio <= $hoy) {
                $stmt = $conexion->prepare("
                    SELECT salario_semanal FROM empleado_salarios_historial
                    WHERE empleado_id = ? AND fecha_inicio <= ?
                    ORDER BY fecha_inicio DESC, id DESC LIMIT 1
                ");
                $stmt->bind_param('is', $empleado_id, $hoy);
                $stmt->execute();
                $vig = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($vig) {
                    $stmt = $conexion->prepare("UPDATE empleados SET salario = ? WHERE id = ?");
                    $stmt->bind_param('di', $vig['salario_semanal'], $empleado_id);
                    $stmt->execute();
                    $stmt->close();
                }
            }

            $conexion->commit();
            echo json_encode(['ok' => true]);
        } catch (Exception $e) {
            $conexion->rollback();
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Error al guardar: ' . $e->getMessage()]);
        }
        exit;
    }

    if ($accion === 'eliminar') {
        $reg_id = intval($_POST['id'] ?? 0);
        if ($reg_id <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Registro inválido']);
            exit;
        }

        $stmt = $conexion->prepare("SELECT COUNT(*) AS n FROM empleado_salarios_historial WHERE empleado_id = ?");
        $stmt->bind_param('i', $empleado_id);
        $stmt->execute();
        $total = intval($stmt->get_result()->fetch_assoc()['n']);
        $stmt->close();

        if ($total <= 1) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'No puedes eliminar el único registro salarial del empleado']);
            exit;
        }

        $stmt = $conexion->prepare("DELETE FROM empleado_salarios_historial WHERE id = ? AND empleado_id = ?");
        $stmt->bind_param('ii', $reg_id, $empleado_id);
        $stmt->execute();
        $stmt->close();

        // Reabrir fecha_fin del último registro restante
        $stmt = $conexion->prepare("
            SELECT id FROM empleado_salarios_historial
            WHERE empleado_id = ?
            ORDER BY fecha_inicio DESC, id DESC LIMIT 1
        ");
        $stmt->bind_param('i', $empleado_id);
        $stmt->execute();
        $ult = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($ult) {
            $stmt = $conexion->prepare("UPDATE empleado_salarios_historial SET fecha_fin = NULL WHERE id = ?");
            $stmt->bind_param('i', $ult['id']);
            $stmt->execute();
            $stmt->close();
        }

        echo json_encode(['ok' => true]);
        exit;
    }
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
