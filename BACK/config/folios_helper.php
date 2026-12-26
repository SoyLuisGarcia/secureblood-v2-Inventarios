<?php
/**
 * Helper centralizado para Folio Único ATR y lotes consecutivos.
 * Ciclo de vida: SOL-XXX-AAAA -> ENV-XXX-AAAA -> REC-XXX-AAAA
 * Parciales: ENV-XXX-AAAA-P1, ENV-XXX-AAAA-P2
 */

if (!function_exists('siguienteNumeroFolio')) {
    function siguienteNumeroFolio(PDO $db, ?int $anio = null): int
    {
        $anio = $anio ?? (int)date('Y');
        $max = 0;
        $sufijo = '-' . $anio;

        $tablas = [
            ['tabla' => 'solicitudes', 'col' => 'folio'],
            ['tabla' => 'envios',      'col' => 'folio'],
            ['tabla' => 'recepciones', 'col' => 'folio'],
        ];

        foreach ($tablas as $t) {
            try {
                $st = $db->prepare("SELECT {$t['col']} FROM {$t['tabla']} WHERE {$t['col']} LIKE ?");
                $st->execute(['%' . $sufijo . '%']);
                $rows = $st->fetchAll(PDO::FETCH_COLUMN);
                foreach ($rows as $folio) {
                    if (preg_match('/^(?:SOL|ENV|REC|ENT)-(\d+)-' . $anio . '(?:-P\d+)?$/i', (string)$folio, $m)) {
                        $n = (int)$m[1];
                        if ($n > $max) $max = $n;
                    }
                }
            } catch (Exception $e) {
                // La tabla puede no existir aún en alguna instalación
            }
        }
        return $max + 1;
    }
}

if (!function_exists('generarFolioRaiz')) {
    function generarFolioRaiz(PDO $db, string $prefijo = 'SOL', ?int $anio = null): string
    {
        $anio = $anio ?? (int)date('Y');
        $prefijo = strtoupper(trim($prefijo));
        $num = siguienteNumeroFolio($db, $anio);
        return sprintf('%s-%03d-%d', $prefijo, $num, $anio);
    }
}

if (!function_exists('transformarFolio')) {
    /**
     * Convierte SOL-012-2026 -> ENV-012-2026 o REC-012-2026 (y opcional -P1).
     */
    function transformarFolio(string $folioOrigen, string $nuevoPrefijo, ?int $parcial = null): string
    {
        $nuevoPrefijo = strtoupper(trim($nuevoPrefijo));
        if (preg_match('/^(?:SOL|ENV|REC|ENT)-(\d+-\d{4})/i', trim($folioOrigen), $m)) {
            $base = $nuevoPrefijo . '-' . $m[1];
        } else {
            $base = $nuevoPrefijo . '-' . trim($folioOrigen);
        }
        if ($parcial !== null && $parcial > 0) {
            $base .= '-P' . $parcial;
        }
        return $base;
    }
}

if (!function_exists('extraerRaizFolio')) {
    /**
     * De SOL-012-2026 o ENV-012-2026-P1 devuelve 012-2026 para búsquedas unificadas.
     */
    function extraerRaizFolio(string $folio): string
    {
        if (preg_match('/(\d{3,}-\d{4})/', $folio, $m)) {
            return $m[1];
        }
        return trim($folio);
    }
}

if (!function_exists('generarSiguienteLote')) {
    /**
     * Genera el siguiente lote automático LOT-AAAA-001 (editable por el almacenista).
     */
    function generarSiguienteLote(PDO $db, ?int $anio = null): string
    {
        $anio = $anio ?? (int)date('Y');
        $pref = 'LOT-' . $anio . '-';
        $max = 0;

        try {
            $st = $db->prepare("SELECT numero_lote FROM insumo_lotes WHERE numero_lote LIKE ?");
            $st->execute([$pref . '%']);
            $lotes = $st->fetchAll(PDO::FETCH_COLUMN);
            foreach ($lotes as $l) {
                if (preg_match('/^LOT-' . $anio . '-(\d+)$/i', (string)$l, $m)) {
                    $n = (int)$m[1];
                    if ($n > $max) $max = $n;
                }
            }
        } catch (Exception $e) {
            error_log("Error generarSiguienteLote: " . $e->getMessage());
        }

        return sprintf('%s%03d', $pref, $max + 1);
    }
}