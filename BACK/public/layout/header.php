<?php
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}
/* layout/header.php — diseño compartido del panel ATR con control RBAC e Inactividad HIPAA. */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

// CÁLCULO DE RUTA BASE AL INICIO (Evita errores 404 desde subcarpetas como /reportes/)
$_pos = strpos($_SERVER['SCRIPT_NAME'], '/public/');
$BASE = ($_pos !== false) ? substr($_SERVER['SCRIPT_NAME'], 0, $_pos + 8) : '/';
$rutaBase = defined('APP_URL') && APP_URL !== ''
    ? APP_URL
    : 'https://secureblood-v2-inventarios-production.up.railway.app/BACK/public';

// SESIÓN E INACTIVIDAD (15 MINUTOS)
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    session_start();
}

$timeout_duration = 900;
if (isset($_SESSION['last_activity'])) {
    if ((time() - $_SESSION['last_activity']) >= $timeout_duration) {
        unset($_SESSION['user']);
        session_unset();
        session_destroy();
        header("Location: " . rtrim($rutaBase, '/') . "/logout.php?reason=timeout");
        exit;
    }
}
$_SESSION['last_activity'] = time();

if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
}

if (!function_exists('tiempo_relativo')) {
    function tiempo_relativo($fecha) {
        $tiempo = strtotime($fecha);
        $diferencia = time() - $tiempo;
        if ($diferencia < 60) return "Hace un momento";
        if ($diferencia < 3600) return "Hace " . floor($diferencia / 60) . " min";
        if ($diferencia < 86400) return "Hace " . floor($diferencia / 3600) . " horas";
        return date("d/m/Y", $tiempo);
    }
}

if (!function_exists('icono')) {
    function icono($nombre, $tam = 20)
    {
        $p = [
            'grid'      => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>',
            'box'       => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>',
            'package'   => '<line x1="16.5" y1="9.4" x2="7.5" y2="4.21"/><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>',
            'list'      => '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
            'send'      => '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
            'qr'        => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="3" height="3"/><line x1="21" y1="14" x2="21" y2="17"/><line x1="14" y1="21" x2="17" y2="21"/><line x1="21" y1="21" x2="21" y2="21.01"/>',
            'inbox'     => '<polyline points="22 12 16 12 14 15 10 15 8 12 2 12"/><path d="M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
            'users'     => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
            'user'      => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
            'droplet'   => '<path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/>',
            'chart'     => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/><line x1="2" y1="20" x2="22" y2="20"/>',
            'power'     => '<path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><line x1="12" y1="2" x2="12" y2="12"/>',
            'menu'      => '<line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>',
            'bell'      => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
            'shield'    => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
            'alert-t'   => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
            'activity'  => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
            'file-text' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>',
            'info'      => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>'
        ];
        return '<svg class="svg-ic" width="' . $tam . '" height="' . $tam . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$nombre] ?? '') . '</svg>';
    }
}

$_u = $_SESSION['user'] ?? [];
$_q = $conexion->prepare("SELECT * FROM users WHERE id = ?");
$_q->execute([$_u['id'] ?? 0]);
$_row = $_q->fetch(PDO::FETCH_ASSOC) ?: [];

$hdrNombre  = $_row['nombre'] ?? ($_u['nombre'] ?? 'Usuario');
$hdrImagen  = $_row['imagen'] ?? '';
$hdrInicial = strtoupper(mb_substr($hdrNombre, 0, 1));
$userRol    = strtolower(trim($_SESSION['rol'] ?? obtenerRolUsuario()));
$userId     = $_u['id'] ?? 0;

// Notificaciones
$notificaciones = [];
$conteoNotif = 0;
if (in_array($userRol, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta', 'gestor'], true)) {
    try {
        $stmtNotif = $conexion->prepare("SELECT id, tipo_alerta, prioridad, titulo, mensaje, url_destino, fecha_creacion FROM notificaciones WHERE usuario_id = ? AND leida = 0 ORDER BY fecha_creacion DESC LIMIT 10");
        $stmtNotif->execute([$userId]);
        $notificaciones = $stmtNotif->fetchAll(PDO::FETCH_ASSOC);
        $conteoNotif = count($notificaciones);
    } catch (Exception $e) {}
}

$pageTitle = $pageTitle ?? '';
$pageSub   = $pageSub   ?? '';
$active    = $active    ?? '';

$etiquetasRol = [
    'admin'              => 'Administrador General',
    'administrador'      => 'Administrador General',
    'almacen'            => 'Almacén Central',
    'responsable_unidad' => 'Responsable de Unidad',
    'personal_unidad'    => 'Personal de Unidad',
    'consulta'           => 'Consulta / Auditoría',
    'gestor'             => 'Gestor de Unidades',
];
$rolFormateado = $etiquetasRol[$userRol] ?? ucfirst($userRol);

// Menú ATR actualizado con permisos por rol
$todosMenu = [
    'dashboard'   => ['grid',      'Dashboard',            'dashboard_admin.php',   'Principal', ['admin','administrador','almacen','responsable_unidad','personal_unidad','consulta','gestor']],
    'catalogo'    => ['box',       'Catálogo de Insumos',  'catalogo_insumos.php',  'Almacén',   ['admin','administrador','almacen','consulta']],
    'inventario'  => ['package',   ($userRol === 'almacen' ? 'Kardex' : 'Almacén / Entradas'), 'inventario.php', 'Almacén', ['admin','administrador','almacen','responsable_unidad','personal_unidad','consulta','gestor']],
    'kardex'      => ['list',      'Kardex',               'kardex.php',            'Almacén',   ['admin','administrador','almacen','consulta']],
    'solicitudes' => ['file-text', 'Solicitudes',          'solicitudes.php',       'Operación', ['admin','administrador','almacen','responsable_unidad','personal_unidad','consulta','gestor']],
    'envios'      => ['qr',        'Envíos (QR)',          'envios.php',            'Operación', ['admin','administrador','almacen','responsable_unidad','consulta']],
    'recepciones' => ['inbox',     'Recepciones',          'recepciones.php',       'Operación', ['admin','administrador','almacen','responsable_unidad','personal_unidad','consulta']],
    'consumos'    => ['activity',  'Atenciones y Consumo', 'consumos.php',          'Operación', ['admin','administrador','responsable_unidad','personal_unidad','consulta']],
    'reportes'    => ['chart',     'Reportes',             'reportes/reportes.php', 'Análisis',  ['admin','administrador','almacen','responsable_unidad','consulta','gestor']],
    'usuarios'    => ['users',     'Usuarios',             'usuarios.php',          'Seguridad', ['admin','administrador']],
    'bitacora'    => ['shield',    'Bitácora',             'bitacora.php',          'Seguridad', ['admin','administrador']],
];

$menuItems = [];
foreach ($todosMenu as $key => $item) {
    if (in_array($userRol, ['admin', 'administrador'], true) || in_array($userRol, $item[4], true)) {
        $menuItems[$key] = $item;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title><?= e($pageTitle) ?> · ATR</title>
<link rel="stylesheet" href="../../FRONT/assets/style.css?v=3.0">
<style>
:root{
    --primary:#17b3cf; --primary-dark:#0f93ab; --accent:#0e7490; --danger:#e53950;
    --ok:#22b573; --warn:#ff9f43;
    --bg:#f1f5f9; --card:#fff; --text:#2d3748; --muted:#8492a6;
    --sidebar-w:260px; --sidebar-w-collapsed:78px;
}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:"Segoe UI",Roboto,Arial,sans-serif;background:var(--bg);color:var(--text);overflow-x:hidden}
a{text-decoration:none;color:inherit}
.adm-app{display:flex;min-height:100vh;position:relative}
.preload .adm-sidebar, .preload .adm-main { transition: none !important; }
.adm-sidebar{
    width:var(--sidebar-w);background:#fff;box-shadow:2px 0 12px rgba(0,0,0,.06);
    position:fixed;top:0;bottom:0;left:0;z-index:1000;overflow-y:auto;overflow-x:hidden;
    transition:all .3s cubic-bezier(0.4, 0, 0.2, 1);
}
.adm-brand{height:64px;display:flex;align-items:center;gap:10px;padding:0 22px;font-weight:700;font-size:18px;color:var(--primary);letter-spacing:.5px;border-bottom:1px solid #eef1f5;white-space:nowrap}
.adm-brand .logo{width:36px;height:36px;border-radius:10px;background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.svg-ic{display:block}
.adm-profile{text-align:center;padding:22px 16px 16px;border-bottom:1px solid #eef1f5}
.adm-avatar{width:76px;height:76px;border-radius:50%;margin:0 auto 10px;overflow:hidden;border:3px solid #fff;box-shadow:0 4px 14px rgba(0,0,0,.15);background:linear-gradient(135deg,var(--primary),var(--primary-dark));display:flex;align-items:center;justify-content:center;color:#fff;font-size:30px;font-weight:700;transition:all .25s}
.adm-avatar img{width:100%;height:100%;object-fit:cover}
.adm-profile h4{font-size:16px;font-weight:600;color:#2d3748}
.adm-profile small{color:var(--muted);font-size:12px;}
.adm-quick{display:flex;justify-content:center;gap:10px;margin-top:12px}
.adm-quick a{color:#4a5568;width:34px;height:34px;border-radius:50%;background:#f1f5f9;display:flex;align-items:center;justify-content:center;font-size:15px;transition:.2s}
.adm-quick a:hover{background:#d5f1f7;transform:translateY(-2px)}
.adm-quick a.off:hover{background:#fde0e4;color:var(--danger)}
.adm-menu{padding:14px 12px}
.adm-menu .label{font-size:11px;color:var(--muted);text-transform:uppercase;letter-spacing:1px;padding:10px 12px 6px;white-space:nowrap}
.adm-menu a{display:flex;align-items:center;gap:14px;padding:10px 14px;border-radius:10px;color:#4a5568;font-size:14px;margin-bottom:2px;transition:.2s;white-space:nowrap}
.adm-menu a .ico{width:22px;height:22px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.adm-menu a:hover{background:#e8f8fb;color:var(--primary-dark)}
.adm-menu a.active{background:var(--primary);color:#fff;box-shadow:0 4px 12px rgba(23,179,207,.35)}
.adm-main{flex:1;margin-left:var(--sidebar-w);transition:margin-left .3s ease;min-width:0;width:100%}
.adm-top{height:64px;background:linear-gradient(90deg,#1fc0dc,#17a9c6);display:flex;align-items:center;justify-content:space-between;padding:0 20px;position:sticky;top:0;z-index:900;color:#fff}
.adm-top .left{display:flex;align-items:center;gap:12px;flex:1;min-width:0;overflow:hidden}
header.adm-top button.btn-toggle {
    appearance: none;
    -webkit-appearance: none;
    background: rgba(255, 255, 255, 0.2);
    border: none;
    color: #ffffff;
    width: 40px;
    height: 40px;
    padding: 0;
    margin: 0;
    border-radius: 10px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    transition: 0.2s;
}
header.adm-top button.btn-toggle:hover {
    background: rgba(255, 255, 255, 0.35);
}
header.adm-top button.btn-toggle svg {
    width: 22px !important;
    height: 22px !important;
    stroke: #ffffff !important;
    fill: none !important;
    display: block !important;
    flex-shrink: 0 !important;
}
.adm-top .title{font-weight:600;font-size:16px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;min-width:0}
.adm-top .right{display:flex;align-items:center;gap:15px}
.adm-top .who{font-size:13.5px;opacity:.95}
.notif-container { position: relative; }
@keyframes pulseAlert { 0% { box-shadow: 0 0 0 0 rgba(229, 57, 80, 0.7); } 70% { box-shadow: 0 0 0 6px rgba(229, 57, 80, 0); } 100% { box-shadow: 0 0 0 0 rgba(229, 57, 80, 0); } }
.btn-notif { appearance:none; -webkit-appearance:none; width:38px; height:38px; border-radius:50%; background:rgba(255,255,255,0.2); border:none; padding:0; margin:0; display:flex; align-items:center; justify-content:center; cursor:pointer; transition:0.2s; position:relative; color:#ffffff; outline:none; }
.btn-notif:hover { background: rgba(255, 255, 255, 0.35); }
.btn-notif svg { width: 20px !important; height: 20px !important; stroke: #ffffff !important; fill: none !important; flex-shrink: 0; }
.notif-badge { position:absolute; top:-4px; right:-4px; background:var(--danger); color:#fff; font-size:11px; font-weight:bold; width:20px; height:20px; border-radius:50%; display:flex; align-items:center; justify-content:center; border:2px solid #17a9c6; animation:pulseAlert 2s infinite; }
.notif-dropdown { position:absolute; top:50px; right:0; width:340px; background:#fff; border-radius:12px; box-shadow:0 10px 25px rgba(0,0,0,.15); color:var(--text); display:none; flex-direction:column; overflow:hidden; z-index:1000; border:1px solid #e2e8f0; }
.notif-dropdown.show { display:flex; animation: fadeIn 0.2s ease; }
@keyframes fadeIn { from{opacity:0; transform:translateY(-10px);} to{opacity:1; transform:translateY(0);} }
.notif-header { padding:14px 16px; border-bottom:1px solid #e2e8f0; font-weight:700; font-size:14px; display:flex; justify-content:space-between; align-items:center; }
.notif-body { max-height:300px; overflow-y:auto; }
.notif-item { display:flex; gap:12px; padding:14px 16px; border-bottom:1px solid #f1f5f9; transition:.2s; text-decoration:none; color:inherit; cursor:pointer; }
.notif-item:hover { background:#f8fafc; }
.notif-icon { width:38px; height:38px; border-radius:50%; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
.notif-icon.urgente { background:#fee2e2; color:#b91c1c; }
.notif-icon.advertencia { background:#ffedd5; color:#c2410c; }
.notif-icon.info { background:#e0f2fe; color:#0369a1; }
.notif-text { font-size:13px; line-height:1.4; }
.notif-text b { color:#0f172a; display:block; margin-bottom:2px;}
.notif-time { font-size:11px; color:var(--muted); margin-top:6px; }
.notif-footer { padding:12px; text-align:center; background:#f8fafc; border-top:1px solid #e2e8f0; font-size:13px; font-weight:600; color:var(--primary-dark); display:block; }
.notif-footer:hover { text-decoration:underline; }
.btn-power{width:38px;height:38px;border-radius:50%;background:rgba(255,255,255,.2);display:flex;align-items:center;justify-content:center;font-size:16px;transition:.2s; color:#fff; padding:0;}
.btn-power:hover{background:var(--danger)}
.adm-content{padding:24px 20px}
.adm-head{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px}
.adm-head h1{font-size:24px;font-weight:600}
.adm-head p{color:var(--muted);font-size:13.5px;margin-top:2px}
.crumbs{background:#fff;border-radius:30px;padding:8px 16px;font-size:15px;box-shadow:0 2px 10px rgba(0,0,0,.05);color:var(--muted)}
.crumbs b{color:var(--accent);font-weight:700}
.adm-app.collapsed .adm-sidebar{width:var(--sidebar-w-collapsed)}
.adm-app.collapsed .adm-main{margin-left:var(--sidebar-w-collapsed)}
.adm-app.collapsed .adm-brand .txt,.adm-app.collapsed .adm-profile h4,.adm-app.collapsed .adm-profile small,
.adm-app.collapsed .adm-quick,.adm-app.collapsed .adm-menu .label,.adm-app.collapsed .adm-menu a .txt{display:none}
.adm-app.collapsed .adm-brand{justify-content:center;padding:0}
.adm-app.collapsed .adm-avatar{width:44px;height:44px;font-size:18px;border-width:2px}
.adm-app.collapsed .adm-menu a{justify-content:center;padding:12px 0}
.sidebar-overlay{display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(15,23,42,0.6);backdrop-filter:blur(2px);z-index:950}
@media(max-width:800px){
    adm-top{padding:0 12px;gap:8px}
    .adm-top .right{gap:8px;flex-shrink:0}
    .adm-top .title{
        font-size:14.5px;
        text-overflow:clip;
        -webkit-mask-image:linear-gradient(to right, #000 72%, transparent 100%);
        mask-image:linear-gradient(to right, #000 72%, transparent 100%);
    }
    .adm-sidebar{transform:translateX(-100%);width:260px !important;box-shadow:4px 0 20px rgba(0,0,0,0.15)}
    .adm-main{margin-left:0 !important;width:100%}
    .adm-app.mobile-open .adm-sidebar{transform:translateX(0)}
    .adm-app.mobile-open .sidebar-overlay{display:block}
    .adm-top .who{display:none}
    .adm-content{padding:14px 10px}
    .adm-head{flex-direction:column;align-items:flex-start;gap:6px}
    .crumbs{align-self:flex-start;font-size:12px;padding:6px 12px}
}
@media(max-width:420px){
    .adm-top .title{
        -webkit-mask-image:linear-gradient(to right, #000 55%, transparent 98%);
        mask-image:linear-gradient(to right, #000 55%, transparent 98%);
    }
}
</style>
</head>
<body class="preload">
<div class="adm-app" id="app">
<script>
    if (window.innerWidth > 800 && localStorage.getItem("sys_sidebar_collapsed") === "true") {
        document.getElementById("app").classList.add("collapsed");
    }
    setTimeout(() => document.body.classList.remove('preload'), 50);
</script>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<aside class="adm-sidebar" id="sidebar">
    <div class="adm-brand"><span class="logo"><?= icono('droplet', 20) ?></span><span class="txt">ATR</span></div>
    <div class="adm-profile">
        <div class="adm-avatar">
            <?php if (!empty($hdrImagen)): ?>
                <img src="<?= e($BASE) ?>uploads/<?= e($hdrImagen) ?>" alt="Foto" onerror="this.remove()">
            <?php else: ?>
                <?= e($hdrInicial) ?>
            <?php endif; ?>
        </div>
        <h4><?= e($hdrNombre) ?></h4>
        <small><?= e($rolFormateado) ?></small>

    </div>
    <nav class="adm-menu">
        <?php $_grupo = ''; foreach ($menuItems as $key => $m): ?>
            <?php if ($m[3] !== $_grupo): $_grupo = $m[3]; ?>
                <div class="label"><?= e($_grupo) ?></div>
            <?php endif; ?>
            <a href="<?= e($BASE . $m[2]) ?>" title="<?= e($m[1]) ?>" class="<?= $active === $key ? 'active' : '' ?>">
                <span class="ico"><?= icono($m[0]) ?></span><span class="txt"><?= e($m[1]) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
</aside>

<div class="adm-main">
    <header class="adm-top">
        <div class="left">
            <button class="btn-toggle" id="toggleSidebar" title="Mostrar / ocultar menú"><?= icono('menu', 20) ?></button>
            <span class="title">Panel de administración</span>
        </div>
        <div class="right">
            <?php if (in_array($userRol, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta'], true)): ?>
            <div class="notif-container" id="notifContainer">
                <button class="btn-notif" id="btnNotif" title="Centro de Notificaciones">
                    <?= icono('bell', 20) ?>
                    <?php if ($conteoNotif > 0): ?>
                        <span class="notif-badge" id="notifBadge"><?= $conteoNotif ?></span>
                    <?php endif; ?>
                </button>
                <div class="notif-dropdown" id="notifDropdown">
                    <div class="notif-header">
                        Notificaciones
                        <span style="display:flex;align-items:center;gap:8px;">
                            <span id="notifCountText" style="font-size:11px; color:var(--muted); font-weight:normal;"><?= $conteoNotif ?> nuevas</span>
                            <?php if ($conteoNotif > 0): ?>
                                <button type="button" onclick="marcarTodasLeidas()" style="background:none;border:none;color:var(--primary-dark);font-size:11px;font-weight:600;cursor:pointer;padding:0;">Marcar todas</button>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="notif-body">
                        <?php if (empty($notificaciones)): ?>
                            <div style="padding:20px; text-align:center; color:var(--muted); font-size:13px;">No hay alertas pendientes.</div>
                        <?php else: ?>
                            <?php foreach ($notificaciones as $n):
                                $iconClass = 'info';
                                $iconSvg = 'info';
                                if ($n['prioridad'] === 'alta') {
                                    $iconClass = 'urgente';
                                    $iconSvg = ($n['tipo_alerta'] === 'clinica') ? 'alert-t' : 'shield';
                                } elseif ($n['prioridad'] === 'media') {
                                    $iconClass = 'advertencia';
                                    $iconSvg = 'shield';
                                }
                            ?>
                            <a href="<?= e($BASE . ltrim($n['url_destino'], '/')) ?>" class="notif-item" data-id="<?= e($n['id']) ?>" onclick="procesarNotificacion(event, this)">
                                <div class="notif-icon <?= $iconClass ?>"><?= icono($iconSvg, 18) ?></div>
                                <div class="notif-text">
                                    <b><?= e($n['titulo']) ?></b>
                                    <?= e($n['mensaje']) ?>
                                    <div class="notif-time"><?= tiempo_relativo($n['fecha_creacion']) ?></div>
                                </div>
                            </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <a href="<?= e($BASE) ?>historial_notificaciones.php" class="notif-footer">Ver todas las notificaciones</a>
                </div>
            </div>
            <?php endif; ?>

            <span class="who">Hola, <?= e($hdrNombre) ?></span>
            <a href="<?= e($BASE) ?>logout.php" class="btn-power" title="Cerrar sesión"><?= icono('power', 20) ?></a>
        </div>
    </header>

    <main class="adm-content">
        <div class="adm-head">
            <div>
                <!-- <h1>< ?= e($pageTitle) ?> </h1> -->
                <!-- < ?php if ($pageSub): ?><p>< ?= e($pageSub) ?></p>< ?php endif; ?> -->
            </div>
            <div class="crumbs"><b>ATR: Diagnostic Center</b> / <?= e($active) ?></div>
        </div>

<script>
function procesarNotificacion(event, element) {
    event.preventDefault();
    let notifId = element.getAttribute("data-id");
    let targetUrl = element.getAttribute("href");
    fetch('<?= e($BASE) ?>ajax_leer_notif.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'id=' + notifId
    }).then(() => {
        window.location.href = targetUrl;
    }).catch(() => {
        window.location.href = targetUrl;
    });
}

document.addEventListener("DOMContentLoaded", function() {
    const app = document.getElementById("app");
    const toggleBtn = document.getElementById("toggleSidebar");
    const overlay = document.getElementById("sidebarOverlay");
    const btnNotif = document.getElementById("btnNotif");
    const dropdownNotif = document.getElementById("notifDropdown");

    if (btnNotif && dropdownNotif) {
        btnNotif.addEventListener("click", function(e) {
            e.stopPropagation();
            dropdownNotif.classList.toggle("show");
        });
        document.addEventListener("click", function(e) {
            if (!btnNotif.contains(e.target) && !dropdownNotif.contains(e.target)) {
                dropdownNotif.classList.remove("show");
            }
        });
    }

    // if (toggleBtn && app) {
    //     toggleBtn.addEventListener("click", function() {
    //         if (window.innerWidth <= 800) {
    //             app.classList.toggle("mobile-open");
    //         } else {
    //             app.classList.toggle("collapsed");
    //             localStorage.setItem("sys_sidebar_collapsed", app.classList.contains("collapsed") ? "true" : "false");
    //         }
    //     });
    // }

    try {

    // Recuperar estado guardado
    const savedState = localStorage.getItem('sidebarCollapsed');

    if (savedState === '1') {
        app.classList.add('collapsed');
    } else {
        app.classList.remove('collapsed');
    }

} catch(e) {}

// Control del sidebar
if (toggleBtn && app) {

    toggleBtn.addEventListener('click', function(e) {

        e.preventDefault();

        if (window.innerWidth <= 800) {

            app.classList.toggle('mobile-open');

        } else {

            app.classList.toggle('collapsed');

            try {
                localStorage.setItem(
                    'sidebarCollapsed',
                    app.classList.contains('collapsed') ? '1' : '0'
                );
            } catch(e) {}

        }

    });

}


    if (overlay && app) {
        overlay.addEventListener("click", function() {
            app.classList.remove("mobile-open");
        });
    }

    let idleTime = 0;
    const idleLimit = 15 * 60;
    function resetTimer() { idleTime = 0; }
    document.addEventListener("mousemove", resetTimer, false);
    document.addEventListener("mousedown", resetTimer, false);
    document.addEventListener("keypress", resetTimer, false);
    document.addEventListener("touchmove", resetTimer, false);

    setInterval(function() {
        idleTime++;
        if (idleTime >= idleLimit) {
            window.location.href = '<?= e($BASE) ?>logout.php?reason=timeout';
        }
    }, 1000);
});
</script>