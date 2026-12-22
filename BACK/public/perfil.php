<?php
require_once "../middleware/auth.php";
require_once "../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$id = (int)$_SESSION['user']['id'];

// AUTO-REPARACIÓN PREVENTIVA: Columnas requeridas
try {
    if (!$conexion->query("SHOW COLUMNS FROM users LIKE 'estado'")->fetch()) {
        $conexion->exec("ALTER TABLE users ADD COLUMN estado VARCHAR(100) NULL");
    }
    if (!$conexion->query("SHOW COLUMNS FROM users LIKE 'municipio'")->fetch()) {
        $conexion->exec("ALTER TABLE users ADD COLUMN municipio VARCHAR(100) NULL");
    }
    if (!$conexion->query("SHOW COLUMNS FROM users LIKE 'direccion'")->fetch()) {
        $conexion->exec("ALTER TABLE users ADD COLUMN direccion TEXT NULL");
    }
    if (!$conexion->query("SHOW COLUMNS FROM users LIKE 'curp'")->fetch()) {
        $conexion->exec("ALTER TABLE users ADD COLUMN curp VARCHAR(18) NULL");
    }
    if (!$conexion->query("SHOW COLUMNS FROM users LIKE 'sexo'")->fetch()) {
        $conexion->exec("ALTER TABLE users ADD COLUMN sexo VARCHAR(20) NULL");
    }
    if (!$conexion->query("SHOW COLUMNS FROM users LIKE 'edad'")->fetch()) {
        $conexion->exec("ALTER TABLE users ADD COLUMN edad INT NULL");
    }
    if (!$conexion->query("SHOW COLUMNS FROM users LIKE 'nip_firma'")->fetch()) {
        $conexion->exec("ALTER TABLE users ADD COLUMN nip_firma VARCHAR(10) NULL");
    }
    if (!$conexion->query("SHOW COLUMNS FROM users LIKE 'nip_configurado'")->fetch()) {
        $conexion->exec("ALTER TABLE users ADD COLUMN nip_configurado TINYINT DEFAULT 0");
    }
    if (!$conexion->query("SHOW COLUMNS FROM donantes LIKE 'curp'")->fetch()) {
        $conexion->exec("ALTER TABLE donantes ADD COLUMN curp VARCHAR(18) NULL");
    }
} catch (Throwable $ex) { }

// Consultar datos de usuario y donante
$sql = "SELECT u.*, 
               d.curp AS d_curp, 
               d.telefono AS d_telefono, 
               d.direccion AS d_direccion, 
               d.estado AS d_estado,
               d.municipio AS d_municipio,
               ts.tipo AS d_tiposangre,
               d.id AS donante_id
        FROM users u
        LEFT JOIN donantes d ON (d.user_id = u.id OR (d.user_id IS NULL AND LOWER(d.nombre) = LOWER(u.nombre)))
        LEFT JOIN tipos_sangre ts ON d.tipo_sangre_id = ts.id
        WHERE u.id = ?
        ORDER BY d.id DESC LIMIT 1";

$stmt = $conexion->prepare($sql);
$stmt->execute([$id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

$rolActual = strtolower(trim(!empty($user['rol']) ? $user['rol'] : (!empty($user['permiso']) ? $user['permiso'] : ($_SESSION['user']['rol'] ?? ($_SESSION['user']['permiso'] ?? 'usuario')))));

if (in_array($rolActual, ['medico', 'médico', 'doctor'], true)) {
    $rolActual = 'medico';
}

$esPersonalSalud = in_array($rolActual, ['admin', 'medico', 'laboratorio', 'recepcion'], true);

$telBruto = !empty($user['telefono']) ? $user['telefono'] : ($user['d_telefono'] ?? '');
$telLimpio = preg_replace('/\D/', '', (string)$telBruto);

$curpUser      = !empty($user['curp']) ? $user['curp'] : (!empty($user['d_curp']) ? $user['d_curp'] : 'No registrada');
$telefonoUser  = (strlen($telLimpio) === 10) ? $telLimpio : 'No registrado (Requiere 10 dígitos)';
$tipoSanguineo = !empty($user['tipo_sanguineo']) ? $user['tipo_sanguineo'] : (!empty($user['d_tiposangre']) ? $user['d_tiposangre'] : 'No registrado');
$estadoUser    = !empty($user['estado']) ? $user['estado'] : (!empty($user['d_estado']) ? $user['d_estado'] : 'No registrado');
$municipioUser = !empty($user['municipio']) ? $user['municipio'] : (!empty($user['d_municipio']) ? $user['d_municipio'] : 'No registrado');
$direccionUser = !empty($user['direccion']) ? $user['direccion'] : (!empty($user['d_direccion']) ? $user['d_direccion'] : 'No registrada');
$edadUser      = !empty($user['edad']) ? $user['edad'] . ' años' : 'No registrada';
$sexoUser      = !empty($user['sexo']) ? $user['sexo'] : 'No registrado';

// Citas/Donaciones
$totalCitas    = 0;
$donaciones    = 0;
$vidasSalvadas = 0;

if (!$esPersonalSalud) {
    $stmtC = $conexion->prepare("SELECT COUNT(*) as total_citas, 
                                        SUM(estado = 'confirmada' AND fecha < CURDATE()) as donaciones
                                 FROM citas WHERE user_id = ?");
    $stmtC->execute([$id]);
    $statsCitas = $stmtC->fetch(PDO::FETCH_ASSOC);

    $totalCitas   = (int)($statsCitas['total_citas'] ?? 0);
    $donaciones   = (int)($statsCitas['donaciones'] ?? 0);
    $vidasSalvadas = $donaciones * 3;
}

$etiquetasRol = [
    'admin'       => ['rank-admin',     'Administrador General'],
    'medico'      => ['rank-medico',    'Médico Evaluador'],
    'laboratorio' => ['rank-lab',       'Laboratorio / Químico'],
    'recepcion'   => ['rank-recepcion', 'Recepción de Ventanilla'],
    'usuario'     => ['rank-aspirante', 'Donante / Paciente']
];

$roleNameText  = $etiquetasRol[$rolActual][1] ?? ucfirst($rolActual);
$nivelDonante  = $donaciones >= 5 ? "Héroe Sanitario" : ($donaciones >= 2 ? "Donante Frecuente" : ($donaciones == 1 ? "Donante Voluntario" : "Aspirante a Donante"));

$folioCertificado = "SB-CERT-" . str_pad($id, 5, "0", STR_PAD_LEFT) . "-" . date('Y');
$menu    = $esPersonalSalud ? "dashboard_admin.php" : "dashboard.php";
$inicial = strtoupper(mb_substr($user['nombre'], 0, 1));

// Mantener variables CSS para los colores de personal vs donante
$tema = $esPersonalSalud
    ? '--pf:#0284c7;--pf-dark:#0369a1;--pf-soft:#e0f2fe;'
    : '--pf:#c1121f;--pf-dark:#8f0d1f;--pf-soft:#fdecee;';

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Calcular límites de fecha de nacimiento (18 a 75 años)
$maxFechaNac = date('Y-m-d', strtotime('-18 years'));
$minFechaNac = date('Y-m-d', strtotime('-75 years'));

$pageTitle = "Mi perfil";
$pageSub   = $esPersonalSalud ? "Información de la cuenta e identidad institucional" : "Expediente digital del donante";
$active    = "perfil";

require $esPersonalSalud ? "layout/header.php" : "layout/header_user.php";
?>

<!-- Estilos dinámicos inyectados -->
<style>
.pf-wide-page { <?= $tema ?> }
</style>

<div class="pf-wide-page">

    <?php if ($flash): ?>
        <div style="padding:14px 18px;border-radius:12px;margin-bottom:20px;font-weight:600;font-size:14.5px;<?= $flash[0] === 'ok' ? 'background:#dcf5e9;color:#17935a' : 'background:#fde0e4;color:#c4263c' ?>">
            <?= e($flash[1]) ?>
        </div>
    <?php endif; ?>

    <div class="pf-dashboard-layout">
        
        <!-- COLUMNA IZQUIERDA -->
        <aside class="pf-side-card">
            <div class="pf-banner-small"></div>
            <div class="pf-avatar-wrapper">
                <div class="pf-avatar-img">
                    <?php if (!empty($user['imagen'])): ?>
                        <img src="<?= e($BASE) ?>uploads/<?= e($user['imagen']) ?>" alt="Foto" onerror="this.remove()">
                    <?php else: ?>
                        <?= e($inicial) ?>
                    <?php endif; ?>
                </div>
                <h2><?= e($user['nombre']) ?></h2>
                <span class="pf-badge-role">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="10"/></svg>
                    <?= e($roleNameText) ?>
                </span>
            </div>

            <div class="pf-blood-card">
                <span class="title">Grupo Sanguíneo</span>
                <div class="val">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
                    <?= e($tipoSanguineo) ?>
                </div>
            </div>

            <div class="pf-side-actions">
                <?php if (!$esPersonalSalud && $donaciones > 0): ?>
                    <button type="button" class="pf-btn-act cert" onclick="openCertModal()">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
                        <span>Ver Certificado Digital</span>
                    </button>
                <?php endif; ?>

                <a href="<?= e($menu) ?>" class="pf-btn-act secondary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                    <span>Regresar al Inicio</span>
                </a>

                <a href="logout.php" class="pf-btn-act logout">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    <span>Cerrar Sesión</span>
                </a>
            </div>
        </aside>

        <!-- COLUMNA DERECHA -->
        <main class="pf-main-content">

            <?php if (!$esPersonalSalud): ?>
                <section class="pf-section-box" style="padding:0;overflow:hidden;border:none">
                    <div class="impact-hero-card">
                        <div>
                            <span class="impact-tag"><?= $nivelDonante ?></span>
                            <h4>Expediente de Impacto Comunitario</h4>
                            <p>Has completado <b><?= $donaciones ?> donación(es) voluntarias</b>. Impacto estimado: <b>Hasta <?= $vidasSalvadas ?> pacientes beneficiados</b>.</p>
                        </div>
                        <?php if ($donaciones > 0): ?>
                            <button type="button" class="pf-btn-act cert" style="width:auto;padding:10px 18px" onclick="openCertModal()">Descargar Reconocimiento</button>
                        <?php endif; ?>
                    </div>
                </section>
            <?php else: ?>
                <section class="pf-section-box" style="padding:0;overflow:hidden;border:none">
                    <div class="staff-hero-card">
                        <span class="impact-tag" style="background:rgba(255,255,255,0.2); color:#fff; border-color:rgba(255,255,255,0.3);">Personal Autorizado</span>
                        <h4 style="margin-top:8px;">Perfil Operativo Institucional</h4>
                        <p>Cuenta activa en la plataforma hospitalaria SecureBlood con credencial asignada de <b><?= e($roleNameText) ?></b>.</p>
                    </div>
                </section>
            <?php endif; ?>

            <!-- DATOS DE IDENTIFICACIÓN Y CONTACTO -->
            <section class="pf-section-box">
                <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #f8fafc; padding-bottom:12px; margin-bottom:18px;">
                    <h3 style="margin-bottom:0;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--pf)" stroke-width="2.5"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><line x1="15" y1="8" x2="17" y2="8"/><line x1="15" y1="12" x2="17" y2="12"/><line x1="7" y1="16" x2="17" y2="16"/></svg>
                        <span>Datos de Identificación y Contacto</span>
                    </h3>
                    <button type="button" class="pf-btn-act secondary" style="width:auto; padding:6px 14px; font-size:12px; border-radius:10px; cursor:pointer;" onclick="abrirModalEdicion()">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                        <span>Editar</span>
                    </button>
                </div>
                <div class="pf-info-grid">
                    <div class="pf-info-card">
                        <div class="ic-svg"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></div>
                        <div class="details"><span>CURP Oficial</span><b><?= e($curpUser) ?></b></div>
                    </div>
                    <div class="pf-info-card">
                        <div class="ic-svg"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
                        <div class="details"><span>Edad</span><b><?= e($edadUser) ?></b></div>
                    </div>
                    <div class="pf-info-card">
                        <div class="ic-svg"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></div>
                        <div class="details"><span>Sexo Biológico</span><b><?= e($sexoUser) ?></b></div>
                    </div>
                    <div class="pf-info-card">
                        <div class="ic-svg"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg></div>
                        <div class="details"><span>Correo Electrónico</span><b><?= e($user['correo']) ?></b></div>
                    </div>
                    <div class="pf-info-card">
                        <div class="ic-svg"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg></div>
                        <div class="details"><span>Teléfono Móvil</span><b><?= e($telefonoUser) ?></b></div>
                    </div>
                </div>
            </section>

            <!-- APARTADO OFICIAL DE FIRMA DIGITAL Y NIP SANITARIO (NOM-253 / NOM-035) -->
            <section class="pf-section-box" style="border-left:4px solid var(--pf);">
                <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #f8fafc; padding-bottom:12px; margin-bottom:18px;">
                    <h3 style="margin-bottom:0; display:flex; align-items:center; gap:8px;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--pf)" stroke-width="2.5"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        <span>Firma Digital y NIP Sanitario (NOM-253 / NOM-035)</span>
                    </h3>
                    <a href="editar_perfil.php#seccion-nip" class="pf-btn-act secondary" style="width:auto; padding:6px 14px; font-size:12px; border-radius:10px; cursor:pointer; text-decoration:none;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                        <span>Cambiar NIP</span>
                    </a>
                </div>
                <div class="pf-info-grid">
                    <div class="pf-info-card">
                        <div class="ic-svg"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></div>
                        <div class="details"><span>Estado de Firma</span><b style="color:#16a34a;">Habilitada y Configurada</b></div>
                    </div>
                    <div class="pf-info-card">
                        <div class="ic-svg"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></div>
                        <div class="details"><span>Clave NIP Personal</span><b style="letter-spacing:4px;">••••</b></div>
                    </div>
                    <div class="pf-info-card" style="grid-column: 1 / -1; background:#f0fdfa; border-color:#ccfbf1;">
                        <div class="ic-svg"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#0d9488" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg></div>
                        <div class="details" style="width:100%;">
                            <span>Aviso de Seguridad Sanitaria</span>
                            <div style="font-size:13px; color:#134e4a; margin-top:2px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                                <span>Tu NIP de 4 dígitos equivale a tu firma autógrafa legal para sellar reportes de vigilancia epidemiológica.</span>
                                <button type="button" onclick="abrirModalOlvidoNip()" style="background:none; border:none; color:#0284c7; font-weight:700; cursor:pointer; text-decoration:underline; font-size:12.5px; padding:0;">¿Olvidaste tu NIP?</button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- UBICACIÓN GEOGRÁFICA -->
            <section class="pf-section-box">
                <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #f8fafc; padding-bottom:12px; margin-bottom:18px;">
                    <h3 style="margin-bottom:0;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--pf)" stroke-width="2.5"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        <span>Ubicación Geográfica</span>
                    </h3>
                    <button type="button" class="pf-btn-act secondary" style="width:auto; padding:6px 14px; font-size:12px; border-radius:10px; cursor:pointer;" onclick="abrirModalUbicacion()">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                        <span>Editar</span>
                    </button>
                </div>
                <div class="pf-info-grid">
                    <div class="pf-info-card">
                        <div class="ic-svg"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg></div>
                        <div class="details"><span>Estado</span><b><?= e($estadoUser) ?></b></div>
                    </div>
                    <div class="pf-info-card">
                        <div class="ic-svg"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M3 21h18M9 8h1M9 12h1M9 16h1M14 8h1M14 12h1M14 16h1M5 21V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16"/></svg></div>
                        <div class="details"><span>Municipio</span><b><?= e($municipioUser) ?></b></div>
                    </div>
                    <div class="pf-info-card">
                        <div class="ic-svg"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg></div>
                        <div class="details"><span>Dirección Principal</span><b><?= e($direccionUser) ?></b></div>
                    </div>
                </div>
            </section>

            <!-- HISTORIAL MÉDICO -->
            <?php if (!$esPersonalSalud): ?>
                <section class="pf-section-box">
                    <div style="display:flex; align-items:center; border-bottom:2px solid #f8fafc; padding-bottom:12px; margin-bottom:18px;">
                        <h3 style="margin-bottom:0;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--pf)" stroke-width="2.5"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                            <span>Historial y Estatus Médico</span>
                        </h3>
                    </div>
                    <div class="pf-info-grid">
                        <div class="pf-info-card">
                            <div class="ic-svg"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg></div>
                            <div class="details"><span>Citas Agendadas</span><b><?= $totalCitas ?> Cita(s)</b></div>
                        </div>
                        <div class="pf-info-card">
                            <div class="ic-svg"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg></div>
                            <div class="details"><span>Donaciones Exitosas</span><b><?= $donaciones ?> Donación(es)</b></div>
                        </div>
                        <div class="pf-info-card">
                            <div class="ic-svg"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></div>
                            <div class="details"><span>Expediente ID</span><b>#<?= e($user['id']) ?></b></div>
                        </div>
                    </div>
                </section>
            <?php endif; ?>
        </main>
    </div>
</div>

<!-- MODAL CERTIFICADO -->
<?php if (!$esPersonalSalud && $donaciones > 0): ?>
<div class="cert-modal-overlay" id="certModal">
    <div class="cert-modal-card">
        <button type="button" class="cert-modal-close" onclick="closeCertModal()">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
        <div class="diploma-box">
            <div class="diploma-header">
                <div class="brand">Plataforma Digital SecureBlood</div>
                <h1>Reconocimiento al Mérito Altruista</h1>
            </div>
            <div class="diploma-body">
                <div class="name"><?= e($user['nombre']) ?></div>
                <div class="text">Por su destacada participación voluntaria habiendo completado <b><?= $donaciones ?> donación(es) voluntaria(s)</b>.</div>
            </div>
            <div class="diploma-footer">
                <div class="diploma-seal">Folio: <b><?= $folioCertificado ?></b></div>
                <div class="diploma-sig">Expedido el <?= date('d/m/Y') ?></div>
            </div>
        </div>
        <div class="cert-actions-bar" style="padding:16px 24px; display:flex; justify-content:flex-end; gap:12px;">
            <button type="button" class="pf-btn-act primary" style="width:auto" onclick="window.print()">Imprimir / PDF</button>
            <button type="button" class="pf-btn-act secondary" style="width:auto" onclick="closeCertModal()">Cerrar</button>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- MODAL IDENTIFICACIÓN Y CONTACTO -->
<div class="edit-modal-overlay" id="modalEdicion">
    <div class="edit-modal-card">
        <h3 style="margin-top:0; font-size:18px; color:#0f172a; border-bottom:1px solid #e2e8f0; padding-bottom:12px; margin-bottom:16px;">Editar Datos de Identificación</h3>
        
        <form action="actualizar_contacto.php" method="POST" id="formEdicionContacto">
            <!-- Campo oculto cargado con el teléfono limpio actual -->
            <input type="hidden" id="telefonoOriginal" value="<?= e($telLimpio) ?>">
            
            <div class="form-group">
                <label>CURP (18 caracteres - Autocompleta Fecha y Sexo)</label>
                <input type="text" name="curp" id="curpInput" value="<?= e($user['curp'] ?? '') ?>" maxlength="18" style="text-transform:uppercase" placeholder="Ej. GAGL980522HCSRNS05">
                <div id="curpWarning" class="warning-box">Formato de CURP inválido.</div>
            </div>

            <div class="form-group">
                <label>Fecha de Nacimiento (Rango 18 a 75 años)</label>
                <input type="date" name="fecha_nacimiento" id="fechaNacInput" min="<?= $minFechaNac ?>" max="<?= $maxFechaNac ?>" required>
                <div id="edadDisplay" class="age-badge" style="display:none;"></div>
                <div id="fechaWarning" class="warning-box">Debes tener entre 18 y 75 años de edad.</div>
            </div>

            <div class="form-group">
                <label>Sexo Biológico</label>
                <select name="sexo" id="sexoSelect" required>
                    <option value="">Seleccione</option>
                    <option value="Hombre" <?= (($user['sexo'] ?? '') === 'Hombre') ? 'selected' : '' ?>>Hombre</option>
                    <option value="Mujer" <?= (($user['sexo'] ?? '') === 'Mujer') ? 'selected' : '' ?>>Mujer</option>
                </select>
            </div>

            <div class="form-group">
                <label>Correo Electrónico</label>
                <input type="email" name="correo" value="<?= e($user['correo'] ?? '') ?>" required>
            </div>

            <div class="form-group">
                <label>Teléfono Móvil (10 dígitos)</label>
                <input type="text" name="telefono" id="telefonoInput" value="<?= e($user['telefono'] ?? '') ?>" maxlength="10" inputmode="numeric" placeholder="Ej. 9661092329" required>
                <div id="telWarning" class="warning-box">El teléfono debe tener exactamente 10 dígitos.</div>
            </div>

            <div class="modal-actions">
                <button type="button" class="pf-btn-act secondary" style="width:auto" onclick="cerrarModalEdicion()">Cancelar</button>
                <button type="submit" class="pf-btn-act primary" style="width:auto" id="btnGuardarSec">Guardar Cambios</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL UBICACIÓN GEOGRÁFICA (Estandarización México FHIR) -->
<div class="edit-modal-overlay" id="modalUbicacion">
    <div class="edit-modal-card">
        <h3 style="margin-top:0; font-size:18px; color:#0f172a; border-bottom:1px solid #e2e8f0; padding-bottom:12px; margin-bottom:16px;">Editar Ubicación Geográfica</h3>
        
        <form action="actualizar_ubicacion.php" method="POST" id="formUbicacion">
            <div class="form-group">
                <label>Estado *</label>
                <select name="estado" id="selectEstadoUbicacion" onchange="cargarMunicipiosUbicacion()" required style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px;">
                    <option value="">Selecciona un estado...</option>
                </select>
            </div>

            <div class="form-group">
                <label>Municipio *</label>
                <select name="municipio" id="selectMunicipioUbicacion" required style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px;">
                    <option value="">Selecciona primero un estado...</option>
                </select>
            </div>

            <div class="form-group">
                <label>Dirección Principal (Calle, Número, Colonia y C.P.) *</label>
                <input type="text" name="direccion" id="inputDireccionUbicacion" value="<?= e($user['direccion'] ?? '') ?>" placeholder="Ej. Av. Los Cedros #621, Fracc. Real del Bosque" required>
            </div>

            <div class="modal-actions">
                <button type="button" class="pf-btn-act secondary" style="width:auto" onclick="cerrarModalUbicacion()">Cancelar</button>
                <button type="submit" class="pf-btn-act primary" style="width:auto">Guardar Cambios</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL VERIFICACIÓN OTP -->
<div class="wa-ov" id="otpModal" role="dialog" aria-modal="true" style="display:none; z-index: 99999;">
    <div class="wa-card">
        <div class="wa-ico">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
        </div>
        <h3>Verifica tu nuevo número</h3>
        <p>Hemos enviado un código de 6 dígitos por WhatsApp al número: <b id="otpTargetNumber"></b></p>
        
        <div style="margin: 20px 0;">
            <input type="text" id="codigoOtpInput" maxlength="6" inputmode="numeric" placeholder="000000" style="width: 100%; text-align: center; font-size: 24px; letter-spacing: 10px; font-weight: bold; padding: 10px; border: 2px solid #e2e8f0; border-radius: 12px;">
        </div>

        <div class="wa-btns">
            <button type="button" class="wa-si" id="btnVerificarOtp" onclick="verificarOtpYGuardar()">Verificar y Guardar</button>
            <button type="button" class="wa-no" onclick="cerrarModalOtp()">Cancelar actualización</button>
        </div>
        <div class="wa-msg" id="otpMsg"></div>
    </div>
</div>

<!-- MODAL RECUPERACIÓN / OLVIDO DE NIP DINÁMICO (SIN ALERTS) -->
<div class="edit-modal-overlay" id="modalOlvidoNip" style="display:none; z-index:99999;">
    <div class="edit-modal-card" style="max-width:440px; text-align:center;">
        
        <!-- ESTADO 1: FORMULARIO DE INGRESO DE CONTRASEÑA -->
        <div id="nipStateForm">
            <h3 style="margin-top:0; font-size:18px; color:#0f172a; border-bottom:1px solid #e2e8f0; padding-bottom:12px; margin-bottom:16px;">Restablecer NIP de Firma</h3>
            <p style="font-size:13px; color:#64748b; margin-bottom:16px;">
                Por norma sanitaria de seguridad (NOM-024-SSA3), ingresa tu <b>Contraseña de la cuenta</b> para verificar tu identidad y generar un NIP de prueba temporal.
            </p>
            
            <div class="form-group" style="margin-bottom:20px;">
                <div style="position:relative; width:100%;">
                    <input type="password" id="passConfirmNip" placeholder="Tu contraseña actual" autocomplete="current-password" style="width:100%; padding:12px 42px 12px 14px; border:1.5px solid #cbd5e1; border-radius:10px; outline:none; font-size:14px; text-align:center; box-sizing:border-box;">
                    <button type="button" onclick="toggleOjoModalPass('passConfirmNip')" title="Mostrar / Ocultar contraseña" style="position:absolute; right:10px; top:50%; transform:translateY(-50%); background:transparent; border:none; color:#64748b; cursor:pointer; display:flex; align-items:center; justify-content:center; padding:4px; width:28px; height:28px; z-index:5;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
            </div>

            <div class="modal-actions" style="justify-content:center;">
                <button type="button" class="pf-btn-act secondary" style="width:auto;" onclick="cerrarModalOlvidoNip()">Cancelar</button>
                <button type="button" class="pf-btn-act primary" style="width:auto;" id="btnValidarPassNip" onclick="procesarRestablecerNip()">Validar e Identificar</button>
            </div>
        </div>

        <!-- ESTADO 2: ÉXITO (VERDE) -->
        <div id="nipStateSuccess" style="display:none;">
            <div style="width:60px; height:60px; background:#dcf5e9; color:#16a34a; border-radius:50%; display:flex; align-items:center; justify-content:center; margin:0 auto 16px; border:2px solid #bbf7d0;">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            </div>
            <h3 style="margin-top:0; font-size:19px; color:#16a34a; margin-bottom:8px;">Identidad Confirmada</h3>
            <p style="font-size:13.5px; color:#475569; margin-bottom:24px; line-height:1.5;" id="nipSuccessMsg">
                Identidad verificada exitosamente. Se ha generado tu NIP temporal y te enviamos una notificación a tu WhatsApp.
            </p>
            <div style="display:flex; justify-content:center;">
                <button type="button" class="pf-btn-act primary" style="width:auto; min-width:140px; padding:10px 24px;" onclick="irAEditarPerfilNip()">Aceptar</button>
            </div>
        </div>

        <!-- ESTADO 3: ERROR (ROJO) -->
        <div id="nipStateError" style="display:none;">
            <div style="width:60px; height:60px; background:#fde0e4; color:#dc2626; border-radius:50%; display:flex; align-items:center; justify-content:center; margin:0 auto 16px; border:2px solid #fecaca;">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
            </div>
            <h3 style="margin-top:0; font-size:19px; color:#dc2626; margin-bottom:8px;">Contraseña Incorrecta</h3>
            <p style="font-size:13.5px; color:#475569; margin-bottom:24px; line-height:1.5;" id="nipErrorMsg">
                La contraseña ingresada no coincide con la de tu cuenta. No se pudo verificar la identidad.
            </p>
            <div class="modal-actions" style="justify-content:center; gap:12px;">
                <button type="button" class="pf-btn-act secondary" style="width:auto;" onclick="cerrarModalOlvidoNip()">Cancelar</button>
                <button type="button" class="pf-btn-act primary" style="width:auto; background:#dc2626;" onclick="resetearFormularioNip()">Volver a intentar</button>
            </div>
        </div>

    </div>
</div>

<script>
/* DICCIONARIO ESTANDARIZADO DE ESTADOS Y MUNICIPIOS DE MÉXICO */
const mexicoGeoData = {
    "Aguascalientes": ["Aguascalientes", "Asientos", "Calvillo", "Cosío", "Jesús María", "Pabellón de Arteaga", "Rincón de Romos", "San José de Gracia", "Tepezalá", "El Llano", "San Francisco de los Romo"],
    "Baja California": ["Ensenada", "Mexicali", "Tecate", "Tijuana", "Playas de Rosarito", "San Quintín", "San Felipe"],
    "Baja California Sur": ["Comondú", "Mulegé", "La Paz", "Los Cabos", "Loreto"],
    "Campeche": ["Calkiní", "Campeche", "Carmen", "Champotón", "Hecelchakán", "Hopelchén", "Palizada", "Tenabo", "Escárcega", "Calakmul", "Candelaria", "Seybaplaya", "Dzitbalché"],
    "Chiapas": ["Tuxtla Gutiérrez", "Jaltenango de la Paz (Angel Albino Corzo)", "Tapachula", "San Cristóbal de las Casas", "Comitán de Domínguez", "Chiapa de Corzo", "Palenque", "Tonalá", "Cintalapa", "Ocozocoautla de Espinosa", "Villaflores", "Pijijiapan", "Arriaga", "Motozintla", "Las Margaritas"],
    "Chihuahua": ["Chihuahua", "Juárez", "Delicias", "Cuauhtémoc", "Parral", "Nuevo Casas Grandes", "Camargo", "Jiménez", "Ojinaga", "Guachochi"],
    "Coahuila": ["Saltillo", "Torreón", "Monclova", "Piedras Negras", "Acuña", "San Pedro", "Frontera", "Ramos Arizpe", "Parras"],
    "Colima": ["Colima", "Manzanillo", "Tecomán", "Villa de Álvarez", "Armería", "Comala", "Coquimatlán", "Cuauhtémoc", "Ixtlahuacán", "Minatitlán"],
    "Ciudad de México": ["Álvaro Obregón", "Azcapotzalco", "Benito Juárez", "Coyoacán", "Cuajimalpa de Morelos", "Cuauhtémoc", "Gustavo A. Madero", "Iztacalco", "Iztapalapa", "Magdalena Contreras", "Miguel Hidalgo", "Milpa Alta", "Tláhuac", "Tlalpan", "Venustiano Carranza", "Xochimilco"],
    "Durango": ["Durango", "Gómez Palacio", "Lerdo", "Pueblo Nuevo", "Santiago Papasquiaro", "Vicente Guerrero", "Guadalupe Victoria"],
    "Guanajuato": ["León", "Irapuato", "Celaya", "Salamanca", "Silao de la Victoria", "Guanajuato", "San Miguel de Allende", "Dolores Hidalgo", "Pénjamo", "Valle de Santiago"],
    "Guerrero": ["Acapulco de Juárez", "Chilpancingo de los Bravo", "Ixtapa-Zihuatanejo", "Iguala de la Independencia", "Taxco de Alarcón", "Chilapa de Álvarez", "Técpan de Galeana"],
    "Hidalgo": ["Pachuca de Soto", "Tulancingo de Bravo", "Tula de Allende", "Ixmiquilpan", "Huejutla de Reyes", "Tizayuca", "Tepeji del Río"],
    "Jalisco": ["Guadalajara", "Zapopan", "San Pedro Tlaquepaque", "Tonalá", "Puerto Vallarta", "Tlajomulco de Zúñiga", "Lagos de Moreno", "Tepatitlán de Morelos", "Ciudad Guzmán"],
    "Estado de México": ["Toluca", "Ecatepec de Morelos", "Naucalpan de Juárez", "Nezahualcóyotl", "Tlalnepantla de Baz", "Chimalhuacán", "Cuautitlán Izcalli", "Atizapán de Zaragoza", "Ixtapaluca", "Tecámac", "Metepec"],
    "Michoacán": ["Morelia", "Uruapan", "Zamora", "Lázaro Cárdenas", "Zitácuaro", "Apatzingán", "Hidalgo", "Pátzcuaro", "La Piedad"],
    "Morelos": ["Cuernavaca", "Jiutepec", "Cuautla", "Temixco", "Jojutla", "Yecapixtla", "Zapata"],
    "Nayarit": ["Tepic", "Bahía de Banderas", "Compostela", "Santiago Ixcuintla", "Tuxpan", "Xalisco", "Ixtlán del Río"],
    "Nuevo León": ["Monterrey", "Guadalupe", "San Pedro Garza García", "San Nicolás de los Garza", "Apodaca", "General Escobedo", "Santa Catarina", "Juárez", "Cadereyta Jiménez"],
    "Oaxaca": ["Oaxaca de Juárez", "San Juan Bautista Tuxtepec", "Heroica Ciudad de Juchitán de Zaragoza", "Santa Cruz Xoxocotlán", "Salina Cruz", "Huajuapan de León", "Puerto Escondido", "Miahuatlán"],
    "Puebla": ["Puebla", "Tehuacán", "San Martín Texmelucan", "San Pedro Cholula", "San Andrés Cholula", "Aatlixco", "Huauchinango", "Teziutlán"],
    "Querétaro": ["Santiago de Querétaro", "San Juan del Río", "El Marqués", "Corregidora", "Tequisquiapan", "Cadereyta de Montes"],
    "Quintana Roo": ["Benito Juárez (Cancún)", "Solidaridad (Playa del Carmen)", "Chetumal (Othón P. Blanco)", "Cozumel", "Tulum", "Isla Mujeres"],
    "San Luis Potosí": ["San Luis Potosí", "Soledad de Graciano Sánchez", "Ciudad Valles", "Matehuala", "Rioverde", "Tamazunchale"],
    "Sinaloa": ["Culiacán", "Mazatlán", "Ahome (Los Mochis)", "Guasave", "Navolato", "Escuinapa"],
    "Sonora": ["Hermosillo", "Cajeme (Ciudad Obregón)", "Nogales", "San Luis Río Colorado", "Guaymas", "Navojoa", "Agua Prieta"],
    "Tabasco": ["Centro (Villahermosa)", "Cárdenas", "Comalcalco", "Huimanguillo", "Macuspana", "Paraíso", "Cunduacán"],
    "Tamaulipas": ["Reynosa", "Heroica Matamoros", "Nuevo Laredo", "Tampico", "Ciudad Victoria", "Ciudad Madero", "Altamira"],
    "Tlaxcala": ["Tlaxcala", "Apizaco", "Huamantla", "Chiautempan", "San Pablo del Monte", "Calpulalpan"],
    "Veracruz": ["Xalapa", "Veracruz", "Coatzacoalcos", "Córdoba", "Orizaba", "Poza Rica de Hidalgo", "Boca del Río", "Minatitlán", "Túxpan"],
    "Yucatán": ["Mérida", "Kanasín", "Valladolid", "Tizimín", "Progreso", "Umán", "Tekax"],
    "Zacatecas": ["Zacatecas", "Fresnillo", "Guadalupe", "Jerez", "Río Grande", "Sombrerete"]
};

function cargarEstadosUbicacion() {
    const selectEstado = document.getElementById("selectEstadoUbicacion");
    if (!selectEstado) return;

    selectEstado.innerHTML = '<option value="">Selecciona un estado...</option>';
    for (let estado in mexicoGeoData) {
        let opt = document.createElement("option");
        opt.value = estado;
        opt.textContent = estado;
        selectEstado.appendChild(opt);
    }
}

function cargarMunicipiosUbicacion() {
    const estadoSel = document.getElementById("selectEstadoUbicacion").value;
    const selectMunicipio = document.getElementById("selectMunicipioUbicacion");
    if (!selectMunicipio) return;

    selectMunicipio.innerHTML = '<option value="">Selecciona un municipio...</option>';

    if (estadoSel && mexicoGeoData[estadoSel]) {
        mexicoGeoData[estadoSel].forEach(function(mun) {
            let opt = document.createElement("option");
            opt.value = mun;
            opt.textContent = mun;
            selectMunicipio.appendChild(opt);
        });
    }
}

function openCertModal() { let m=document.getElementById("certModal"); if(m) m.style.display="flex"; }
function closeCertModal() { let m=document.getElementById("certModal"); if(m) m.style.display="none"; }

function abrirModalEdicion() { 
    document.getElementById('modalEdicion').style.display = 'flex'; 
    validarFormulario();
}
function cerrarModalEdicion() { document.getElementById('modalEdicion').style.display = 'none'; }

function abrirModalUbicacion() { 
    cargarEstadosUbicacion();
    
    let estAct = "<?= e($estadoUser !== 'No registrado' ? $estadoUser : '') ?>";
    let munAct = "<?= e($municipioUser !== 'No registrado' ? $municipioUser : '') ?>";
    
    let selectEst = document.getElementById('selectEstadoUbicacion');
    if (estAct && selectEst) {
        selectEst.value = estAct;
        cargarMunicipiosUbicacion();
        let selectMun = document.getElementById('selectMunicipioUbicacion');
        if (munAct && selectMun) {
            selectMun.value = munAct;
        }
    }
    
    document.getElementById('modalUbicacion').style.display = 'flex'; 
}

function cerrarModalUbicacion() { document.getElementById('modalUbicacion').style.display = 'none'; }

function toggleOjoModalPass(idCampo) {
    var campo = document.getElementById(idCampo);
    if (campo) {
        campo.type = (campo.type === 'password') ? 'text' : 'password';
    }
}

function abrirModalOlvidoNip() {
    document.getElementById('nipStateForm').style.display = 'block';
    document.getElementById('nipStateSuccess').style.display = 'none';
    document.getElementById('nipStateError').style.display = 'none';
    
    var passInp = document.getElementById('passConfirmNip');
    if (passInp) {
        passInp.value = '';
        passInp.type = 'password';
    }
    document.getElementById('modalOlvidoNip').style.display = 'flex';
}

function cerrarModalOlvidoNip() {
    document.getElementById('modalOlvidoNip').style.display = 'none';
}

function resetearFormularioNip() {
    document.getElementById('nipStateForm').style.display = 'block';
    document.getElementById('nipStateSuccess').style.display = 'none';
    document.getElementById('nipStateError').style.display = 'none';
    
    var passInp = document.getElementById('passConfirmNip');
    if (passInp) {
        passInp.value = '';
        passInp.focus();
    }
}

function irAEditarPerfilNip() {
    window.location.href = 'editar_perfil.php#seccion-nip';
}

function procesarRestablecerNip() {
    var passInp = document.getElementById('passConfirmNip');
    var pass = passInp ? passInp.value.trim() : '';
    var btn = document.getElementById('btnValidarPassNip');

    if (pass === '') {
        document.getElementById('nipErrorMsg').textContent = 'Por favor ingresa tu contraseña para continuar.';
        document.getElementById('nipStateForm').style.display = 'none';
        document.getElementById('nipStateError').style.display = 'block';
        return;
    }
    
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Verificando...';
    }

    fetch('ajax_restablecer_nip.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'password=' + encodeURIComponent(pass)
    })
    .then(r => r.json())
    .then(res => {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Validar e Identificar';
        }

        if (res.success) {
            document.getElementById('nipSuccessMsg').textContent = res.message || 'Identidad verificada exitosamente. Se ha generado tu nuevo NIP temporal.';
            document.getElementById('nipStateForm').style.display = 'none';
            document.getElementById('nipStateSuccess').style.display = 'block';
        } else {
            document.getElementById('nipErrorMsg').textContent = res.message || 'Contraseña incorrecta. No se pudo verificar la identidad.';
            document.getElementById('nipStateForm').style.display = 'none';
            document.getElementById('nipStateError').style.display = 'block';
        }
    })
    .catch(err => {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Validar e Identificar';
        }
        document.getElementById('nipErrorMsg').textContent = 'Error de conexión con el servidor al procesar la solicitud.';
        document.getElementById('nipStateForm').style.display = 'none';
        document.getElementById('nipStateError').style.display = 'block';
    });
}

const curpInp = document.getElementById("curpInput");
const fechaInp = document.getElementById("fechaNacInput");
const sexoSel = document.getElementById("sexoSelect");
const telInp = document.getElementById("telefonoInput");
const btnGuardar = document.getElementById("btnGuardarSec");

const curpWarn = document.getElementById("curpWarning");
const fechaWarn = document.getElementById("fechaWarning");
const telWarn = document.getElementById("telWarning");
const edadBadge = document.getElementById("edadDisplay");

const regexCURP = /^[A-Z]{4}\d{6}[HM](AS|BC|BS|CC|CL|CM|CS|CH|DF|DG|GT|GR|HG|JC|MC|MN|MS|NT|NL|OC|PL|QT|QR|SP|SL|SR|TC|TS|TL|VZ|YN|ZS|NE)[B-DF-HJ-NP-TV-Z]{3}[A-Z0-9]\d$/i;

/* Desglose Automático RENAPO sin consumo de API */
function autocompletarPorCurp(curp) {
    if (curp.length >= 10) {
        let yy = curp.substring(4, 6);
        let mm = curp.substring(6, 8);
        let dd = curp.substring(8, 10);
        let sexoChar = curp.charAt(10).toUpperCase();

        let currentYY = new Date().getFullYear() % 100;
        let siglo = (parseInt(yy) <= currentYY) ? "20" : "19";
        let fechaIso = `${siglo}${yy}-${mm}-${dd}`;

        if (!isNaN(Date.parse(fechaIso))) {
            fechaInp.value = fechaIso;
        }

        if (sexoChar === 'H') sexoSel.value = 'Hombre';
        if (sexoChar === 'M') sexoSel.value = 'Mujer';
    }
}

function calcularEdadAnios(fechaNac) {
    if (!fechaNac) return 0;
    let dob = new Date(fechaNac);
    let diffMs = Date.now() - dob.getTime();
    let ageDt = new Date(diffMs);
    return Math.abs(ageDt.getUTCFullYear() - 1970);
}

function validarFormulario() {
    let curpValida = true;
    let fechaValida = true;
    let telValido = true;

    let curpVal = curpInp.value.toUpperCase();
    if (curpVal.length > 0) {
        if (curpVal.length < 18 || !regexCURP.test(curpVal)) {
            curpValida = false;
            curpInp.classList.add("input-error");
            curpInp.classList.remove("input-ok");
            curpWarn.style.display = "block";
        } else {
            curpInp.classList.remove("input-error");
            curpInp.classList.add("input-ok");
            curpWarn.style.display = "none";
        }
    } else {
        curpInp.classList.remove("input-error", "input-ok");
        curpWarn.style.display = "none";
    }

    if (fechaInp.value) {
        let edad = calcularEdadAnios(fechaInp.value);
        edadBadge.textContent = "Edad calculada: " + edad + " años";
        edadBadge.style.display = "inline-block";

        if (edad < 18 || edad > 75) {
            fechaValida = false;
            fechaInp.classList.add("input-error");
            fechaInp.classList.remove("input-ok");
            fechaWarn.style.display = "block";
        } else {
            fechaInp.classList.remove("input-error");
            fechaInp.classList.add("input-ok");
            fechaWarn.style.display = "none";
        }
    } else {
        edadBadge.style.display = "none";
        fechaWarn.style.display = "none";
    }

    let telVal = telInp.value.replace(/\D/g, '');
    telInp.value = telVal;
    if (telVal.length > 0 && telVal.length < 10) {
        telValido = false;
        telInp.classList.add("input-error");
        telInp.classList.remove("input-ok");
        telWarn.style.display = "block";
    } else if (telVal.length === 10) {
        telInp.classList.remove("input-error");
        telInp.classList.add("input-ok");
        telWarn.style.display = "none";
    } else {
        telInp.classList.remove("input-error", "input-ok");
        telWarn.style.display = "none";
    }

    btnGuardar.disabled = !(curpValida && fechaValida && telValido);
}

curpInp.addEventListener("input", function() {
    this.value = this.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
    autocompletarPorCurp(this.value);
    validarFormulario();
});

fechaInp.addEventListener("change", validarFormulario);
telInp.addEventListener("input", validarFormulario);

/* LÓGICA DE INTERCEPCIÓN AJAX PARA OTP DE TELÉFONO */
const formEdicion = document.getElementById('formEdicionContacto');

formEdicion.addEventListener('submit', function(e) {
    const telOrig  = document.getElementById('telefonoOriginal').value.replace(/\D/g, '');
    const telNuevo = document.getElementById('telefonoInput').value.replace(/\D/g, '');

    if (telNuevo !== telOrig && telNuevo.length === 10) {
        e.preventDefault();
        solicitarOtp(telNuevo);
    }
});

function solicitarOtp(telefono) {
    const btn = document.getElementById('btnGuardarSec');
    btn.disabled = true;
    btn.textContent = 'Enviando código...';

    const fd = new FormData();
    fd.append('telefono', telefono);

    fetch('ajax_enviar_otp.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            btn.disabled = false;
            btn.textContent = 'Guardar Cambios';
            
            if (data.success) {
                document.getElementById('otpTargetNumber').textContent = telefono;
                document.getElementById('modalEdicion').style.display = 'none';
                document.getElementById('otpModal').style.display = 'flex';
                document.getElementById('codigoOtpInput').value = '';
                document.getElementById('otpMsg').textContent = '';
                document.getElementById('otpMsg').className = 'wa-msg';
            } else {
                alert('Error al enviar WhatsApp: ' + (data.message || 'Verifica que el bot esté encendido.'));
            }
        })
        .catch(err => {
            btn.disabled = false;
            btn.textContent = 'Guardar Cambios';
            alert('Error de conexión con el servidor al solicitar OTP.');
        });
}

function verificarOtpYGuardar() {
    const codigo = document.getElementById('codigoOtpInput').value;
    const msg = document.getElementById('otpMsg');
    const btnV = document.getElementById('btnVerificarOtp');
    
    if (codigo.length !== 6) {
        msg.className = 'wa-msg err';
        msg.textContent = 'Ingresa los 6 dígitos numéricos.';
        return;
    }

    msg.className = 'wa-msg';
    msg.textContent = 'Verificando código...';
    btnV.disabled = true;

    const fd = new FormData();
    fd.append('codigo', codigo);

    fetch('ajax_verificar_otp.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                msg.className = 'wa-msg ok';
                msg.textContent = 'Verificado. Actualizando perfil...';
                formEdicion.submit(); 
            } else {
                msg.className = 'wa-msg err';
                msg.textContent = 'Código incorrecto o expirado.';
                btnV.disabled = false;
            }
        })
        .catch(err => {
            msg.className = 'wa-msg err';
            msg.textContent = 'Error de conexión durante la validación.';
            btnV.disabled = false;
        });
}

function cerrarModalOtp() {
    document.getElementById('otpModal').style.display = 'none';
    document.getElementById('modalEdicion').style.display = 'flex';
}
</script>

<?php require $esPersonalSalud ? "layout/footer.php" : "layout/footer_user.php"; ?>