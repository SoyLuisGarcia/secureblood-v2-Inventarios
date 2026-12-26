<?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";

$user    = $_SESSION['user'] ?? [];
$nombre  = trim((string)($user['nombre'] ?? ($_SESSION['nombre'] ?? 'Usuario')));
$correo  = trim((string)($user['correo'] ?? ($user['email'] ?? '')));
$rolUser = strtolower(trim((string)($user['rol'] ?? ($user['permiso'] ?? ''))));

// Si el administrador ya le asignó un rol operativo, mandarlo directo al panel principal
if (in_array($rolUser, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta'], true)) {
    header("Location: dashboard_admin.php");
    exit;
}

$pageTitle = "Bienvenido a ATR";
$pageSub   = "Cuenta registrada · En espera de asignación de rol";
$active    = "dashboard";
require_once __DIR__ . "/layout/header.php";
?>

<style>
.atr-wait-wrap {
    max-width: 780px;
    margin: 26px auto 10px;
}
.atr-wait-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    padding: 40px 32px 34px;
    text-align: center;
    box-shadow: 0 10px 30px rgba(8, 145, 178, 0.08);
    position: relative;
    overflow: hidden;
}
.atr-wait-card::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 5px;
    background: linear-gradient(90deg, #06b6d4, #0891b2, #0284c7);
}
.atr-pulse-box {
    position: relative;
    width: 92px;
    height: 92px;
    margin: 0 auto 22px;
    display: flex;
    align-items: center;
    justify-content: center;
}
.atr-pulse-ring {
    position: absolute;
    inset: 0;
    border-radius: 50%;
    border: 2px solid #06b6d4;
    opacity: 0;
    animation: atrRadar 2.4s ease-out infinite;
}
.atr-pulse-ring.r2 {
    animation-delay: 1.2s;
}
.atr-pulse-core {
    position: relative;
    z-index: 2;
    width: 68px;
    height: 68px;
    border-radius: 50%;
    background: linear-gradient(135deg, #ecfeff, #cffafe);
    color: #0891b2;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 6px 18px rgba(8, 145, 178, 0.18);
    animation: atrFloat 3s ease-in-out infinite;
}
@keyframes atrRadar {
    0%   { transform: scale(0.75); opacity: 0.7; }
    100% { transform: scale(1.45); opacity: 0; }
}
@keyframes atrFloat {
    0%, 100% { transform: translateY(0); }
    50%      { transform: translateY(-5px); }
}
.atr-wait-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #ecfeff;
    color: #0e7490;
    border: 1px solid #a5f3fc;
    border-radius: 999px;
    padding: 5px 14px;
    font-size: 12.5px;
    font-weight: 600;
    margin-bottom: 14px;
}
.atr-dots span {
    display: inline-block;
    width: 5px;
    height: 5px;
    margin-left: 2px;
    border-radius: 50%;
    background: #0891b2;
    animation: atrBounce 1.4s infinite ease-in-out both;
}
.atr-dots span:nth-child(2) { animation-delay: 0.18s; }
.atr-dots span:nth-child(3) { animation-delay: 0.36s; }
@keyframes atrBounce {
    0%, 80%, 100% { transform: scale(0.4); opacity: 0.35; }
    40%           { transform: scale(1);   opacity: 1; }
}
.atr-wait-title {
    font-size: 24px;
    font-weight: 800;
    color: #0f172a;
    margin: 0 0 10px;
}
.atr-wait-desc {
    font-size: 14.5px;
    color: #475569;
    max-width: 540px;
    margin: 0 auto 26px;
    line-height: 1.6;
}
.atr-wait-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 14px;
    text-align: left;
    margin: 0 0 26px;
}
.atr-wait-step {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 14px 16px;
    transition: transform .2s ease, border-color .2s ease;
}
.atr-wait-step:hover {
    transform: translateY(-2px);
    border-color: #67e8f9;
}
.atr-step-num {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 24px;
    height: 24px;
    border-radius: 7px;
    background: #0891b2;
    color: #fff;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 8px;
}
.atr-step-title {
    font-size: 13.5px;
    font-weight: 700;
    color: #0f172a;
    margin-bottom: 3px;
}
.atr-step-txt {
    font-size: 12.5px;
    color: #64748b;
    line-height: 1.45;
}
.atr-wait-meta {
    display: inline-flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 14px;
    font-size: 12.5px;
    color: #64748b;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 9px 16px;
    margin-bottom: 22px;
}
.atr-wait-actions {
    display: flex;
    justify-content: center;
    gap: 12px;
    flex-wrap: wrap;
}
.atr-wbtn {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 10px 18px;
    border-radius: 10px;
    font-size: 13.5px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    border: none;
    transition: background .18s ease, transform .15s ease;
}
.atr-wbtn:hover { transform: translateY(-1px); }
.atr-wbtn-primary { background: #0891b2; color: #fff; }
.atr-wbtn-primary:hover { background: #0e7490; }
.atr-wbtn-sec { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; }
.atr-wbtn-sec:hover { background: #e2e8f0; }
</style>

<div class="atr-wait-wrap">
    <div class="atr-wait-card">
        <div class="atr-pulse-box">
            <div class="atr-pulse-ring"></div>
            <div class="atr-pulse-ring r2"></div>
            <div class="atr-pulse-core">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                    <path d="M12 8v4l2.5 2.5"/>
                </svg>
            </div>
        </div>

        <div class="atr-wait-badge">
            En espera de asignación
            <span class="atr-dots"><span></span><span></span><span></span></span>
        </div>

        <h1 class="atr-wait-title">Hola, <?= htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8') ?></h1>
        <p class="atr-wait-desc">
            Tu cuenta está <strong>activa</strong>. Por seguridad, un administrador debe asignarte un
            <strong>rol</strong> y una <strong>unidad hospitalaria</strong> para habilitar tus módulos en ATR.
        </p>

        <div class="atr-wait-meta">
            <?php if ($correo !== ''): ?>
                <span>Correo: <strong><?= htmlspecialchars($correo, ENT_QUOTES, 'UTF-8') ?></strong></span>
            <?php endif; ?>
            <span>Estado: <strong style="color:#0891b2;">Pendiente de rol</strong></span>
        </div>

        <div class="atr-wait-grid">
            <div class="atr-wait-step">
                <div class="atr-step-num">1</div>
                <div class="atr-step-title">Cuenta creada</div>
                <div class="atr-step-txt">Tu registro en ATR quedó guardado correctamente y tu sesión ya está activa.</div>
            </div>
            <div class="atr-wait-step">
                <div class="atr-step-num">2</div>
                <div class="atr-step-title">Asignación de permisos</div>
                <div class="atr-step-txt">El administrador te dará acceso como <em>Almacén</em> o <em>Unidad Hospitalaria</em>.</div>
            </div>
            <div class="atr-wait-step">
                <div class="atr-step-num">3</div>
                <div class="atr-step-title">Acceso a tus módulos</div>
                <div class="atr-step-txt">Cuando te confirmen, vuelve a iniciar sesión para ver tu panel completo.</div>
            </div>
        </div>

        <div class="atr-wait-actions">
            <a href="dashboard.php" class="atr-wbtn atr-wbtn-primary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                Verificar estado
            </a>
            <a href="logout.php" class="atr-wbtn atr-wbtn-sec">Cerrar sesión</a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . "/layout/footer.php"; ?>