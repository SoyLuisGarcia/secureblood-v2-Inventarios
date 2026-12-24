<?php
session_start();
require_once "../config/database.php";
// require_once "../config/mail.php"; // Comentado temporalmente

$db = $conexion;
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Si ya inició sesión, redireccionar al panel correspondiente
if (!empty($_SESSION['user'])) {
    $destino = (($_SESSION['user']['permiso'] ?? '') === 'admin') ? 'dashboard_admin.php' : 'dashboard.php';
    header("Location: $destino");
    exit;
}

/* ---------- Ajustes de seguridad ---------- */
const CODIGO_VIGENCIA_MIN = 10;   // minutos que dura el código
const CODIGO_MAX_INTENTOS = 5;    // intentos permitidos por código
const REENVIO_ESPERA_SEG  = 60;   // segundos entre un envío y el siguiente
const MAX_ENVIOS          = 5;    // envíos máximos por registro

/* ---------- Funciones de sanitización y validación ---------- */
function sanitizarNombre($nombre)
{
    $clean = preg_replace('/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s\.\'-]/u', '', (string)$nombre);
    return mb_convert_case(mb_strtolower(trim($clean), 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
}

function validarPassword($p)
{
    $faltan = [];
    if (mb_strlen($p) < 8)                    $faltan[] = 'mínimo 8 caracteres';
    if (strlen($p) > 72)                      $faltan[] = 'máximo 72 caracteres';
    if (!preg_match('/\p{Lu}/u', $p))         $faltan[] = 'una letra mayúscula';
    if (!preg_match('/\p{Ll}/u', $p))         $faltan[] = 'una letra minúscula';
    if (!preg_match('/\d/', $p))              $faltan[] = 'un número';
    if (!preg_match('/[^\p{L}\p{N}]/u', $p))  $faltan[] = 'un carácter especial';
    return $faltan;
}

function valorColumna(PDO $db, $col, $rol)
{
    $c = $db->query("SHOW COLUMNS FROM users LIKE '$col'")->fetch(PDO::FETCH_ASSOC);
    if (!$c) return null;
    if (stripos($c['Type'], 'enum(') === 0) {
        preg_match_all("/'([^']*)'/", $c['Type'], $m);
        $vals = $m[1];
        if (in_array($rol, $vals, true)) return $rol;
        foreach (['usuario', 'user', 'paciente', 'donante'] as $v) { if (in_array($v, $vals, true)) return $v; }
        foreach ($vals as $v) { if ($v !== 'admin') return $v; }
    }
    return $rol;
}

function prepararPassword(PDO $db, $plain)
{
    $hay = $db->query('SELECT COUNT(*) FROM users WHERE password LIKE \'$2y$%\' OR password LIKE \'$2a$%\'')->fetchColumn();
    return $hay ? password_hash($plain, PASSWORD_DEFAULT) : $plain;
}

function enmascarar($correo)
{
    [$u, $d] = explode('@', $correo, 2) + ['', ''];
    return mb_substr($u, 0, 2) . str_repeat('*', max(1, mb_strlen($u) - 2)) . '@' . $d;
}

function enviarCodigo($correo, $nombre, $codigo)
{
    [$html, $texto] = correoCodigoVerificacion($nombre, $codigo, CODIGO_VIGENCIA_MIN);
    return enviarCorreo($correo, 'Tu código de verificación - Banco de Sangre', $html, $texto);
}

function nuevoPendiente($nombre, $correo, $passwordDb, $codigo, $envios)
{
    return [
        'nombre' => $nombre, 'correo' => $correo, 'password_db' => $passwordDb,
        'code_hash' => password_hash($codigo, PASSWORD_DEFAULT),
        'expira' => time() + CODIGO_VIGENCIA_MIN * 60,
        'intentos' => 0, 'envios' => $envios, 'ultimo_envio' => time(),
    ];
}

function volver() { header("Location: register.php"); exit; }

/* ---------- Estado ---------- */
if (empty($_SESSION['csrf_reg'])) { $_SESSION['csrf_reg'] = bin2hex(random_bytes(16)); }
$token = $_SESSION['csrf_reg'];

$msg = $_SESSION['reg_msg'] ?? null;
unset($_SESSION['reg_msg']);

$errores = [];
$vals = ['nombre' => '', 'correo' => ''];

/* ---------- Procesar formularios ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($token, $_POST['token'] ?? '')) {
        $_SESSION['reg_msg'] = ['err', 'La sesión expiró. Intenta de nuevo.'];
        volver();
    }

    $accion = $_POST['accion'] ?? '';
    $pend   = $_SESSION['reg_pend'] ?? null;

    /* Paso 1: validar datos y enviar el código */
    if ($accion === 'enviar') {
        $nombreRaw = trim($_POST['nombre'] ?? '');
        $nombre    = sanitizarNombre($nombreRaw);
        $correo    = strtolower(trim($_POST['correo'] ?? ''));
        $pass      = $_POST['password'] ?? '';
        $pass2     = $_POST['password2'] ?? '';
        $vals      = ['nombre' => $nombre, 'correo' => $correo];

        if (empty($nombre))                                         $errores[] = 'Escribe tu nombre completo (solo letras).';
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL))            $errores[] = 'Escribe un correo electrónico válido.';

        $faltan = validarPassword($pass);
        if ($faltan)            $errores[] = 'La contraseña requiere: ' . implode(', ', $faltan) . '.';
        if ($pass !== $pass2)   $errores[] = 'Las contraseñas no coinciden.';

        if (!$errores) {
            $st = $db->prepare("SELECT COUNT(*) FROM users WHERE LOWER(correo) = ?");
            $st->execute([$correo]);
            if ($st->fetchColumn() > 0) $errores[] = 'Este correo ya está registrado. Puedes iniciar sesión.';
        }

        /* --- CÓDIGO ORIGINAL COMENTADO (VERIFICACIÓN POR CORREO) ---
        if (!$errores) {
            $codigo = (string)random_int(100000, 999999);
            [$ok, $detalle] = enviarCodigo($correo, $nombre, $codigo);
            if (!$ok) {
                $errores[] = 'No se pudo enviar el correo de verificación. Revisa que el correo esté bien escrito e inténtalo de nuevo.'
                           . (MAIL_DEBUG ? ' Detalle técnico: ' . $detalle : '');
            } else {
                $_SESSION['reg_pend'] = nuevoPendiente($nombre, $correo, prepararPassword($db, $pass), $codigo, 1);
                $_SESSION['reg_msg']  = ['ok', '[MODO PRUEBA] Tu código de verificación es: ' . $codigo];
                volver();
            }
        }
        ------------------------------------------------------------ */

        // REGISTRO DIRECTO TEMPORAL (sin correo)
        if (!$errores) {
            try {
                $campos = [
                    'nombre'   => $nombre,
                    'correo'   => $correo,
                    'password' => prepararPassword($db, $pass),
                ];
                $vr = valorColumna($db, 'rol', 'usuario');     if ($vr !== null) $campos['rol'] = $vr;
                $vp = valorColumna($db, 'permiso', 'usuario'); if ($vp !== null) $campos['permiso'] = $vp;

                $sql = "INSERT INTO users(`" . implode('`,`', array_keys($campos)) . "`) VALUES(" . rtrim(str_repeat('?,', count($campos)), ',') . ")";
                $db->prepare($sql)->execute(array_values($campos));

                header("Location: login.php?registrado=1");
                exit;
            } catch (PDOException $ex) {
                $errores[] = 'No se pudo crear la cuenta. Intenta de nuevo.';
            }
        }
    }

    /* Paso 2: comprobar el código y crear la cuenta */
    if ($accion === 'verificar') {
        if (!$pend) {
            $_SESSION['reg_msg'] = ['err', 'Tu verificación expiró. Vuelve a registrarte.'];
            volver();
        } elseif (time() > $pend['expira']) {
            $_SESSION['reg_msg'] = ['err', 'El código expiró. Solicita uno nuevo.'];
            volver();
        } elseif ($pend['intentos'] >= CODIGO_MAX_INTENTOS) {
            $_SESSION['reg_msg'] = ['err', 'Demasiados intentos fallidos. Solicita un nuevo código.'];
            volver();
        } else {
            $_SESSION['reg_pend']['intentos']++;
            $cod = preg_replace('/\D/', '', $_POST['codigo'] ?? '');

            if (!password_verify($cod, $pend['code_hash'])) {
                $quedan = CODIGO_MAX_INTENTOS - $_SESSION['reg_pend']['intentos'];
                $_SESSION['reg_msg'] = ['err', 'Código incorrecto. ' . ($quedan > 0 ? "Te quedan $quedan intento(s)." : 'Solicita un nuevo código.')];
                volver();
            }

            // Código correcto: se crea la cuenta
            try {
                $st = $db->prepare("SELECT COUNT(*) FROM users WHERE LOWER(correo) = ?");
                $st->execute([$pend['correo']]);
                if ($st->fetchColumn() > 0) {
                    unset($_SESSION['reg_pend']);
                    $_SESSION['reg_msg'] = ['err', 'Este correo ya fue registrado. Inicia sesión.'];
                    volver();
                }

                $campos = ['nombre' => $pend['nombre'], 'correo' => $pend['correo'], 'password' => $pend['password_db']];
                $vr = valorColumna($db, 'rol', 'usuario');     if ($vr !== null) $campos['rol'] = $vr;
                $vp = valorColumna($db, 'permiso', 'usuario'); if ($vp !== null) $campos['permiso'] = $vp;

                $sql = "INSERT INTO users(`" . implode('`,`', array_keys($campos)) . "`) VALUES(" . rtrim(str_repeat('?,', count($campos)), ',') . ")";
                $db->prepare($sql)->execute(array_values($campos));

                unset($_SESSION['reg_pend']);
                header("Location: login.php?registrado=1");
                exit;
            } catch (PDOException $ex) {
                $_SESSION['reg_msg'] = ['err', 'No se pudo crear la cuenta. Intenta de nuevo.'];
                volver();
            }
        }
    }

    /* Reenviar código */
    if ($accion === 'reenviar') {
        if (!$pend) {
            $_SESSION['reg_msg'] = ['err', 'Tu verificación expiró. Vuelve a registrarte.'];
        } elseif (time() - $pend['ultimo_envio'] < REENVIO_ESPERA_SEG) {
            $_SESSION['reg_msg'] = ['err', 'Espera un momento antes de pedir otro código.'];
        } elseif ($pend['envios'] >= MAX_ENVIOS) {
            $_SESSION['reg_msg'] = ['err', 'Alcanzaste el límite de envíos. Inicia el registro de nuevo más tarde.'];
        } else {
            $codigo = (string)random_int(100000, 999999);
            [$ok, $detalle] = enviarCodigo($pend['correo'], $pend['nombre'], $codigo);
            if ($ok) {
                $_SESSION['reg_pend'] = nuevoPendiente($pend['nombre'], $pend['correo'], $pend['password_db'], $codigo, $pend['envios'] + 1);
                $_SESSION['reg_msg']  = ['ok', 'Te enviamos un nuevo código de verificación.'];
            } else {
                $_SESSION['reg_msg'] = ['err', 'No se pudo enviar el correo.' . (MAIL_DEBUG ? ' Detalle técnico: ' . $detalle : '')];
            }
        }
        volver();
    }

    /* Usar otro correo */
    if ($accion === 'cancelar') {
        unset($_SESSION['reg_pend']);
        volver();
    }
}

$pend = $_SESSION['reg_pend'] ?? null;
$paso = $pend ? 2 : 1;
$espera = $pend ? max(0, REENVIO_ESPERA_SEG - (time() - $pend['ultimo_envio'])) : 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Registrarse · Banco de Sangre</title>
<style>
/* :root{--red:#c1121f;--red-dark:#8f0d1f;--red-light:#e63946;--red-soft:#fdecee;--ink:#2b2d42;--muted:#6c757d;--bg:#fbf7f6} */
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
/* .side{position:relative;overflow:hidden;color:#fff;padding:56px 60px;display:flex;flex-direction:column;justify-content:space-between;background:linear-gradient(140deg,#5e0914,#a50f1d 45%,#e63946);background-size:160% 160%;animation:fondo 14s ease-in-out infinite alternate} */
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

/* ELEMENTOS DINÁMICOS DE SANGRE Y ECG */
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

/* ---------- PANEL DERECHO ---------- */
.main{display:flex;align-items:center;justify-content:center;padding:40px 24px}
.box{width:100%;max-width:440px}
.mbrand{display:none;align-items:center;gap:10px;color:var(--red);font-weight:800;font-size:19px;margin-bottom:28px}
.mbrand .lg{width:40px;height:40px;border-radius:11px;background:linear-gradient(135deg,var(--red-light),var(--red-dark));color:#fff;display:flex;align-items:center;justify-content:center}
.box h2{font-size:32px;font-weight:800;margin-bottom:6px;animation:entra .6s ease backwards .1s}
.box .sub{color:var(--muted);font-size:15.5px;margin-bottom:28px;animation:entra .6s ease backwards .2s}

.alert{padding:16px 18px;border-radius:14px;margin-bottom:22px;font-size:15px;font-weight:700;display:flex;align-items:center;gap:12px;}
.alert.err{background:#fef2f2;color:#991b1b;border:2.5px solid #fca5a5;box-shadow:0 6px 16px rgba(220,38,38,0.08);}
.alert.ok{background:#f0fdf4;color:#166534;border:2.5px solid #86efac;box-shadow:0 6px 16px rgba(22,101,52,0.08);}

.field{margin-bottom:18px}
.field label{display:block;font-size:14px;font-weight:800;margin-bottom:8px;color:#0f172a}
.wrap{position:relative}
.wrap .lead{position:absolute;left:15px;top:50%;transform:translateY(-50%);color:#64748b;pointer-events:none;transition:.2s}
.wrap input{width:100%;padding:15px 46px 15px 46px;border:2px solid #cbd5e1;border-radius:14px;font-size:15.5px;font-weight:600;font-family:inherit;background:#fff;color:var(--ink);outline:none;transition:.2s}
.wrap input:focus{border-color:var(--red);box-shadow:0 0 0 4px rgba(193,18,31,.15)}
.wrap input:focus ~ .lead{color:var(--red)}
.wrap .eye{position:absolute;right:8px;top:50%;transform:translateY(-50%);width:40px;height:40px;border:none;background:none;color:#64748b;cursor:pointer;border-radius:10px;display:flex;align-items:center;justify-content:center}
.wrap .eye:hover{color:var(--red);background:var(--red-soft)}
.hint{font-size:13px;color:var(--muted);margin-top:6px;font-weight:600}

.btn{position:relative;overflow:hidden;width:100%;margin-top:10px;padding:16px;border:none;border-radius:30px;background:linear-gradient(135deg,var(--red-light),var(--red));color:#fff;font-size:16.5px;font-weight:800;font-family:inherit;cursor:pointer;transition:.2s;box-shadow:0 8px 20px rgba(193,18,31,.3);animation:entra .6s ease backwards .5s}
.btn::after{content:"";position:absolute;top:0;left:-70%;width:40%;height:100%;background:linear-gradient(90deg,transparent,rgba(255,255,255,.4),transparent);transform:skewX(-20deg);animation:brillo 4.5s ease-in-out infinite}
.btn:hover{transform:translateY(-2px);box-shadow:0 12px 26px rgba(193,18,31,.4)}

.alt{text-align:center;margin-top:28px;font-size:15.5px;color:var(--muted);animation:entra .6s ease backwards .6s}
.alt a{color:var(--red);font-weight:800}
.alt a:hover{text-decoration:underline}

.steps{display:flex;align-items:center;gap:10px;margin-bottom:24px;font-size:14px;font-weight:800;color:#94a3b8}
.steps .s{display:flex;align-items:center;gap:8px}
.steps .n{width:28px;height:28px;border-radius:50%;background:#cbd5e1;color:#fff;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:800}
.steps .s.on{color:var(--red)}.steps .s.on .n{background:var(--red)}
.steps .s.done .n{background:#16a34a}.steps .s.done{color:#16a34a}
.steps .line{flex:1;height:2.5px;background:#e2e8f0;max-width:60px}
.rules{list-style:none;margin:12px 0 6px;padding:0}
.rules li{font-size:13.5px;color:#64748b;padding:4px 0 4px 26px;position:relative;font-weight:600;transition:.2s}
.rules li::before{content:"";position:absolute;left:4px;top:10px;width:10px;height:10px;border-radius:50%;background:#cbd5e1;transition:.2s}
.rules li.ok{color:#16a34a;font-weight:800}.rules li.ok::before{background:#16a34a}
.meter{height:8px;background:#e2e8f0;border-radius:6px;overflow:hidden;margin:10px 0 4px}
.meter i{display:block;height:100%;width:0;background:#e63946;transition:.25s}
.code input{text-align:center;font-size:32px;font-weight:800;letter-spacing:12px;padding:16px 10px;border:2px solid #cbd5e1;border-radius:16px}
.mailto{background:#f0f9ff;color:#0369a1;border:2px solid #bae6fd;border-radius:14px;padding:14px 18px;font-size:15px;font-weight:600;margin-bottom:22px}
.sec{display:flex;gap:12px;margin-top:16px}
.btn2{flex:1;padding:14px;border-radius:30px;border:2px solid #cbd5e1;background:#fff;color:#334155;font-size:14.5px;font-weight:800;font-family:inherit;cursor:pointer;transition:.2s}
.btn2:hover:not(:disabled){border-color:var(--red);color:var(--red)}
.btn2:disabled{opacity:.55;cursor:not-allowed}
.btn:disabled{opacity:.5;cursor:not-allowed;transform:none;box-shadow:none}
.alert.err ul{margin:8px 0 0 18px;font-size:14px}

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
    <symbol id="i-alert" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></symbol>
</svg>

<div class="auth">
    <aside class="side">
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

        <div class="brand"><span class="lg"><svg class="i"><use href="#i-drop"/></svg></span>ATR: DIAGNOSTIC CENTER</div>

        <div class="hero">
            <h1>ALTA TECNOLOGIA EN RESONANCIA Y SERVICIOS MEDICOS</h1>
            <p>Trabajamos para ser un aliado estratégico en la provisión de servicios de imagenología y equipamiento médico, ofreciendo soluciones confiables y tecnológicamente avanzadas</p>
            <ul class="points">
                <li><span class="ck"><svg class="i"><use href="#i-check"/></svg></span>Registro de nuevos usuarios</li>
<!--                 <li><span class="ck"><svg class="i"><use href="#i-check"/></svg></span>Consulta tu historial de donaciones</li>
                <li><span class="ck"><svg class="i"><use href="#i-check"/></svg></span>Conoce los requisitos y a quién puedes ayudar</li> -->
            </ul>
        </div>

        <div class="foot">Sistema de gestión de Inventario.</div>
        <div class="mark"><svg viewBox="0 0 24 24"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg></div>
    </aside>

    <main class="main">
        <div class="box">
            <div class="mbrand"><span class="lg"><svg class="i"><use href="#i-drop"/></svg></span>ATR: DIAGNOSTIC CENTER</div>

            <div class="steps">
                <div class="s <?= $paso === 1 ? 'on' : 'done' ?>"><span class="n">1</span>Tus datos</div>
                <div class="line"></div>
                <div class="s <?= $paso === 2 ? 'on' : '' ?>"><span class="n">2</span>Verificación</div>
            </div>

            <?php if ($msg): ?>
                <div class="alert <?= $msg[0] === 'ok' ? 'ok' : 'err' ?>">
                    <svg class="i" style="flex-shrink:0"><use href="<?= $msg[0] === 'ok' ? '#i-check' : '#i-alert' ?>"/></svg>
                    <span><?= htmlspecialchars($msg[1]) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($errores): ?>
                <div class="alert err">
                    <svg class="i" style="flex-shrink:0"><use href="#i-alert"/></svg>
                    <div>
                        <?php if (count($errores) === 1): ?>
                            <?= htmlspecialchars($errores[0]) ?>
                        <?php else: ?>
                            Corrige los siguientes campos:
                            <ul><?php foreach ($errores as $er): ?><li><?= htmlspecialchars($er) ?></li><?php endforeach; ?></ul>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

<?php if ($paso === 1): ?>

            <h2>Crear cuenta</h2>
            <!-- <p class="sub">Te enviaremos un código a tu correo para verificar que existe.</p> --><p class="sub">Completa tus datos para crear tu cuenta.</p>

            <form method="POST" id="frmRegistro" autocomplete="off">
                <input type="hidden" name="accion" value="enviar">
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

                <div class="field">
                    <label for="nombre">Nombre completo * (Solo letras)</label>
                    <div class="wrap">
                        <input type="text" id="nombre" name="nombre" placeholder="Tu nombre completo" value="<?= htmlspecialchars($vals['nombre']) ?>" 
                               oninput="this.value = this.value.replace(/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s\.\'-]/g, '');" autocomplete="name" required>
                        <span class="lead"><svg class="i"><use href="#i-user"/></svg></span>
                    </div>
                </div>

                <div class="field">
                    <label for="correo">Correo electrónico *</label>
                    <div class="wrap">
                        <input type="email" id="correo" name="correo" placeholder="ejemplo@correo.com" value="<?= htmlspecialchars($vals['correo']) ?>" autocomplete="email" required>
                        <span class="lead"><svg class="i"><use href="#i-mail"/></svg></span>
                    </div>
                    <div class="hint">Debe ser un correo real donde puedas recibir el código.</div>
                </div>

                <div class="field">
                    <label for="password">Contraseña *</label>
                    <div class="wrap">
                        <input type="password" id="password" name="password" placeholder="Crea una contraseña segura" autocomplete="new-password" required>
                        <span class="lead"><svg class="i"><use href="#i-lock"/></svg></span>
                        <button type="button" class="eye" data-for="password" aria-label="Mostrar u ocultar contraseña"><svg class="i"><use href="#i-eye"/></svg></button>
                    </div>
                    <div class="meter"><i id="medidor"></i></div>
                    <ul class="rules" id="reglas">
                        <li data-r="len">Mínimo 8 caracteres</li>
                        <li data-r="upper">Una letra mayúscula</li>
                        <li data-r="lower">Una letra minúscula</li>
                        <li data-r="num">Un número</li>
                        <li data-r="spec">Un carácter especial (ej. ! @ # $ %)</li>
                    </ul>
                </div>

                <div class="field">
                    <label for="password2">Confirmar contraseña *</label>
                    <div class="wrap">
                        <input type="password" id="password2" name="password2" placeholder="Repite tu contraseña exactamente" autocomplete="new-password" required>
                        <span class="lead"><svg class="i"><use href="#i-lock"/></svg></span>
                        <button type="button" class="eye" data-for="password2" aria-label="Mostrar u ocultar contraseña"><svg class="i"><use href="#i-eye"/></svg></button>
                    </div>
                </div>

                <!-- <button type="submit" class="btn" id="btnEnviar">Enviar código de verificación</button> --><button type="submit" class="btn" id="btnEnviar">Crear cuenta</button>
            </form>

            <p class="alt">¿Ya tienes cuenta? <a href="login.php">Inicia sesión aquí</a></p>

<?php else: ?>

            <h2>Verifica tu correo</h2>
            <p class="sub">Escribe el código de 6 dígitos que enviamos a tu correo.</p>

            <div class="mailto">Enviado a <b><?= htmlspecialchars(enmascarar($pend['correo'])) ?></b>. El código vence en <?= CODIGO_VIGENCIA_MIN ?> minutos. Revisa la carpeta de correo no deseado (spam).</div>

            <form method="POST" autocomplete="off">
                <input type="hidden" name="accion" value="verificar">
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

                <div class="field code">
                    <div class="wrap">
                        <input type="text" id="codigo" name="codigo" placeholder="000000" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" autofocus required>
                    </div>
                </div>

                <button type="submit" class="btn">Verificar y crear cuenta</button>
            </form>

            <div class="sec">
                <form method="POST" style="flex:1;display:flex">
                    <input type="hidden" name="accion" value="reenviar">
                    <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                    <button type="submit" class="btn2" id="btnReenviar" <?= $espera > 0 ? 'disabled' : '' ?>>Reenviar código<span id="cuenta"><?= $espera > 0 ? ' (' . $espera . ')' : '' ?></span></button>
                </form>
                <form method="POST" style="flex:1;display:flex">
                    <input type="hidden" name="accion" value="cancelar">
                    <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                    <button type="submit" class="btn2">Usar otro correo</button>
                </form>
            </div>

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

<?php if ($paso === 1): ?>
var p1 = document.getElementById('password'), p2 = document.getElementById('password2');
var btn = document.getElementById('btnEnviar'), medidor = document.getElementById('medidor');
var reglas = {
    len:   function(v){ return v.length >= 8; },
    upper: function(v){ return /\p{Lu}/u.test(v); },
    lower: function(v){ return /\p{Ll}/u.test(v); },
    num:   function(v){ return /\d/.test(v); },
    spec:  function(v){ return /[^\p{L}\p{N}]/u.test(v); }
};
function revisar(){
    var v = p1.value, ok = 0, total = 0;
    document.querySelectorAll('#reglas li').forEach(function(li){
        var cumple = reglas[li.getAttribute('data-r')](v);
        li.classList.toggle('ok', cumple);
        total++; if (cumple) ok++;
    });
    medidor.style.width = (ok / total * 100) + '%';
    medidor.style.background = ok <= 2 ? '#e63946' : (ok < total ? '#e08a1e' : '#16a34a');

    var coincide = (p1.value === p2.value);
    p2.setCustomValidity(coincide ? '' : 'Las contraseñas no coinciden');
    btn.disabled = !(ok === total && coincide && p2.value.length > 0);
}
p1.addEventListener('input', revisar);
p2.addEventListener('input', revisar);
revisar();
<?php else: ?>
document.getElementById('codigo').addEventListener('input', function(){ this.value = this.value.replace(/[^0-9]/g, ''); });
var restante = <?= (int)$espera ?>;
if (restante > 0) {
    var b = document.getElementById('btnReenviar'), c = document.getElementById('cuenta');
    var t = setInterval(function(){
        restante--;
        if (restante <= 0) { clearInterval(t); b.disabled = false; c.textContent = ''; }
        else { c.textContent = ' (' + restante + ')'; }
    }, 1000);
}
<?php endif; ?>
</script>
</body>
</html>
