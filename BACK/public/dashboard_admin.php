<?php
require_once "../middleware/auth.php";
require_once "../config/database.php";

$db = $conexion;
$id = $_SESSION['user']['id'] ?? ($_SESSION['user']['id_usuario'] ?? 0);

// OBTENER Y SINCRONIZAR ROL REAL DESDE LA BASE DE DATOS
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$rolRaw = !empty($user['rol']) ? $user['rol'] : (!empty($user['permiso']) ? $user['permiso'] : ($_SESSION['user']['rol'] ?? 'usuario'));
$rolUser = strtolower(trim($rolRaw));

if (in_array($rolUser, ['medico', 'médico', 'doctor'], true)) {
    $rolUser = 'medico';
}

if (!empty($_SESSION['user'])) {
    $_SESSION['user']['rol']     = $rolUser;
    $_SESSION['user']['permiso'] = $rolUser;
}

// REDIRECCIÓN SI ES RECEPCIÓN
if ($rolUser === 'recepcion') {
    header("Location: citas_admin.php");
    exit;
}

// PERMISOS DE ACCESO
if (!in_array($rolUser, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta', 'medico', 'laboratorio', 'gestor'], true)) {
    header("Location: dashboard.php");
    exit;
}

// CONFIGURACIÓN DE PÁGINA PARA LAYOUT
$pageTitle = "Dashboard";
$pageSub   = "Panel de administración del sistema";
$active    = "dashboard";

function contar($db, $sql)
{
    try {
        return (int) $db->query($sql)->fetchColumn();
    } catch (Exception $e) {
        return 0;
    }
}

$totalUsuarios   = contar($db, "SELECT COUNT(*) FROM users");
$totalDonantes   = contar($db, "SELECT COUNT(*) FROM donantes");
$citasPendientes = contar($db, "SELECT COUNT(*) FROM citas WHERE estado = 'pendiente'");
$totalInventario = contar($db, "SELECT COUNT(*) FROM inventario");

// CARGAR EL ENCABEZADO Y LA BARRA LATERAL UNIFICADA
require_once __DIR__ . "/layout/header.php";
?>

<style>
/* =========================================
   ESTILOS PROFESIONALES DASHBOARD B. SANGRE
   ========================================= */
.dash-container {
    padding: 10px 0 40px 0;
    width: 96%;
    max-width: 1600px;
    margin: 0 auto;
}

/* Banner Principal */
.dash-banner {
    background: linear-gradient(135deg, #0f3a8c 0%, #17b3cf 100%);
    border-radius: 20px;
    padding: 30px 40px;
    color: #ffffff;
    display: flex;
    align-items: center;
    gap: 25px;
    box-shadow: 0 10px 25px rgba(15, 58, 140, 0.2);
    margin-bottom: 40px;
    position: relative;
    overflow: hidden;
}
.dash-banner::after {
    content: "";
    position: absolute;
    top: -50%;
    right: -10%;
    width: 300px;
    height: 300px;
    background: radial-gradient(circle, rgba(255,255,255,0.15) 0%, transparent 70%);
    border-radius: 50%;
}
.dash-banner .icon-banner {
    background: rgba(255, 255, 255, 0.2);
    width: 80px;
    height: 80px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    backdrop-filter: blur(5px);
    box-shadow: 0 8px 16px rgba(0,0,0,0.1);
    color: white;
}
.dash-banner .text-banner h1 {
    margin: 0;
    font-size: 26px;
    font-weight: 800;
    letter-spacing: 0.5px;
    text-align: left;
}
.dash-banner .text-banner p {
    margin: 8px 0 0 0;
    font-size: 15px;
    opacity: 0.9;
}

/* Títulos de sección */
.dash-section-title {
    font-size: 18px;
    color: #0f3a8c;
    font-weight: 800;
    margin-bottom: 20px;
    border-left: 4px solid #e53950;
    padding-left: 12px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Grid de Estadísticas */
.dash-stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 20px;
    margin-bottom: 40px;
}
.dash-stat-card {
    background: #ffffff;
    border-radius: 16px;
    padding: 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
    border: 1px solid #e2e8f0;
    transition: transform 0.3s ease, box-shadow 0.3s ease;
}
.dash-stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 25px rgba(0,0,0,0.08);
}
.dash-stat-info .num {
    font-size: 32px;
    font-weight: 900;
    color: #1e293b;
    line-height: 1;
}
.dash-stat-info .lbl {
    font-size: 14px;
    font-weight: 700;
    color: #64748b;
    margin-top: 8px;
    text-transform: uppercase;
}
.dash-stat-info .sub {
    font-size: 12px;
    color: #94a3b8;
    margin-top: 4px;
}
.dash-stat-icon {
    width: 60px;
    height: 60px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
}
.icon-blue { background: #e0f2fe; color: #0284c7; }
.icon-red { background: #fee2e2; color: #dc2626; }
.icon-orange { background: #fef3c7; color: #d97706; }
.icon-purple { background: #f3e8ff; color: #7e22ce; }

/* Grid de Módulos (Accesos Rápidos) - FORZADO A 4 COLUMNAS */
.dash-modules-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
}
@media (max-width: 1200px) {
    .dash-modules-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 768px) {
    .dash-modules-grid { grid-template-columns: 1fr; }
}
.dash-module-card {
    background: #ffffff;
    border-radius: 16px;
    padding: 24px;
    text-decoration: none;
    display: flex;
    align-items: flex-start;
    gap: 16px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
    border: 1px solid #e2e8f0;
    position: relative;
    overflow: hidden;
    transition: all 0.3s ease;
}
.dash-module-card::before {
    content: "";
    position: absolute;
    top: 0; left: 0; width: 4px; height: 100%;
    background: var(--c);
    transition: width 0.3s ease;
}
.dash-module-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 25px rgba(0,0,0,0.08);
}
.dash-module-card:hover::before {
    width: 8px;
}
.dash-module-icon {
    width: 50px;
    height: 50px;
    border-radius: 12px;
    background: #f8fafc;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--c);
    flex-shrink: 0;
}
.dash-module-text h3 {
    margin: 0 0 6px 0;
    font-size: 16px;
    font-weight: 800;
    color: #1e293b;
}
.dash-module-text p {
    margin: 0;
    font-size: 13px;
    color: #64748b;
    line-height: 1.4;
}
.dash-module-go {
    position: absolute;
    right: 20px;
    top: 50%;
    transform: translateY(-50%);
    color: #cbd5e1;
    transition: color 0.3s ease, transform 0.3s ease;
}
.dash-module-card:hover .dash-module-go {
    color: var(--c);
    transform: translate(5px, -50%);
}
</style>

<div class="dash-container">
    
    <!-- BANNER DE BIENVENIDA -->
    <div class="dash-banner">
        <div class="icon-banner">
            <?= icono('activity', 40) ?>
        </div>
        <div class="text-banner">
            <h1>Centro Operativo - Banco de Sangre</h1>
            <p>Monitoreo en tiempo real de inventario, donantes y flujo clínico.</p>
        </div>
    </div>

    <!-- SECCIÓN ESTADÍSTICAS -->
    <h2 class="dash-section-title">Resumen Operativo</h2>
    <div class="dash-stats-grid">
        
        <?php if (in_array($rolUser, ['admin', 'administrador'], true)): ?>
            <div class="dash-stat-card">
                <div class="dash-stat-info">
                    <div class="num"><?= $totalUsuarios ?></div>
                    <div class="lbl">Personal</div>
                    <div class="sub">Cuentas activas</div>
                </div>
                <div class="dash-stat-icon icon-blue">
                    <?= icono('users', 32) ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (in_array($rolUser, ['admin', 'medico'], true)): ?>
            <div class="dash-stat-card">
                <div class="dash-stat-info">
                    <div class="num"><?= $totalDonantes ?></div>
                    <div class="lbl">Donantes</div>
                    <div class="sub">Registros históricos</div>
                </div>
                <div class="dash-stat-icon icon-red">
                    <?= icono('heart', 32) ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (in_array($rolUser, ['admin', 'medico'], true)): ?>
            <div class="dash-stat-card">
                <div class="dash-stat-info">
                    <div class="num"><?= $citasPendientes ?></div>
                    <div class="lbl">En Espera</div>
                    <div class="sub">Citas por confirmar</div>
                </div>
                <div class="dash-stat-icon icon-orange">
                    <?= icono('clock', 32) ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (in_array($rolUser, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta', 'laboratorio', 'medico'], true)): ?>
            <div class="dash-stat-card">
                <div class="dash-stat-info">
                    <div class="num"><?= $totalInventario ?></div>
                    <div class="lbl">Inventario</div>
                    <div class="sub">Unidades de sangre</div>
                </div>
                <div class="dash-stat-icon icon-purple">
                    <?= icono('droplet', 32) ?>
                </div>
            </div>
        <?php endif; ?>

    </div>

    <!-- SECCIÓN MÓDULOS -->
    <h2 class="dash-section-title">Módulos del Sistema</h2>
    <div class="dash-modules-grid">
        <!-- ================= MÓDULOS DE ALMACÉN (GOBIERNO / INVENTARIOS) ================= -->
        <?php if (in_array($rolUser, ['admin', 'administrador', 'almacen', 'consulta'], true)): ?>
            <a href="inventario.php" class="dash-module-card" style="--c:#0284c7">
                <div class="dash-module-icon"><?= icono('droplet', 26) ?></div>
                <div class="dash-module-text">
                    <div class="dash-module-title">Gestión de Stock (Almacén)</div>
                    <div class="dash-module-desc">Registro, control de existencias y alertas de insumos en almacén central.</div>
                </div>
            </a>

            <a href="solicitudes.php" class="dash-module-card" style="--c:#d97706">
                <div class="dash-module-icon"><?= icono('file-text', 26) ?></div>
                <div class="dash-module-text">
                    <div class="dash-module-title">Solicitudes de Insumos</div>
                    <div class="dash-module-desc">Revisión, autorización o rechazo de requerimientos hospitalarios.</div>
                </div>
            </a>

            <a href="solicitudes.php" class="dash-module-card" style="--c:#059669">
                <div class="dash-module-icon"><?= icono('download', 26) ?></div>
                <div class="dash-module-text">
                    <div class="dash-module-title">Envíos y Comprobantes</div>
                    <div class="dash-module-desc">Emisión de tickets de envío con folio, cantidades y trazabilidad.</div>
                </div>
            </a>
        <?php endif; ?>

        <!-- ================= MÓDULOS DE UNIDADES HOSPITALARIAS ================= -->
        <?php if (in_array($rolUser, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta'], true)): ?>
            <a href="inventario.php" class="dash-module-card" style="--c:#0f766e">
                <div class="dash-module-icon"><?= icono('grid', 26) ?></div>
                <div class="dash-module-text">
                    <div class="dash-module-title">Stock Local por Unidad</div>
                    <div class="dash-module-desc">Consulta y control de existencias asignadas a unidades hospitalarias.</div>
                </div>
            </a>

            <a href="solicitudes.php" class="dash-module-card" style="--c:#7c3aed">
                <div class="dash-module-icon"><?= icono('calendar', 26) ?></div>
                <div class="dash-module-text">
                    <div class="dash-module-title">Envío de Solicitudes (Unidad)</div>
                    <div class="dash-module-desc">Seguimiento de solicitudes de abastecimiento enviadas por hospitales.</div>
                </div>
            </a>

            <a href="reportes/reportes.php" class="dash-module-card" style="--c:#475569">
                <div class="dash-module-icon"><?= icono('chart', 26) ?></div>
                <div class="dash-module-text">
                    <div class="dash-module-title">Estadísticas y Consumo Local</div>
                    <div class="dash-module-desc">Indicadores de insumos, reportes ejecutivos y consumo por unidad.</div>
                </div>
            </a>
        <?php endif; ?>
        
        <!-- ================= FILA 1: FLUJO OPERATIVO Y CLÍNICO ================= -->
        <?php if (in_array($rolUser, ['admin', 'medico'], true)): ?>
            <a href="donantesAdmin.php" class="dash-module-card" style="--c:#dc2626">
                <div class="dash-module-icon"><?= icono('heart', 26) ?></div>
                <div class="dash-module-text">
                    <h3>Directorio de Donantes</h3>
                    <p>Consultar historiales y expedientes de donantes registrados.</p>
                </div>
                <div class="dash-module-go"><?= icono('arrow', 20) ?></div>
            </a>
        <?php endif; ?>

        <?php if (in_array($rolUser, ['admin', 'medico'], true)): ?>
            <a href="citas_admin.php" class="dash-module-card" style="--c:#d97706">
                <div class="dash-module-icon"><?= icono('calendar', 26) ?></div>
                <div class="dash-module-text">
                    <h3>Control de Citas</h3>
                    <p>Gestionar agenda diaria y admisiones en ventanilla.</p>
                </div>
                <div class="dash-module-go"><?= icono('arrow', 20) ?></div>
            </a>
        <?php endif; ?>

        <?php if (in_array($rolUser, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta', 'laboratorio', 'medico'], true)): ?>
            <a href="laboratorio.php" class="dash-module-card" style="--c:#059669">
                <div class="dash-module-icon"><?= icono('flask', 26) ?></div>
                <div class="dash-module-text">
                    <h3>Laboratorio Clínico</h3>
                    <p>Procesar pruebas serológicas, cruzadas y muestras médicas.</p>
                </div>
                <div class="dash-module-go"><?= icono('arrow', 20) ?></div>
            </a>
            
            <a href="inventario.php" class="dash-module-card" style="--c:#7e22ce">
                <div class="dash-module-icon"><?= icono('droplet', 26) ?></div>
                <div class="dash-module-text">
                    <h3>Inventario Sanguíneo</h3>
                    <p>Control de existencias y caducidad de hemocomponentes.</p>
                </div>
                <div class="dash-module-go"><?= icono('arrow', 20) ?></div>
            </a>
        <?php endif; ?>

        <!-- ================= FILA 2: ADMINISTRACIÓN Y NORMATIVA ================= -->
        <?php if (in_array($rolUser, ['admin', 'administrador'], true)): ?>
            <a href="usuarios.php" class="dash-module-card" style="--c:#0284c7">
                <div class="dash-module-icon"><?= icono('users', 26) ?></div>
                <div class="dash-module-text">
                    <h3>Gestión de Usuarios</h3>
                    <p>Administrar cuentas, roles operativos y permisos del personal.</p>
                </div>
                <div class="dash-module-go"><?= icono('arrow', 20) ?></div>
            </a>

            <a href="auditoria.php" class="dash-module-card" style="--c:#334155">
                <div class="dash-module-icon"><?= icono('search', 26) ?></div>
                <div class="dash-module-text">
                    <h3>Auditoría y Seguridad</h3>
                    <p>Bitácora de movimientos, accesos y trazabilidad de usuarios.</p>
                </div>
                <div class="dash-module-go"><?= icono('arrow', 20) ?></div>
            </a>
        <?php endif; ?>

        <?php if (in_array($rolUser, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta', 'laboratorio', 'medico'], true)): ?>
            <a href="reportes/reportes.php" class="dash-module-card" style="--c:#475569">
                <div class="dash-module-icon"><?= icono('chart', 26) ?></div>
                <div class="dash-module-text">
                    <h3>Reportes Normativos</h3>
                    <p>Generación de reportes de auditoría y estadísticas operativas.</p>
                </div>
                <div class="dash-module-go"><?= icono('arrow', 20) ?></div>
            </a>
            
            <a href="hemovigilancia.php" class="dash-module-card" style="--c:#0ea5e9">
                <div class="dash-module-icon"><?= icono('shield', 26) ?></div>
                <div class="dash-module-text">
                    <h3>Hemovigilancia</h3>
                    <p>Registro de reacciones adversas y control de calidad NOM-253.</p>
                </div>
                <div class="dash-module-go"><?= icono('arrow', 20) ?></div>
            </a>
        <?php endif; ?>

    </div>

</div>

</main>
</div>
</div>
</body>
</html>