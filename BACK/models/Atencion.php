<?php

require_once __DIR__ . '/../config/notificaciones_helper.php'; // Ajusta el nombre si tu helper se llama distinto

class Atencion
{
    private PDO $conexion;

    public function __construct(PDO $db)
    {
        $this->conexion = $db;
    }

    public function listarUnidades(): array
    {
        $st = $this->conexion->query("SELECT id, codigo, nombre FROM unidades WHERE activo = 1 ORDER BY id ASC");
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

public function listarInsumosConStock(int $unidadId): array
    {
        $sql = "
            SELECT i.id, i.clave, i.nombre, i.categoria, i.unidad_medida, i.stock_minimo,
                   e.lote_id, l.numero_lote,
                   COALESCE(e.cantidad, 0) AS cantidad_disponible,
                   COALESCE((SELECT SUM(ex.cantidad) FROM existencias ex WHERE ex.insumo_id = i.id), 0) AS stock_total
            FROM insumos i
            LEFT JOIN existencias e ON e.insumo_id = i.id AND e.unidad_id = ?
            LEFT JOIN insumo_lotes l ON l.id = e.lote_id
            WHERE i.activo = 1
            ORDER BY i.clave ASC, l.fecha_caducidad ASC
        ";
        $st = $this->conexion->prepare($sql);
        $st->execute([$unidadId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listarAtenciones(int $limit = 100): array
    {
        $sql = "
            SELECT a.*, u.nombre AS unidad_nombre,
                   (SELECT COUNT(*) FROM atencion_consumos ac WHERE ac.atencion_id = a.id) AS total_items,
                   (SELECT COALESCE(SUM(ac.cantidad), 0) FROM atencion_consumos ac WHERE ac.atencion_id = a.id) AS total_piezas
            FROM atenciones a
            LEFT JOIN unidades u ON u.id = a.unidad_id
            ORDER BY a.id DESC
            LIMIT " . (int)$limit;
        $st = $this->conexion->query($sql);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Registra una atención única y descuenta inventario en transacción PDO.
     *
     * @param array $data [folio, unidad_id, paciente_nombre, tipo_estudio, observaciones, usuario_id, insumos => [[insumo_id, lote_id, cantidad]]]
     * @return array ['ok' => bool, 'atencion_id' => int|null, 'mensaje' => string, 'alertas' => int]
     */
    public function registrarConConsumos(array $data): array
    {
        $insumos = $data['insumos'] ?? [];
        if (empty($insumos)) {
            return ['ok' => false, 'atencion_id' => null, 'mensaje' => 'Debes agregar al menos un insumo consumido.', 'alertas' => 0];
        }

        $unidadId  = (int)$data['unidad_id'];
        $usuarioId = !empty($data['usuario_id']) ? (int)$data['usuario_id'] : null;
        $folio     = !empty($data['folio'])
            ? $data['folio']
            : 'ATN-' . date('Ymd-His') . '-' . random_int(100, 999);

        $insumosAfectados = [];

        try {
            $this->conexion->beginTransaction();

            // 1. Insertar atención (permite folio/CURP repetido una vez quitado el índice UNIQUE)
            $stAten = $this->conexion->prepare("
                INSERT INTO atenciones (folio, unidad_id, paciente_nombre, tipo_estudio, usuario_id, observaciones, fecha_atencion)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            $stAten->execute([
                $folio,
                $unidadId,
                $data['paciente_nombre'],
                $data['tipo_estudio'],
                $usuarioId,
                $data['observaciones']
            ]);
            $atencionId = (int)$this->conexion->lastInsertId();

            $stCheckStockSinLote = $this->conexion->prepare("
                SELECT id, cantidad FROM existencias
                WHERE unidad_id = ? AND insumo_id = ? AND lote_id IS NULL
                FOR UPDATE
            ");
            $stCheckStockConLote = $this->conexion->prepare("
                SELECT id, cantidad FROM existencias
                WHERE unidad_id = ? AND insumo_id = ? AND lote_id = ?
                FOR UPDATE
            ");
            $stConsumo = $this->conexion->prepare("
                INSERT INTO atencion_consumos (atencion_id, insumo_id, lote_id, cantidad)
                VALUES (?, ?, ?, ?)
            ");
            $stDescuento = $this->conexion->prepare("
                UPDATE existencias SET cantidad = cantidad - ?
                WHERE id = ?
            ");
            $stKardex = $this->conexion->prepare("
                INSERT INTO movimientos_inventario
                    (unidad_id, insumo_id, lote_id, tipo, cantidad, referencia_tipo, referencia_id, observaciones, usuario_id)
                VALUES (?, ?, ?, 'consumo', ?, 'atencion', ?, ?, ?)
            ");

            // 2. Validar stock, insertar consumo, descontar y registrar Kardex por cada insumo
            foreach ($insumos as $item) {
                $insumoId = (int)$item['insumo_id'];
                $loteId   = !empty($item['lote_id']) ? (int)$item['lote_id'] : null;
                $cantidad = (int)$item['cantidad'];

                if ($insumoId <= 0 || $cantidad <= 0) {
                    throw new Exception('Insumo o cantidad inválida en el detalle de consumos.');
                }

                if ($loteId !== null) {
                    $stCheckStockConLote->execute([$unidadId, $insumoId, $loteId]);
                    $existencia = $stCheckStockConLote->fetch(PDO::FETCH_ASSOC);
                } else {
                    $stCheckStockSinLote->execute([$unidadId, $insumoId]);
                    $existencia = $stCheckStockSinLote->fetch(PDO::FETCH_ASSOC);
                }

                $disponible = $existencia ? (int)$existencia['cantidad'] : 0;

                if (!$existencia || $disponible < $cantidad) {
                    // Obtener nombre del insumo para mensaje claro
                    $stNom = $this->conexion->prepare("SELECT nombre FROM insumos WHERE id = ?");
                    $stNom->execute([$insumoId]);
                    $nombreInsumo = $stNom->fetchColumn() ?: "ID $insumoId";

                    throw new Exception("Stock insuficiente para '{$nombreInsumo}' en la unidad. Disponible: {$disponible}, solicitado: {$cantidad}.");
                }

                // Insertar detalle de consumo
                $stConsumo->execute([$atencionId, $insumoId, $loteId, $cantidad]);

                // Descontar existencias.cantidad
                $stDescuento->execute([$cantidad, (int)$existencia['id']]);

                // Registrar salida por consumo en el Kardex
                $obsKardex = "Consumo atención ATN-{$atencionId} | {$data['tipo_estudio']}";
                $stKardex->execute([$unidadId, $insumoId, $loteId, $cantidad, $atencionId, $obsKardex, $usuarioId]);

                $insumosAfectados[$insumoId] = true;
            }

            $this->conexion->commit();

            // 3. Disparar alertas de stock bajo fuera de la transacción
            $alertasEnviadas = 0;
            if (function_exists('notificarStockBajo')) {
                foreach (array_keys($insumosAfectados) as $insId) {
                    $alertasEnviadas += notificarStockBajo($this->conexion, (int)$insId);
                }
            }

            return [
                'ok'          => true,
                'atencion_id' => $atencionId,
                'mensaje'     => "Atención #{$atencionId} registrada correctamente e inventario descontado.",
                'alertas'     => $alertasEnviadas
            ];
        } catch (Exception $e) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }
            return [
                'ok'          => false,
                'atencion_id' => null,
                'mensaje'     => $e->getMessage(),
                'alertas'     => 0
            ];
        }
    }
}