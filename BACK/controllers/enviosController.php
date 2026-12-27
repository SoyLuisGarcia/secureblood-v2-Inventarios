<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/folios_helper.php';

/**
 * Crea un envío (Almacén Central o préstamo entre unidades) en una transacción PDO.
 *
 * $payload:
 * - unidad_origen_id (int)
 * - unidad_destino_id (int)
 * - solicitud_id (?int)
 * - folio_base (?string)
 * - tipo_movimiento ('envio'|'prestamo')
 * - usuario_id (?int)
 * - observaciones (?string)
 * - items: array de ['insumo_id' => int, 'lote_id' => ?int, 'cantidad' => int]
 */
function crearEnvioPDO(PDO $db, array $payload): array
{
    $origenId    = (int)($payload['unidad_origen_id'] ?? 0);
    $destinoId   = (int)($payload['unidad_destino_id'] ?? 0);
    $solicitudId = isset($payload['solicitud_id']) && $payload['solicitud_id'] !== '' ? (int)$payload['solicitud_id'] : null;
    $usuarioId   = (int)($payload['usuario_id'] ?? 0);
    $obs         = trim((string)($payload['observaciones'] ?? ''));
    $tipoMov     = (($payload['tipo_movimiento'] ?? 'envio') === 'prestamo') ? 'prestamo' : 'envio';
    $items       = $payload['items'] ?? [];

    if ($origenId <= 0 || $destinoId <= 0 || $origenId === $destinoId) {
        throw new InvalidArgumentException('Origen y destino del envío no son válidos.');
    }
    if (empty($items) || !is_array($items)) {
        throw new InvalidArgumentException('Debes incluir al menos un insumo en el envío.');
    }

    $startedTx = !$db->inTransaction();
    if ($startedTx) {
        $db->beginTransaction();
    }

    try {
        $folioBase = !empty($payload['folio_base']) && function_exists('transformarFolio')
            ? transformarFolio((string)$payload['folio_base'], 'ENV')
            : ('ENV-' . date('Ymd-His'));

        $stEnv = $db->prepare("
            INSERT INTO envios (folio, solicitud_id, unidad_origen_id, unidad_destino_id, estado, usuario_id, observaciones)
            VALUES (?, ?, ?, ?, 'en_transito', ?, ?)
        ");

        $envioId = 0;
        $folioFinal = $folioBase;
        $insertado = false;

        for ($intento = 0; $intento < 5; $intento++) {
            $folioFinal = ($intento === 0)
                ? $folioBase
                : ($folioBase . '-' . random_int(10, 99));
            try {
                $stEnv->execute([
                    $folioFinal,
                    $solicitudId,
                    $origenId,
                    $destinoId,
                    $usuarioId ?: null,
                    $obs !== '' ? $obs : null,
                ]);
                $envioId = (int)$db->lastInsertId();
                $insertado = true;
                break;
            } catch (PDOException $pe) {
                $isDup = ($pe->getCode() === '23000') || (strpos($pe->getMessage(), 'Duplicate') !== false);
                if (!$isDup || $intento === 4) {
                    throw $pe;
                }
            }
        }

        if (!$insertado || $envioId <= 0) {
            throw new RuntimeException('No se pudo generar un folio único para el envío.');
        }

        $stDet = $db->prepare("
            INSERT INTO envio_detalles (envio_id, insumo_id, lote_id, cantidad_enviada)
            VALUES (?, ?, ?, ?)
        ");
        $stMov = $db->prepare("
            INSERT INTO movimientos_inventario
                (unidad_id, insumo_id, lote_id, tipo, cantidad, referencia_tipo, referencia_id, observaciones, usuario_id)
            VALUES (?, ?, ?, ?, ?, 'envio', ?, ?, ?)
        ");

        foreach ($items as $item) {
            $insumoId = (int)($item['insumo_id'] ?? 0);
            $cantidad = (int)($item['cantidad'] ?? 0);
            $loteId   = (isset($item['lote_id']) && $item['lote_id'] !== '' && $item['lote_id'] !== null)
                ? (int)$item['lote_id']
                : null;

            if ($insumoId <= 0 || $cantidad <= 0) {
                throw new InvalidArgumentException('Insumo o cantidad inválida en el detalle del envío.');
            }

            // FEFO: priorizar lote con menor fecha_caducidad con existencia en la unidad origen
            if ($loteId === null) {
                $stFefo = $db->prepare("
                    SELECT e.lote_id
                    FROM existencias e
                    INNER JOIN insumo_lotes l ON l.id = e.lote_id
                    WHERE e.unidad_id = ? AND e.insumo_id = ? AND e.cantidad > 0
                    ORDER BY (l.fecha_caducidad IS NULL) ASC, l.fecha_caducidad ASC, e.lote_id ASC
                    LIMIT 1
                ");
                $stFefo->execute([$origenId, $insumoId]);
                $loteId = (int)($stFefo->fetchColumn() ?: 0);
                if ($loteId <= 0) {
                    throw new RuntimeException("Sin lotes FEFO con existencia para el insumo #{$insumoId}.");
                }
            }

            $stEx = $db->prepare("
                SELECT id, cantidad
                FROM existencias
                WHERE unidad_id = ? AND insumo_id = ? AND lote_id = ?
                LIMIT 1 FOR UPDATE
            ");
            $stEx->execute([$origenId, $insumoId, $loteId]);
            $ex = $stEx->fetch(PDO::FETCH_ASSOC);

            if (!$ex || (int)$ex['cantidad'] < $cantidad) {
                throw new RuntimeException("Stock insuficiente en unidad origen #{$origenId} para insumo #{$insumoId}.");
            }

            $stUp = $db->prepare("UPDATE existencias SET cantidad = cantidad - ? WHERE id = ?");
            $stUp->execute([$cantidad, (int)$ex['id']]);

            $stDet->execute([$envioId, $insumoId, $loteId, $cantidad]);

            $prefijo = ($tipoMov === 'prestamo') ? 'Préstamo' : 'Envío';
            $obsMov  = "Folio {$folioFinal}: " . ($obs !== '' ? $obs : "{$prefijo} entre unidades");
            $stMov->execute([
                $origenId,
                $insumoId,
                $loteId,
                $tipoMov,
                $cantidad,
                $envioId,
                $obsMov,
                $usuarioId ?: null,
            ]);
        }

        if ($startedTx) {
            $db->commit();
        }

        return [
            'envio_id' => $envioId,
            'folio'    => $folioFinal,
            'estado'   => 'en_transito',
        ];
    } catch (Throwable $e) {
        if ($startedTx && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}