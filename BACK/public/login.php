<?php
require_once "../config/whatsapp_bot.php";
session_start();

// Generar Token CSRF para evitar ataques de falsificación de peticiones
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Cabeceras de Seguridad HTTP (Mitigación de XSS, Clickjacking y Sniffing)
header("X-Frame-Options: DENY");
header("X-XSS-Protection: 1; mode=block");
header("X-Content-Type-Options: nosniff");
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://www.google.com/recaptcha/ https://www.gstatic.com/recaptcha/; frame-src https://www.google.com/recaptcha/ https://recaptcha.google.com/recaptcha/; style-src 'self' 'unsafe-inline';");

// Si ya inició sesión, lo evaluamos según su rol y lo enviamos a su módulo específico
if (!empty($_SESSION['user'])) {
    $rol = strtolower(trim($_SESSION['user']['rol'] ?? ($_SESSION['user']['permiso'] ?? 'usuario')));
    if (in_array($rol, ['admin', 'medico', 'laboratorio', 'recepcion', 'gestor'], true)) {
        if ($rol === 'laboratorio') {
            $destino = 'dashboard_admin.php';
        } elseif ($rol === 'recepcion') {
            $destino = 'dashboard_admin.php';
            
        }elseif ($rol === 'gestor') {
            $destino = 'gestion_usuarios.php';
        } 
        else {
            $destino = 'dashboard_admin.php';
        }
    } else {
        $destino = 'dashboard.php';
    }
    header("Location: $destino");
    exit;
}

// Mensajes y redirecciones de error
$error = '';
if (!empty($_SESSION['error'])) { $error = $_SESSION['error']; unset($_SESSION['error']); }
elseif (isset($_GET['error'])) { $error = 'Correo o contraseña incorrectos. Por favor verifique sus datos.'; }

$registrado = isset($_GET['registrado']);
$reset      = isset($_GET['reset']);
$bloqueado  = isset($_GET['bloqueado']) || !empty($_SESSION['bloqueado']);
if (!empty($_SESSION['bloqueado'])) { unset($_SESSION['bloqueado']); }
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Iniciar sesión · ATR </title>
<!-- Google reCAPTCHA v2 API -->
<script src="https://www.google.com/recaptcha/api.js" async defer></script>
<style>
/* :root{--red:#c1121f;--red-dark:#8f0d1f;--red-light:#e63946;--red-soft:#fdecee;--ink:#2b2d42;--muted:#6c757d;--bg:#fbf7f6} color rojo*/
:root {
    --red: #368F91;
    --red-dark: #368F91;
    --red-light: #4BAFB0;
    --red-soft: #D0F8F0;

    --ink: #2b2d42;
    --muted: #6c757d;
    --bg: #fbf7f6;
}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:"Segoe UI",Roboto,Arial,sans-serif;color:var(--ink);background:var(--bg)}
a{text-decoration:none;color:inherit}
svg.i{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;display:block}

.auth{display:grid;grid-template-columns:1.05fr .95fr;min-height:100vh}

/* ---------- PANEL IZQUIERDO ANIMADO ---------- */
.side{position:relative;overflow:hidden;color:#fff;padding:56px 60px;display:flex;flex-direction:column;justify-content:space-between;    background: linear-gradient(
        140deg,
        #368F91,
        #4BAFB0 45%,
        #368F91
    );
    background-size: 160% 160%;
    animation: fondo 14s ease-in-out infinite alternate;}
.side::before{content:"";position:absolute;width:520px;height:520px;border-radius:50%;background: rgba(208,248,240,.18);;right:-190px;top:-170px;animation:flota 16s ease-in-out infinite alternate}
.side::after{content:"";position:absolute;width:340px;height:340px;border-radius:50%;.side::after {
    background: rgba(208,248,240,.13);
}   ;left:-120px;bottom:-130px;animation:flota 19s ease-in-out infinite alternate-reverse}
.side .mark{position:absolute;right:50px;bottom:60px;width:210px;height:210px;opacity:.13;z-index:0;animation:latido 2.4s ease-in-out infinite}
.side .mark svg{width:100%;height:100%;fill:#fff;stroke:none}
.side > *{position:relative;z-index:1}

.brand{display:flex;align-items:center;gap:12px;font-weight:800;font-size:20px;letter-spacing:.6px}
.brand .lg{width:44px;height:44px;border-radius:12px;background:rgba(255,255,255,.18);display:flex;align-items:center;justify-content:center;animation:latido 2.4s ease-in-out infinite}
.brand .lg svg.i{width:24px;height:24px}

.hero h1{font-size:40px;line-height:1.15;margin-bottom:16px;font-weight:800;animation:entra .8s ease backwards .1s}
.hero p{font-size:17px;opacity:.92;max-width:460px;margin-bottom:30px;animation:entra .8s ease backwards .25s}
.points{list-style:none}
.points li{display:flex;align-items:center;gap:14px;margin-bottom:14px;font-size:16px;animation:entra .7s ease backwards}
.points li:nth-child(1){animation-delay:.45s}
.points li:nth-child(2){animation-delay:.6s}
.points li:nth-child(3){animation-delay:.75s}
.points .ck{width:30px;height:30px;border-radius:50%;background:rgba(255,255,255,.2);display:flex;align-items:center;justify-content:center;flex-shrink:0}
.points .ck svg.i{width:16px;height:16px;stroke-width:3}
.foot{font-size:13.5px;opacity:.8}

/* ELEMENTOS DINÁMICOS DEL FLUIDO SANGUÍNEO Y ECG */
.side .gotas,.side .celulas,.side .ola,.side .ecg,.side .pulso{position:absolute;pointer-events:none;z-index:0}
.side .gotas,.side .celulas{inset:0;overflow:hidden}

.gota{position:absolute;bottom:-70px;width:var(--s);height:var(--s);background:rgba(255,255,255,.17);border-radius:0 50% 50% 50%;transform:rotate(45deg);opacity:0;animation:subir linear infinite}
.gota::after{content:"";position:absolute;left:24%;top:24%;width:22%;height:22%;border-radius:50%;background:rgba(255,255,255,.55)}

.cel{position:absolute;left:-130px;top:var(--y);width:var(--t);height:var(--t);border-radius:50%;
      background: radial-gradient( circle at 50% 50%,
        rgba(54,143,145,.65) 0 22%,
        rgba(208,248,240,.35) 36% 100%
    );

    box-shadow:
        inset 0 0 0 2px rgba(208,248,240,.35),
        0 0 18px rgba(208,248,240,.18);

    filter: blur(var(--b,0px));
    animation: deriva var(--d) linear infinite;
    animation-delay: var(--r);}

.side .ola{left:0;bottom:0;width:100%;height:130px;overflow:hidden}
.ola svg{position:absolute;left:0;bottom:0;width:200%;height:100%}
.ola .o1{animation:ola 14s linear infinite}
.ola .o2{animation:ola 22s linear infinite reverse}

.side .ecg{left:0;right:0;bottom:135px;width:100%;height:auto;opacity:.55;overflow:visible}
.ecg path{fill:none;stroke:#fff;stroke-width:3;stroke-linecap:round;stroke-linejoin:round;stroke-dasharray:1000;stroke-dashoffset:1000;animation:trazo 5s linear infinite}
.ecg circle{fill:#fff;filter:drop-shadow(0 0 6px #fff) drop-shadow(0 0 14px rgba(255,255,255,.9))}

.side .pulso{right:50px;bottom:60px;width:210px;height:210px}
.pulso span{position:absolute;inset:0;border-radius:50%;border:2px solid rgba(255,255,255,.45);opacity:0;animation:onda 3.6s ease-out infinite}
.pulso span:nth-child(2){animation-delay:1.2s}
.pulso span:nth-child(3){animation-delay:2.4s}

/* ---------- PANEL DERECHO DE FORMULARIO ---------- */
.main{display:flex;align-items:center;justify-content:center;padding:40px 24px}
.box{width:100%;max-width:430px}
.mbrand{display:none;align-items:center;gap:10px;color:var(--red);font-weight:800;font-size:19px;margin-bottom:28px}
.mbrand .lg{width:40px;height:40px;border-radius:11px;background:linear-gradient(135deg,var(--red-light),var(--red-dark));color:#fff;display:flex;align-items:center;justify-content:center}
.box h2{font-size:32px;font-weight:800;margin-bottom:6px;animation:entra .6s ease backwards .1s}
.box .sub{color:var(--muted);font-size:15.5px;margin-bottom:28px;animation:entra .6s ease backwards .2s}

/* ALERTAS ACCESIBLES DE ALTO CONTRASTE */
.alert{padding:16px 18px;border-radius:14px;margin-bottom:22px;font-size:14px;font-weight:700;display:flex;align-items:center;gap:12px;line-height:1.4}
.alert.err{background:#fef2f2;color:#991b1b;border:2px solid #fca5a5;box-shadow:0 6px 16px rgba(220,38,38,0.08);}
.alert.ok{background:#f0fdf4;color:#166534;border:2px solid #86efac;box-shadow:0 6px 16px rgba(22,101,52,0.08);}
.alert.warn{background:#fffbeb;color:#92400e;border:2px solid #fcd34d;box-shadow:0 6px 16px rgba(217,119,6,0.08);}

.field{margin-bottom:20px}
.field label{display:block;font-size:14px;font-weight:800;margin-bottom:8px;color:#0f172a}
.wrap{position:relative}
.wrap .lead{position:absolute;left:15px;top:50%;transform:translateY(-50%);color:#64748b;pointer-events:none;transition:.2s}
.wrap input{width:100%;padding:15px 46px 15px 46px;border:2px solid #cbd5e1;border-radius:14px;font-size:16px;font-weight:600;font-family:inherit;background:#fff;color:var(--ink);outline:none;transition:.2s}
.wrap input:focus{border-color:var(--red);box-shadow:0 0 0 4px rgba(193,18,31,.15)}
.wrap input:focus ~ .lead{color:var(--red)}
.wrap .eye{position:absolute;right:8px;top:50%;transform:translateY(-50%);width:40px;height:40px;border:none;background:none;color:#64748b;cursor:pointer;border-radius:10px;display:flex;align-items:center;justify-content:center}
.wrap .eye:hover{color:var(--red);background:var(--red-soft)}

.recaptcha-wrapper{display:flex;justify-content:center;margin:15px 0 20px;}

.btn{position:relative;overflow:hidden;width:100%;margin-top:10px;padding:16px;border:none;border-radius:30px;background:linear-gradient(135deg,var(--red-light),var(--red));color:#fff;font-size:16.5px;font-weight:800;font-family:inherit;cursor:pointer;transition:.2s;box-shadow:0 8px 20px rgba(193,18,31,.3);animation:entra .6s ease backwards .5s}
.btn::after{content:"";position:absolute;top:0;left:-70%;width:40%;height:100%;background:linear-gradient(90deg,transparent,rgba(255,255,255,.4),transparent);transform:skewX(-20deg);animation:brillo 4.5s ease-in-out infinite}
.btn:hover{transform:translateY(-2px);box-shadow:0 12px 26px rgba(193,18,31,.4)}

.forgot{text-align:right;margin:-4px 0 14px;font-size:14.5px;animation:entra .6s ease backwards .45s}
.forgot a{color:var(--red);font-weight:700}
.forgot a:hover{text-decoration:underline}
.alt{text-align:center;margin-top:28px;font-size:15.5px;color:var(--muted);animation:entra .6s ease backwards .6s}
.alt a{color:var(--red);font-weight:800}
.alt a:hover{text-decoration:underline}

/* ---------- KEYFRAMES ---------- */
@keyframes subir{0%{transform:translate(0,0) rotate(45deg);opacity:0}12%{opacity:1}85%{opacity:.9}100%{transform:translate(var(--dx,0),-115vh) rotate(45deg);opacity:0}}
@keyframes deriva{0%{transform:translate(0,0)}25%{transform:translate(16vw,var(--o))}50%{transform:translate(32vw,0)}75%{transform:translate(47vw,calc(var(--o) * -1))}100%{transform:translate(64vw,0)}}
@keyframes ola{from{transform:translateX(0)}to{transform:translateX(-50%)}}
@keyframes trazo{0%{stroke-dashoffset:1000;opacity:1}88%{stroke-dashoffset:0;opacity:1}100%{stroke-dashoffset:0;opacity:0}}
@keyframes onda{0%{transform:scale(.7);opacity:.7}100%{transform:scale(2.3);opacity:0}}
@keyframes latido{0%,100%{transform:scale(1)}14%{transform:scale(1.12)}28%{transform:scale(1)}42%{transform:scale(1.07)}56%{transform:scale(1)}}
@keyframes flota{from{transform:translate(0,0)}to{transform:translate(-40px,30px)}}
@keyframes fondo{from{background-position:0% 0%}to{background-position:100% 100%}}
@keyframes entra{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:none}}
@keyframes brillo{0%,55%{left:-70%}100%{left:140%}}

@media(prefers-reduced-motion:reduce){
    .side,.side::before,.side::after,.brand .lg,.side .mark,.gota,.cel,.ola svg,.ecg path,.pulso span,
    .hero h1,.hero p,.points li,.box h2,.box .sub,.box .field,.box .forgot,.box .btn,.box .alt,.btn::after{animation:none!important}
    .gota,.cel,.pulso,.ecg circle{display:none}
    .ecg path{stroke-dashoffset:0}
}

@media(max-width:900px){
    .auth{grid-template-columns:1fr}
    .side{display:none}
    .mbrand{display:flex}
    .main{align-items:flex-start;padding-top:46px}
}
</style>
</head>
<body>
<svg xmlns="http://www.w3.org/2000/svg" style="display:none" aria-hidden="true">
    <symbol id="i-mail" viewBox="0 0 24 24"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></symbol>
    <symbol id="i-lock" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></symbol>
    <symbol id="i-user" viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></symbol>
    <symbol id="i-eye" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></symbol>
    <symbol id="i-drop" viewBox="0 0 24 24"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></symbol>
    <symbol id="i-check" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></symbol>
    <symbol id="i-alert" viewBox="0 0 24 24"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></symbol>
    <symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></symbol>
</svg>

<div class="auth">
    <aside class="side">
        <!-- ANIMACIONES DE GOTAS Y CÉLULAS SANGUÍNEAS -->
        <div class="gotas" aria-hidden="true">
            <span class="gota" style="left:4%;--s:36px;--dx:35px;animation-duration:16s;animation-delay:-6.3s"></span>
            <span class="gota" style="left:9%;--s:18px;--dx:38px;animation-duration:17s;animation-delay:-6.7s"></span>
            <span class="gota" style="left:16%;--s:14px;--dx:-29px;animation-duration:16s;animation-delay:-4.2s"></span>
            <span class="gota" style="left:26%;--s:14px;--dx:17px;animation-duration:18s;animation-delay:-13.8s"></span>
            <span class="gota" style="left:33%;--s:18px;--dx:27px;animation-duration:18s;animation-delay:-0.2s"></span>
            <span class="gota" style="left:36%;--s:14px;--dx:-10px;animation-duration:9s;animation-delay:-2.7s"></span>
            <span class="gota" style="left:47%;--s:14px;--dx:35px;animation-duration:16s;animation-delay:-4.6s"></span>
            <span class="gota" style="left:51%;--s:36px;--dx:23px;animation-duration:12s;animation-delay:-9.0s"></span>
            <span class="gota" style="left:57%;--s:14px;--dx:12px;animation-duration:16s;animation-delay:-9.2s"></span>
            <span class="gota" style="left:68%;--s:14px;--dx:-11px;animation-duration:13s;animation-delay:-4.4s"></span>
            <span class="gota" style="left:75%;--s:22px;--dx:-27px;animation-duration:9s;animation-delay:-1.0s"></span>
            <span class="gota" style="left:81%;--s:14px;--dx:-38px;animation-duration:13s;animation-delay:-5.4s"></span>
            <span class="gota" style="left:85%;--s:18px;--dx:-34px;animation-duration:12s;animation-delay:-13.0s"></span>
            <span class="gota" style="left:95%;--s:28px;--dx:32px;animation-duration:15s;animation-delay:-5.9s"></span>
        </div>
        <div class="celulas" aria-hidden="true">
            <span class="cel" style="--y:8%;--t:34px;--b:1px;--d:36s;--r:-3.1s;--o:20px"></span>
            <span class="cel" style="--y:17%;--t:26px;--b:2px;--d:50s;--r:-46.1s;--o:14px"></span>
            <span class="cel" style="--y:27%;--t:34px;--b:0px;--d:26s;--r:-1.6s;--o:25px"></span>
            <span class="cel" style="--y:38%;--t:34px;--b:3px;--d:32s;--r:-14.3s;--o:16px"></span>
            <span class="cel" style="--y:49%;--t:34px;--b:2px;--d:46s;--r:-17.7s;--o:22px"></span>
            <span class="cel" style="--y:59%;--t:58px;--b:0px;--d:26s;--r:-7.0s;--o:19px"></span>
            <span class="cel" style="--y:70%;--t:26px;--b:0px;--d:31s;--r:-12.2s;--o:13px"></span>
            <span class="cel" style="--y:80%;--t:26px;--b:0px;--d:32s;--r:-14.1s;--o:10px"></span>
            <span class="cel" style="--y:90%;--t:74px;--b:1px;--d:52s;--r:-15.4s;--o:12px"></span>
        </div>
        <div class="ola" aria-hidden="true">
            <svg class="o2" viewBox="0 0 1200 130" preserveAspectRatio="none"><path fill="rgba(255,255,255,.07)" d="M0 70 Q75 35 150 70 T300 70 T450 70 T600 70 T750 70 T900 70 T1050 70 T1200 70 V130 H0Z"/></svg>
            <svg class="o1" viewBox="0 0 1200 130" preserveAspectRatio="none"><path fill="rgba(255,255,255,.11)" d="M0 88 Q75 58 150 88 T300 88 T450 88 T600 88 T750 88 T900 88 T1050 88 T1200 88 V130 H0Z"/></svg>
        </div>
        <svg class="ecg" viewBox="0 0 700 120" aria-hidden="true">
            <path id="ecgRuta" pathLength="1000" d="M0 60 L120 60 L150 60 L170 18 L196 104 L222 38 L242 60 L400 60 L430 60 L450 18 L476 104 L502 38 L522 60 L700 60"/>
            <circle r="5"><animateMotion dur="5s" repeatCount="indefinite" calcMode="linear"><mpath href="#ecgRuta"/></animateMotion></circle>
        </svg>
        <div class="pulso" aria-hidden="true"><span></span><span></span><span></span></div>

        <div class="brand"><span class="lg"><svg class="i"><use href="#i-drop"/></svg></span>ATR: MEDIC CENTER</div>

        <div class="hero">
            <h1>ALTA TECNOLOGIA EN RESONANCIA Y SERVICIOS MEDICOS</h1>
            <p>Especialistas en Servicios de Imagenología y Equipamiento Médico..</p>
            <ul class="points">
                <li><span class="ck"><svg class="i"><use href="#i-check"/></svg></span>Control de Inventario</li>
<!--                 <li><span class="ck"><svg class="i"><use href="#i-check"/></svg></span>Consulta tu historial de donaciones</li>
                <li><span class="ck"><svg class="i"><use href="#i-check"/></svg></span>Conoce los requisitos y a quién puedes ayudar</li> -->
            </ul>
        </div>

        <div class="foot">SECUREBLOOD</div>
        <div class="mark"><svg viewBox="0 0 24 24"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg></div>
    </aside>

    <main class="main">
        <div class="box">
            <div class="mbrand"><span class="lg"><svg class="i"><use href="#i-drop"/></svg></span>ATR: MEDIC CENTER</div>

            <h2>Iniciar sesión</h2>
            <p class="sub">Bienvenido de nuevo. Ingresa tus datos para continuar.</p>

            <?php if ($bloqueado): ?>
                <div class="alert err">
                    <svg class="i" style="flex-shrink:0"><use href="#i-shield"/></svg>
                    <span><strong>Por seguridad, tu cuenta ha sido bloqueada</strong> tras múltiples intentos fallidos. Un administrador ha sido notificado.</span>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert err">
                    <svg class="i" style="flex-shrink:0"><use href="#i-alert"/></svg>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
            <?php endif; ?>
            
            <?php if ($registrado): ?>
                <div class="alert ok">
                    <svg class="i" style="flex-shrink:0"><use href="#i-check"/></svg>
                    <span>Tu cuenta fue creada exitosamente. Ya puedes iniciar sesión.</span>
                </div>
            <?php endif; ?>
            
            <?php if ($reset): ?>
                <div class="alert ok">
                    <svg class="i" style="flex-shrink:0"><use href="#i-check"/></svg>
                    <span>Tu contraseña fue actualizada correctamente. Ya puedes iniciar sesión.</span>
                </div>
            <?php endif; ?>

            <form action="../controllers/AuthController.php" method="POST">
                <input type="hidden" name="action" value="login">
                
                <!-- Token CSRF -->
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

                <div class="field">
                    <label for="correo">Correo electrónico *</label>
                    <div class="wrap">
                        <input type="email" id="correo" name="correo" placeholder="ejemplo@correo.com" autocomplete="email" required>
                        <span class="lead"><svg class="i"><use href="#i-mail"/></svg></span>
                    </div>
                </div>

                <div class="field">
                    <label for="password">Contraseña *</label>
                    <div class="wrap">
                        <input type="password" id="password" name="password" placeholder="Tu contraseña" autocomplete="current-password" required>
                        <span class="lead"><svg class="i"><use href="#i-lock"/></svg></span>
                        <button type="button" class="eye" data-for="password" aria-label="Mostrar u ocultar contraseña"><svg class="i"><use href="#i-eye"/></svg></button>
                    </div>
                </div>

                <div class="forgot"><a href="olvide_password.php">¿Olvidaste tu contraseña?</a></div>

                <!-- Google reCAPTCHA v2 -->
                <div class="recaptcha-wrapper" style="display:none;">
                    <div class="g-recaptcha" data-sitekey="6LdtBwMuAAAAAJstjciLgt9L0qcTHV-5pE0_qGfF"></div>
                </div>

                <button type="submit" class="btn">Iniciar sesión</button>
            </form>

            <p class="alt">¿Aún no tienes cuenta? <a href="register.php">Regístrate aquí</a></p>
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