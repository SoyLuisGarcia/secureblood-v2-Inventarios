
<?php

class Inventario {

    private $conexion;

    public function __construct($db) {
        $this->conexion = $db;
    }

    /**
     * Listar insumos y existencias del Almacén Central.
     */
    public function listar() {

        $stmt = $this->conexion->query("
            SELECT
                i.*,
                COALESCE(SUM(e.cantidad), 0) AS cantidad_disponible
            FROM insumos i
            LEFT JOIN existencias e
                ON e.insumo_id = i.id
                AND e.unidad_id = 1
            GROUP BY i.id
            ORDER BY i.nombre ASC
        ");

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Registrar una entrada de inventario.
     *
     * 1. Validar insumo.
     * 2. Registrar lote si aplica.
     * 3. Incrementar existencia central.
     * 4. Registrar movimiento en Kardex.
     *
     * Todas las operaciones son transaccionales.
     */
    public function registrarEntrada($data) {

        try {

            $this->conexion->beginTransaction();

            $insumoId = (int) $data['insumo_id'];
            $cantidad = (int) $data['cantidad'];

            $numeroLote = isset($data['lote']) && trim($data['lote']) !== ''
                ? trim($data['lote'])
                : null;

            $fechaCaducidad = isset($data['fecha_caducidad'])
                && $data['fecha_caducidad'] !== ''
                ? $data['fecha_caducidad']
                : null;

            $observaciones = !empty($data['observaciones'])
                ? trim($data['observaciones'])
                : null;

            $usuarioId = !empty($data['usuario_id'])
                ? (int) $data['usuario_id']
                : null;

            // Validar cantidad
            if ($insumoId <= 0 || $cantidad <= 0) {
                throw new Exception(
                    "El insumo y la cantidad deben ser válidos."
                );
            }

            // 1. Verificar que el insumo exista y esté activo
            $stmt = $this->conexion->prepare("
                SELECT id, requiere_lote
                FROM insumos
                WHERE id = ?
                AND activo = 1
                FOR UPDATE
            ");

            $stmt->execute([$insumoId]);

            $insumo = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$insumo) {
                throw new Exception(
                    "El insumo no existe o está inactivo."
                );
            }

            // Validar si el insumo requiere lote
            if ($insumo['requiere_lote'] && $numeroLote === null) {
                throw new Exception(
                    "Este insumo requiere registrar un número de lote."
                );
            }

            // Validar fecha de caducidad
            if ($fechaCaducidad !== null) {

                $fecha = DateTime::createFromFormat(
                    '!Y-m-d',
                    $fechaCaducidad
                );

                if (!$fecha || $fecha->format('Y-m-d') !== $fechaCaducidad) {
                    throw new Exception(
                        "La fecha de caducidad no tiene un formato válido."
                    );
                }
            }

            $loteId = null;

            // 2. Registrar lote cuando se proporciona uno
            if ($numeroLote !== null) {

                // Buscar si ya existe ese lote para el insumo
                $stmt = $this->conexion->prepare("
                    SELECT id, fecha_caducidad
                    FROM insumo_lotes
                    WHERE insumo_id = ?
                    AND numero_lote = ?
                    FOR UPDATE
                ");

                $stmt->execute([
                    $insumoId,
                    $numeroLote
                ]);

                $loteExistente = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($loteExistente) {

                    $loteId = (int) $loteExistente['id'];

                    // Evitar inconsistencias de caducidad
                    if (
                        $fechaCaducidad !== null &&
                        $loteExistente['fecha_caducidad'] !== null &&
                        $loteExistente['fecha_caducidad'] !== $fechaCaducidad
                    ) {
                        throw new Exception(
                            "El lote ya existe con una fecha de caducidad diferente."
                        );
                    }

                    // Completar fecha si el lote anterior no tenía
                    if (
                        $fechaCaducidad !== null &&
                        $loteExistente['fecha_caducidad'] === null
                    ) {

                        $stmt = $this->conexion->prepare("
                            UPDATE insumo_lotes
                            SET fecha_caducidad = ?
                            WHERE id = ?
                        ");

                        $stmt->execute([
                            $fechaCaducidad,
                            $loteId
                        ]);
                    }

                } else {

                    $stmt = $this->conexion->prepare("
                        INSERT INTO insumo_lotes (
                            insumo_id,
                            numero_lote,
                            fecha_caducidad
                        )
                        VALUES (?, ?, ?)
                    ");

                    $stmt->execute([
                        $insumoId,
                        $numeroLote,
                        $fechaCaducidad
                    ]);

                    $loteId = (int) $this->conexion->lastInsertId();
                }
            }

            // 3. Buscar existencia del Almacén Central
            $stmt = $this->conexion->prepare("
                SELECT id
                FROM existencias
                WHERE unidad_id = 1
                AND insumo_id = ?
                AND lote_id <=> ?
                FOR UPDATE
            ");

            $stmt->execute([
                $insumoId,
                $loteId
            ]);

            $existencia = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existencia) {

                // Incrementar existencia existente
                $stmt = $this->conexion->prepare("
                    UPDATE existencias
                    SET cantidad = cantidad + ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $cantidad,
                    $existencia['id']
                ]);

            } else {

                // Crear existencia nueva
                $stmt = $this->conexion->prepare("
                    INSERT INTO existencias (
                        unidad_id,
                        insumo_id,
                        lote_id,
                        cantidad
                    )
                    VALUES (1, ?, ?, ?)
                ");

                $stmt->execute([
                    $insumoId,
                    $loteId,
                    $cantidad
                ]);
            }

            // 4. Registrar movimiento en Kardex
            $stmt = $this->conexion->prepare("
                INSERT INTO movimientos_inventario (
                    unidad_id,
                    insumo_id,
                    lote_id,
                    tipo,
                    cantidad,
                    observaciones,
                    usuario_id
                )
                VALUES (1, ?, ?, 'entrada', ?, ?, ?)
            ");

            $stmt->execute([
                $insumoId,
                $loteId,
                $cantidad,
                $observaciones,
                $usuarioId
            ]);

            $movimientoId = (int) $this->conexion->lastInsertId();

            // Confirmar todas las operaciones
            $this->conexion->commit();

            return [
                'success' => true,
                'message' => 'Entrada registrada correctamente.',
                'lote_id' => $loteId,
                'movimiento_id' => $movimientoId
            ];

        } catch (Throwable $e) {

            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }

            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Consultar el historial inmutable de movimientos de inventario (Kardex) con filtros opcionales.
     */
    public function obtenerKardex(array $filtros = []): array {
        $sql = "
            SELECT
                m.id,
                m.fecha,
                m.tipo,
                m.cantidad,
                m.observaciones,
                m.unidad_id,
                i.nombre AS insumo_nombre,
                l.numero_lote,
                un.nombre AS unidad_nombre,
                u.nombre AS usuario_nombre
            FROM movimientos_inventario m
            LEFT JOIN insumos i ON i.id = m.insumo_id
            LEFT JOIN insumo_lotes l ON l.id = m.lote_id
            LEFT JOIN unidades un ON un.id = m.unidad_id
            LEFT JOIN usuarios u ON u.id = m.usuario_id
            WHERE 1=1
        ";

        $params = [];

        if (!empty($filtros['fecha_inicio'])) {
            $sql .= " AND m.fecha >= :fecha_inicio";
            $params[':fecha_inicio'] = $filtros['fecha_inicio'] . ' 00:00:00';
        }
        if (!empty($filtros['fecha_fin'])) {
            $sql .= " AND m.fecha <= :fecha_fin";
            $params[':fecha_fin'] = $filtros['fecha_fin'] . ' 23:59:59';
        }
        if (!empty($filtros['unidad_id'])) {
            $sql .= " AND m.unidad_id = :unidad_id";
            $params[':unidad_id'] = (int)$filtros['unidad_id'];
        }
        if (!empty($filtros['insumo_id'])) {
            $sql .= " AND m.insumo_id = :insumo_id";
            $params[':insumo_id'] = (int)$filtros['insumo_id'];
        }
        if (!empty($filtros['tipo'])) {
            $sql .= " AND m.tipo = :tipo";
            $params[':tipo'] = $filtros['tipo'];
        }
        if (!empty($filtros['referencia_folio'])) {
            $sql .= " AND m.observaciones LIKE :referencia_folio";
            $params[':referencia_folio'] = '%' . $filtros['referencia_folio'] . '%';
        }

        $sql .= " ORDER BY m.id DESC";

        $stmt = $this->conexion->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}