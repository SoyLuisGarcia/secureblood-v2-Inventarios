<?php

require_once __DIR__ . '/../models/Atencion.php';

class AtencionController
{
    private Atencion $model;

    public function __construct(PDO $db)
    {
        $this->model = new Atencion($db);
    }

    public function index(): array
    {
        return $this->model->listarAtenciones();
    }

    public function unidades(): array
    {
        return $this->model->listarUnidades();
    }

    public function insumosPorUnidad(int $unidadId): array
    {
        return $this->model->listarInsumosConStock($unidadId);
    }

    public function store(array $post, ?int $usuarioId = null): array
    {
        $folio       = trim(strip_tags($post['folio'] ?? ''));
        $paciente    = trim(strip_tags($post['paciente_nombre'] ?? ''));
        $tipoEstudio = trim($post['tipo_estudio'] ?? '');
        $descripcion = trim(strip_tags($post['observaciones'] ?? ''));
        $unidadId    = filter_var($post['unidad_id'] ?? null, FILTER_VALIDATE_INT);

        if ($folio === '') {
            return ['ok' => false, 'mensaje' => 'El folio o CURP es obligatorio.'];
        }
        if ($paciente === '') {
            return ['ok' => false, 'mensaje' => 'El nombre del paciente es obligatorio.'];
        }
        if (!in_array($tipoEstudio, ['estudio_general', 'estudio_mr'], true)) {
            return ['ok' => false, 'mensaje' => 'Selecciona un tipo de estudio válido.'];
        }
        if (!$unidadId || $unidadId <= 0) {
            return ['ok' => false, 'mensaje' => 'Selecciona una unidad válida.'];
        }

        $insumoIds  = $post['insumo_id'] ?? [];
        $loteIds    = $post['lote_id'] ?? [];
        $cantidades = $post['cantidad'] ?? [];

        $insumosAgrupados = [];
        foreach ($insumoIds as $idx => $rawIns) {
            $insId = filter_var($rawIns, FILTER_VALIDATE_INT);
            $lotId = isset($loteIds[$idx]) && $loteIds[$idx] !== '' ? filter_var($loteIds[$idx], FILTER_VALIDATE_INT) : null;
            $cant  = filter_var($cantidades[$idx] ?? null, FILTER_VALIDATE_INT);

            if (!$insId || $insId <= 0 || !$cant || $cant <= 0) {
                continue;
            }

        
            $key = $insId . '-' . ($lotId ?? 'null');
            if (!isset($insumosAgrupados[$key])) {
                $insumosAgrupados[$key] = [
                    'insumo_id' => $insId,
                    'lote_id'   => $lotId ?: null,
                    'cantidad'  => 0
                ];
            }
            $insumosAgrupados[$key]['cantidad'] += $cant;
        }

        if (empty($insumosAgrupados)) {
            return ['ok' => false, 'mensaje' => 'Agrega al menos un insumo con cantidad mayor a 0.'];
        }

        return $this->model->registrarConConsumos([
            'folio'           => $folio,
            'unidad_id'       => $unidadId,
            'paciente_nombre' => $paciente,
            'tipo_estudio'    => $tipoEstudio,
            'observaciones'   => $descripcion,
            'usuario_id'      => $usuarioId,
            'insumos'         => array_values($insumosAgrupados),
        ]);
    }
}