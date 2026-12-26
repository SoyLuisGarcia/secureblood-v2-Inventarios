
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
}
