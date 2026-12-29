<?php
// BACK/controllers/reportesController.php
// Centraliza consultas, KPIs, estacionalidad, trazabilidad FEFO, incidencias y exportaciones (CSV/PDF)

if (!function_exists('rep_sql_col_exists')) {
    function rep_sql_col_exists(PDO $db, string $table, string$col): bool {
        try {
            $st =$db->prepare("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1");
            $st->execute([$table,$col]);
            return (bool)$st->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }
}

function rep_norm_concepto(string $nombre): ?string {
    $n = mb_strtolower(trim($nombre), 'UTF-8');
    if (str_contains($n, 'gadolinio')) return 'gadolinio';
    if (str_contains($n, 'conector'))  return 'conectores';
    if (str_contains($n, 'jeringa'))   return 'jeringas';
    if (str_contains($n, 'medio') || str_contains($n, 'contraste') || str_contains($n, 'iobitridol') || str_contains($n, 'iohexol') || str_contains($n, 'iopamidol')) return 'medios';
    if (str_contains($n, 'mr') || str_contains($n, 'resonancia')) return 'estudios_mr';
    if (str_contains($n, 'estudio'))   return 'estudios';
    return null;
}

function rep_obtener_filtros(array $src): array {
    $anioActual = (int)date('Y');$anio = isset($src['anio']) && (int)$src['anio'] > 2000 ? (int)$src['anio'] :$anioActual;
    $temporada = trim((string)($src['temporada'] ?? 'anual')); // anual | q1 | q2 | q3 | q4 | verano | cierre
    $unidadId = isset($src['unidad_id']) ? (int)$src['unidad_id'] : 0;
    $tipoMov = trim((string)($src['tipo_mov'] ?? 'todos'));
    $tab = trim((string)($src['tab'] ?? 'ejecutivo'));

    $meses = range(1, 12);
    switch ($temporada) {
        case 'q1':     $meses = [1, 2, 3]; break;
        case 'q2':     $meses = [4, 5, 6]; break;
        case 'q3':     $meses = [7, 8, 9]; break;
        case 'q4':     $meses = [10, 11, 12]; break;
        case 'verano': $meses = [6, 7, 8]; break;
        case 'cierre': $meses = [10, 11, 12]; break;
        default:       $temporada = 'anual';$meses = range(1, 12);
    }

    return [
        'anio'       => $anio,
        'temporada'  => $temporada,
        'meses'      => $meses,
        'unidad_id'  => $unidadId,
        'tipo_mov'   => $tipoMov,
        'tab'        => in_array($tab, ['ejecutivo', 'estacionalidad', 'trazabilidad', 'incidencias'], true) ?$tab : 'ejecutivo',
    ];
}

function rep_cargar_unidades(PDO $db): array {
    try {
        return $db->query("SELECT id, nombre FROM unidades WHERE activo = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        try {
            return $db->query("SELECT id, nombre FROM unidades ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e2) {
            return [];
        }
    }
}

/**
 * Arma la matriz ejecutiva por hospital (hoja Reporte) y el desglose mensual (hoja Detalle).
 */
function rep_obtener_datos_ejecutivo(PDO $db, array $f): array {
    $unidades = rep_cargar_unidades($db);
    $mapUnidades = [];
    foreach ($unidades as $u) {
        if ($f['unidad_id'] > 0 && (int)$u['id'] !== $f['unidad_id']) continue;
        $uid = (int)$u['id'];
        $mapUnidades[$uid] = [
            'id' => $uid,
            'hospital' => (string)$u['nombre'],
            'medios' => 0, 'gadolinio' => 0, 'conectores' => 0, 'jeringas' => 0,
            'estudios' => 0, 'estudios_mr' => 0,
            'stock_medios' => 0, 'stock_gadolinio' => 0, 'stock_conectores' => 0, 'stock_jeringas' => 0,
            'ratio' => null,
            'alerta_dato' => false,
            'meses' => [
                'medios' => array_fill(1, 12, 0),
                'gadolinio' => array_fill(1, 12, 0),
                'conectores' => array_fill(1, 12, 0),
                'jeringas' => array_fill(1, 12, 0),
                'estudios' => array_fill(1, 12, 0),
                'estudios_mr' => array_fill(1, 12, 0),
            ],
        ];
    }

    // 1. Stock actual desde existencias
    try {
        $sqlStock = "SELECT ex.unidad_id, i.nombre, SUM(COALESCE(ex.cantidad,0)) AS stock
                     FROM existencias ex
                     INNER JOIN insumos i ON i.id = ex.insumo_id
                     GROUP BY ex.unidad_id, i.id, i.nombre";
        foreach ($db->query($sqlStock)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $uid = (int)$row['unidad_id'];
            if (!isset($mapUnidades[$uid])) continue;
            $key = rep_norm_concepto((string)$row['nombre']);
            if ($key && in_array($key, ['medios', 'gadolinio', 'conectores', 'jeringas'], true)) {
                $mapUnidades[$uid]['stock_' . $key] += (float)$row['stock'];
            }
        }
    } catch (Throwable $e) {}

    // 2. Consumos mensuales desde movimientos_inventario (salidas / consumos / envios)
    $colFechaMov = rep_sql_col_exists($db, 'movimientos_inventario', 'created_at') ? 'created_at' : 'fecha';
    try {
        $sqlMov = "SELECT m.unidad_id, i.nombre, MONTH(m.{$colFechaMov}) AS mes, SUM(ABS(COALESCE(m.cantidad,0))) AS total
                   FROM movimientos_inventario m
                   INNER JOIN insumos i ON i.id = m.insumo_id
                   WHERE YEAR(m.{$colFechaMov}) = ?
                     AND LOWER(COALESCE(m.tipo,'')) IN ('salida','consumo','uso','envio','atencion','prestamo')
                   GROUP BY m.unidad_id, i.id, i.nombre, MONTH(m.{$colFechaMov})";
        $st = $db->prepare($sqlMov);
        $st->execute([$f['anio']]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $uid = (int)$row['unidad_id'];
            $mes = (int)$row['mes'];
            if (!isset($mapUnidades[$uid]) || $mes < 1 || $mes > 12) continue;
            $key = rep_norm_concepto((string)$row['nombre']);
            if ($key && isset($mapUnidades[$uid]['meses'][$key][$mes])) {
                $mapUnidades[$uid]['meses'][$key][$mes] += (float)$row['total'];
            }
        }
    } catch (Throwable $e) {}

    // 3. Estudios realizados (si existe tabla atenciones)
    try {
        $colFechaAt = rep_sql_col_exists($db, 'atenciones', 'fecha') ? 'fecha' : 'created_at';
        $sqlAt = "SELECT unidad_id, MONTH({$colFechaAt}) AS mes,
                         COUNT(*) AS total_estudios,
                         SUM(CASE WHEN LOWER(COALESCE(tipo_estudio, observaciones, '')) LIKE '%mr%'
                                    OR LOWER(COALESCE(tipo_estudio, observaciones, '')) LIKE '%reson%' THEN 1 ELSE 0 END) AS total_mr
                  FROM atenciones
                  WHERE YEAR({$colFechaAt}) = ?
                  GROUP BY unidad_id, MONTH({$colFechaAt})";
        $stAt = $db->prepare($sqlAt);
        $stAt->execute([$f['anio']]);
        foreach ($stAt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $uid = (int)$row['unidad_id'];
            $mes = (int)$row['mes'];
            if (!isset($mapUnidades[$uid]) || $mes < 1 || $mes > 12) continue;
            $mapUnidades[$uid]['meses']['estudios'][$mes] += (int)$row['total_estudios'];
            $mapUnidades[$uid]['meses']['estudios_mr'][$mes] += (int)$row['total_mr'];
        }
    } catch (Throwable $e) {}

    // 4. Totales según temporada seleccionada + globales mensuales
    $totales = [
        'medios' => 0, 'gadolinio' => 0, 'conectores' => 0, 'jeringas' => 0,
        'estudios' => 0, 'estudios_mr' => 0,
        'stock_medios' => 0, 'stock_gadolinio' => 0, 'stock_conectores' => 0, 'stock_jeringas' => 0,
        'ratio_global' => 0,
    ];
    $mensualGlobal = [
        'medios' => array_fill(1, 12, 0),
        'gadolinio' => array_fill(1, 12, 0),
        'estudios' => array_fill(1, 12, 0),
        'estudios_mr' => array_fill(1, 12, 0),
        'ratio' => array_fill(1, 12, 0),
    ];

    $alertasCalidad = 0;
    foreach ($mapUnidades as &$u) {
        foreach (['medios', 'gadolinio', 'conectores', 'jeringas', 'estudios', 'estudios_mr'] as $c) {
            $sumTemp = 0;
            for ($m = 1; $m <= 12; $m++) {
                $val = (float)$u['meses'][$c][$m];
                if (in_array($m, $f['meses'], true)) {
                    $sumTemp += $val;
                }
                if (isset($mensualGlobal[$c][$m])) {
                    $mensualGlobal[$c][$m] += $val;
                }
            }
            $u[$c] = $sumTemp;
            $totales[$c] += $sumTemp;
        }
        foreach (['stock_medios', 'stock_gadolinio', 'stock_conectores', 'stock_jeringas'] as $sc) {
            $totales[$sc] += $u[$sc];
        }
        $u['ratio'] = $u['estudios'] > 0 ? round($u['medios'] / $u['estudios'], 2) : null;

        // Semáforo de calidad de datos: estudios > 0 pero stock en 0 en 2+ insumos clave
        $ceros = 0;
        foreach (['stock_medios', 'stock_gadolinio', 'stock_conectores', 'stock_jeringas'] as $sc) {
            if ($u[$sc] <= 0) $ceros++;
        }
        if ($u['estudios'] > 0 && $ceros >= 2) {$u['alerta_dato'] = true;
            $alertasCalidad++;
        }
    }
    unset($u);

    $totales['ratio_global'] =$totales['estudios'] > 0 ? round($totales['medios'] /$totales['estudios'], 2) : 0;
    for ($m = 1; $m <= 12; $m++) {
        $mensualGlobal['ratio'][$m] = $mensualGlobal['estudios'][$m] > 0
            ? round($mensualGlobal['medios'][$m] / $mensualGlobal['estudios'][$m], 2)
            : 0;
    }

    return [
        'unidades_lista' => $unidades,
        'filas' => array_values($mapUnidades),
        'totales' => $totales,
        'mensual_global' => $mensualGlobal,
        'alertas_calidad' => $alertasCalidad,
    ];
}

function rep_obtener_trazabilidad_y_fefo(PDO $db, array$f): array {
    $envios = [];$caducidades = [];
    try {
        $whereU =$f['unidad_id'] > 0 ? " AND (e.unidad_origen_id = " . (int)$f['unidad_id'] . " OR e.unidad_destino_id = " . (int)$f['unidad_id'] . ")" : "";
        $sqlE = "SELECT e.id, e.folio, e.estado, e.fecha_envio, e.fecha_recepcion, e.observaciones,
                        uo.nombre AS origen, ud.nombre AS destino
                 FROM envios e
                 LEFT JOIN unidades uo ON uo.id = e.unidad_origen_id
                 LEFT JOIN unidades ud ON ud.id = e.unidad_destino_id
                 WHERE YEAR(e.fecha_envio) = ? {$whereU}
                 ORDER BY e.id DESC
                 LIMIT 60";
        $st = $db->prepare($sqlE);
        $st->execute([$f['anio']]);
        $envios =$st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}

    try {
        $sqlC = "SELECT il.numero_lote, il.fecha_caducidad, i.clave, i.nombre AS insumo,
                        DATEDIFF(il.fecha_caducidad, CURDATE()) AS dias_restantes,
                        SUM(COALESCE(ex.cantidad,0)) AS stock_lote
                 FROM insumo_lotes il
                 INNER JOIN insumos i ON i.id = il.insumo_id
                 LEFT JOIN existencias ex ON ex.lote_id = il.id
                 WHERE il.fecha_caducidad IS NOT NULL
                   AND DATEDIFF(il.fecha_caducidad, CURDATE()) BETWEEN -30 AND 90
                 GROUP BY il.id, il.numero_lote, il.fecha_caducidad, i.clave, i.nombre
                 HAVING stock_lote > 0
                 ORDER BY il.fecha_caducidad ASC
                 LIMIT 40";
        $caducidades = $db->query($sqlC)->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}

    return ['envios' => $envios, 'caducidades' =>$caducidades];
}

function rep_obtener_incidencias_recepcion(PDO $db, array$f): array {
    $rows = [];$completas = 0;
    $parciales = 0;
    try {
        $sql = "SELECT e.id, e.folio, e.estado, e.fecha_envio, e.fecha_recepcion, e.observaciones,
                       u.nombre AS unidad_destino
                FROM envios e
                LEFT JOIN unidades u ON u.id = e.unidad_destino_id
                WHERE YEAR(e.fecha_envio) = ?
                ORDER BY e.id DESC";
        $st = $db->prepare($sql);
        $st->execute([$f['anio']]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as$r) {
            $obs = (string)($r['observaciones'] ?? '');
            $esInc = stripos($obs, '[INCIDENCIA]') !== false || stripos($obs, 'falt') !== false || stripos($obs, 'parcial') !== false;
            if (strtolower((string)$r['estado']) === 'recibido') {
                if ($esInc) $parciales++; else$completas++;
            }
            if ($esInc) $rows[] =$r;
        }
    } catch (Throwable $e) {}

    $totalRec = $completas +$parciales;
    return [
        'items' => $rows,
        'completas' => $completas,
        'parciales' => $parciales,
        'cumplimiento_pct' => $totalRec > 0 ? round(($completas / $totalRec) * 100, 1) : 100.0,
    ];
}

function rep_exportar_csv(array $datos, array $f, string$modo = 'reporte'): void {
    $etiqueta = ($modo === 'detalle') ? 'detalle_mensual' : 'resumen';
    $nombre = "reporte_atr_{$etiqueta}_{$f['anio']}_{$f['temporada']}.csv";
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nombre . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM para Excel

    if ($modo === 'detalle') {
        fputcsv($out, ['ID', 'HOSPITAL', 'CONCEPTO', 'TOTAL', 'STOCK', 'ENE', 'FEB', 'MAR', 'ABR', 'MAY', 'JUN', 'JUL', 'AGO', 'SEP', 'OCT', 'NOV', 'DIC']);$labels = [
            'medios' => ['Medios de contraste', 'stock_medios'],
            'gadolinio' => ['Gadolinio', 'stock_gadolinio'],
            'conectores' => ['Conectores', 'stock_conectores'],
            'jeringas' => ['Jeringas', 'stock_jeringas'],
            'estudios' => ['Estudios realizados', null],
            'estudios_mr' => ['Estudios realizado MR', null],
        ];
        foreach ($datos['filas'] as$fila) {
            foreach ($labels as$k => [$lbl,$stkKey]) {
                $row = [$fila['id'], $fila['hospital'],$lbl, $fila[$k], $stkKey ? $fila[$stkKey] : '-'];
                for ($m = 1; $m <= 12; $m++) $row[] =$fila['meses'][$k][$m];
                fputcsv($out,$row);
            }
        }
    } else {
        fputcsv($out, ['ID', 'HOSPITAL', 'MEDIOS', 'GADOLINIO', 'CONECTORES', 'JERINGAS', 'ESTUDIOS', 'ESTUDIOS MR', 'STOCK MEDIOS', 'STOCK GADOLINIO', 'STOCK CONECTORES', 'STOCK JERINGAS', 'PROMEDIO MEDIOS/ESTUDIO']);
        foreach ($datos['filas'] as$fila) {
            fputcsv($out, [$fila['id'], $fila['hospital'],$fila['medios'], $fila['gadolinio'],$fila['conectores'], $fila['jeringas'],$fila['estudios'], $fila['estudios_mr'],$fila['stock_medios'], $fila['stock_gadolinio'],$fila['stock_conectores'], $fila['stock_jeringas'],$fila['ratio'] === null ? 'Sin reg.' : number_format($fila['ratio'], 2, '.', ''),
            ]);
        }
        $t =$datos['totales'];
        fputcsv($out, ['', 'TOTAL GENERAL',$t['medios'], $t['gadolinio'],$t['conectores'], $t['jeringas'],$t['estudios'], $t['estudios_mr'],$t['stock_medios'], $t['stock_gadolinio'],$t['stock_conectores'], $t['stock_jeringas'], number_format($t['ratio_global'], 2, '.', '')]);
    }
    fclose($out);
    exit;
}

function rep_exportar_pdf(array $datos, array $inc, array $f, ?string $chartImgBase64 = null, string $chartTitle = ''): void {
    $f['anio'] = $f['anio'] ?? date('Y');
    $f['temporada'] = $f['temporada'] ?? 'anual';
    $datos['incidencias'] = $datos['incidencias'] ?? $inc;

    while (ob_get_level() > 0) {
        @ob_end_clean();
    }

    $enc = fn(string $s): string => iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $s) ?: $s;

    $autoloadCandidates = [
        dirname(__DIR__, 2) . '/vendor/autoload.php',
        dirname(__DIR__) . '/vendor/autoload.php',
    ];
    foreach ($autoloadCandidates as $auto) {
        if (file_exists($auto)) {
            require_once $auto;
            break;
        }
    }

    $plantilla = dirname(__DIR__) . '/public/plantilla/FORMATO ATR.pdf';
    $usarFpdi = class_exists('\setasign\Fpdi\Fpdi') && file_exists($plantilla);

    if ($usarFpdi) {
        $pdf = new \setasign\Fpdi\Fpdi('P', 'mm', 'Letter');
        $pdf->SetAutoPageBreak(false);
        $pdf->setSourceFile($plantilla);
        $tplIdx = $pdf->importPage(1);

        // Helper para agregar hoja con la plantilla ATR y limpiar el cuadro gris "DIAGNOSTIC CENTER"
        $addAtRPage = function() use ($pdf, $tplIdx) {
            $pdf->AddPage();
            $pdf->useTemplate($tplIdx, 0, 0, 215.9, 279.4);
            // Tapar únicamente la franja gris central de la marca de agua "DIAGNOSTIC CENTER"
            $pdf->SetFillColor(255, 255, 255);
            $pdf->Rect(0, 145, 215.9, 32, 'F');
        };

        $addAtRPage();

        $tealDark  = [14, 116, 126];   // #0E747E
        $tealMain  = [21, 158, 170];   // #159EAA
        $tealLight = [232, 243, 244];  // #E8F3F4
        $ink       = [24, 52, 58];     // #18343A
        $border    = [206, 224, 227];

        $pdf->SetXY(12, 34);
        $pdf->SetFont('Arial', 'B', 11.5);
        $pdf->SetTextColor($ink[0], $ink[1], $ink[2]);
        $pdf->Cell(191.9, 6, $enc("REPORTE EJECUTIVO DE INVENTARIOS Y ESTUDIOS"), 0, 1, 'C');

        $yMeta = 42;
        $pdf->SetFillColor($tealMain[0], $tealMain[1], $tealMain[2]);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 8.5);
        $pdf->SetXY(14, $yMeta);
        $pdf->Cell(34, 7, $enc('PERIODO:'), 0, 0, 'C', true);

        $pdf->SetFillColor($tealLight[0], $tealLight[1], $tealLight[2]);
        $pdf->SetTextColor($ink[0], $ink[1], $ink[2]);
        $pdf->Cell(66, 7, $enc(strtoupper((string)$f['anio'] . ' - ' . (string)$f['temporada'])), 0, 0, 'C', true);

        $pdf->SetFillColor($tealMain[0], $tealMain[1], $tealMain[2]);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(30, 7, $enc('GENERADO:'), 0, 0, 'C', true);

        $pdf->SetFillColor($tealLight[0], $tealLight[1], $tealLight[2]);
        $pdf->SetTextColor($ink[0], $ink[1], $ink[2]);
        $pdf->SetFont('Arial', '', 8);
        $pdf->Cell(57.9, 7, $enc(date('Y-m-d H:i')), 0, 1, 'C', true);

        $t = $datos['totales'] ?? [];
        $kpis = [
            ['CONSUMO MEDIOS', (string)($t['medios'] ?? 0)],
            ['ESTUDIOS / MR', ($t['estudios'] ?? 0) . ' / ' . ($t['estudios_mr'] ?? 0)],
            ['RATIO GLOBAL', number_format((float)($t['ratio_global'] ?? 0), 2)],
            ['CUMPLIMIENTO', number_format((float)($datos['incidencias']['cumplimiento'] ?? 100), 1) . '%'],
        ];
        $yKpi = 53; $kw = 44.5; $gap = 3.3;
        foreach ($kpis as $i => $k) {
            $xk = 14 + $i * ($kw + $gap);
            $pdf->SetDrawColor($border[0], $border[1], $border[2]);
            $pdf->SetFillColor(255, 255, 255);
            $pdf->Rect($xk, $yKpi, $kw, 14, 'DF');
            $pdf->SetXY($xk, $yKpi + 2);
            $pdf->SetFont('Arial', 'B', 6.5);
            $pdf->SetTextColor($tealDark[0], $tealDark[1], $tealDark[2]);
            $pdf->Cell($kw, 4, $enc($k[0]), 0, 1, 'C');
            $pdf->SetX($xk);
            $pdf->SetFont('Arial', 'B', 11);
            $pdf->SetTextColor($ink[0], $ink[1], $ink[2]);
            $pdf->Cell($kw, 6, $enc($k[1]), 0, 0, 'C');
        }

        $ySec = 71;
        $pdf->SetXY(14, $ySec);
        $pdf->SetFillColor($tealMain[0], $tealMain[1], $tealMain[2]);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 8.5);
        $pdf->Cell(187.9, 6.5, $enc('  RESUMEN POR UNIDAD HOSPITALARIA'), 0, 1, 'L', true);

        $w = [8, 50.9, 13, 12, 13, 12, 13, 11, 13, 13, 13, 16];
        $headers = ['ID', 'Hospital', 'Medios', 'Gadol.', 'Conect.', 'Jering.', 'Estud.', 'MR', 'Stk M', 'Stk G', 'Stk C', 'Ratio'];

        $drawTableHeader = function() use ($pdf, $w, $headers, $tealDark, $enc) {
            $pdf->SetX(14);
            $pdf->SetFillColor($tealDark[0], $tealDark[1], $tealDark[2]);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('Arial', 'B', 7);
            foreach ($headers as $i => $h) {
                $pdf->Cell($w[$i], 6.5, $enc($h), 1, 0, $i === 1 ? 'L' : 'C', true);
            }
            $pdf->Ln();
        };

        $pdf->SetY($ySec + 6.5);
        $drawTableHeader();

        $pdf->SetFont('Arial', '', 7);
        $pdf->SetDrawColor($border[0], $border[1], $border[2]);
        $fillRow = false;
        foreach (($datos['filas'] ?? []) as $r) {
            if ($pdf->GetY() > 235) {
                $addAtRPage();
                $pdf->SetY(38);
                $drawTableHeader();
                $pdf->SetFont('Arial', '', 7);
            }
            $pdf->SetX(14);
            $pdf->SetFillColor($fillRow ? 245 : 255, $fillRow ? 250 : 255, $fillRow ? 251 : 255);
            $pdf->SetTextColor($ink[0], $ink[1], $ink[2]);
            $pdf->Cell($w[0], 6, (string)($r['id'] ?? ''), 1, 0, 'C', true);
            $pdf->Cell($w[1], 6, $enc(mb_strimwidth((string)($r['nombre'] ?? ''), 0, 32, '...', 'UTF-8')), 1, 0, 'L', true);
            $pdf->Cell($w[2], 6, (string)($r['medios'] ?? 0), 1, 0, 'R', true);
            $pdf->Cell($w[3], 6, (string)($r['gadolinio'] ?? 0), 1, 0, 'R', true);
            $pdf->Cell($w[4], 6, (string)($r['conectores'] ?? 0), 1, 0, 'R', true);
            $pdf->Cell($w[5], 6, (string)($r['jeringas'] ?? 0), 1, 0, 'R', true);
            $pdf->Cell($w[6], 6, (string)($r['estudios'] ?? 0), 1, 0, 'R', true);
            $pdf->Cell($w[7], 6, (string)($r['estudios_mr'] ?? 0), 1, 0, 'R', true);
            $pdf->Cell($w[8], 6, (string)($r['stock_medios'] ?? 0), 1, 0, 'R', true);
            $pdf->Cell($w[9], 6, (string)($r['stock_gadolinio'] ?? 0), 1, 0, 'R', true);
            $pdf->Cell($w[10], 6, (string)($r['stock_conectores'] ?? 0), 1, 0, 'R', true);
            $ratioStr = ($r['ratio'] ?? null) === null ? 'S/R' : number_format((float)$r['ratio'], 2);
            $pdf->Cell($w[11], 6, $ratioStr, 1, 1, 'C', true);
            $fillRow = !$fillRow;
        }

        $pdf->SetX(14);
        $pdf->SetFillColor($tealLight[0], $tealLight[1], $tealLight[2]);
        $pdf->SetTextColor($tealDark[0], $tealDark[1], $tealDark[2]);
        $pdf->SetFont('Arial', 'B', 7.2);
        $pdf->Cell($w[0] + $w[1], 6.5, $enc('TOTAL GENERAL'), 1, 0, 'L', true);
        $pdf->Cell($w[2], 6.5, (string)($t['medios'] ?? 0), 1, 0, 'R', true);
        $pdf->Cell($w[3], 6.5, (string)($t['gadolinio'] ?? 0), 1, 0, 'R', true);
        $pdf->Cell($w[4], 6.5, (string)($t['conectores'] ?? 0), 1, 0, 'R', true);
        $pdf->Cell($w[5], 6.5, (string)($t['jeringas'] ?? 0), 1, 0, 'R', true);
        $pdf->Cell($w[6], 6.5, (string)($t['estudios'] ?? 0), 1, 0, 'R', true);
        $pdf->Cell($w[7], 6.5, (string)($t['estudios_mr'] ?? 0), 1, 0, 'R', true);
        $pdf->Cell($w[8], 6.5, (string)($t['stock_medios'] ?? 0), 1, 0, 'R', true);
        $pdf->Cell($w[9], 6.5, (string)($t['stock_gadolinio'] ?? 0), 1, 0, 'R', true);
        $pdf->Cell($w[10], 6.5, (string)($t['stock_conectores'] ?? 0), 1, 0, 'R', true);
        $pdf->Cell($w[11], 6.5, number_format((float)($t['ratio_global'] ?? 0), 2), 1, 1, 'C', true);

        $pdf->Ln(3);
        $pdf->SetX(14);
        $pdf->SetFont('Arial', 'I', 7);
        $pdf->SetTextColor(95, 115, 120);
        $pdf->Cell(187.9, 5, $enc('Documento generado automaticamente por SecureBlood / ATR. Meta de referencia Medios/Estudio: 1.00 - 1.20.'), 0, 1, 'C');

        // Insertar gráfica personalizada si fue enviada (en hoja 1 si cabe, o en nueva hoja 2)
        if ($chartImgBase64 && str_starts_with($chartImgBase64, 'data:image/png;base64,')) {
            $rawPng = base64_decode(substr($chartImgBase64, strlen('data:image/png;base64,')));
            if ($rawPng !== false) {
                $tmpFile = tempnam(sys_get_temp_dir(), 'atr_chart_') . '.png';
                file_put_contents($tmpFile, $rawPng);
                $imgSize = @getimagesize($tmpFile);
                if ($imgSize && $imgSize[0] > 0 && $imgSize[1] > 0) {
                    $imgW = 165.0; // mm
                    $imgH = ($imgSize[1] / $imgSize[0]) * $imgW;
                    if ($imgH > 125.0) {
                        $imgH = 125.0;
                        $imgW = ($imgSize[0] / $imgSize[1]) * $imgH;
                    }
                    $yActual = $pdf->GetY() + 6;
                    // Si no cabe con margen antes del pie de página (242 mm), abrir segunda hoja con plantilla
                    if (($yActual + 10 + $imgH) > 242) {
                        $addAtRPage();
                        $yActual = 38;
                    }
                    $pdf->SetXY(14, $yActual);
                    $pdf->SetFillColor($tealMain[0], $tealMain[1], $tealMain[2]);
                    $pdf->SetTextColor(255, 255, 255);
                    $pdf->SetFont('Arial', 'B', 8.5);
                    $tituloGrafica = $chartTitle !== '' ? $chartTitle : 'GRAFICA PERSONALIZADA DEL REPORTE';
                    $pdf->Cell(187.9, 6.5, $enc('  ' . strtoupper($tituloGrafica)), 0, 1, 'L', true);

                    $xImg = 14 + ((187.9 - $imgW) / 2);
                    $pdf->Image($tmpFile, $xImg, $yActual + 10, $imgW, $imgH, 'PNG');
                }
                @unlink($tmpFile);
            }
        }

        $pdf->Output('D', "reporte_ejecutivo_atr_{$f['anio']}_{$f['temporada']}.pdf");
        exit;
    }

    require_once dirname(__DIR__) . '/fpdf/fpdf.php';
    $pdf = new \FPDF('L', 'mm', 'A4');
    $pdf->AddPage();
    $pdf->SetFont('Arial', 'B', 13);
    $pdf->Cell(0, 8, $enc("REPORTE EJECUTIVO DE INVENTARIOS Y ESTUDIOS - {$f['anio']} (" . strtoupper($f['temporada']) . ")"), 0, 1);
    $pdf->Output('D', "reporte_ejecutivo_atr_{$f['anio']}_{$f['temporada']}.pdf");
    exit;
}

function rep_aplicar_scope_rol(array $f): array {
    $esAdminGlobal = function_exists('esAdmin')
        ? esAdmin()
        : in_array(strtolower(trim((string)($_SESSION['user']['rol'] ?? $_SESSION['user']['permiso'] ?? ''))), ['admin', 'administrador', 'superadmin', 'super_admin'], true);

    $userUnidadId = function_exists('obtenerUnidadUsuario')
        ? obtenerUnidadUsuario()
        : (int)($_SESSION['user']['unidad_id'] ?? ($_SESSION['unidad_id'] ?? 0));

    if (!$esAdminGlobal && $userUnidadId > 0) {
        $f['unidad_id'] = $userUnidadId;
        $f['scope_fijo'] = true;
    } else {
        $f['scope_fijo'] = false;
    }
    return $f;
}


function rep_exportar_xlsx(array $datos, array $f, string $modo = 'resumen', ?string $chartImgBase64 = null, string $chartTitle = ''): void {
    $f['anio'] = $f['anio'] ?? date('Y');
    $f['temporada'] = $f['temporada'] ?? 'anual';

    while (ob_get_level() > 0) {
        @ob_end_clean();
    }

    $autoloadCandidates = [
        dirname(__DIR__, 2) . '/vendor/autoload.php',
        dirname(__DIR__) . '/vendor/autoload.php',
    ];
    foreach ($autoloadCandidates as $auto) {
        if (file_exists($auto)) {
            require_once $auto;
            break;
        }
    }

    if (!class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
        header('Content-Type: text/plain; charset=utf-8');
        echo "ERROR: PhpSpreadsheet no esta instalado en este servidor. Ejecuta composer install en Railway.";
        exit;
    }

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle($modo === 'detalle' ? 'Detalle Mensual' : 'Resumen Ejecutivo');

    $etiqueta = ($modo === 'detalle') ? 'detalle_mensual' : 'resumen';
    $filename = "reporte_atr_{$etiqueta}_{$f['anio']}_{$f['temporada']}.xlsx";

    // Encabezado institucional
    $sheet->setCellValue('A1', 'REPORTE ATR - ' . strtoupper(str_replace('_', ' ', $etiqueta)));
    $sheet->setCellValue('A2', 'Periodo: ' . $f['anio'] . ' - ' . strtoupper((string)$f['temporada']));
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setARGB('FF0E747E');
    $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10);

    $row = 4;
    if ($modo === 'detalle') {
        $headers = ['Mes', 'Medios', 'Gadolinio', 'Conectores', 'Jeringas', 'Estudios', 'Estudios MR'];
        $sheet->fromArray($headers, null, "A{$row}");
        $sheet->getStyle("A{$row}:G{$row}")->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle("A{$row}:G{$row}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FF159EAA');
        $row++;
        $mesesLbl = ['', 'Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
        $mg = $datos['mensual_global'] ?? [];
        for ($mNum = 1; $mNum <= 12; $mNum++) {
            $sheet->fromArray([
                $mesesLbl[$mNum] ?? (string)$mNum,
                (int)($mg['medios'][$mNum] ?? 0),
                (int)($mg['gadolinio'][$mNum] ?? 0),
                (int)($mg['conectores'][$mNum] ?? 0),
                (int)($mg['jeringas'][$mNum] ?? 0),
                (int)($mg['estudios'][$mNum] ?? 0),
                (int)($mg['estudios_mr'][$mNum] ?? 0),
            ], null, "A{$row}");
            $row++;
        }
    } else {
        $headers = ['ID', 'Hospital', 'Medios', 'Gadolinio', 'Conectores', 'Jeringas', 'Estudios', 'MR', 'Stk Medios', 'Stk Gadol.', 'Stk Conect.', 'Ratio'];
        $sheet->fromArray($headers, null, "A{$row}");
        $sheet->getStyle("A{$row}:L{$row}")->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle("A{$row}:L{$row}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FF159EAA');
        $row++;
        foreach (($datos['filas'] ?? []) as $r) {
            $sheet->fromArray([
                (int)($r['id'] ?? 0),
                (string)($r['nombre'] ?? ''),
                (int)($r['medios'] ?? 0),
                (int)($r['gadolinio'] ?? 0),
                (int)($r['conectores'] ?? 0),
                (int)($r['jeringas'] ?? 0),
                (int)($r['estudios'] ?? 0),
                (int)($r['estudios_mr'] ?? 0),
                (int)($r['stock_medios'] ?? 0),
                (int)($r['stock_gadolinio'] ?? 0),
                (int)($r['stock_conectores'] ?? 0),
                ($r['ratio'] ?? null) === null ? 'S/R' : round((float)$r['ratio'], 2),
            ], null, "A{$row}");
            $row++;
        }
    }

    foreach (range('A', 'L') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    // Incrustar gráfica PNG si fue enviada
    $tmpFile = null;
    if ($chartImgBase64 && str_starts_with($chartImgBase64, 'data:image/png;base64,')) {
        $rawPng = base64_decode(substr($chartImgBase64, strlen('data:image/png;base64,')));
        if ($rawPng !== false) {
            $tmpFile = tempnam(sys_get_temp_dir(), 'atr_xlsx_') . '.png';
            file_put_contents($tmpFile, $rawPng);
            $row += 2;
            if ($chartTitle !== '') {
                $sheet->setCellValue("A{$row}", $chartTitle);
                $sheet->getStyle("A{$row}")->getFont()->setBold(true)->setSize(11)->getColor()->setARGB('FF0E747E');
                $row++;
            }
            $drawing = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
            $drawing->setName('Grafica ATR');
            $drawing->setDescription('Grafica generada por SecureBlood ATR');
            $drawing->setPath($tmpFile);
            $drawing->setCoordinates("A{$row}");
            $drawing->setWidthAndHeight(680, 360);
            $drawing->setOffsetX(5);
            $drawing->setOffsetY(5);
            $drawing->setWorksheet($sheet);
        }
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');

    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    if ($tmpFile && file_exists($tmpFile)) {
        @unlink($tmpFile);
    }
    exit;
}