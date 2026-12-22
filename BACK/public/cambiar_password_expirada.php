<?php
session_start();
require_once "../config/database.php";
require_once "../config/seguridad.php";

if (empty($_SESSION['user'])) {
    header("Location: login.php");
    exit;
}

$user = $_SESSION['user'];
$db = $conexion;
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$error = '';
$exito = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $passActual = $_POST['password_actual'] ?? '';
    $passNueva  = $_POST['password_nueva'] ?? '';
    $passConf   = $_POST['password_confirmar'] ?? '';

    // Validar contraseña actual
    $stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
    $stmt->execute([$user['id']]);
    $hashActual = $stmt->fetchColumn();

    if (!password_verify($passActual, $hashActual)) {
        $error = 'La contraseña actual no es correcta.';
    } elseif ($passNueva !== $passConf) {
        $error = 'La nueva contraseña y su confirmación no coinciden.';
    } else {
        $faltantes = sg_validarPassword($passNueva);
        if (!empty($faltantes)) {
            $error = 'La nueva contraseña debe cumplir con: ' . implode(', ', $faltantes) . '.';
        } elseif (password_verify($passNueva, $hashActual)) {
            $error = 'La nueva contraseña no puede ser idéntica a la anterior.';
        } else {
            // Actualización exitosa de contraseña
            sg_cambiar_password($db, $user['correo'], $passNueva);
            
            // Actualizar la sesión del usuario
            $stmtU = $db->prepare("SELECT * FROM users WHERE id = ?");
            $stmtU->execute([$user['id']]);
            $_SESSION['user'] = $stmtU->fetch(PDO::FETCH_ASSOC);

            // Registrar en la bitácora
            sg_registrar_bitacora($db, $user['correo'], 'ROTACION_PASSWORD_90D', 'Actualización obligatoria de contraseña completada por expiración de 90 días', $user['id'], $user['rol'] ?? 'usuario');

            $exito = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Actualización de contraseña requerida · Banco de Sangre</title>
<style>
:root{--red:#c1121f;--red-dark:#8f0d1f;--red-light:#e63946;--red-soft:#fdecee;--ink:#2b2d42;--muted:#6c757d;--bg:#fbf7f6}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:"Segoe UI",Roboto,Arial,sans-serif;color:var(--ink);background:var(--bg)}
a{text-decoration:none;color:inherit}
svg.i{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;display:block}

.auth{display:grid;grid-template-columns:1.05fr .95fr;min-height:100vh}

.side{position:relative;overflow:hidden;color:#fff;padding:56px 60px;display:flex;flex-direction:column;justify-content:space-between;background:linear-gradient(140deg,#5e0914,#a50f1d 45%,#e63946);background-size:160% 160%}
.side::before{content:"";position:absolute;width:520px;height:520px;border-radius:50%;background:rgba(255,255,255,.07);right:-190px;top:-170px}
.side::after{content:"";position:absolute;width:340px;height:340px;border-radius:50%;background:rgba(255,255,255,.06);left:-120px;bottom:-130px}
.side > *{position:relative;z-index:2}
.brand{display:flex;align-items:center;gap:12px;font-weight:800;font-size:20px;letter-spacing:.6px}
.brand .lg{width:44px;height:44px;border-radius:12px;background:rgba(255,255,255,.18);display:flex;align-items:center;justify-content:center}
.brand .lg svg.i{width:24px;height:24px}
.hero h1{font-size:38px;line-height:1.15;margin-bottom:16px;font-weight:800}
.hero p{font-size:16px;opacity:.92;max-width:460px;margin-bottom:30px;line-height:1.5}
.points{list-style:none}
.points li{display:flex;align-items:center;gap:14px;margin-bottom:14px;font-size:15.5px}
.points .ck{width:30px;height:30px;border-radius:50%;background:rgba(255,255,255,.2);display:flex;align-items:center;justify-content:center;flex-shrink:0}
.points .ck svg.i{width:16px;height:16px;stroke-width:3}
.foot{font-size:13.5px;opacity:.8}

.main{display:flex;align-items:center;justify-content:center;padding:40px 24px}
.box{width:100%;max-width:440px}
.mbrand{display:none;align-items:center;gap:10px;color:var(--red);font-weight:800;font-size:19px;margin-bottom:28px}
.mbrand .lg{width:40px;height:40px;border-radius:11px;background:linear-gradient(135deg,var(--red-light),var(--red-dark));color:#fff;display:flex;align-items:center;justify-content:center}
.box h2{font-size:28px;font-weight:800;margin-bottom:8px}
.box .sub{color:var(--muted);font-size:15px;margin-bottom:24px;line-height:1.4}
.alert{padding:14px 16px;border-radius:12px;margin-bottom:20px;font-size:14px;font-weight:600;display:flex;align-items:center;gap:10px}
.alert.err{background:#fef2f2;color:#991b1b;border:1.5px solid #fca5a5}
.alert.ok{background:#f0fdf4;color:#166534;border:1.5px solid #86efac}

.field{margin-bottom:18px}
.field label{display:block;font-size:13.5px;font-weight:700;margin-bottom:7px;color:#334155}
.wrap{position:relative}
.wrap .lead{position:absolute;left:15px;top:50%;transform:translateY(-50%);color:#64748b;pointer-events:none}
.wrap input{width:100%;padding:14px 46px 14px 46px;border:1.8px solid #cbd5e1;border-radius:12px;font-size:15px;font-family:inherit;background:#fff;color:var(--ink);outline:none;transition:.2s}
.wrap input:focus{border-color:var(--red);box-shadow:0 0 0 4px rgba(193,18,31,.12)}
.wrap .eye{position:absolute;right:8px;top:50%;transform:translateY(-50%);width:38px;height:38px;border:none;background:none;color:#64748b;cursor:pointer;border-radius:10px;display:flex;align-items:center;justify-content:center}
.wrap .eye:hover{color:var(--red);background:var(--red-soft)}

.btn{display:block;text-align:center;width:100%;margin-top:12px;padding:15px;border:none;border-radius:30px;background:linear-gradient(135deg,var(--red-light),var(--red));color:#fff;font-size:16px;font-weight:700;font-family:inherit;cursor:pointer;transition:.2s;box-shadow:0 8px 20px rgba(193,18,31,.3)}
.btn:hover{transform:translateY(-2px);box-shadow:0 12px 26px rgba(193,18,31,.4)}

@media(max-width:900px){
    .auth{grid-template-columns:1fr}
    .side{display:none}
    .mbrand{display:flex}
    .main{align-items:flex-start;padding-top:40px}
}
</style>
</head>
<body>
<svg xmlns="http://www.w3.org/2000/svg" style="display:none" aria-hidden="true">
    <symbol id="i-lock" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></symbol>
    <symbol id="i-key" viewBox="0 0 24 24"><path d="M21 2l-2 2m-1.5 1.5L4 19l-2 3 3-2 13.5-13.5M16 5l3 3"/></symbol>
    <symbol id="i-eye" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></symbol>
    <symbol id="i-drop" viewBox="0 0 24 24"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></symbol>
    <symbol id="i-check" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></symbol>
    <symbol id="i-alert" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></symbol>
    <symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></symbol>
</svg>

<div class="auth">
    <aside class="side">
        <div class="brand"><span class="lg"><svg class="i"><use href="#i-drop"/></svg></span>BANCO DE SANGRE</div>

        <div class="hero">
            <h1>Tu seguridad es nuestra prioridad</h1>
            <p>Han transcurrido 90 días desde tu última actualización de contraseña. Para mantener protegida tu cuenta y la confidencialidad del sistema, por favor crea una nueva clave.</p>
            <ul class="points">
                <li><span class="ck"><svg class="i"><use href="#i-shield"/></svg></span>Protección conforme a estándares ISO/NIST</li>
                <li><span class="ck"><svg class="i"><use href="#i-check"/></svg></span>Mínimo 8 caracteres con números y símbolos</li>
                <li><span class="ck"><svg class="i"><use href="#i-check"/></svg></span>Válido para todas tus sesiones activas</li>
            </ul>
        </div>

        <div class="foot">Políticas de Seguridad Institucionales</div>
    </aside>

    <main class="main">
        <div class="box">
            <div class="mbrand"><span class="lg"><svg class="i"><use href="#i-drop"/></svg></span>BANCO DE SANGRE</div>

            <h2>Renovación obligatoria</h2>
            <p class="sub">Tu contraseña ha alcanzado los 90 días de vigencia. Ingresa tu clave actual y define una nueva.</p>

            <?php if ($error): ?>
                <div class="alert err">
                    <svg class="i" style="flex-shrink:0"><use href="#i-alert"/></svg>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($exito): ?>
                <div class="alert ok">
                    <svg class="i" style="flex-shrink:0"><use href="#i-check"/></svg>
                    <span>Tu contraseña ha sido actualizada correctamente.</span>
                </div>
                <?php
                $rolBD = strtolower(trim($user['rol'] ?? 'usuario'));
                $destino = (in_array($rolBD, ['admin', 'medico', 'laboratorio', 'recepcion'], true)) ? 'dashboard_admin.php' : 'dashboard.php';
                ?>
                <a class="btn" href="<?= $destino ?>">Continuar al Sistema</a>
            <?php else: ?>
                <form method="POST" autocomplete="off">
                    <div class="field">
                        <label for="password_actual">Contraseña actual *</label>
                        <div class="wrap">
                            <input type="password" id="password_actual" name="password_actual" placeholder="Ingresa tu contraseña actual" required autofocus>
                            <span class="lead"><svg class="i"><use href="#i-lock"/></svg></span>
                            <button type="button" class="eye" data-for="password_actual" aria-label="Mostrar u ocultar contraseña"><svg class="i"><use href="#i-eye"/></svg></button>
                        </div>
                    </div>

                    <div class="field">
                        <label for="password_nueva">Nueva contraseña *</label>
                        <div class="wrap">
                            <input type="password" id="password_nueva" name="password_nueva" placeholder="Mínimo 8 caracteres" required>
                            <span class="lead"><svg class="i"><use href="#i-key"/></svg></span>
                            <button type="button" class="eye" data-for="password_nueva" aria-label="Mostrar u ocultar contraseña"><svg class="i"><use href="#i-eye"/></svg></button>
                        </div>
                    </div>

                    <div class="field">
                        <label for="password_confirmar">Confirmar nueva contraseña *</label>
                        <div class="wrap">
                            <input type="password" id="password_confirmar" name="password_confirmar" placeholder="Repite tu nueva contraseña" required>
                            <span class="lead"><svg class="i"><use href="#i-key"/></svg></span>
                            <button type="button" class="eye" data-for="password_confirmar" aria-label="Mostrar u ocultar contraseña"><svg class="i"><use href="#i-eye"/></svg></button>
                        </div>
                    </div>

                    <button type="submit" class="btn">Actualizar contraseña</button>
                </form>
            <?php endif; ?>
        </div>
    </main>
</div>

<script>
document.querySelectorAll('.eye').forEach(function(b){
    b.addEventListener('click', function(){
        var i = document.getElementById(b.getAttribute('data-for'));
        i.type = (i.type === 'password') ? 'text' : 'password';
    });
});
</script>
</body>
</html>