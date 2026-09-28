<?php
/**
 * Helper de auditoría
 * 
 * Uso típico:
 *   require_once 'auditoria.php';
 *   registrar_auditoria($conexion, 'productos', $id, 'UPDATE', $datos_antes, $datos_despues);
 */

if (!function_exists('obtener_ip_cliente_auditoria')) {
    function obtener_ip_cliente_auditoria(): string {
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            return substr($_SERVER['HTTP_CF_CONNECTING_IP'], 0, 45);
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            return substr(trim($ips[0]), 0, 45);
        }
        return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
    }
}

if (!function_exists('registrar_auditoria')) {
    /**
     * Registra un evento de auditoría en la tabla audit_log.
     *
     * @param mysqli $conexion          Conexión activa
     * @param string $tabla             Nombre de la tabla afectada
     * @param int    $registro_id       ID del registro afectado
     * @param string $accion            INSERT | UPDATE | DELETE | SOFT_DELETE | RESTORE
     * @param array|null $datos_antes   Datos antes del cambio (opcional)
     * @param array|null $datos_despues Datos después del cambio (opcional)
     * @return void
     */
    function registrar_auditoria(
        $conexion,
        string $tabla,
        int $registro_id,
        string $accion,
        ?array $datos_antes = null,
        ?array $datos_despues = null
    ): void {
        try {
            $usuario_id     = intval($_SESSION['admin_id'] ?? 0) ?: null;
            $usuario_nombre = $_SESSION['admin_nombre'] ?? null;
            $ip             = obtener_ip_cliente_auditoria();

            $json_antes   = $datos_antes   !== null ? json_encode($datos_antes,   JSON_UNESCAPED_UNICODE) : null;
            $json_despues = $datos_despues !== null ? json_encode($datos_despues, JSON_UNESCAPED_UNICODE) : null;

            $stmt = $conexion->prepare("
                INSERT INTO audit_log 
                    (usuario_id, usuario_nombre, tabla, registro_id, accion, datos_antes, datos_despues, ip)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param(
                "ississss",
                $usuario_id,
                $usuario_nombre,
                $tabla,
                $registro_id,
                $accion,
                $json_antes,
                $json_despues,
                $ip
            );
            $stmt->execute();
            $stmt->close();
        } catch (Exception $e) {
            // Silencioso: si falla la auditoría, no rompemos la operación principal
            error_log('Error en registrar_auditoria: ' . $e->getMessage());
        }
    }
}