<?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/folios_helper.php";
$db = $conexion;

$folioIn = trim($_GET['folio'] ?? '');
$raiz    = $folioIn !== '' ? extraerRaizFolio($folioIn) : '';
$folioRec = $raiz !== '' ? transformarFolio($raiz, 'REC') : '';

$pageTitle = "Recepciones";
$pageSub   = "Confirmación de recepción por folio único (QR o búsqueda)";
$active    = "recepciones";
require_once __DIR__ . "/layout/header.php";
?>

<form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px;">
    <input type="text" name="folio" value="<?= e($folioIn) ?>" placeholder="Escanea QR o escribe folio (ej. 012-2026)"
           style="padding:9px 14px;border:1px solid #cbd5e1;border-radius:10px;font-size:13.5px;min-width:280px;background:#fff;">
    <button type="submit" style="background:#0891b2;color:#fff;border:none;border-radius:10px;padding:9px 16px;font-size:13.5px;font-weight:600;cursor:pointer;">Buscar folio</button>
</form>

<div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:24px;box-shadow:0 2px 10px rgba(15,23,42,.03);">
    <?php if ($raiz === ''): ?>
        <div style="text-align:center;color:#64748b;font-size:14px;padding:18px 0;">
            Escanea el código QR del envío o ingresa el folio raíz (por ejemplo <strong>012-2026</strong>) para comparar <strong>Solicitado vs Enviado</strong> y confirmar con <strong>REC-XXX-2026</strong>.
        </div>
    <?php else: ?>
        <div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
            <span style="background:#e0f2fe;color:#0369a1;padding:6px 12px;border-radius:999px;font-size:12.5px;font-weight:600;">SOL-<?= e($raiz) ?></span>
            <span style="background:#ecfeff;color:#0e7490;padding:6px 12px;border-radius:999px;font-size:12.5px;font-weight:600;">ENV-<?= e($raiz) ?></span>
            <span style="background:#dcfce7;color:#166534;padding:6px 12px;border-radius:999px;font-size:12.5px;font-weight:600;"><?= e($folioRec) ?></span>
        </div>
        <p style="font-size:13.5px;color:#334155;">Folio listo para validación y confirmación de recepción en unidad.</p>
        <div style="margin-top:14px;">
            <a href="kardex.php?q=<?= urlencode($raiz) ?>" style="display:inline-flex;align-items:center;gap:6px;background:#f1f5f9;color:#0f172a;padding:8px 14px;border-radius:8px;font-size:13px;font-weight:600;text-decoration:none;">
                Ver trazabilidad en Kardex
            </a>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . "/layout/footer.php"; ?>