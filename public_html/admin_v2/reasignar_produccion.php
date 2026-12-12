<?php
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../auditoria.php';

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    http_response_code(403);
    echo json_encode(['error' => 'Sin permiso']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Token CSRF inválido']);
    exit;
}

$origen_id = intval($_POST['origen_id'] ?? 0);
$destino   = $_POST['destino'] ?? '';  // 'distribuir' o un ID numérico

if ($origen_id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Origen inválido']);
    exit;
}

// Verificar que el origen existe
$stmt = $conexion->prepare("SELECT id, nombre, rol FROM usuarios WHERE id = ? AND deleted_at IS NULL");
$stmt->bind_param('i', $origen_id);
$stmt->execute();
$origen = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$origen) {
    http_response_code(404);
    echo json_encode(['error' => 'Armador origen no encontrado']);
    exit;
}

// Obtener tareas pendientes del origen
$stmt = $conexion->prepare("SELECT id, producto_id, cantidad FROM produccion_asignaciones WHERE usuario_id = ? AND estatus = 'Pendiente'");
$stmt->bind_param('i', $origen_id);
$stmt->execute();
$res = $stmt->get_result();
$tareas = [];
while ($t = $res->fetch_assoc()) $tareas[] = $t;
$stmt->close();

if (empty($tareas)) {
    echo json_encode(['error' => 'No hay tareas pendientes que reasignar']);
    exit;
}

$total_tareas = count($tareas);

// ═══════════════════════════════════════════════════════════
// DESTINO: un armador específico
// ═══════════════════════════════════════════════════════════
if ($destino !== 'distribuir') {
    $destino_id = intval($destino);
    if ($destino_id <= 0 || $destino_id === $origen_id) {
        echo json_encode(['error' => 'Destino inválido']);
        exit;
    }

    // Verificar destino
    $stmt = $conexion->prepare("SELECT id, nombre FROM usuarios WHERE id = ? AND rol = 'armador' AND activo = 1 AND deleted_at IS NULL");
    $stmt->bind_param('i', $destino_id);
    $stmt->execute();
    $dest = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$dest) {
        echo json_encode(['error' => 'Armador destino no encontrado o inactivo']);
        exit;
    }

    $conexion->begin_transaction();
    try {
        $stmt = $conexion->prepare("UPDATE produccion_asignaciones SET usuario_id = ? WHERE usuario_id = ? AND estatus = 'Pendiente'");
        $stmt->bind_param('ii', $destino_id, $origen_id);
        $stmt->execute();
        $afectadas = $stmt->affected_rows;
        $stmt->close();

        // Auditoría general
        registrar_auditoria($conexion, 'produccion_asignaciones', 0, 'UPDATE',
            ['reasignacion_masiva' => true, 'origen' => $origen['nombre'], 'tareas' => $total_tareas],
            ['destino' => $dest['nombre'], 'tareas_movidas' => $afectadas]
        );

        $conexion->commit();
        $conexion->close();

        echo json_encode([
            'ok' => true,
            'mensaje' => "Se reasignaron $afectadas tareas a {$dest['nombre']}",
            'tareas_movidas' => $afectadas,
            'destino' => $dest['nombre'],
        ]);

    } catch (Exception $e) {
        $conexion->rollback();
        error_log('Error reasignando producción: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Error al reasignar']);
    }
    exit;
}

// ═══════════════════════════════════════════════════════════
// DESTINO: distribuir equitativamente
// ═══════════════════════════════════════════════════════════
if ($destino === 'distribuir') {
    // Obtener armadores activos con carga actual
    $sql = "
        SELECT u.id, u.nombre,
               (SELECT COUNT(*) FROM produccion_asignaciones pa
                WHERE pa.usuario_id = u.id AND pa.estatus = 'Pendiente') AS carga_actual
        FROM usuarios u
        WHERE u.rol = 'armador' AND u.activo = 1 AND u.deleted_at IS NULL AND u.id != ?
        ORDER BY carga_actual ASC
    ";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param('i', $origen_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $destinos = [];
    while ($d = $res->fetch_assoc()) $destinos[] = $d;
    $stmt->close();

    if (empty($destinos)) {
        echo json_encode(['error' => 'No hay armadores activos para distribuir']);
        exit;
    }

    $conexion->begin_transaction();
    try {
        // Distribuir round-robin ponderado por menor carga
        // Ordenar tareas por ID descendente (más recientes primero)
        usort($tareas, fn($a, $b) => intval($b['id']) - intval($a['id']));

        $stmt = $conexion->prepare("UPDATE produccion_asignaciones SET usuario_id = ? WHERE id = ?");
        $asignados_por_destino = [];

        foreach ($tareas as $idx => $t) {
            // Elegir el destino con menor carga actual + asignadas en esta operación
            $mejor_idx = 0;
            $mejor_carga = PHP_INT_MAX;
            foreach ($destinos as $di => $d) {
                $carga = intval($d['carga_actual']) + ($asignados_por_destino[$d['id']] ?? 0);
                if ($carga < $mejor_carga) {
                    $mejor_carga = $carga;
                    $mejor_idx = $di;
                }
            }
            $dest = $destinos[$mejor_idx];
            $asignados_por_destino[$dest['id']] = ($asignados_por_destino[$dest['id']] ?? 0) + 1;

            $stmt->bind_param('ii', $dest['id'], $t['id']);
            $stmt->execute();
        }
        $stmt->close();

        // Auditoría
        $resumen = [];
        foreach ($asignados_por_destino as $uid => $count) {
            $nombre = '';
            foreach ($destinos as $d) { if ($d['id'] == $uid) { $nombre = $d['nombre']; break; } }
            $resumen[] = "$nombre: $count";
        }

        registrar_auditoria($conexion, 'produccion_asignaciones', 0, 'UPDATE',
            ['reasignacion_masiva' => true, 'modo' => 'distribuir', 'origen' => $origen['nombre'], 'tareas' => $total_tareas],
            ['distribucion' => $resumen]
        );

        $conexion->commit();
        $conexion->close();

        echo json_encode([
            'ok' => true,
            'mensaje' => "Se distribuyeron $total_tareas tareas",
            'tareas_movidas' => $total_tareas,
            'distribucion' => $resumen,
        ]);

    } catch (Exception $e) {
        $conexion->rollback();
        error_log('Error distribuyendo producción: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Error al distribuir']);
    }
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Destino no válido']);
