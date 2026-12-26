<?php
class Solicitud {
    private PDO $db;

    public function __construct(PDO $db) {
        $this->db = $db;
    }

    public function listar(?string $estado = null, int $unidadId = 0): array {
        $sql = "SELECT s.*, u.nombre AS unidad_nombre
                FROM solicitudes s
                LEFT JOIN unidades u ON u.id = s.unidad_id
                WHERE 1=1";
        $params = [];

        if ($estado !== null && trim($estado) !== '') {
            $sql .= " AND s.estado = ?";
            $params[] = trim($estado);
        }
        if ($unidadId > 0) {
            $sql .= " AND s.unidad_id = ?";
            $params[] = $unidadId;
        }
        $sql .= " ORDER BY s.id DESC";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerDetalles(int $solicitudId): array {
        $st = $this->db->prepare("
            SELECT d.*, i.clave, i.nombre, i.unidad_medida
            FROM solicitud_detalles d
            INNER JOIN insumos i ON i.id = d.insumo_id
            WHERE d.solicitud_id = ?
        ");
        $st->execute([$solicitudId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function crear(int $unidadId, int $usuarioId, array $items, string $notas = ''): int {
        if ($unidadId <= 0 || empty($items)) {
            throw new InvalidArgumentException("Unidad e insumos son obligatorios.");
        }

        $this->db->beginTransaction();
        try {
            $st = $this->db->prepare("
                INSERT INTO solicitudes (unidad_id, usuario_id, estado, notas, fecha_solicitud)
                VALUES (?, ?, 'pendiente', ?, NOW())
            ");
            $st->execute([$unidadId, $usuarioId, trim($notas)]);
            $solicitudId = (int)$this->db->lastInsertId();

            $stDet = $this->db->prepare("
                INSERT INTO solicitud_detalles (solicitud_id, insumo_id, cantidad_solicitada, cantidad_autorizada)
                VALUES (?, ?, ?, 0)
            ");
            foreach ($items as $it) {
                $insumoId = (int)($it['insumo_id'] ?? 0);
                $cant     = (int)($it['cantidad'] ?? 0);
                if ($insumoId > 0 && $cant > 0) {
                    $stDet->execute([$solicitudId, $insumoId, $cant]);
                }
            }

            $this->db->commit();
            return $solicitudId;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    // Regla: Autorizar NO modifica la tabla existencias
    public function autorizar(int $solicitudId, array $cantidadesAutorizadas = []): bool {
        $this->db->beginTransaction();
        try {
            if (!empty($cantidadesAutorizadas)) {
                $stDet = $this->db->prepare("
                    UPDATE solicitud_detalles
                    SET cantidad_autorizada = ?
                    WHERE solicitud_id = ? AND insumo_id = ?
                ");
                foreach ($cantidadesAutorizadas as $insumoId => $cant) {
                    $stDet->execute([max(0, (int)$cant), $solicitudId, (int)$insumoId]);
                }
            } else {
                $stDet = $this->db->prepare("
                    UPDATE solicitud_detalles
                    SET cantidad_autorizada = cantidad_solicitada
                    WHERE solicitud_id = ?
                ");
                $stDet->execute([$solicitudId]);
            }

            $st = $this->db->prepare("UPDATE solicitudes SET estado = 'autorizada' WHERE id = ?");
            $st->execute([$solicitudId]);

            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function rechazar(int $solicitudId, string $motivoRechazo): bool {
        $motivo = trim($motivoRechazo);
        if ($motivo === '') {
            throw new InvalidArgumentException("El motivo de rechazo es obligatorio.");
        }
        $st = $this->db->prepare("
            UPDATE solicitudes
            SET estado = 'rechazada', motivo_rechazo = ?
            WHERE id = ?
        ");
        return $st->execute([$motivo, $solicitudId]);
    }
}