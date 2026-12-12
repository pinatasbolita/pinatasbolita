<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';
if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true 
    || ($_SESSION['admin_rol'] ?? '') !== 'superadmin') {
    header("Location: login_admin.php");
    exit();
}

require_once 'conexion.php';

// ============================================================
// FILTROS
// ============================================================
$filtro_usuario     = trim($_GET['usuario'] ?? '');
$filtro_tabla       = trim($_GET['tabla'] ?? '');
$filtro_accion      = trim($_GET['accion'] ?? '');
$filtro_fecha_desde = trim($_GET['fecha_desde'] ?? '');
$filtro_fecha_hasta = trim($_GET['fecha_hasta'] ?? '');
$filtro_registro_id = intval($_GET['registro_id'] ?? 0);

// Paginación
$por_pagina = 100;
$pagina = max(1, intval($_GET['pagina'] ?? 1));
$offset = ($pagina - 1) * $por_pagina;

// ============================================================
// CONSTRUIR CONSULTA
// ============================================================
$sql_base = "FROM audit_log WHERE 1=1";
$params = [];
$types = "";

if ($filtro_usuario !== '') {
    $sql_base .= " AND usuario_nombre LIKE ?";
    $params[] = '%' . $filtro_usuario . '%';
    $types .= "s";
}
if ($filtro_tabla !== '') {
    $sql_base .= " AND tabla = ?";
    $params[] = $filtro_tabla;
    $types .= "s";
}
if ($filtro_accion !== '') {
    $sql_base .= " AND accion = ?";
    $params[] = $filtro_accion;
    $types .= "s";
}
if ($filtro_fecha_desde !== '') {
    $sql_base .= " AND DATE(fecha) >= ?";
    $params[] = $filtro_fecha_desde;
    $types .= "s";
}
if ($filtro_fecha_hasta !== '') {
    $sql_base .= " AND DATE(fecha) <= ?";
    $params[] = $filtro_fecha_hasta;
    $types .= "s";
}
if ($filtro_registro_id > 0) {
    $sql_base .= " AND registro_id = ?";
    $params[] = $filtro_registro_id;
    $types .= "i";
}

// Contar total
$sql_count = "SELECT COUNT(*) AS total " . $sql_base;
$total_registros = 0;
if (!empty($params)) {
    $stmt_cnt = $conexion->prepare($sql_count);
    $stmt_cnt->bind_param($types, ...$params);
    $stmt_cnt->execute();
    $total_registros = intval($stmt_cnt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt_cnt->close();
} else {
    $total_registros = intval($conexion->query($sql_count)->fetch_assoc()['total'] ?? 0);
}
$total_paginas = max(1, ceil($total_registros / $por_pagina));

// Traer registros
$sql_data = "SELECT id, usuario_id, usuario_nombre, tabla, registro_id, accion, datos_antes, datos_despues, ip, fecha " 
          . $sql_base 
          . " ORDER BY id DESC LIMIT ? OFFSET ?";
$params_data = $params;
$params_data[] = $por_pagina;
$params_data[] = $offset;
$types_data = $types . "ii";

$stmt_data = $conexion->prepare($sql_data);
$stmt_data->bind_param($types_data, ...$params_data);
$stmt_data->execute();
$registros = $stmt_data->get_result();
$stmt_data->close();

// ============================================================
// OBTENER VALORES ÚNICOS PARA LOS FILTROS (para los <select>)
// ============================================================
$tablas_disponibles = [];
$res = $conexion->query("SELECT DISTINCT tabla FROM audit_log ORDER BY tabla ASC");
while ($t = $res->fetch_assoc()) { $tablas_disponibles[] = $t['tabla']; }

$acciones_disponibles = ['INSERT', 'UPDATE', 'DELETE', 'SOFT_DELETE', 'RESTORE'];

// ============================================================
// EXPORTAR CSV (si se solicita)
// ============================================================
if (isset($_GET['exportar']) && $_GET['exportar'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="auditoria_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputs($out, "\xEF\xBB\xBF"); // BOM para Excel
    fputcsv($out, ['ID', 'Fecha', 'Usuario', 'Tabla', 'Registro ID', 'Acción', 'IP', 'Datos Antes', 'Datos Después']);
    
    $stmt_exp = $conexion->prepare("SELECT id, fecha, usuario_nombre, tabla, registro_id, accion, ip, datos_antes, datos_despues " . $sql_base . " ORDER BY id DESC LIMIT 10000");
    if (!empty($params)) {
        $stmt_exp->bind_param($types, ...$params);
    }
    $stmt_exp->execute();
    $res_exp = $stmt_exp->get_result();
    while ($r = $res_exp->fetch_assoc()) {
        fputcsv($out, [
            $r['id'], $r['fecha'], $r['usuario_nombre'], $r['tabla'], $r['registro_id'],
            $r['accion'], $r['ip'], $r['datos_antes'], $r['datos_despues']
        ]);
    }
    $stmt_exp->close();
    fclose($out);
    $conexion->close();
    exit();
}

// Colores según acción
function colorAccion($accion) {
    $map = [
        'INSERT'      => 'bg-emerald-100 text-emerald-800',
        'UPDATE'      => 'bg-blue-100 text-blue-800',
        'DELETE'      => 'bg-red-100 text-red-800',
        'SOFT_DELETE' => 'bg-amber-100 text-amber-800',
        'RESTORE'     => 'bg-purple-100 text-purple-800',
    ];
    return $map[$accion] ?? 'bg-slate-100 text-slate-800';
}

// Query string para preservar filtros en paginación/CSV
$qs_filtros = http_build_query([
    'usuario'     => $filtro_usuario,
    'tabla'       => $filtro_tabla,
    'accion'      => $filtro_accion,
    'fecha_desde' => $filtro_fecha_desde,
    'fecha_hasta' => $filtro_fecha_hasta,
    'registro_id' => $filtro_registro_id > 0 ? $filtro_registro_id : '',
]);
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Auditoría | Piñatas Bolita</title>
    <link rel="stylesheet" href="css/tailwind.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>body { font-family: 'Poppins', sans-serif; background: #f8fafc; }</style>
</head>
<body class="text-slate-800 p-4 sm:p-6">
    <div class="max-w-7xl mx-auto space-y-6">
        
        <!-- Encabezado -->
        <div class="flex justify-between items-center bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
            <div>
                <h1 class="text-xl font-bold text-[#6a0973]">
                    <i class="fa-solid fa-history text-pink-600 mr-2"></i> Auditoría del Sistema
                </h1>
                <p class="text-xs text-slate-500 mt-1">
                    Registro completo de todas las operaciones: <strong><?= number_format($total_registros) ?></strong> eventos.
                </p>
            </div>
            <div class="flex gap-2">
                <a href="auditoria_visor.php?<?= $qs_filtros ?>&exportar=csv" 
                   class="px-3 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl transition shadow-sm flex items-center gap-1.5">
                    <i class="fa-solid fa-file-csv"></i> Exportar CSV
                </a>
                <a href="admin_inventario.php" 
                   class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition">
                    <i class="fa-solid fa-arrow-left"></i> Volver
                </a>
            </div>
        </div>

        <!-- Filtros -->
        <form method="GET" action="auditoria_visor.php" class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h2 class="text-sm font-bold text-[#6a0973] mb-3">
                <i class="fa-solid fa-filter text-pink-600 mr-1"></i> Filtros
            </h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Usuario:</label>
                    <input type="text" name="usuario" value="<?= htmlspecialchars($filtro_usuario) ?>" placeholder="Nombre..." class="w-full border rounded-lg p-2 bg-white">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Tabla:</label>
                    <select name="tabla" class="w-full border rounded-lg p-2 bg-white">
                        <option value="">-- Todas --</option>
                        <?php foreach ($tablas_disponibles as $t): ?>
                            <option value="<?= htmlspecialchars($t) ?>" <?= $filtro_tabla === $t ? 'selected' : '' ?>>
                                <?= htmlspecialchars($t) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Acción:</label>
                    <select name="accion" class="w-full border rounded-lg p-2 bg-white">
                        <option value="">-- Todas --</option>
                        <?php foreach ($acciones_disponibles as $a): ?>
                            <option value="<?= $a ?>" <?= $filtro_accion === $a ? 'selected' : '' ?>>
                                <?= $a ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Desde:</label>
                    <input type="date" name="fecha_desde" value="<?= htmlspecialchars($filtro_fecha_desde) ?>" class="w-full border rounded-lg p-2 bg-white">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Hasta:</label>
                    <input type="date" name="fecha_hasta" value="<?= htmlspecialchars($filtro_fecha_hasta) ?>" class="w-full border rounded-lg p-2 bg-white">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">ID Registro:</label>
                    <input type="number" name="registro_id" value="<?= $filtro_registro_id > 0 ? $filtro_registro_id : '' ?>" placeholder="Ej. 5" class="w-full border rounded-lg p-2 bg-white">
                </div>
            </div>
            <div class="flex gap-2 mt-4">
                <button type="submit" class="px-4 py-2 bg-pink-600 hover:bg-pink-700 text-white font-bold text-xs rounded-xl shadow-sm">
                    <i class="fa-solid fa-search"></i> Filtrar
                </button>
                <a href="auditoria_visor.php" class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold text-xs rounded-xl">
                    <i class="fa-solid fa-times"></i> Limpiar
                </a>
            </div>
        </form>

        <!-- Tabla de registros -->
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-600">
                            <th class="p-2.5 w-16">ID</th>
                            <th class="p-2.5 w-32">Fecha</th>
                            <th class="p-2.5 w-32">Usuario</th>
                            <th class="p-2.5 w-32">Tabla</th>
                            <th class="p-2.5 w-16 text-center">Reg.</th>
                            <th class="p-2.5 w-28 text-center">Acción</th>
                            <th class="p-2.5 w-32">IP</th>
                            <th class="p-2.5 text-center w-24">Detalle</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if ($registros && $registros->num_rows > 0): ?>
                            <?php while ($r = $registros->fetch_assoc()): ?>
                                <tr class="hover:bg-slate-50 align-top">
                                    <td class="p-2.5 font-bold text-slate-500">#<?= $r['id'] ?></td>
                                    <td class="p-2.5 text-slate-700"><?= date('d/m/y H:i:s', strtotime($r['fecha'])) ?></td>
                                    <td class="p-2.5 font-semibold text-slate-800"><?= htmlspecialchars($r['usuario_nombre'] ?? 'Sistema') ?></td>
                                    <td class="p-2.5">
                                        <span class="px-2 py-0.5 bg-slate-100 rounded text-[10px] font-bold text-slate-700">
                                            <?= htmlspecialchars($r['tabla']) ?>
                                        </span>
                                    </td>
                                    <td class="p-2.5 text-center font-bold text-slate-500">#<?= $r['registro_id'] ?? '-' ?></td>
                                    <td class="p-2.5 text-center">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-extrabold uppercase <?= colorAccion($r['accion']) ?>">
                                            <?= $r['accion'] ?>
                                        </span>
                                    </td>
                                    <td class="p-2.5 text-slate-500 text-[10px]"><?= htmlspecialchars($r['ip'] ?? '-') ?></td>
                                    <td class="p-2.5 text-center">
                                        <?php if (!empty($r['datos_antes']) || !empty($r['datos_despues'])): ?>
                                            <button type="button" onclick="toggleDetalle(<?= $r['id'] ?>)" 
                                                    class="w-7 h-7 inline-flex items-center justify-center bg-blue-50 text-blue-600 hover:bg-blue-600 hover:text-white rounded-lg border border-blue-200 shadow-sm transition"
                                                    title="Ver detalle">
                                                <i class="fa-solid fa-eye text-[10px]"></i>
                                            </button>
                                        <?php else: ?>
                                            <span class="text-slate-300">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php if (!empty($r['datos_antes']) || !empty($r['datos_despues'])): ?>
                                    <tr id="detalle-<?= $r['id'] ?>" class="hidden bg-slate-50/60">
                                        <td colspan="8" class="p-4">
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-[11px]">
                                                <?php if (!empty($r['datos_antes'])): ?>
                                                    <div class="bg-red-50/60 border border-red-200 p-3 rounded-lg">
                                                        <span class="block font-bold text-red-800 mb-1 uppercase text-[10px]">
                                                            <i class="fa-solid fa-arrow-left"></i> Datos antes
                                                        </span>
                                                        <pre class="whitespace-pre-wrap break-all text-red-900 font-mono"><?= htmlspecialchars(json_encode(json_decode($r['datos_antes']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if (!empty($r['datos_despues'])): ?>
                                                    <div class="bg-emerald-50/60 border border-emerald-200 p-3 rounded-lg">
                                                        <span class="block font-bold text-emerald-800 mb-1 uppercase text-[10px]">
                                                            <i class="fa-solid fa-arrow-right"></i> Datos después
                                                        </span>
                                                        <pre class="whitespace-pre-wrap break-all text-emerald-900 font-mono"><?= htmlspecialchars(json_encode(json_decode($r['datos_despues']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="p-8 text-center text-slate-400">
                                    <i class="fa-solid fa-inbox text-2xl mb-2 text-slate-300"></i>
                                    <p>No hay registros de auditoría con los filtros actuales.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Paginación -->
        <?php if ($total_paginas > 0): ?>
            <div class="flex justify-between items-center bg-white p-4 rounded-2xl shadow-sm border border-slate-200 text-xs">
                <span class="text-slate-500 font-semibold">
                    Página <?= $pagina ?> de <?= $total_paginas ?> 
                    (<?= number_format($total_registros) ?> registros)
                </span>
                <div class="flex items-center gap-1">
                    <?php if ($pagina > 1): ?>
                        <a href="auditoria_visor.php?<?= $qs_filtros ?>&pagina=<?= $pagina - 1 ?>" 
                           class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg">
                            ← Anterior
                        </a>
                    <?php else: ?>
                        <span class="px-3 py-1.5 bg-slate-50 text-slate-300 font-bold rounded-lg cursor-not-allowed">← Anterior</span>
                    <?php endif; ?>
                    
                    <?php 
                    $inicio = max(1, $pagina - 2);
                    $fin = min($total_paginas, $pagina + 2);
                    for ($i = $inicio; $i <= $fin; $i++): 
                    ?>
                        <a href="auditoria_visor.php?<?= $qs_filtros ?>&pagina=<?= $i ?>" 
                           class="px-3 py-1.5 rounded-lg font-bold <?= $i === $pagina ? 'bg-pink-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>
                    
                    <?php if ($pagina < $total_paginas): ?>
                        <a href="auditoria_visor.php?<?= $qs_filtros ?>&pagina=<?= $pagina + 1 ?>" 
                           class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg">
                            Siguiente →
                        </a>
                    <?php else: ?>
                        <span class="px-3 py-1.5 bg-slate-50 text-slate-300 font-bold rounded-lg cursor-not-allowed">Siguiente →</span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

    </div>

    <script>
        function toggleDetalle(id) {
            const fila = document.getElementById('detalle-' + id);
            if (fila) fila.classList.toggle('hidden');
        }
    </script>
</body>
</html>
<?php $conexion->close(); ?>