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
    $nombre = "reporte_atr_{$modo}_{$f['anio']}_{$f['temporada']}.csv";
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

function rep_exportar_pdf(array $datos, array$inc, array $f): void {$fpdfPath = __DIR__ . '/../fpdf/fpdf.php';
    if (!file_exists($fpdfPath)) {
        header('Content-Type: text/plain; charset=UTF-8');
        echo "No se encontro BACK/fpdf/fpdf.php";
        exit;
    }
    require_once $fpdfPath;
    $enc = fn(string$s): string => iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $s) ?:$s;

    $pdf = new FPDF('L', 'mm', 'Letter');
    $pdf->AddPage();$pdf->SetFont('Arial', 'B', 14);
    $pdf->Cell(0, 8,$enc("REPORTE EJECUTIVO DE INVENTARIOS Y ESTUDIOS - {$f['anio']} (" . strtoupper($f['temporada']) . ")"), 0, 1, 'L');
    $pdf->SetFont('Arial', '', 9);
    $t =$datos['totales'];
    $pdf->Cell(0, 6,$enc("Generado: " . date('Y-m-d H:i') . " | Ratio Global Medios/Estudio: {$t['ratio_global']} | Cumplimiento recepcion: {$inc['cumplimiento_pct']}%"), 0, 1, 'L');
    $pdf->Ln(3);

    $w = [10, 82, 18, 18, 18, 18, 18, 18, 15, 15, 15, 15];
    $h = ['ID', 'Hospital', 'Medios', 'Gadol.', 'Conect.', 'Jering.', 'Estud.', 'MR', 'Stk M', 'Stk G', 'Stk C', 'Ratio'];$pdf->SetFillColor(15, 23, 42);
    $pdf->SetTextColor(255, 255, 255);$pdf->SetFont('Arial', 'B', 7.5);
    foreach ($h as $i =>$lbl) {
        $pdf->Cell($w[$i], 7,$enc($lbl), 1, 0,$i === 1 ? 'L' : 'C', true);
    }
    $pdf->Ln();

    $pdf->SetTextColor(15, 23, 42);$pdf->SetFont('Arial', '', 7.2);
    foreach ($datos['filas'] as $fila) {$pdf->Cell($w[0], 6,$fila['id'], 1, 0, 'C');
        $pdf->Cell($w[1], 6, $enc(mb_substr($fila['hospital'], 0, 44)), 1, 0, 'L');
        $pdf->Cell($w[2], 6, $fila['medios'], 1, 0, 'R');$pdf->Cell($w[3], 6,$fila['gadolinio'], 1, 0, 'R');
        $pdf->Cell($w[4], 6, $fila['conectores'], 1, 0, 'R');$pdf->Cell($w[5], 6,$fila['jeringas'], 1, 0, 'R');
        $pdf->Cell($w[6], 6, $fila['estudios'], 1, 0, 'R');$pdf->Cell($w[7], 6,$fila['estudios_mr'], 1, 0, 'R');
        $pdf->Cell($w[8], 6, $fila['stock_medios'], 1, 0, 'R');$pdf->Cell($w[9], 6,$fila['stock_gadolinio'], 1, 0, 'R');
        $pdf->Cell($w[10], 6, $fila['stock_conectores'], 1, 0, 'R');$pdf->Cell($w[11], 6,$fila['ratio'] === null ? 'S/R' : number_format($fila['ratio'], 2), 1, 0, 'C');$pdf->Ln();
    }

    $pdf->SetFont('Arial', 'B', 7.5);$pdf->SetFillColor(241, 245, 249);
    $pdf->Cell($w[0] + $w[1], 7,$enc('TOTAL GENERAL'), 1, 0, 'R', true);
    $pdf->Cell($w[2], 7, $t['medios'], 1, 0, 'R', true);$pdf->Cell($w[3], 7,$t['gadolinio'], 1, 0, 'R', true);
    $pdf->Cell($w[4], 7, $t['conectores'], 1, 0, 'R', true);$pdf->Cell($w[5], 7,$t['jeringas'], 1, 0, 'R', true);
    $pdf->Cell($w[6], 7, $t['estudios'], 1, 0, 'R', true);$pdf->Cell($w[7], 7,$t['estudios_mr'], 1, 0, 'R', true);
    $pdf->Cell($w[8], 7, $t['stock_medios'], 1, 0, 'R', true);$pdf->Cell($w[9], 7,$t['stock_gadolinio'], 1, 0, 'R', true);
    $pdf->Cell($w[10], 7, $t['stock_conectores'], 1, 0, 'R', true);$pdf->Cell($w[11], 7, number_format($t['ratio_global'], 2), 1, 0, 'C', true);

    $pdf->Output('D', "reporte_ejecutivo_atr_{$f['anio']}_{$f['temporada']}.pdf");
    exit;
}


function rep_aplicar_scope_rol(array $f): array {
    $esAdminGlobal = function_exists('esAdmin')
        ? esAdmin()
        : in_array(strtolower(trim((string)(<?php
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
    $nombre = "reporte_atr_{$modo}_{$f['anio']}_{$f['temporada']}.csv";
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

function rep_exportar_pdf(array $datos, array$inc, array $f): void {$fpdfPath = __DIR__ . '/../fpdf/fpdf.php';
    if (!file_exists($fpdfPath)) {
        header('Content-Type: text/plain; charset=UTF-8');
        echo "No se encontro BACK/fpdf/fpdf.php";
        exit;
    }
    require_once $fpdfPath;
    $enc = fn(string$s): string => iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $s) ?:$s;

    $pdf = new FPDF('L', 'mm', 'Letter');
    $pdf->AddPage();$pdf->SetFont('Arial', 'B', 14);
    $pdf->Cell(0, 8,$enc("REPORTE EJECUTIVO DE INVENTARIOS Y ESTUDIOS - {$f['anio']} (" . strtoupper($f['temporada']) . ")"), 0, 1, 'L');
    $pdf->SetFont('Arial', '', 9);
    $t =$datos['totales'];
    $pdf->Cell(0, 6,$enc("Generado: " . date('Y-m-d H:i') . " | Ratio Global Medios/Estudio: {$t['ratio_global']} | Cumplimiento recepcion: {$inc['cumplimiento_pct']}%"), 0, 1, 'L');
    $pdf->Ln(3);

    $w = [10, 82, 18, 18, 18, 18, 18, 18, 15, 15, 15, 15];
    $h = ['ID', 'Hospital', 'Medios', 'Gadol.', 'Conect.', 'Jering.', 'Estud.', 'MR', 'Stk M', 'Stk G', 'Stk C', 'Ratio'];$pdf->SetFillColor(15, 23, 42);
    $pdf->SetTextColor(255, 255, 255);$pdf->SetFont('Arial', 'B', 7.5);
    foreach ($h as $i =>$lbl) {
        $pdf->Cell($w[$i], 7,$enc($lbl), 1, 0,$i === 1 ? 'L' : 'C', true);
    }
    $pdf->Ln();

    $pdf->SetTextColor(15, 23, 42);$pdf->SetFont('Arial', '', 7.2);
    foreach ($datos['filas'] as $fila) {$pdf->Cell($w[0], 6,$fila['id'], 1, 0, 'C');
        $pdf->Cell($w[1], 6, $enc(mb_substr($fila['hospital'], 0, 44)), 1, 0, 'L');
        $pdf->Cell($w[2], 6, $fila['medios'], 1, 0, 'R');$pdf->Cell($w[3], 6,$fila['gadolinio'], 1, 0, 'R');
        $pdf->Cell($w[4], 6, $fila['conectores'], 1, 0, 'R');$pdf->Cell($w[5], 6,$fila['jeringas'], 1, 0, 'R');
        $pdf->Cell($w[6], 6, $fila['estudios'], 1, 0, 'R');$pdf->Cell($w[7], 6,$fila['estudios_mr'], 1, 0, 'R');
        $pdf->Cell($w[8], 6, $fila['stock_medios'], 1, 0, 'R');$pdf->Cell($w[9], 6,$fila['stock_gadolinio'], 1, 0, 'R');
        $pdf->Cell($w[10], 6, $fila['stock_conectores'], 1, 0, 'R');$pdf->Cell($w[11], 6,$fila['ratio'] === null ? 'S/R' : number_format($fila['ratio'], 2), 1, 0, 'C');$pdf->Ln();
    }

    $pdf->SetFont('Arial', 'B', 7.5);$pdf->SetFillColor(241, 245, 249);
    $pdf->Cell($w[0] + $w[1], 7,$enc('TOTAL GENERAL'), 1, 0, 'R', true);
    $pdf->Cell($w[2], 7, $t['medios'], 1, 0, 'R', true);$pdf->Cell($w[3], 7,$t['gadolinio'], 1, 0, 'R', true);
    $pdf->Cell($w[4], 7, $t['conectores'], 1, 0, 'R', true);$pdf->Cell($w[5], 7,$t['jeringas'], 1, 0, 'R', true);
    $pdf->Cell($w[6], 7, $t['estudios'], 1, 0, 'R', true);$pdf->Cell($w[7], 7,$t['estudios_mr'], 1, 0, 'R', true);
    $pdf->Cell($w[8], 7, $t['stock_medios'], 1, 0, 'R', true);$pdf->Cell($w[9], 7,$t['stock_gadolinio'], 1, 0, 'R', true);
    $pdf->Cell($w[10], 7, $t['stock_conectores'], 1, 0, 'R', true);$pdf->Cell($w[11], 7, number_format($t['ratio_global'], 2), 1, 0, 'C', true);

    $pdf->Output('D', "reporte_ejecutivo_atr_{$f['anio']}_{$f['temporada']}.pdf");
    exit;
}


function rep_aplicar_scope_rol(array $f): array {
    $rol = strtolower(trim((string)(
        $_SESSION['rol']
        ?? $_SESSION['user_rol']
        ?? $_SESSION['tipo_usuario']
        ?? $_SESSION['usuario']['rol']
        ?? ''
    )));
    $userUnidadId = (int)(
        $_SESSION['unidad_id']
        ?? $_SESSION['id_unidad']
        ?? $_SESSION['user_unidad_id']
        ?? $_SESSION['usuario']['unidad_id']
        ?? 0
    );

    $esAdminGlobal = in_array($rol, ['admin', 'superadmin', 'super_admin', 'administrador', 'administrador general'], true)
        || ($rol === '' && $userUnidadId === 0);

    if (!$esAdminGlobal && $userUnidadId > 0) {
        $f['unidad_id'] = $userUnidadId;
        $f['scope_fijo'] = true;
    } else {
        $f['scope_fijo'] = false;
    }
    return $f;
}
SESSION['user']['rol'] ?? <?php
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
    $nombre = "reporte_atr_{$modo}_{$f['anio']}_{$f['temporada']}.csv";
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

function rep_exportar_pdf(array $datos, array$inc, array $f): void {$fpdfPath = __DIR__ . '/../fpdf/fpdf.php';
    if (!file_exists($fpdfPath)) {
        header('Content-Type: text/plain; charset=UTF-8');
        echo "No se encontro BACK/fpdf/fpdf.php";
        exit;
    }
    require_once $fpdfPath;
    $enc = fn(string$s): string => iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $s) ?:$s;

    $pdf = new FPDF('L', 'mm', 'Letter');
    $pdf->AddPage();$pdf->SetFont('Arial', 'B', 14);
    $pdf->Cell(0, 8,$enc("REPORTE EJECUTIVO DE INVENTARIOS Y ESTUDIOS - {$f['anio']} (" . strtoupper($f['temporada']) . ")"), 0, 1, 'L');
    $pdf->SetFont('Arial', '', 9);
    $t =$datos['totales'];
    $pdf->Cell(0, 6,$enc("Generado: " . date('Y-m-d H:i') . " | Ratio Global Medios/Estudio: {$t['ratio_global']} | Cumplimiento recepcion: {$inc['cumplimiento_pct']}%"), 0, 1, 'L');
    $pdf->Ln(3);

    $w = [10, 82, 18, 18, 18, 18, 18, 18, 15, 15, 15, 15];
    $h = ['ID', 'Hospital', 'Medios', 'Gadol.', 'Conect.', 'Jering.', 'Estud.', 'MR', 'Stk M', 'Stk G', 'Stk C', 'Ratio'];$pdf->SetFillColor(15, 23, 42);
    $pdf->SetTextColor(255, 255, 255);$pdf->SetFont('Arial', 'B', 7.5);
    foreach ($h as $i =>$lbl) {
        $pdf->Cell($w[$i], 7,$enc($lbl), 1, 0,$i === 1 ? 'L' : 'C', true);
    }
    $pdf->Ln();

    $pdf->SetTextColor(15, 23, 42);$pdf->SetFont('Arial', '', 7.2);
    foreach ($datos['filas'] as $fila) {$pdf->Cell($w[0], 6,$fila['id'], 1, 0, 'C');
        $pdf->Cell($w[1], 6, $enc(mb_substr($fila['hospital'], 0, 44)), 1, 0, 'L');
        $pdf->Cell($w[2], 6, $fila['medios'], 1, 0, 'R');$pdf->Cell($w[3], 6,$fila['gadolinio'], 1, 0, 'R');
        $pdf->Cell($w[4], 6, $fila['conectores'], 1, 0, 'R');$pdf->Cell($w[5], 6,$fila['jeringas'], 1, 0, 'R');
        $pdf->Cell($w[6], 6, $fila['estudios'], 1, 0, 'R');$pdf->Cell($w[7], 6,$fila['estudios_mr'], 1, 0, 'R');
        $pdf->Cell($w[8], 6, $fila['stock_medios'], 1, 0, 'R');$pdf->Cell($w[9], 6,$fila['stock_gadolinio'], 1, 0, 'R');
        $pdf->Cell($w[10], 6, $fila['stock_conectores'], 1, 0, 'R');$pdf->Cell($w[11], 6,$fila['ratio'] === null ? 'S/R' : number_format($fila['ratio'], 2), 1, 0, 'C');$pdf->Ln();
    }

    $pdf->SetFont('Arial', 'B', 7.5);$pdf->SetFillColor(241, 245, 249);
    $pdf->Cell($w[0] + $w[1], 7,$enc('TOTAL GENERAL'), 1, 0, 'R', true);
    $pdf->Cell($w[2], 7, $t['medios'], 1, 0, 'R', true);$pdf->Cell($w[3], 7,$t['gadolinio'], 1, 0, 'R', true);
    $pdf->Cell($w[4], 7, $t['conectores'], 1, 0, 'R', true);$pdf->Cell($w[5], 7,$t['jeringas'], 1, 0, 'R', true);
    $pdf->Cell($w[6], 7, $t['estudios'], 1, 0, 'R', true);$pdf->Cell($w[7], 7,$t['estudios_mr'], 1, 0, 'R', true);
    $pdf->Cell($w[8], 7, $t['stock_medios'], 1, 0, 'R', true);$pdf->Cell($w[9], 7,$t['stock_gadolinio'], 1, 0, 'R', true);
    $pdf->Cell($w[10], 7, $t['stock_conectores'], 1, 0, 'R', true);$pdf->Cell($w[11], 7, number_format($t['ratio_global'], 2), 1, 0, 'C', true);

    $pdf->Output('D', "reporte_ejecutivo_atr_{$f['anio']}_{$f['temporada']}.pdf");
    exit;
}


function rep_aplicar_scope_rol(array $f): array {
    $rol = strtolower(trim((string)(
        $_SESSION['rol']
        ?? $_SESSION['user_rol']
        ?? $_SESSION['tipo_usuario']
        ?? $_SESSION['usuario']['rol']
        ?? ''
    )));
    $userUnidadId = (int)(
        $_SESSION['unidad_id']
        ?? $_SESSION['id_unidad']
        ?? $_SESSION['user_unidad_id']
        ?? $_SESSION['usuario']['unidad_id']
        ?? 0
    );

    $esAdminGlobal = in_array($rol, ['admin', 'superadmin', 'super_admin', 'administrador', 'administrador general'], true)
        || ($rol === '' && $userUnidadId === 0);

    if (!$esAdminGlobal && $userUnidadId > 0) {
        $f['unidad_id'] = $userUnidadId;
        $f['scope_fijo'] = true;
    } else {
        $f['scope_fijo'] = false;
    }
    return $f;
}
SESSION['user']['permiso'] ?? ''))), ['admin', 'administrador', 'superadmin', 'super_admin'], true);

    $userUnidadId = function_exists('obtenerUnidadUsuario')
        ? obtenerUnidadUsuario()
        : (int)(<?php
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
    $nombre = "reporte_atr_{$modo}_{$f['anio']}_{$f['temporada']}.csv";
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

function rep_exportar_pdf(array $datos, array$inc, array $f): void {$fpdfPath = __DIR__ . '/../fpdf/fpdf.php';
    if (!file_exists($fpdfPath)) {
        header('Content-Type: text/plain; charset=UTF-8');
        echo "No se encontro BACK/fpdf/fpdf.php";
        exit;
    }
    require_once $fpdfPath;
    $enc = fn(string$s): string => iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $s) ?:$s;

    $pdf = new FPDF('L', 'mm', 'Letter');
    $pdf->AddPage();$pdf->SetFont('Arial', 'B', 14);
    $pdf->Cell(0, 8,$enc("REPORTE EJECUTIVO DE INVENTARIOS Y ESTUDIOS - {$f['anio']} (" . strtoupper($f['temporada']) . ")"), 0, 1, 'L');
    $pdf->SetFont('Arial', '', 9);
    $t =$datos['totales'];
    $pdf->Cell(0, 6,$enc("Generado: " . date('Y-m-d H:i') . " | Ratio Global Medios/Estudio: {$t['ratio_global']} | Cumplimiento recepcion: {$inc['cumplimiento_pct']}%"), 0, 1, 'L');
    $pdf->Ln(3);

    $w = [10, 82, 18, 18, 18, 18, 18, 18, 15, 15, 15, 15];
    $h = ['ID', 'Hospital', 'Medios', 'Gadol.', 'Conect.', 'Jering.', 'Estud.', 'MR', 'Stk M', 'Stk G', 'Stk C', 'Ratio'];$pdf->SetFillColor(15, 23, 42);
    $pdf->SetTextColor(255, 255, 255);$pdf->SetFont('Arial', 'B', 7.5);
    foreach ($h as $i =>$lbl) {
        $pdf->Cell($w[$i], 7,$enc($lbl), 1, 0,$i === 1 ? 'L' : 'C', true);
    }
    $pdf->Ln();

    $pdf->SetTextColor(15, 23, 42);$pdf->SetFont('Arial', '', 7.2);
    foreach ($datos['filas'] as $fila) {$pdf->Cell($w[0], 6,$fila['id'], 1, 0, 'C');
        $pdf->Cell($w[1], 6, $enc(mb_substr($fila['hospital'], 0, 44)), 1, 0, 'L');
        $pdf->Cell($w[2], 6, $fila['medios'], 1, 0, 'R');$pdf->Cell($w[3], 6,$fila['gadolinio'], 1, 0, 'R');
        $pdf->Cell($w[4], 6, $fila['conectores'], 1, 0, 'R');$pdf->Cell($w[5], 6,$fila['jeringas'], 1, 0, 'R');
        $pdf->Cell($w[6], 6, $fila['estudios'], 1, 0, 'R');$pdf->Cell($w[7], 6,$fila['estudios_mr'], 1, 0, 'R');
        $pdf->Cell($w[8], 6, $fila['stock_medios'], 1, 0, 'R');$pdf->Cell($w[9], 6,$fila['stock_gadolinio'], 1, 0, 'R');
        $pdf->Cell($w[10], 6, $fila['stock_conectores'], 1, 0, 'R');$pdf->Cell($w[11], 6,$fila['ratio'] === null ? 'S/R' : number_format($fila['ratio'], 2), 1, 0, 'C');$pdf->Ln();
    }

    $pdf->SetFont('Arial', 'B', 7.5);$pdf->SetFillColor(241, 245, 249);
    $pdf->Cell($w[0] + $w[1], 7,$enc('TOTAL GENERAL'), 1, 0, 'R', true);
    $pdf->Cell($w[2], 7, $t['medios'], 1, 0, 'R', true);$pdf->Cell($w[3], 7,$t['gadolinio'], 1, 0, 'R', true);
    $pdf->Cell($w[4], 7, $t['conectores'], 1, 0, 'R', true);$pdf->Cell($w[5], 7,$t['jeringas'], 1, 0, 'R', true);
    $pdf->Cell($w[6], 7, $t['estudios'], 1, 0, 'R', true);$pdf->Cell($w[7], 7,$t['estudios_mr'], 1, 0, 'R', true);
    $pdf->Cell($w[8], 7, $t['stock_medios'], 1, 0, 'R', true);$pdf->Cell($w[9], 7,$t['stock_gadolinio'], 1, 0, 'R', true);
    $pdf->Cell($w[10], 7, $t['stock_conectores'], 1, 0, 'R', true);$pdf->Cell($w[11], 7, number_format($t['ratio_global'], 2), 1, 0, 'C', true);

    $pdf->Output('D', "reporte_ejecutivo_atr_{$f['anio']}_{$f['temporada']}.pdf");
    exit;
}


function rep_aplicar_scope_rol(array $f): array {
    $rol = strtolower(trim((string)(
        $_SESSION['rol']
        ?? $_SESSION['user_rol']
        ?? $_SESSION['tipo_usuario']
        ?? $_SESSION['usuario']['rol']
        ?? ''
    )));
    $userUnidadId = (int)(
        $_SESSION['unidad_id']
        ?? $_SESSION['id_unidad']
        ?? $_SESSION['user_unidad_id']
        ?? $_SESSION['usuario']['unidad_id']
        ?? 0
    );

    $esAdminGlobal = in_array($rol, ['admin', 'superadmin', 'super_admin', 'administrador', 'administrador general'], true)
        || ($rol === '' && $userUnidadId === 0);

    if (!$esAdminGlobal && $userUnidadId > 0) {
        $f['unidad_id'] = $userUnidadId;
        $f['scope_fijo'] = true;
    } else {
        $f['scope_fijo'] = false;
    }
    return $f;
}
SESSION['user']['unidad_id'] ?? (<?php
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
    $nombre = "reporte_atr_{$modo}_{$f['anio']}_{$f['temporada']}.csv";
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

function rep_exportar_pdf(array $datos, array$inc, array $f): void {$fpdfPath = __DIR__ . '/../fpdf/fpdf.php';
    if (!file_exists($fpdfPath)) {
        header('Content-Type: text/plain; charset=UTF-8');
        echo "No se encontro BACK/fpdf/fpdf.php";
        exit;
    }
    require_once $fpdfPath;
    $enc = fn(string$s): string => iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $s) ?:$s;

    $pdf = new FPDF('L', 'mm', 'Letter');
    $pdf->AddPage();$pdf->SetFont('Arial', 'B', 14);
    $pdf->Cell(0, 8,$enc("REPORTE EJECUTIVO DE INVENTARIOS Y ESTUDIOS - {$f['anio']} (" . strtoupper($f['temporada']) . ")"), 0, 1, 'L');
    $pdf->SetFont('Arial', '', 9);
    $t =$datos['totales'];
    $pdf->Cell(0, 6,$enc("Generado: " . date('Y-m-d H:i') . " | Ratio Global Medios/Estudio: {$t['ratio_global']} | Cumplimiento recepcion: {$inc['cumplimiento_pct']}%"), 0, 1, 'L');
    $pdf->Ln(3);

    $w = [10, 82, 18, 18, 18, 18, 18, 18, 15, 15, 15, 15];
    $h = ['ID', 'Hospital', 'Medios', 'Gadol.', 'Conect.', 'Jering.', 'Estud.', 'MR', 'Stk M', 'Stk G', 'Stk C', 'Ratio'];$pdf->SetFillColor(15, 23, 42);
    $pdf->SetTextColor(255, 255, 255);$pdf->SetFont('Arial', 'B', 7.5);
    foreach ($h as $i =>$lbl) {
        $pdf->Cell($w[$i], 7,$enc($lbl), 1, 0,$i === 1 ? 'L' : 'C', true);
    }
    $pdf->Ln();

    $pdf->SetTextColor(15, 23, 42);$pdf->SetFont('Arial', '', 7.2);
    foreach ($datos['filas'] as $fila) {$pdf->Cell($w[0], 6,$fila['id'], 1, 0, 'C');
        $pdf->Cell($w[1], 6, $enc(mb_substr($fila['hospital'], 0, 44)), 1, 0, 'L');
        $pdf->Cell($w[2], 6, $fila['medios'], 1, 0, 'R');$pdf->Cell($w[3], 6,$fila['gadolinio'], 1, 0, 'R');
        $pdf->Cell($w[4], 6, $fila['conectores'], 1, 0, 'R');$pdf->Cell($w[5], 6,$fila['jeringas'], 1, 0, 'R');
        $pdf->Cell($w[6], 6, $fila['estudios'], 1, 0, 'R');$pdf->Cell($w[7], 6,$fila['estudios_mr'], 1, 0, 'R');
        $pdf->Cell($w[8], 6, $fila['stock_medios'], 1, 0, 'R');$pdf->Cell($w[9], 6,$fila['stock_gadolinio'], 1, 0, 'R');
        $pdf->Cell($w[10], 6, $fila['stock_conectores'], 1, 0, 'R');$pdf->Cell($w[11], 6,$fila['ratio'] === null ? 'S/R' : number_format($fila['ratio'], 2), 1, 0, 'C');$pdf->Ln();
    }

    $pdf->SetFont('Arial', 'B', 7.5);$pdf->SetFillColor(241, 245, 249);
    $pdf->Cell($w[0] + $w[1], 7,$enc('TOTAL GENERAL'), 1, 0, 'R', true);
    $pdf->Cell($w[2], 7, $t['medios'], 1, 0, 'R', true);$pdf->Cell($w[3], 7,$t['gadolinio'], 1, 0, 'R', true);
    $pdf->Cell($w[4], 7, $t['conectores'], 1, 0, 'R', true);$pdf->Cell($w[5], 7,$t['jeringas'], 1, 0, 'R', true);
    $pdf->Cell($w[6], 7, $t['estudios'], 1, 0, 'R', true);$pdf->Cell($w[7], 7,$t['estudios_mr'], 1, 0, 'R', true);
    $pdf->Cell($w[8], 7, $t['stock_medios'], 1, 0, 'R', true);$pdf->Cell($w[9], 7,$t['stock_gadolinio'], 1, 0, 'R', true);
    $pdf->Cell($w[10], 7, $t['stock_conectores'], 1, 0, 'R', true);$pdf->Cell($w[11], 7, number_format($t['ratio_global'], 2), 1, 0, 'C', true);

    $pdf->Output('D', "reporte_ejecutivo_atr_{$f['anio']}_{$f['temporada']}.pdf");
    exit;
}


function rep_aplicar_scope_rol(array $f): array {
    $rol = strtolower(trim((string)(
        $_SESSION['rol']
        ?? $_SESSION['user_rol']
        ?? $_SESSION['tipo_usuario']
        ?? $_SESSION['usuario']['rol']
        ?? ''
    )));
    $userUnidadId = (int)(
        $_SESSION['unidad_id']
        ?? $_SESSION['id_unidad']
        ?? $_SESSION['user_unidad_id']
        ?? $_SESSION['usuario']['unidad_id']
        ?? 0
    );

    $esAdminGlobal = in_array($rol, ['admin', 'superadmin', 'super_admin', 'administrador', 'administrador general'], true)
        || ($rol === '' && $userUnidadId === 0);

    if (!$esAdminGlobal && $userUnidadId > 0) {
        $f['unidad_id'] = $userUnidadId;
        $f['scope_fijo'] = true;
    } else {
        $f['scope_fijo'] = false;
    }
    return $f;
}
SESSION['unidad_id'] ?? 0));

    if (!$esAdminGlobal && $userUnidadId > 0) {
        $f['unidad_id'] = $userUnidadId;
        $f['scope_fijo'] = true;
    } else {
        $f['scope_fijo'] = false;
    }
    return $f;
}
