<?php
/**
 * Helper de notificaciones internas ATR.
 * Evita duplicados cuando ya existe una alerta no leida igual para el mismo usuario.
 */

if (!function_exists('crearNotificacion')) {
    function crearNotificacion(PDO $db, int $usuarioId, string $tipoAlerta, string $prioridad, string $titulo, string $mensaje, string $urlDestino = 'dashboard_admin.php'): bool
    {
        if ($usuarioId <= 0 || $titulo === '') {
            return false;
        }
        try {
            $chk = $db->prepare("
                SELECT id FROM notificaciones
                WHERE usuario_id = ? AND titulo = ? AND url_destino = ? AND leida = 0
                LIMIT 1
            ");
            $chk->execute([$usuarioId, $titulo, $urlDestino]);
            if ($chk->fetchColumn()) {
                return false;
            }

            $ins = $db->prepare("
                INSERT INTO notificaciones (usuario_id, tipo_alerta, prioridad, titulo, mensaje, url_destino, leida, fecha_creacion)
                VALUES (?, ?, ?, ?, ?, ?, 0, NOW())
            ");
            return $ins->execute([$usuarioId, $tipoAlerta, $prioridad, $titulo, $mensaje, $urlDestino]);
        } catch (Exception $e) {
            error_log("Error crearNotificacion: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('notificarPorRoles')) {
    function notificarPorRoles(PDO $db, array $roles, string $tipoAlerta, string $prioridad, string $titulo, string $mensaje, string $urlDestino, ?int $unidadId = null): int
    {
        $enviadas = 0;
        try {
            $ph = implode(',', array_fill(0, count($roles), '?'));
            $sql = "SELECT id FROM users WHERE LOWER(rol) IN ($ph)";
            $params = array_map('strtolower', $roles);

            if ($unidadId !== null && $unidadId > 0) {
                $sql .= " AND unidad_id = ?";
                $params[] = $unidadId;
            }

            $st = $db->prepare($sql);
            $st->execute($params);
            $usuarios = $st->fetchAll(PDO::FETCH_COLUMN);

            foreach ($usuarios as $uid) {
                if (crearNotificacion($db, (int)$uid, $tipoAlerta, $prioridad, $titulo, $mensaje, $urlDestino)) {
                    $enviadas++;
                }
            }
        } catch (Exception $e) {
            error_log("Error notificarPorRoles: " . $e->getMessage());
        }
        return $enviadas;
    }
}

if (!function_exists('notificarStockBajo')) {
    function notificarStockBajo(PDO $db, int $insumoId): int
    {
        try {
            $st = $db->prepare("
                SELECT i.id, i.nombre, i.stock_minimo, COALESCE(SUM(e.cantidad), 0) AS total
                FROM insumos i
                LEFT JOIN existencias e ON e.insumo_id = i.id
                WHERE i.id = ? AND i.activo = 1
                GROUP BY i.id, i.nombre, i.stock_minimo
            ");
            $st->execute([$insumoId]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return 0;
            }

            if ((int)$row['total'] <= (int)$row['stock_minimo']) {
                $titulo  = "Stock bajo: " . $row['nombre'];
                $mensaje = "Existencia actual: {$row['total']} (mínimo: {$row['stock_minimo']}).";
                return notificarPorRoles($db, ['admin', 'administrador', 'almacen'], 'operativa', 'alta', $titulo, $mensaje, 'inventario.php');
            }
        } catch (Exception $e) {
            error_log("Error notificarStockBajo: " . $e->getMessage());
        }
        return 0;
    }
}

if (!function_exists('notificarEnvioConfirmado')) {
    function notificarEnvioConfirmado(PDO $db, string $folioEnvio, int $unidadDestinoId): int
    {
        $titulo  = "Envío en camino: " . $folioEnvio;
        $mensaje = "Se despachó el envío {$folioEnvio} hacia tu unidad.";
        return notificarPorRoles($db, ['responsable_unidad', 'personal_unidad'], 'operativa', 'info', $titulo, $mensaje, 'recepciones.php', $unidadDestinoId);
    }
}

if (!function_exists('notificarRecepcionParcial')) {
    function notificarRecepcionParcial(PDO $db, string $folioEnvio, string $unidadNombre): int
    {
        $titulo  = "Recepción parcial: " . $folioEnvio;
        $mensaje = "{$unidadNombre} reportó diferencia o entrega parcial en {$folioEnvio}.";
        return notificarPorRoles($db, ['admin', 'administrador', 'almacen'], 'operativa', 'media', $titulo, $mensaje, 'envios.php');
    }
}