<?php
/**
 * Motor de Balance Diario de Inventario (Cortes + Cálculo en vivo)
 * Uso CLI (Cron 23:59): php /home/pinatasb/staging.pinatasbolita.com/admin_v2/cron_corte_inventario.php
 */
date_default_timezone_set('America/Mexico_City');

function asegurarTablasBalanceInventario(mysqli $db): void {
    $db->query("
        CREATE TABLE IF NOT EXISTS inventario_cortes_diarios (
            id INT AUTO_INCREMENT PRIMARY KEY,
            fecha DATE NOT NULL UNIQUE,
            stock_inicial_total INT NOT NULL DEFAULT 0,
            entradas_produccion INT NOT NULL DEFAULT 0,
            salidas_ventas INT NOT NULL DEFAULT 0,
            ajustes_netos INT NOT NULL DEFAULT 0,
            stock_final_total INT NOT NULL DEFAULT 0,
            productos_activos INT NOT NULL DEFAULT 0,
            productos_sin_stock INT NOT NULL DEFAULT 0,
            productos_criticos INT NOT NULL DEFAULT 0,
            cerrado_en DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_fecha (fecha)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $db->query("
        CREATE TABLE IF NOT EXISTS inventario_cortes_detalle (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            fecha DATE NOT NULL,
            producto_id INT NOT NULL,
            producto_nombre VARCHAR(255) NOT NULL,
            codigo_interno VARCHAR(100) NULL,
            stock_inicial INT NOT NULL DEFAULT 0,
            entradas_prod INT NOT NULL DEFAULT 0,
            salidas_venta INT NOT NULL DEFAULT 0,
            ajustes_netos INT NOT NULL DEFAULT 0,
            stock_final INT NOT NULL DEFAULT 0,
            UNIQUE KEY uk_fecha_prod (fecha, producto_id),
            INDEX idx_fecha (fecha),
            INDEX idx_prod (producto_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

/**
 * Calcula el balance de una fecha usando el cierre previo (si existe) + movimientos del día.
 * Si $guardar = true, congela la fotografía en inventario_cortes_diarios e inventario_cortes_detalle.
 */
function calcularBalanceDia(mysqli $db, string $fecha, bool $guardar = false): array {
    asegurarTablasBalanceInventario($db);
    $db->query("SET time_zone = '-06:00'");

    // 1. Productos actuales
    $prods = [];
    $resP = $db->query("
        SELECT id, nombre, codigo_interno, COALESCE(cantidad_disponible, 0) AS stock_actual, COALESCE(bajo_pedido, 0) AS bajo_pedido
        FROM productos
        WHERE deleted_at IS NULL
        ORDER BY nombre ASC
    ");
    while ($r = $resP->fetch_assoc()) {
        $prods[(int)$r['id']] = [
            'producto_id'     => (int)$r['id'],
            'producto_nombre' => $r['nombre'],
            'codigo_interno'  => $r['codigo_interno'] ?? '',
            'stock_actual'    => (int)$r['stock_actual'],
            'bajo_pedido'     => (int)$r['bajo_pedido'],
        ];
    }

    // 2. Buscar último cierre anterior a $fecha para obtener stock_inicial exacto
    $stPrev = $db->prepare("SELECT fecha FROM inventario_cortes_diarios WHERE fecha < ? ORDER BY fecha DESC LIMIT 1");
    $stPrev->bind_param("s", $fecha);
    $stPrev->execute();
    $prevRow = $stPrev->get_result()->fetch_assoc();
    $fechaPrev = $prevRow['fecha'] ?? null;

    $stockInicialMap = [];
    if ($fechaPrev) {
        $stIni = $db->prepare("SELECT producto_id, stock_final FROM inventario_cortes_detalle WHERE fecha = ?");
        $stIni->bind_param("s", $fechaPrev);
        $stIni->execute();
        $resIni = $stIni->get_result();
        while ($r = $resIni->fetch_assoc()) {
            $stockInicialMap[(int)$r['producto_id']] = (int)$r['stock_final'];
        }
    }

    // 3. Entradas de Producción del día (estatus = 'Completado')
    $entradasMap = [];
    $stEnt = $db->prepare("
        SELECT producto_id, SUM(cantidad) AS total_ent
        FROM produccion_asignaciones
        WHERE estatus = 'Completado'
          AND deleted_at IS NULL
          AND DATE(COALESCE(fecha_fin, updated_at)) = ?
        GROUP BY producto_id
    ");
    $stEnt->bind_param("s", $fecha);
    $stEnt->execute();
    $resEnt = $stEnt->get_result();
    while ($r = $resEnt->fetch_assoc()) {
        $entradasMap[(int)$r['producto_id']] = (int)$r['total_ent'];
    }

    // 3b. Productos mandados a producir (Pendiente o asignado/completado en la fecha)
    $enProdMap = [];
    $stEp = $db->prepare("
        SELECT DISTINCT producto_id
        FROM produccion_asignaciones
        WHERE deleted_at IS NULL
          AND (estatus = 'Pendiente' OR DATE(fecha_asignacion) = ? OR DATE(COALESCE(fecha_fin, updated_at)) = ?)
    ");
    $stEp->bind_param("ss", $fecha, $fecha);
    $stEp->execute();
    $resEp = $stEp->get_result();
    while ($r = $resEp->fetch_assoc()) {
        $enProdMap[(int)$r['producto_id']] = 1;
    }

    // 4. Salidas de Ventas del día
    $salidasMap = [];
    $stSal = $db->prepare("
        SELECT vd.producto_id, SUM(vd.cantidad) AS total_sal
        FROM ventas_detalle vd
        INNER JOIN ventas v ON v.id = vd.venta_id
        WHERE DATE(v.fecha_venta) = ?
        GROUP BY vd.producto_id
    ");
    $stSal->bind_param("s", $fecha);
    $stSal->execute();
    $resSal = $stSal->get_result();
    while ($r = $resSal->fetch_assoc()) {
        $salidasMap[(int)$r['producto_id']] = (int)$r['total_sal'];
    }

    // 5. Consolidar por producto
    $detalle = [];
    $totIni = 0; $totEnt = 0; $totSal = 0; $totAju = 0; $totFin = 0;
    $activos = 0; $sinStock = 0; $criticos = 0;

    foreach ($prods as $pid => $p) {
        $ent = $entradasMap[$pid] ?? 0;
        $sal = $salidasMap[$pid] ?? 0;
        $fin = $p['stock_actual'];

        if ($fechaPrev !== null) {
            $ini = $stockInicialMap[$pid] ?? 0;
            $aju = $fin - ($ini + $ent - $sal);
        } else {
            // Primer día semilla: reconstruye inicial coherente
            $ini = $fin - $ent + $sal;
            $aju = 0;
        }

        $totIni += $ini;
        $totEnt += $ent;
        $totSal += $sal;
        $totAju += $aju;
        $totFin += $fin;

        $activos++;
        if (empty($p['bajo_pedido']) || !empty($enProdMap[$pid])) {
            if ($fin <= 0) $sinStock++;
            elseif ($fin <= 3) $criticos++;
        }

        $detalle[] = [
            'producto_id'     => $pid,
            'producto_nombre' => $p['producto_nombre'],
            'codigo_interno'  => $p['codigo_interno'],
            'bajo_pedido'     => $p['bajo_pedido'],
            'en_produccion'   => !empty($enProdMap[$pid]) ? 1 : 0,
            'stock_inicial'   => $ini,
            'entradas_prod'   => $ent,
            'salidas_venta'   => $sal,
            'ajustes_netos'   => $aju,
            'stock_final'     => $fin,
        ];
    }

    $resumen = [
        'fecha'               => $fecha,
        'stock_inicial_total' => $totIni,
        'entradas_produccion' => $totEnt,
        'salidas_ventas'      => $totSal,
        'ajustes_netos'       => $totAju,
        'stock_final_total'   => $totFin,
        'productos_activos'   => $activos,
        'productos_sin_stock' => $sinStock,
        'productos_criticos'  => $criticos,
        'cerrado_en'          => date('Y-m-d H:i:s'),
    ];

    if ($guardar) {
        $db->begin_transaction();
        try {
            $stCab = $db->prepare("
                INSERT INTO inventario_cortes_diarios
                    (fecha, stock_inicial_total, entradas_produccion, salidas_ventas, ajustes_netos, stock_final_total, productos_activos, productos_sin_stock, productos_criticos, cerrado_en)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    stock_inicial_total = VALUES(stock_inicial_total),
                    entradas_produccion = VALUES(entradas_produccion),
                    salidas_ventas      = VALUES(salidas_ventas),
                    ajustes_netos       = VALUES(ajustes_netos),
                    stock_final_total   = VALUES(stock_final_total),
                    productos_activos   = VALUES(productos_activos),
                    productos_sin_stock = VALUES(productos_sin_stock),
                    productos_criticos  = VALUES(productos_criticos),
                    cerrado_en          = VALUES(cerrado_en)
            ");
            $stCab->bind_param(
                "siiiiiiiis",
                $resumen['fecha'], $resumen['stock_inicial_total'], $resumen['entradas_produccion'],
                $resumen['salidas_ventas'], $resumen['ajustes_netos'], $resumen['stock_final_total'],
                $resumen['productos_activos'], $resumen['productos_sin_stock'], $resumen['productos_criticos'],
                $resumen['cerrado_en']
            );
            $stCab->execute();

            $stDet = $db->prepare("
                INSERT INTO inventario_cortes_detalle
                    (fecha, producto_id, producto_nombre, codigo_interno, stock_inicial, entradas_prod, salidas_venta, ajustes_netos, stock_final)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    producto_nombre = VALUES(producto_nombre),
                    codigo_interno  = VALUES(codigo_interno),
                    stock_inicial   = VALUES(stock_inicial),
                    entradas_prod   = VALUES(entradas_prod),
                    salidas_venta   = VALUES(salidas_venta),
                    ajustes_netos   = VALUES(ajustes_netos),
                    stock_final     = VALUES(stock_final)
            ");
            foreach ($detalle as $d) {
                $stDet->bind_param(
                    "sissiiiii",
                    $fecha, $d['producto_id'], $d['producto_nombre'], $d['codigo_interno'],
                    $d['stock_inicial'], $d['entradas_prod'], $d['salidas_venta'],
                    $d['ajustes_netos'], $d['stock_final']
                );
                $stDet->execute();
            }
            $db->commit();
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }
    }

    return ['resumen' => $resumen, 'detalle' => $detalle];
}

// Ejecución directa por CLI (Cron Job o prueba manual)
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    require_once dirname(__DIR__) . '/conexion.php';
    $db = $conn ?? $conexion ?? $mysqli;
    $fecha = $argv[1] ?? date('Y-m-d');
    $out = calcularBalanceDia($db, $fecha, true);
    $r = $out['resumen'];
    echo "CORTE OK [{$r['fecha']}] | Inicial: {$r['stock_inicial_total']} | +Prod: {$r['entradas_produccion']} | -Ventas: {$r['salidas_ventas']} | Ajustes: {$r['ajustes_netos']} | Final: {$r['stock_final_total']} | Productos: {$r['productos_activos']}\n";
}
