<?php
/**
 * Visor del comprobante PDF ATR.
 * Ubicación: BACK/public/envio_pdf_atr.php
 */
declare(strict_types=1);

require_once dirname(__DIR__) . "/middleware/auth.php";

$envioId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
if (!$envioId || $envioId <= 0) {
    http_response_code(400);
    exit("Envío no válido.");
}

$pdfUrl = "reportes/reporte_atr.php?id=" . (int)$envioId;
$downloadUrl = $pdfUrl . "&download=1";
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Comprobante de envío | ATR</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, sans-serif; background: #eef4f5; color: #18343a; }
        .topbar { display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap;
            padding:14px 22px; background:#fff; border-bottom:1px solid #d8e5e7; }
        .title { font-size:17px; font-weight:700; }
        .actions { display:flex; gap:9px; flex-wrap:wrap; }
        .btn { display:inline-flex; align-items:center; justify-content:center; padding:10px 15px;
            border-radius:7px; text-decoration:none; border:0; cursor:pointer; font-weight:600; font-size:14px; }
        .btn-main { background:#159eaa; color:#fff; }
        .btn-light { background:#e8f3f4; color:#20545a; }
        .viewer { height:calc(100vh - 66px); padding:14px; }
        iframe { width:100%; height:100%; border:1px solid #d2e0e2; border-radius:8px; background:#fff; }
        @media (max-width:600px) { .topbar { padding:12px; } .viewer { height:calc(100vh - 115px); padding:7px; } }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="title">Comprobante de envío ATR</div>
        <nav class="actions" aria-label="Acciones del comprobante">
            <a class="btn btn-light" href="envios.php">Volver a envíos</a>
            <button class="btn btn-light" type="button" onclick="imprimirPDF()">Imprimir</button>
            <a class="btn btn-main" href="<?= htmlspecialchars($downloadUrl, ENT_QUOTES, 'UTF-8') ?>">Descargar PDF</a>
        </nav>
    </header>
    <main class="viewer">
        <iframe id="visorPDF" title="Comprobante de envío ATR"
            src="<?= htmlspecialchars($pdfUrl, ENT_QUOTES, 'UTF-8') ?>"></iframe>
    </main>
    <script>
        function imprimirPDF() {
            const visor = document.getElementById('visorPDF');
            try {
                visor.contentWindow.focus();
                visor.contentWindow.print();
            } catch (error) {
                window.open(visor.src, '_blank', 'noopener');
            }
        }
    </script>
</body>
</html>
