<?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
$db = $conexion;

$pageTitle = "Catálogo de Insumos";
$pageSub   = "Alta, edición y control de insumos ATR";
$active    = "catalogo";

require_once __DIR__ . "/layout/header.php";
?>

<div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:36px 28px;max-width:720px;margin:20px auto;text-align:center;box-shadow:0 2px 10px rgba(15,23,42,0.03);">
    <div style="width:54px;height:54px;border-radius:12px;background:#ecfeff;color:#0891b2;display:inline-flex;align-items:center;justify-content:center;margin-bottom:14px;">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    </div>
    <h2 style="margin:0 0 8px 0;font-size:20px;color:#0f172a;"><?= e($pageTitle) ?></h2>
    <p style="margin:0 0 22px 0;color:#64748b;font-size:14px;line-height:1.5;">
        Aquí irá la gestión del catálogo de medios de contraste, jeringas, conectores Y/T y gadolinio.<br>
        <strong style="color:#475569;">Archivo listo para desarrollo:</strong> <code>BACK/public/catalogo_insumos.php</code>
    </p>
    <a href="dashboard_admin.php" style="display:inline-flex;align-items:center;gap:6px;padding:9px 18px;border-radius:8px;background:#0891b2;color:#fff;font-size:13.5px;font-weight:600;text-decoration:none;">
        Volver al Dashboard
    </a>
</div>

<?php require_once __DIR__ . "/layout/footer.php"; ?>