<?php
session_start();
require_once "../config/database.php";
require_once "../config/seguridad.php";   // incluye mail.php

$db = $conexion;
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if (!empty($_SESSION['user'])) {
    $destino = (($_SESSION['user']['permiso'] ?? '') === 'admin') ? 'dashboard_admin.php' : 'dashboard.php';
    header("Location: $destino");
    exit;
}

if (empty($_SESSION['csrf_rst'])) { $_SESSION['csrf_rst'] = bin2hex(random_bytes(16)); }
$csrf = $_SESSION['csrf_rst'];

$tokenUrl = $_POST['t'] ?? ($_GET['token'] ?? '');
$correo   = null;
$errores  = [];

try {
    $correo = sg_validar_token($db, $tokenUrl);
} catch (Throwable $e) {
    error_log('[RESET] ' . $e->getMessage());
}

if ($correo && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass  = $_POST['password'] ?? '';
    $pass2 = $_POST['password2'] ?? '';

    if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {
        $errores[] = 'La sesión expiró. Recarga la página e intenta de nuevo.';
    } else {
        $faltan = sg_validarPassword($pass);
        if ($faltan)          $errores[] = 'La contraseña debe tener: ' . implode(', ', $faltan) . '.';
        if ($pass !== $pass2) $errores[] = 'Las contraseñas no coinciden.';
    }

    if (!$errores) {
        try {
            sg_cambiar_password($db, $correo, $pass);

            // Consultar ID y Rol del usuario para la bitácora
            $stU = $db->prepare("SELECT id, rol, permiso FROM users WHERE LOWER(correo) = ?");
            $stU->execute([strtolower($correo)]);
            $userObtenido = $stU->fetch(PDO::FETCH_ASSOC);

            $uId  = $userObtenido['id'] ?? null;
            $uRol = $userObtenido['rol'] ?? ($userObtenido['permiso'] ?? 'usuario');

            // REGISTRO EN BITÁCORA: CAMBIO EXITOSO DE CONTRASEÑA
            sg_registrar_bitacora(
                $db,
                $correo,
                'PASSWORD_RESTABLECIDA',
                'Contraseña restablecida correctamente mediante enlace de recuperación',
                $uId,
                $uRol
            );

            header("Location: login.php?reset=1");
            exit;
        } catch (Throwable $e) {
            error_log('[RESET] ' . $e->getMessage());
            $errores[] = 'No se pudo cambiar la contraseña. Intenta de nuevo.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="referrer" content="no-referrer">
<title>Nueva contraseña · Banco de Sangre</title>
<style>
:root{--red:#c1121f;--red-dark:#8f0d1f;--red-light:#e63946;--red-soft:#fdecee;--ink:#2b2d42;--muted:#6c757d;--bg:#fbf7f6}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:"Segoe UI",Roboto,Arial,sans-serif;color:var(--ink);background:var(--bg)}
a{text-decoration:none;color:inherit}
svg.i{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;display:block}

.auth{display:grid;grid-template-columns:1.05fr .95fr;min-height:100vh}

/* Panel izquierdo */
.side{position:relative;overflow:hidden;color:#fff;padding:56px 60px;display:flex;flex-direction:column;justify-content:space-between;background:linear-gradient(140deg,#5e0914,#a50f1d 45%,#e63946);background-size:160% 160%;animation:fondo 14s ease-in-out infinite alternate}
.side::before{content:"";position:absolute;width:520px;height:520px;border-radius:50%;background:rgba(255,255,255,.07);right:-190px;top:-170px;animation:flota 16s ease-in-out infinite alternate}
.side::after{content:"";position:absolute;width:340px;height:340px;border-radius:50%;background:rgba(255,255,255,.06);left:-120px;bottom:-130px;animation:flota 19s ease-in-out infinite alternate-reverse}
.side > *{position:relative;z-index:2}
.brand{display:flex;align-items:center;gap:12px;font-weight:800;font-size:20px;letter-spacing:.6px}
.brand .lg{width:44px;height:44px;border-radius:12px;background:rgba(255,255,255,.18);display:flex;align-items:center;justify-content:center;animation:latido 2.4s ease-in-out infinite}
.brand .lg svg.i{width:24px;height:24px}
.hero h1{font-size:40px;line-height:1.15;margin-bottom:16px;font-weight:800}
.hero p{font-size:17px;opacity:.92;max-width:460px;margin-bottom:30px}
.points{list-style:none}
.points li{display:flex;align-items:center;gap:14px;margin-bottom:14px;font-size:16px}
.points .ck{width:30px;height:30px;border-radius:50%;background:rgba(255,255,255,.2);display:flex;align-items:center;justify-content:center;flex-shrink:0}
.points .ck svg.i{width:16px;height:16px;stroke-width:3}
.foot{font-size:13.5px;opacity:.8}

/* Animación de fondo */
.side .gotas{position:absolute;inset:0;overflow:hidden;z-index:0;pointer-events:none}
.gota{position:absolute;bottom:-70px;width:var(--s);height:var(--s);background:rgba(255,255,255,.16);border-radius:0 50% 50% 50%;transform:rotate(45deg);opacity:0;animation:subir linear infinite}
.side .ecg{position:absolute;left:0;right:0;bottom:120px;width:100%;height:90px;z-index:1;opacity:.45;pointer-events:none}
.ecg path{fill:none;stroke:#fff;stroke-width:3;stroke-linecap:round;stroke-linejoin:round;stroke-dasharray:1500;stroke-dashoffset:1500;animation:trazo 4.5s linear infinite}
.side .mark{position:absolute;right:50px;bottom:60px;width:210px;height:210px;opacity:.13;z-index:1;animation:latido 2.4s ease-in-out infinite}
.side .mark svg{width:100%;height:100%;fill:#fff;stroke:none}

@keyframes subir{0%{transform:translateY(0) rotate(45deg);opacity:0}12%{opacity:1}85%{opacity:.9}100%{transform:translateY(-115vh) rotate(45deg);opacity:0}}
@keyframes trazo{0%{stroke-dashoffset:1500;opacity:1}70%{stroke-dashoffset:0;opacity:1}100%{stroke-dashoffset:0;opacity:0}}
@keyframes latido{0%,100%{transform:scale(1)}14%{transform:scale(1.12)}28%{transform:scale(1)}42%{transform:scale(1.07)}56%{transform:scale(1)}}
@keyframes flota{from{transform:translate(0,0)}to{transform:translate(-40px,30px)}}
@keyframes fondo{from{background-position:0% 0%}to{background-position:100% 100%}}
@keyframes entra{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:none}}

/* Panel derecho */
.main{display:flex;align-items:center;justify-content:center;padding:40px 24px}
.box{width:100%;max-width:430px;animation:entra .6s ease both}
.mbrand{display:none;align-items:center;gap:10px;color:var(--red);font-weight:800;font-size:19px;margin-bottom:28px}
.mbrand .lg{width:40px;height:40px;border-radius:11px;background:linear-gradient(135deg,var(--red-light),var(--red-dark));color:#fff;display:flex;align-items:center;justify-content:center}
.box h2{font-size:32px;font-weight:800;margin-bottom:6px}
.box .sub{color:var(--muted);font-size:15.5px;margin-bottom:28px}
.alert{padding:13px 16px;border-radius:12px;margin-bottom:20px;font-size:14.5px;font-weight:500}
.alert.err{background:#fde0e4;color:#b01e32}
.alert.ok{background:#dcf5e9;color:#17835a}
.alert.dbg{background:#fff4d6;color:#7a5a00;font-size:13px;word-break:break-word}

.field{margin-bottom:18px}
.field label{display:block;font-size:13px;font-weight:600;margin-bottom:7px;color:#555}
.wrap{position:relative}
.wrap .lead{position:absolute;left:15px;top:50%;transform:translateY(-50%);color:#a9a2a3;pointer-events:none;transition:.2s}
.wrap input{width:100%;padding:14px 46px 14px 46px;border:1.8px solid #e6dcdc;border-radius:14px;font-size:15.5px;font-family:inherit;background:#fff;color:var(--ink);outline:none;transition:.2s}
.wrap input:focus{border-color:var(--red);box-shadow:0 0 0 4px rgba(193,18,31,.12)}
.wrap input:focus ~ .lead{color:var(--red)}
.wrap .eye{position:absolute;right:8px;top:50%;transform:translateY(-50%);width:38px;height:38px;border:none;background:none;color:#a9a2a3;cursor:pointer;border-radius:10px;display:flex;align-items:center;justify-content:center}
.wrap .eye:hover{color:var(--red);background:var(--red-soft)}
.meter{height:6px;background:#eee;border-radius:6px;margin-top:10px;overflow:hidden}
.meter i{display:block;height:100%;width:0;transition:.3s}
.rules{list-style:none;font-size:12.5px;color:var(--muted);margin:10px 0 0}
.rules li{margin-bottom:3px}
.rules li::before{content:"○ ";color:#c9c0c1}
.rules li.ok{color:#17835a}
.rules li.ok::before{content:"● ";color:#1f9d6b}
.btn{display:block;text-align:center;width:100%;margin-top:8px;padding:15px;border:none;border-radius:30px;background:linear-gradient(135deg,var(--red-light),var(--red));color:#fff;font-size:16px;font-weight:700;font-family:inherit;cursor:pointer;transition:.2s;box-shadow:0 8px 20px rgba(193,18,31,.3)}
.btn:hover{transform:translateY(-2px);box-shadow:0 12px 26px rgba(193,18,31,.4)}
.btn:disabled{opacity:.5;cursor:not-allowed;transform:none;box-shadow:none}
.alt{text-align:center;margin-top:26px;font-size:15px;color:var(--muted)}
.alt a{color:var(--red);font-weight:700}
.alt a:hover{text-decoration:underline}

@media(max-width:900px){
    .auth{grid-template-columns:1fr}
    .side{display:none}
    .mbrand{display:flex}
    .main{align-items:flex-start;padding-top:46px}
}
@media(prefers-reduced-motion:reduce){
    .side,.side::before,.side::after,.brand .lg,.side .mark,.box,.gota,.ecg path{animation:none!important}
    .gota{display:none}
    .ecg path{stroke-dashoffset:0}
}
</style>
</head>
<body>
<svg xmlns="http://www.w3.org/2000/svg" style="display:none" aria-hidden="true">
    <symbol id="i-mail" viewBox="0 0 24 24"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></symbol>
    <symbol id="i-lock" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></symbol>
    <symbol id="i-eye" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></symbol>
    <symbol id="i-drop" viewBox="0 0 24 24"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></symbol>
    <symbol id="i-check" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></symbol>
</svg>

<div class="auth">
    <aside class="side">
        <div class="gotas" aria-hidden="true">
            <span class="gota" style="left:4%;--s:18px;animation-duration:15s;animation-delay:-7.8s"></span>
            <span class="gota" style="left:10%;--s:34px;animation-duration:10s;animation-delay:-4.4s"></span>
            <span class="gota" style="left:18%;--s:34px;animation-duration:12s;animation-delay:-0.4s"></span>
            <span class="gota" style="left:29%;--s:28px;animation-duration:10s;animation-delay:-2.9s"></span>
            <span class="gota" style="left:38%;--s:28px;animation-duration:9s;animation-delay:-9.9s"></span>
            <span class="gota" style="left:42%;--s:18px;animation-duration:9s;animation-delay:-6.9s"></span>
            <span class="gota" style="left:53%;--s:14px;animation-duration:12s;animation-delay:-0.6s"></span>
            <span class="gota" style="left:59%;--s:22px;animation-duration:15s;animation-delay:-1.7s"></span>
            <span class="gota" style="left:66%;--s:34px;animation-duration:13s;animation-delay:-6.7s"></span>
            <span class="gota" style="left:75%;--s:14px;animation-duration:12s;animation-delay:-4.5s"></span>
            <span class="gota" style="left:86%;--s:14px;animation-duration:9s;animation-delay:-7.4s"></span>
            <span class="gota" style="left:93%;--s:34px;animation-duration:15s;animation-delay:-9.3s"></span>
        </div>

        <div class="brand"><span class="lg"><svg class="i"><use href="#i-drop"/></svg></span>BANCO DE SANGRE</div>

        <div class="hero">
            <h1>Crea una contraseña nueva y segura</h1>
            <p>Elige una contraseña que solo tú conozcas. Al guardarla, se quita cualquier bloqueo y podrás entrar de inmediato.</p>
            <ul class="points">
                <li><span class="ck"><svg class="i"><use href="#i-check"/></svg></span>Mínimo 8 caracteres, con mayúscula y número</li>
                <li><span class="ck"><svg class="i"><use href="#i-check"/></svg></span>Agrega un carácter especial como ! @ # $</li>
                <li><span class="ck"><svg class="i"><use href="#i-check"/></svg></span>No repitas contraseñas de otros sitios</li>
            </ul>
        </div>

        <div class="foot">Sistema de gestión del Banco de Sangre</div>
        <svg class="ecg" viewBox="0 0 700 120" preserveAspectRatio="none" aria-hidden="true"><path d="M0 60 L120 60 L150 60 L170 18 L196 104 L222 38 L242 60 L400 60 L430 60 L450 18 L476 104 L502 38 L522 60 L700 60"/></svg>
        <div class="mark"><svg viewBox="0 0 24 24"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg></div>
    </aside>

    <main class="main">
        <div class="box">
            <div class="mbrand"><span class="lg"><svg class="i"><use href="#i-drop"/></svg></span>BANCO DE SANGRE</div>

<?php if (!$correo): ?>

            <h2>Enlace no válido</h2>
            <p class="sub">Este enlace ya se usó o venció. Los enlaces valen <?= RESET_VIGENCIA_MIN ?> minutos y solo se pueden usar una vez.</p>
            <a class="btn" href="olvide_password.php">Pedir un enlace nuevo</a>
            <p class="alt"><a href="login.php">← Volver a iniciar sesión</a></p>

<?php else: ?>

            <h2>Nueva contraseña</h2>
            <p class="sub">Elige una contraseña segura para tu cuenta.</p>

            <?php if ($errores): ?>
                <div class="alert err"><?php if (count($errores) === 1): echo htmlspecialchars($errores[0]); else: ?>Corrige lo siguiente:<ul style="margin:6px 0 0 18px"><?php foreach ($errores as $er): ?><li><?= htmlspecialchars($er) ?></li><?php endforeach; ?></ul><?php endif; ?></div>
            <?php endif; ?>

            <form method="POST" autocomplete="off">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
                <input type="hidden" name="t" value="<?= htmlspecialchars($tokenUrl) ?>">

                <div class="field">
                    <label for="password">Nueva contraseña</label>
                    <div class="wrap">
                        <input type="password" id="password" name="password" placeholder="Crea una contraseña segura" autocomplete="new-password" required autofocus>
                        <span class="lead"><svg class="i"><use href="#i-lock"/></svg></span>
                        <button type="button" class="eye" data-for="password" aria-label="Mostrar u ocultar contraseña"><svg class="i"><use href="#i-eye"/></svg></button>
                    </div>
                    <div class="meter"><i id="medidor"></i></div>
                    <ul class="rules" id="reglas">
                        <li data-r="len">Mínimo 8 caracteres</li>
                        <li data-r="upper">Una letra mayúscula</li>
                        <li data-r="lower">Una letra minúscula</li>
                        <li data-r="num">Un número</li>
                        <li data-r="spec">Un carácter especial (por ejemplo ! @ # $ %)</li>
                    </ul>
                </div>

                <div class="field">
                    <label for="password2">Confirmar contraseña</label>
                    <div class="wrap">
                        <input type="password" id="password2" name="password2" placeholder="Repite tu contraseña" autocomplete="new-password" required>
                        <span class="lead"><svg class="i"><use href="#i-lock"/></svg></span>
                        <button type="button" class="eye" data-for="password2" aria-label="Mostrar u ocultar contraseña"><svg class="i"><use href="#i-eye"/></svg></button>
                    </div>
                </div>

                <button type="submit" class="btn" id="btn" disabled>Guardar contraseña</button>
            </form>

            <p class="alt"><a href="login.php">← Volver a iniciar sesión</a></p>

<?php endif; ?>
        </div>
    </main>
</div>

<?php if ($correo): ?>
<script>
document.querySelectorAll('.eye').forEach(function(b){
    b.addEventListener('click', function(){
        var i = document.getElementById(b.getAttribute('data-for'));
        i.type = (i.type === 'password') ? 'text' : 'password';
    });
});
var p1 = document.getElementById('password'), p2 = document.getElementById('password2');
var btn = document.getElementById('btn'), medidor = document.getElementById('medidor');
var reglas = {
    len:   function(v){ return v.length >= 8; },
    upper: function(v){ return /\p{Lu}/u.test(v); },
    lower: function(v){ return /\p{Ll}/u.test(v); },
    num:   function(v){ return /\d/.test(v); },
    spec:  function(v){ return /[^\p{L}\p{N}]/u.test(v); }
};
function revisar(){
    var ok = 0, total = 0;
    document.querySelectorAll('#reglas li').forEach(function(li){
        var cumple = reglas[li.getAttribute('data-r')](p1.value);
        li.classList.toggle('ok', cumple);
        total++; if (cumple) ok++;
    });
    medidor.style.width = (ok / total * 100) + '%';
    medidor.style.background = ok <= 2 ? '#e63946' : (ok < total ? '#e08a1e' : '#1f9d6b');
    btn.disabled = !(ok === total && p1.value === p2.value && p2.value.length > 0);
}
p1.addEventListener('input', revisar);
p2.addEventListener('input', revisar);
revisar();
</script>
<?php endif; ?>
</body>
</html>