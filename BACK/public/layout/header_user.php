<?php
/* layout/header_user.php — diseño compartido para pacientes / donantes. */
require_once __DIR__ . '/../../config/database.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}

if (!function_exists('icono')) {
    function icono($nombre, $tam = 24)
    {
        $p = [
            'droplet'   => '<path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/>',
            'menu'      => '<line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>',
            'calendar'  => '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
            'clipboard' => '<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1" ry="1"/>',
            'user'      => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        ];
        return '<svg class="svg-ic" width="' . $tam . '" height="' . $tam . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:block">' . ($p[$nombre] ?? '') . '</svg>';
    }
}

$_u = $_SESSION['user'] ?? [];
$_q = $conexion->prepare("SELECT * FROM users WHERE id = ?");
$_q->execute([$_u['id'] ?? 0]);
$uRow = $_q->fetch(PDO::FETCH_ASSOC) ?: [];

$uNombre    = $uRow['nombre'] ?? ($_u['nombre'] ?? 'Usuario');
$uImagen    = $uRow['imagen'] ?? '';
$uInicial   = strtoupper(mb_substr($uNombre, 0, 1));
$uTipo      = strtoupper(trim($uRow['tipo_sanguineo'] ?? ''));
$uTelefono  = $uRow['telefono'] ?? '';
$uPrimerNom = explode(' ', trim($uNombre))[0];

$esDonante = false;
try {
    $conexion->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!$conexion->query("SHOW COLUMNS FROM donantes LIKE 'user_id'")->fetch()) {
        $conexion->exec("ALTER TABLE donantes ADD COLUMN user_id INT NULL");
    }
    $_d = $conexion->prepare("SELECT COUNT(*) FROM donantes WHERE user_id = ? OR (user_id IS NULL AND LOWER(nombre) = LOWER(?))");
    $_d->execute([$_u['id'] ?? 0, $uNombre]);
    $esDonante = ((int)$_d->fetchColumn() > 0);
} catch (Throwable $ex) { }

$_pos = strpos($_SERVER['SCRIPT_NAME'], '/public/');
$BASE = ($_pos !== false) ? substr($_SERVER['SCRIPT_NAME'], 0, $_pos + 8) : '/';

$pageTitle = $pageTitle ?? 'ATR: Diagnostic Center';
$active    = $active    ?? '';

$navItems = [
    'inicio'  => ['Inicio',       'donantes.php'],
    'agendar' => ['Agendar cita', 'agendar.php'],
    'citas'   => ['Mis citas',    'mis_citas.php'],
    'donar'   => ['Ser donante',  'donantes.php'],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> · ATR: Diagnostic Center </title>

<!-- RUTA DIRECTA AL ARCHIVO EN FRONT/assets/style.css -->
<link rel="stylesheet" href="../../FRONT/assets/style.css?v=3.0">

<style>
:root{
    --red:#c1121f; --red-dark:#8f0d1f; --red-light:#e63946; --red-soft:#fdecee;
    --ink:#2b2d42; --muted:#6c757d; --bg:#fbf7f6; --card:#fff;
    --ok:#1f9d6b; --warn:#e08a1e;
}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:"Segoe UI",Roboto,Arial,sans-serif;background:var(--bg);color:var(--ink);line-height:1.5}
a{text-decoration:none;color:inherit}
.wrap{max-width:1320px;margin:0 auto;padding:0 24px}

.u-nav{background:#fff;box-shadow:0 4px 20px rgba(0,0,0,.08);position:sticky;top:0;z-index:50;border-bottom:1px solid #e2e8f0}
.u-nav .wrap{display:flex;align-items:center;justify-content:space-between;height:100px;gap:24px}

.u-brand{display:flex;align-items:center;gap:14px;font-weight:900;font-size:26px;color:var(--red);white-space:nowrap;letter-spacing:-.3px}
.u-brand .dropi{width:54px;height:54px;border-radius:50% 50% 50% 8px;transform:rotate(-45deg);background:linear-gradient(135deg,var(--red-light),var(--red-dark));display:flex;align-items:center;justify-content:center;box-shadow:0 6px 16px rgba(193,18,31,.3);flex-shrink:0}
.u-brand .dropi i{transform:rotate(45deg);font-style:normal;color:#fff;display:flex}

.u-links{display:flex;align-items:center;gap:12px;list-style:none}
.u-links a{padding:14px 26px;border-radius:35px;font-size:18px;font-weight:800;color:#1e293b;transition:.2s ease;letter-spacing:-.2px}
.u-links a:hover{background:var(--red-soft);color:var(--red)}
.u-links a.active{background:var(--red);color:#fff;box-shadow:0 6px 18px rgba(193,18,31,.38)}

.u-user-link{display:flex;align-items:center;gap:14px;padding:8px 22px 8px 8px;border-radius:40px;transition:.2s ease;text-decoration:none;border:2px solid transparent;background:#f8fafc}
.u-user-link:hover{background:#edf2f7;border-color:var(--red);transform:translateY(-1px)}
.u-avatar{width:54px;height:54px;border-radius:50%;overflow:hidden;background:linear-gradient(135deg,var(--red-light),var(--red-dark));color:#fff;font-weight:900;display:flex;align-items:center;justify-content:center;font-size:22px;box-shadow:0 5px 15px rgba(193,18,31,.3);flex-shrink:0}
.u-avatar img{width:100%;height:100%;object-fit:cover}
.u-user-link .nm{font-size:19px;font-weight:800;color:#0f172a;white-space:nowrap}

.u-burger{display:none;background:none;border:none;cursor:pointer;color:var(--red)}

.u-main{padding:36px 0 60px}

.sec{margin-top:44px}
.sec-title{font-size:26px;font-weight:800;margin-bottom:6px}
.sec-sub{color:var(--muted);font-size:16px;margin-bottom:22px}
.card{background:var(--card);border-radius:20px;box-shadow:0 6px 24px rgba(60,20,20,.07);padding:28px}
.btn-r{display:inline-block;border:none;cursor:pointer;background:var(--red);color:#fff;padding:16px 34px;border-radius:35px;font-weight:800;font-size:17px;font-family:inherit;transition:.2s}
.btn-r:hover{background:var(--red-dark);transform:translateY(-2px);box-shadow:0 8px 20px rgba(193,18,31,.38)}
.btn-w{display:inline-block;background:#fff;color:var(--red);padding:16px 34px;border-radius:35px;font-weight:800;font-size:17px;transition:.2s}
.btn-w:hover{transform:translateY(-2px);box-shadow:0 8px 22px rgba(0,0,0,.25)}
.btn-o{display:inline-block;border:2.5px solid #fff;color:#fff;padding:14px 30px;border-radius:35px;font-weight:800;font-size:17px;transition:.2s}
.btn-o:hover{background:rgba(255,255,255,.2)}
.badge{display:inline-block;padding:8px 18px;border-radius:20px;font-size:14px;font-weight:800;text-transform:capitalize}
.b-ok{background:#dcf5e9;color:#17835a}.b-warn{background:#fff0dc;color:#b86712}
.b-bad{background:#fde0e4;color:#b01e32}.b-info{background:#e8eefc;color:#3550a8}

@media(max-width:980px){
    .u-burger{display:block}
    .u-links{display:none;position:absolute;top:100px;left:0;right:0;background:#fff;flex-direction:column;padding:24px;box-shadow:0 12px 24px rgba(0,0,0,.12);border-top:1px solid #e2e8f0}
    .u-links.open{display:flex}
    .u-user-link .nm{display:none}
}
</style>
</head>
<body>

<header class="u-nav">
    <div class="wrap">
        <a href="<?= e($BASE) ?>donantes.php" class="u-brand">
            <span class="dropi"><i><?= icono('droplet', 26) ?></i></span> ATR: Diagnostic Center
        </a>

        <nav class="u-links" id="uLinks">
            <?php foreach ($navItems as $k => $n): ?>
                <?php if ($k === 'donar' && $esDonante) continue; ?>
                <a href="<?= e($BASE . $n[1]) ?>" class="<?= $active === $k ? 'active' : '' ?>"><?= $n[0] ?></a>
            <?php endforeach; ?>
        </nav>

        <div style="display:flex;align-items:center;gap:12px">
            <a href="<?= e($BASE) ?>perfil.php" class="u-user-link" title="Ir a mi perfil">
                <div class="u-avatar">
                    <?php if ($uImagen): ?>
                        <img src="<?= e($BASE) ?>uploads/<?= e($uImagen) ?>" alt="" onerror="this.remove()">
                    <?php else: ?><?= e($uInicial) ?><?php endif; ?>
                </div>
                <span class="nm"><?= e($uPrimerNom) ?></span>
            </a>

            <button class="u-burger" id="uBurger" aria-label="Menú principal"><?= icono('menu', 32) ?></button>
        </div>
    </div>
</header>

<main class="u-main">
<div class="wrap">

<script>
document.addEventListener('DOMContentLoaded', function() {
    var uBurger = document.getElementById('uBurger');
    var uLinks = document.getElementById('uLinks');

    if (uBurger && uLinks) {
        uBurger.addEventListener('click', function() {
            uLinks.classList.toggle('open');
        });
    }
});
</script>