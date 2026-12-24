<?php
require_once "../middleware/auth.php";
require_once "../config/database.php";
require_once "../config/citas_estados.php";
citas_actualizar_estados($conexion);

// Autocorrección de tablas según el esquema real de la Base de Datos
try {
    if (!$conexion->query("SHOW COLUMNS FROM users LIKE 'curp'")->fetch()) {
        $conexion->exec("ALTER TABLE users ADD COLUMN curp VARCHAR(18) NULL");
    }

    $conexion->exec("CREATE TABLE IF NOT EXISTS tipos_sangre (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tipo VARCHAR(15) NOT NULL UNIQUE
    )");

    if ((int)$conexion->query("SELECT COUNT(*) FROM tipos_sangre")->fetchColumn() === 0) {
        $conexion->exec("INSERT INTO tipos_sangre (id, tipo) VALUES 
            (1, 'A+'), (2, 'A-'), (3, 'B+'), (4, 'B-'),
            (5, 'AB+'), (6, 'AB-'), (7, 'O+'), (8, 'O-')");
    }

    $conexion->exec("CREATE TABLE IF NOT EXISTS inventario (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tipo_sangre_id INT UNIQUE,
        cantidad_disponible INT DEFAULT 0,
        fecha_actualizacion DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");

    if ((int)$conexion->query("SELECT COUNT(*) FROM inventario")->fetchColumn() === 0) {
        $conexion->exec("INSERT INTO inventario (tipo_sangre_id, cantidad_disponible) VALUES 
            (1, 15), (2, 5), (3, 8), (4, 2), (5, 4), (6, 1), (7, 25), (8, 10)");
    }
} catch (Throwable $ex) {}

$user_id = (int)($_SESSION['user']['id'] ?? 0);

// CONSULTAR DATOS FRESCOS DEL USUARIO DESDE LA BD
$stmt = $conexion->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$uData = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

// SINCRONIZACIÓN EN TIEMPO REAL DEL ROL
$rolUser = strtolower(trim($uData['rol'] ?? ($uData['permiso'] ?? ($_SESSION['user']['rol'] ?? ($_SESSION['user']['permiso'] ?? 'usuario')))));

if (!empty($_SESSION['user'])) {
    $_SESSION['user']['rol']     = $rolUser;
    $_SESSION['user']['permiso'] = $rolUser;
}

// EXPULSIÓN AUTOMÁTICA DEL PERSONAL HOSPITALARIO DE LA VISTA DEL PACIENTE
if (in_array($rolUser, ['admin', 'medico', 'doctor', 'laboratorio', 'recepcion'], true)) {
    if ($rolUser === 'laboratorio') {
        header("Location: laboratorio.php");
    } elseif ($rolUser === 'recepcion') {
        header("Location: citas_admin.php");
    } else {
        header("Location: dashboard_admin.php");
    }
    exit;
}

$uCurp      = $uData['curp'] ?? '';
$uNombre    = $uData['nombre'] ?? '';
$uTipo      = strtoupper(trim($uData['tipo_sanguineo'] ?? ''));
$uPrimerNom = explode(' ', trim($uNombre))[0] ?? 'Usuario';

$stmt = $conexion->prepare("SELECT COUNT(*) FROM donantes WHERE user_id = ? OR (user_id IS NULL AND LOWER(nombre) = LOWER(?))");
$stmt->execute([$user_id, $uNombre]);
$esDonante = ((int)$stmt->fetchColumn() > 0);

$stmt = $conexion->prepare("SELECT COUNT(*) FROM citas WHERE user_id = ? AND estado <> 'cancelada'");
$stmt->execute([$user_id]);
$total_citas = (int)$stmt->fetchColumn();

$stmt = $conexion->prepare("SELECT COUNT(*) FROM citas WHERE user_id = ? AND estado = 'confirmada' AND fecha < CURDATE()");
$stmt->execute([$user_id]);
$donaciones = (int)$stmt->fetchColumn();

$stmt = $conexion->prepare("SELECT fecha FROM citas WHERE user_id = ? AND estado <> 'cancelada' AND fecha >= CURDATE() ORDER BY fecha ASC LIMIT 1");
$stmt->execute([$user_id]);
$proxima = $stmt->fetchColumn();

$stmt = $conexion->prepare("SELECT
        SUM(estado = 'pendiente') AS pend,
        SUM(estado = 'confirmada' AND asistencia = 0 AND TIMESTAMP(fecha, hora) > NOW()
            AND NOW() >= DATE_SUB(TIMESTAMP(fecha, hora), INTERVAL " . (int)CITA_HORAS_ASISTENCIA . " HOUR)) AS asis
    FROM citas WHERE user_id = ?");
$stmt->execute([$user_id]);
$accion = $stmt->fetch(PDO::FETCH_ASSOC);
$porConfirmar = (int)($accion['pend'] ?? 0);
$porAsistir   = (int)($accion['asis'] ?? 0);

// CONSULTA DE INVENTARIO EXACTA Y DIRECTA CON LA ESTRUCTURA REAL
$inventario = [
    'A+' => 0, 'A-' => 0, 'B+' => 0, 'B-' => 0,
    'AB+' => 0, 'AB-' => 0, 'O+' => 0, 'O-' => 0
];

try {
    $queryInv = $conexion->query("
        SELECT ts.tipo, COALESCE(SUM(i.cantidad_disponible), 0) AS total
        FROM tipos_sangre ts
        LEFT JOIN inventario i ON i.tipo_sangre_id = ts.id
        GROUP BY ts.id, ts.tipo
    ");
    while ($r = $queryInv->fetch(PDO::FETCH_ASSOC)) {
        $tName = strtoupper(trim($r['tipo']));
        $inventario[$tName] = (int)$r['total'];
    }
} catch (Throwable $ex) {
    try {
        $queryInv2 = $conexion->query("
            SELECT UPPER(TRIM(tipo_sangre)) AS tipo, SUM(unidades) AS total 
            FROM inventario 
            GROUP BY tipo_sangre
        ");
        while ($r = $queryInv2->fetch(PDO::FETCH_ASSOC)) {
            if (!empty($r['tipo'])) {
                $inventario[$r['tipo']] = (int)$r['total'];
            }
        }
    } catch (Throwable $ex2) {}
}

// Gamificación Médica
$nivelDonante = "Aspirante a Donante";
$badgeClase   = "rank-aspirante";
$sigNivel     = "Donante Voluntario (1 donación)";
$progreso     = 10;

if ($donaciones >= 5) {
    $nivelDonante = "Héroe Sanitario";
    $badgeClase   = "rank-heroe";
    $sigNivel     = "Nivel Máximo Alcanzado";
    $progreso     = 100;
} elseif ($donaciones >= 2) {
    $nivelDonante = "Donante Frecuente";
    $badgeClase   = "rank-frecuente";
    $sigNivel     = "Héroe Sanitario (5 donaciones)";
    $progreso     = 40 + (($donaciones - 2) * 20);
} elseif ($donaciones == 1) {
    $nivelDonante = "Donante Voluntario";
    $badgeClase   = "rank-voluntario";
    $sigNivel     = "Donante Frecuente (2 donaciones)";
    $progreso     = 40;
}

$stmt = $conexion->prepare("SELECT * FROM citas WHERE user_id = ? ORDER BY fecha DESC LIMIT 5");
$stmt->execute([$user_id]);
$historial = $stmt->fetchAll(PDO::FETCH_ASSOC);

// NOTICIAS PARA EL CARRUSEL
$noticias = [
    [
        'tag' => 'Campaña Prioritaria',
        'titulo' => 'Donación urgente para pacientes pediátricos',
        'resumen' => 'Estamos reuniendo reservas de plaquetas y sangre total para el área infantil del Hospital General.',
        'contenido' => 'El Banco de Sangre ha iniciado una campaña intensiva de recolección destinada a tratamientos oncológicos y cirugías pediátricas. Los niños requieren componentes sanguíneos frescos para asegurar su recuperación médica. Si tu tipo de sangre es O- o A+, tu aporte es prioritario esta semana.',
        'img' => 'https://images.unsplash.com/photo-1615461066841-6116e61058f4?auto=format&fit=crop&w=600&q=80'
    ],
    [
        'tag' => 'Dato Médico',
        'titulo' => 'Una sola donación puede salvar hasta a 3 personas',
        'resumen' => 'La sangre recolectada no se usa entera: se fracciona en glóbulos rojos, plaquetas y plasma.',
        'contenido' => 'Mediante un proceso de centrifugación en el laboratorio, cada unidad de sangre donada se separa en tres componentes vitales: concentrado de glóbulos rojos (para anemias o hemorragias), plaquetas (para pacientes con leucemia) y plasma fresco congelado (para personas con quemaduras o trastornos de coagulación).',
        'img' => 'https://images.unsplash.com/photo-1579154204601-01588f351e67?auto=format&fit=crop&w=600&q=80'
    ],
    [
        'tag' => 'Concientización',
        'titulo' => '14 de Junio: Día Mundial del Donante de Sangre',
        'resumen' => 'Agradecemos a todos los voluntarios que donan sin esperar nada a cambio.',
        'contenido' => 'Cada año se reconoce mundialmente la valiosa contribución de los donantes voluntarios no remunerados. Gracias a ellos, miles de familias obtienen una segunda oportunidad de vida en salas de urgencias y quirófanos. ¡Súmate y sé parte de la red altruista de Chiapas!',
        'img' => 'https://images.unsplash.com/photo-1536856136534-bb679c52a9aa?auto=format&fit=crop&w=600&q=80'
    ],
    [
        'tag' => 'Guía Técnica',
        'titulo' => '¿Qué es la Plaquetoféresis y cuáles son sus ventajas?',
        'resumen' => 'Un procedimiento especializado donde sólo se extraen las plaquetas y se devuelve la sangre.',
        'contenido' => 'La aféresis de plaquetas permite recolectar en una sola sesión el equivalente a 6 donaciones tradicionales de plaquetas. Durante el proceso, una máquina separadora de células extrae únicamente las plaquetas y regresa el resto de la sangre al donante. Es un procedimiento seguro y tu cuerpo regenera las plaquetas en 48 horas.',
        'img' => 'https://images.unsplash.com/photo-1584515979956-d9f6e5d09982?auto=format&fit=crop&w=600&q=80'
    ],
    [
        'tag' => 'Mitos y Realidades',
        'titulo' => 'Tatuajes y perforaciones: ¿Realmente impiden donar?',
        'resumen' => 'Es falso que nunca más podrás donar. Sólo requieres esperar 12 meses cumplidos.',
        'contenido' => 'Existe la creencia de que tener tatuajes o piercings inhabilita permanentemente a una persona. La norma oficial sanitaria establece que tras cumplir 12 meses de haberte realizado un tatuaje, delineado permanente o perforación, puedes donar sangre con total seguridad tras tus estudios analíticos.',
        'img' => 'https://images.unsplash.com/photo-1516549655169-df83a0774514?auto=format&fit=crop&w=600&q=80'
    ],
    [
        'tag' => 'Consejo de Salud',
        'titulo' => 'Importancia del ayuno ligero antes de tu cita',
        'resumen' => 'No acudas totalmente en ayunas. Un ayuno ligero de 4 horas sin grasas es lo ideal.',
        'contenido' => 'Para evitar mareos y asegurar la calidad del plasma, debes evitar ayunos prolongados de más de 8 horas. Lo óptimo es consumir líquidos (agua, jugos naturales, café sin leche) y frutas ligeras unas 4 horas antes. Evita lácteos, huevos, embutidos y comidas grasosas la mañana de tu donación.',
        'img' => 'https://images.unsplash.com/photo-1505576399279-565b52d4ac71?auto=format&fit=crop&w=600&q=80'
    ],
    [
        'tag' => 'Comunidad',
        'titulo' => 'Red de Donantes Voluntarios de Tuxtla Gutiérrez',
        'resumen' => 'Únete al grupo de respuesta rápida ante emergencias transfusionales en el estado.',
        'contenido' => 'Nuestra red de donantes voluntarios registrados recibe notificaciones de emergencia en tiempo real cuando los bancos de sangre hospitalarios se quedan sin unidades de tipos escasos (como O- o B-). Mantener tu expediente actualizado nos permite contactarte justo cuando alguien necesita tu ayuda.',
        'img' => 'https://images.unsplash.com/photo-1582213782179-e0d53f98f2ca?auto=format&fit=crop&w=600&q=80'
    ]
];

$pageTitle = "Inicio";
$active    = "inicio";
require "layout/header_user.php";
?>

<style>
/* Hero & Layout General */
.hero{position:relative;overflow:hidden;border-radius:24px;padding:48px 44px;color:#fff;
      background:linear-gradient(135deg,#7f1d1d,#c1121f 60%,#e63946);
      display:grid;grid-template-columns:1.5fr .5fr;gap:20px;align-items:center;
      box-shadow:0 12px 32px rgba(193,18,31,.22)}
.hero::before,.hero::after{content:"";position:absolute;border-radius:50%;background:rgba(255,255,255,.06)}
.hero::before{width:320px;height:320px;right:-60px;top:-100px}
.hero::after{width:200px;height:200px;right:180px;bottom:-110px}
.hero-tag{display:inline-flex;align-items:center;gap:6px;background:rgba(255,255,255,.2);backdrop-filter:blur(4px);padding:6px 16px;border-radius:30px;font-size:12.5px;font-weight:700;letter-spacing:.3px;margin-bottom:14px}
.hero h1{font-size:38px;line-height:1.15;margin-bottom:12px;font-weight:800}
.hero p{font-size:16px;opacity:.95;max-width:560px;margin-bottom:26px;line-height:1.5}
.hero .cta{display:flex;gap:12px;flex-wrap:wrap}
.hero-art{text-align:center;position:relative;z-index:1}
.hero-art .drop{filter:drop-shadow(0 14px 28px rgba(0,0,0,.35));animation:flota 3.5s ease-in-out infinite}
@keyframes flota{0%,100%{transform:translateY(0)}50%{transform:translateY(-10px)}}

/* Tarjetas de Estadísticas */
.strip{display:grid;grid-template-columns:repeat(4,1fr);gap:18px;margin:-36px 24px 0;position:relative;z-index:2}
.stat{background:#fff;border-radius:18px;padding:22px 24px;box-shadow:0 10px 30px rgba(0,0,0,.06);border:1px solid #f1f5f9;border-bottom:4px solid var(--red);transition:.2s}
.stat:hover{transform:translateY(-3px);box-shadow:0 14px 35px rgba(0,0,0,.09)}
.stat b{display:block;font-size:30px;font-weight:800;color:var(--red);line-height:1.1}
.stat span{font-size:13px;color:#64748b;font-weight:600;margin-top:4px;display:block}

/* Widget de Gamificación de Donante */
.game-card{background:#fff;border-radius:22px;padding:26px;margin-top:28px;box-shadow:0 8px 24px rgba(0,0,0,.04);border:1.5px solid #f1f5f9;display:grid;grid-template-columns:220px 1fr;gap:24px;align-items:center}
.game-badge-box{text-align:center;padding:20px;border-radius:18px;background:#f8fafc;border:1px solid #e2e8f0}
.game-badge-box .rank-tag{display:inline-block;padding:6px 14px;border-radius:20px;font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:.5px;margin-top:8px}
.rank-aspirante{background:#f1f5f9;color:#64748b}
.rank-voluntario{background:#dbeafe;color:#1e40af}
.rank-frecuente{background:#fef3c7;color:#92400e}
.rank-heroe{background:#fecaca;color:#991b1b}
.game-info h3{font-size:20px;font-weight:800;color:#0f172a;margin-bottom:6px}
.game-info p{font-size:14px;color:#64748b;margin-bottom:16px}
.progress-bar-bg{height:10px;background:#e2e8f0;border-radius:10px;overflow:hidden;margin-bottom:12px}
.progress-bar-fill{height:100%;background:linear-gradient(90deg,var(--red),#e63946);border-radius:10px;transition:width .5s ease}
.progress-sub{display:flex;justify-space:between;align-items:center;gap:12px;font-size:13px;color:#475569;font-weight:600;flex-wrap:wrap}
.progress-sub .p-box{background:#f8fafc;padding:6px 12px;border-radius:8px;border:1px solid #e2e8f0}

/* Semáforo de Inventario */
.stock-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-top:16px}
.stock-card{background:#fff;border-radius:16px;padding:18px;border:1.5px solid #f1f5f9;text-align:center;box-shadow:0 4px 16px rgba(0,0,0,.03);transition:.2s}
.stock-card:hover{transform:translateY(-2px)}
.stock-card .blood-type{font-size:26px;font-weight:900;color:#0f172a;margin-bottom:4px}
.stock-card .status-dot{width:10px;height:10px;border-radius:50%;display:inline-block;margin-right:6px}
.stock-card .status-lbl{font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:.5px;display:inline-flex;align-items:center}
.st-critico{background:#fef2f2;border-color:#fecaca}.st-critico .blood-type{color:#dc2626}.st-critico .status-dot{background:#dc2626}
.st-regular{background:#fffbeb;border-color:#fef3c7}.st-regular .blood-type{color:#d97706}.st-regular .status-dot{background:#d97706}
.st-optimo{background:#f0fdf4;border-color:#bbf7d0}.st-optimo .blood-type{color:#16a34a}.st-optimo .status-dot{background:#16a34a}

/* Alerta de Stock Crítico */
.stock-alert{background:#fef2f2;border:1.5px solid #fecaca;color:#991b1b;padding:16px 20px;border-radius:16px;margin-top:20px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px}

/* Carrusel de Noticias Sanitarias */
.news-carousel-container{position:relative;margin-top:16px}
.news-carousel-track{display:flex;gap:20px;overflow-x:auto;scroll-behavior:smooth;padding:10px 4px 20px;scrollbar-width:none}
.news-carousel-track::-webkit-scrollbar{display:none}

.nw-card{min-width:320px;max-width:320px;background:#fff;border-radius:20px;overflow:hidden;box-shadow:0 8px 24px rgba(0,0,0,.05);border:1.5px solid #f1f5f9;transition:.25s;cursor:pointer;display:flex;flex-direction:column}
.nw-card:hover{transform:translateY(-4px);border-color:#e2e8f0;box-shadow:0 12px 30px rgba(0,0,0,.12)}
.nw-img{height:160px;width:100%;object-fit:cover;background:#e2e8f0}
.nw-body{padding:20px;display:flex;flex-direction:column;flex-grow:1;justify-content:space-between}
.nw-tag{font-size:11px;font-weight:800;color:var(--red);text-transform:uppercase;letter-spacing:.8px;margin-bottom:6px;display:block}
.nw-title{font-size:16px;font-weight:700;color:#0f172a;margin-bottom:8px;line-height:1.35}
.nw-desc{font-size:13px;color:#64748b;line-height:1.45;margin-bottom:14px}
.nw-more{font-size:13px;font-weight:700;color:var(--red);display:inline-flex;align-items:center;gap:4px}

.carousel-btn{position:absolute;top:50%;transform:translateY(-50%);width:44px;height:44px;border-radius:50%;background:#fff;border:1px solid #e2e8f0;box-shadow:0 6px 18px rgba(0,0,0,.1);display:flex;align-items:center;justify-content:center;color:#0f172a;cursor:pointer;z-index:10;transition:.2s}
.carousel-btn:hover{background:var(--red);color:#fff;border-color:var(--red)}
.carousel-btn.prev{left:-18px}
.carousel-btn.next{right:-18px}

/* Ventana Modal Pop-up para Noticias */
.news-modal-overlay{position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(15,23,42,.6);backdrop-filter:blur(4px);z-index:9999;display:none;align-items:center;justify-content:center;padding:20px}
.news-modal-card{background:#fff;border-radius:24px;max-width:680px;width:100%;max-height:90vh;overflow-y:auto;box-shadow:0 20px 50px rgba(0,0,0,.2);position:relative;animation:modalIn .3s ease}
@keyframes modalIn{from{opacity:0;transform:scale(.95)}to{opacity:1;transform:scale(1)}}
.news-modal-img{width:100%;height:260px;object-fit:cover}
.news-modal-body{padding:28px}
.news-modal-close{position:absolute;top:16px;right:16px;width:38px;height:38px;border-radius:50%;background:rgba(255,255,255,.9);border:none;display:flex;align-items:center;justify-content:center;cursor:pointer;box-shadow:0 4px 12px rgba(0,0,0,.15);transition:.2s}
.news-modal-close:hover{background:var(--red);color:#fff}

/* ESTILO DEL HISTORIAL DE CITAS */
.history-card-box{background:#fff;border-radius:22px;padding:24px;box-shadow:0 8px 24px rgba(0,0,0,.04);border:1.5px solid #f1f5f9;margin-top:16px}
.tw-modern{width:100%;border-collapse:separate;border-spacing:0 8px;font-size:14px}
.tw-modern th{text-align:left;padding:12px 18px;font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.8px;font-weight:700}
.tw-modern td{padding:16px 18px;background:#f8fafc;color:#1e293b;font-weight:600;white-space:nowrap}
.tw-modern tr td:first-child{border-top-left-radius:14px;border-bottom-left-radius:14px}
.tw-modern tr td:last-child{border-top-right-radius:14px;border-bottom-right-radius:14px}
.tw-modern tr:hover td{background:#f1f5f9}
.tw-modern a{color:var(--red);font-weight:700;text-decoration:none;display:inline-flex;align-items:center;gap:4px}
.tw-modern a:hover{text-decoration:underline}

.curp-banner{background:#fffbeb;border:1.5px solid #fef3c7;color:#92400e;padding:14px 20px;border-radius:16px;margin-bottom:20px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px}
.curp-banner a{color:#b45309;font-weight:700;text-decoration:underline}

@media(max-width:900px){
    .hero{grid-template-columns:1fr;padding:36px 28px 66px}.hero-art{display:none}
    .hero h1{font-size:30px}
    .strip{grid-template-columns:1fr 1fr;margin:-30px 10px 0}
    .game-card{grid-template-columns:1fr}
    .stock-grid{grid-template-columns:repeat(2, 1fr)}
    .carousel-btn{display:none}
}
@media(max-width:520px){.strip{grid-template-columns:1fr}}
</style>

<?php $flashDash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); ?>
<?php if ($flashDash): ?>
<div class="alert <?= e($flashDash[0]) ?>" style="margin-bottom:22px"><?= e($flashDash[1]) ?></div>
<?php endif; ?>

<?php if (empty($uCurp)): ?>
<div class="curp-banner">
    <span style="display:flex;align-items:center;gap:8px">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        <b>Atención:</b> Aún no has registrado tu ALEX MOD. Es requerida para agendar tu cita y agilizar el trámite en ventanilla.
    </span>
    <a href="perfil.php">Registrar mi CURP &rarr;</a>
</div>
<?php endif; ?>

<!-- HERO PRINCIPAL -->
<section class="hero">
    <div>
        <span class="hero-tag">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
            <?= $esDonante ? 'Donante Registrado' : 'Tu Donación Salva Vidas' ?>
        </span>
        <h1>Hola, <?= e($uPrimerNom) ?></h1>
        <p>Bienvenido a tu expediente digital. Desde aquí puedes monitorear el inventario de sangre en tiempo real, agendar tus citas y medir tu impacto social.</p>
        <div class="cta">
            <a class="btn-w" href="agendar.php">Agendar mi cita</a>
            <?php if (!$esDonante): ?>
                <a class="btn-o" href="donantes.php">Quiero ser donante</a>
            <?php else: ?>
                <a class="btn-o" href="mis_citas.php">Ver mis citas</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="hero-art">
        <div class="drop">
            <svg width="120" height="120" viewBox="0 0 24 24" fill="rgba(255,255,255,.95)" stroke="none"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
        </div>
    </div>
</section>

<!-- TARJETAS DE ESTADÍSTICAS -->
<section class="strip">
    <div class="stat"><b><?= $total_citas ?></b><span>Citas Agendadas</span></div>
    <div class="stat"><b><?= $donaciones ?></b><span>Donaciones Realizadas</span></div>
    <div class="stat"><b style="font-size:22px;line-height:1.9"><?= $proxima ? e(date('d/m/Y', strtotime($proxima))) : 'Sin Programar' ?></b><span>Próxima Cita</span></div>
    <div class="stat"><b><?= $donaciones * 3 ?></b><span>Vidas Impactadas (Hasta)</span></div>
</section>

<!-- HISTORIAL RECIENTE -->
<section class="sec">
    <h2 class="sec-title">Historial Reciente de Citas</h2>
    <p class="sec-sub">Últimos registros de citas agendadas en tu cuenta.</p>
    <div class="history-card-box">
        <?php if (!$historial): ?>
            <p style="text-align:center;color:#64748b;padding:34px 10px">Aún no cuentas con citas registradas. <a href="agendar.php" style="color:var(--red);font-weight:700">Agenda tu primera cita</a>.</p>
        <?php else: ?>
        <div style="overflow-x:auto">
            <table class="tw-modern">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Hora</th>
                        <th>Sede Médica</th>
                        <th>Estatus</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($historial as $c):
                    $cls = ['pendiente' => 'b-warn', 'confirmada' => 'b-ok', 'cancelada' => 'b-bad'][strtolower($c['estado'] ?? '')] ?? 'b-info';
                ?>
                    <tr>
                        <td><?= $c['fecha'] ? e(date('d/m/Y', strtotime($c['fecha']))) : '—' ?></td>
                        <td><?= !empty($c['hora']) ? e(substr($c['hora'], 0, 5)) : '—' ?></td>
                        <td><?= e($c['sede'] ?: 'Sede General') ?></td>
                        <td><span class="badge <?= $cls ?>"><?= e(ucfirst($c['estado'])) ?></span></td>
                        <td>
                            <a href="mis_citas.php">
                                Ver Folio 
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</section>

<!-- GAMIFICACIÓN MÉDICA -->
<section class="sec">
    <div class="game-card">
        <div class="game-badge-box">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="var(--red)" stroke-width="2"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
            <span class="rank-tag <?= $badgeClase ?>"><?= $nivelDonante ?></span>
        </div>
        <div class="game-info">
            <h3>Nivel de Impacto Comunitario</h3>
            <p>Has completado <b><?= $donaciones ?> donación(es) voluntaria(s)</b>. Cada aportación puede salvar la vida de hasta 3 pacientes en urgencias médicas.</p>
            <div class="progress-bar-bg">
                <div class="progress-bar-fill" style="width: <?= $progreso ?>%"></div>
            </div>
            <div class="progress-sub">
                <div class="p-box">Rango actual: <b><?= $nivelDonante ?></b></div>
                <div class="p-box">Siguiente nivel: <b><?= $sigNivel ?></b></div>
            </div>
        </div>
    </div>
</section>

<!-- SEMÁFORO DE INVENTARIO EN TIEMPO REAL -->
<section class="sec">
    <h2 class="sec-title">Semáforo de Inventario en Banco de Sangre</h2>
    <p class="sec-sub">Disponibilidad en tiempo real en nuestras instalaciones hospitalarias.</p>

    <div class="stock-grid">
        <?php 
        $tiposSanguineos = ['O-', 'O+', 'A-', 'A+', 'B-', 'B+', 'AB-', 'AB+'];
        $userEnCritico = false;

        foreach ($tiposSanguineos as $ts): 
            $units = $inventario[$ts] ?? 0;
            
            if ($units <= 5) {
                $stCls = 'st-critico';
                $stTxt = 'Crítico';
                if ($uTipo === $ts) $userEnCritico = true;
            } elseif ($units <= 15) {
                $stCls = 'st-regular';
                $stTxt = 'Regular';
            } else {
                $stCls = 'st-optimo';
                $stTxt = 'Óptimo';
            }
        ?>
            <div class="stock-card <?= $stCls ?>">
                <div class="blood-type"><?= $ts ?></div>
                <div class="status-lbl">
                    <span class="status-dot"></span>
                    <?= $stTxt ?> (<?= $units ?> u)
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($userEnCritico): ?>
        <div class="stock-alert">
            <span style="display:flex;align-items:center;gap:10px">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                <b>¡Alerta Sanitaria!</b> Tu tipo de sangre (<b><?= e($uTipo) ?></b>) se encuentra en nivel <b>CRÍTICO (<?= $inventario[$uTipo] ?? 0 ?> u)</b> en el inventario. Tu donación hoy es vital.
            </span>
            <a href="agendar.php" class="btn-r" style="padding:8px 18px;font-size:13px;text-decoration:none">Agendar Cita Prioritaria</a>
        </div>
    <?php endif; ?>
</section>

<!-- CARRUSEL DE NOTICIAS -->
<section class="sec">
    <h2 class="sec-title">Información y Notas Sanitarias</h2>
    <p class="sec-sub">Novedades sobre campañas y recomendaciones sobre la donación.</p>

    <div class="news-carousel-container" id="newsCarouselContainer">
        <button class="carousel-btn prev" onclick="moveCarousel(-1)">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"/></svg>
        </button>

        <div class="news-carousel-track" id="newsTrack">
            <?php foreach ($noticias as $idx => $n): ?>
                <article class="nw-card" onclick="openNewsModal(<?= $idx ?>)">
                    <img src="<?= e($n['img']) ?>" alt="Noticia" class="nw-img">
                    <div class="nw-body">
                        <div>
                            <span class="nw-tag"><?= e($n['tag']) ?></span>
                            <h4 class="nw-title"><?= e($n['titulo']) ?></h4>
                            <p class="nw-desc"><?= e($n['resumen']) ?></p>
                        </div>
                        <span class="nw-more">
                            Leer informe completo
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
                        </span>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <button class="carousel-btn next" onclick="moveCarousel(1)">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
        </button>
    </div>
</section>

<!-- VENTANA MODAL (POP-UP) -->
<div class="news-modal-overlay" id="newsModal">
    <div class="news-modal-card">
        <button class="news-modal-close" onclick="closeNewsModal()">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
        <img id="mImg" src="" alt="Noticia Ampliada" class="news-modal-img">
        <div class="news-modal-body">
            <span id="mTag" class="nw-tag" style="font-size:13px;margin-bottom:8px"></span>
            <h2 id="mTitle" style="font-size:22px;font-weight:800;color:#0f172a;margin-bottom:14px;line-height:1.3"></h2>
            <p id="mContent" style="font-size:15px;color:#475569;line-height:1.6;white-space:pre-line"></p>
        </div>
    </div>
</div>

<script>
var noticiasData = <?= json_encode($noticias) ?>;
var carouselTimer = null;

function moveCarousel(direction) {
    var track = document.getElementById("newsTrack");
    if (!track) return;
    
    var step = 340;
    var maxScroll = track.scrollWidth - track.clientWidth;

    if (direction === 1 && track.scrollLeft >= maxScroll - 15) {
        track.scrollTo({ left: 0, behavior: "smooth" });
    } else if (direction === -1 && track.scrollLeft <= 15) {
        track.scrollTo({ left: maxScroll, behavior: "smooth" });
    } else {
        track.scrollBy({ left: step * direction, behavior: "smooth" });
    }
}

function startCarouselAuto() {
    stopCarouselAuto();
    carouselTimer = setInterval(function() {
        moveCarousel(1);
    }, 3500);
}

function stopCarouselAuto() {
    if (carouselTimer) clearInterval(carouselTimer);
}

document.addEventListener("DOMContentLoaded", function() {
    var container = document.getElementById("newsCarouselContainer");
    if (container) {
        container.addEventListener("mouseenter", stopCarouselAuto);
        container.addEventListener("mouseleave", startCarouselAuto);
        container.addEventListener("touchstart", stopCarouselAuto, {passive: true});
        container.addEventListener("touchend", startCarouselAuto, {passive: true});
    }
    startCarouselAuto();
});

function openNewsModal(idx) {
    var item = noticiasData[idx];
    if (!item) return;

    document.getElementById("mImg").src = item.img;
    document.getElementById("mTag").textContent = item.tag;
    document.getElementById("mTitle").textContent = item.titulo;
    document.getElementById("mContent").textContent = item.contenido;

    document.getElementById("newsModal").style.display = "flex";
    stopCarouselAuto();
}

function closeNewsModal() {
    document.getElementById("newsModal").style.display = "none";
    startCarouselAuto();
}

document.getElementById("newsModal").addEventListener("click", function(e) {
    if (e.target === this) closeNewsModal();
});
</script>

<?php require "layout/footer_user.php"; ?>