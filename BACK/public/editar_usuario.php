<?php
require_once "../middleware/auth.php";
require_once "../config/database.php";

if (function_exists('requerirRol')) {
    requerirRol(['admin', 'administrador']);
} elseif (($_SESSION['user']['permiso'] ?? '') != "admin" && ($_SESSION['user']['rol'] ?? '') != "admin") {
    header("Location: dashboard.php");
    exit;
}

$db = $conexion;
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// CONVERSIÓN AUTOMÁTICA EN BD: Permite almacenar roles personalizados en MySQL
try {
    $db->exec("ALTER TABLE users MODIFY COLUMN rol VARCHAR(50) DEFAULT 'usuario'");
} catch (Throwable $e) {}
try {
    $db->exec("ALTER TABLE users MODIFY COLUMN permiso VARCHAR(50) DEFAULT 'usuario'");
} catch (Throwable $e) {}

$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);

$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header("Location: usuarios.php");
    exit;
}

// Catálogo de roles permitidos
$unidades = [];
try {
    $unidades = $db->query("SELECT id, codigo, nombre, tipo FROM unidades WHERE activo = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $ex) { $unidades = []; }

$rolesValidos = ['administrador', 'almacen', 'gestor', 'responsable_unidad', 'personal_unidad', 'consulta', 'admin', 'usuario', 'recepcion', 'medico', 'laboratorio'];

// Determinar el rol actual
$rolActual = strtolower(trim($user['rol'] ?? ($user['permiso'] ?? 'usuario')));
if (!in_array($rolActual, $rolesValidos, true)) {
    $rolActual = 'usuario';
}

// Si el usuario edita su propia cuenta, se le impide quitarse el acceso administrativo
$esYo = ((int)$user['id'] === (int)($_SESSION['user']['id'] ?? 0));

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre   = trim($_POST['nombre'] ?? '');
    $correo   = trim($_POST['correo'] ?? '');
    $rolNuevo    = strtolower(trim($_POST['rol'] ?? $rolActual));
    $unidadNueva = isset($_POST['unidad_id']) ? (int)$_POST['unidad_id'] : (int)($user['unidad_id'] ?? 1);

    if (!in_array($rolNuevo, $rolesValidos, true)) {
        $rolNuevo = 'usuario';
    }

    if ($esYo) {
        $rolNuevo = $rolActual;
    }

    if ($nombre === '' || $correo === '') {
        $error = 'El nombre y el correo electrónico son obligatorios.';
    } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $error = 'Escribe un correo electrónico válido.';
    } else {
        try {
            $st = $db->prepare("SELECT COUNT(*) FROM users WHERE correo = ? AND id <> ?");
            $st->execute([$correo, $id]);
            if ($st->fetchColumn() > 0) {
                $error = 'Ya existe otro usuario registrado con ese mismo correo electrónico.';
            } else {
                // Guardar directamente en ambas columnas sin degradar el valor
                $stUp = $db->prepare("UPDATE users SET nombre = ?, correo = ?, rol = ?, permiso = ?, unidad_id = ? WHERE id = ?");
                $stUp->execute([$nombre, $correo, $rolNuevo, $rolNuevo, $unidadNueva, $id]);

                $_SESSION['flash'] = ['ok', 'Usuario actualizado correctamente con el rol: ' . ucfirst($rolNuevo)];
                header("Location: usuarios.php");
                exit;
            }
        } catch (PDOException $ex) {
            $error = 'Error al actualizar el usuario: ' . $ex->getMessage();
        }
    }

    $user['nombre'] = $nombre;
    $user['correo'] = $correo;
    if (!$esYo) $rolActual = $rolNuevo;
}

$pageTitle = "Editar usuario";
$pageSub   = "Modifica los datos y el tipo de acceso de la cuenta";
$active    = "usuarios";
require "layout/header.php";
?>

<style>
.uf-wrap { display: grid; grid-template-columns: 1.5fr .8fr; gap: 24px; align-items: start; margin-bottom: 40px; }
.panel-form { background: #ffffff; border-radius: 20px; border: 1px solid #e2e8f0; padding: 28px; box-shadow: 0 4px 20px rgba(0,0,0,0.03); }
.panel-form h2 { font-size: 19px; font-weight: 800; color: #0f172a; margin-bottom: 20px; border-bottom: 2px solid #f1f5f9; padding-bottom: 12px; }

.uf label.lbl { display: block; font-size: 13px; font-weight: 700; color: #334155; margin-bottom: 6px; }
.uf input[type=text], .uf input[type=email] { width: 100%; padding: 12px 14px; border: 1.5px solid #cbd5e1; border-radius: 12px; font-size: 14px; font-family: inherit; background: #fff; color: #0f172a; outline: none; transition: .2s; }
.uf input:focus { border-color: #0284c7; box-shadow: 0 0 0 3px rgba(2,132,199,0.15); }
.uf .field { margin-bottom: 20px; }

.roles { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; }
.role { position: relative; cursor: pointer; display: block; }
.role input { position: absolute; opacity: 0; pointer-events: none; }
.role .box { border: 2px solid #e2e8f0; border-radius: 16px; padding: 16px; background: #fff; transition: .2s; height: 100%; display: flex; flex-direction: column; justify-content: flex-start; }
.role .box .ic { width: 42px; height: 42px; border-radius: 12px; background: #f1f5f9; color: #64748b; display: flex; align-items: center; justify-content: center; margin-bottom: 12px; transition: .2s; flex-shrink: 0; }
.role .box b { display: block; font-size: 14.5px; margin-bottom: 4px; color: #0f172a; font-weight: 800; }
.role .box small { color: #64748b; font-size: 12px; line-height: 1.45; display: block; font-weight: 500; }
.role:hover .box { border-color: #bae6fd; }
.role input:checked + .box { border-color: #0284c7; background: #f0f9ff; box-shadow: 0 6px 18px rgba(2,132,199,0.15); }
.role input:checked + .box .ic { background: #0284c7; color: #fff; }
.role input:disabled + .box { opacity: .65; cursor: not-allowed; }

.nota { background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; border-radius: 12px; padding: 12px 16px; font-size: 13px; margin-top: 14px; font-weight: 600; }

/* ESTILOS DE BOTONES REDISEÑADOS */
.actions { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-top: 28px; padding-top: 20px; border-top: 1px solid #f1f5f9; }

.btn-update-submit {
    background: linear-gradient(135deg, #0284c7, #0369a1);
    color: #ffffff;
    border: none;
    padding: 12px 24px;
    border-radius: 12px;
    font-size: 14px;
    font-weight: 800;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    box-shadow: 0 4px 14px rgba(2,132,199,0.25);
    transition: all 0.2s ease;
}
.btn-update-submit:hover {
    transform: translateY(-1px);
    box-shadow: 0 6px 18px rgba(2,132,199,0.35);
}

.btn-cancel-link {
    background: #f8fafc;
    color: #475569;
    border: 1.5px solid #cbd5e1;
    padding: 11px 20px;
    border-radius: 12px;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s ease;
}
.btn-cancel-link:hover {
    background: #fef2f2;
    color: #dc2626;
    border-color: #fca5a5;
    transform: translateY(-1px);
}

/* REDISEÑO DEL PANEL RESUMEN (TARJETA LATERAL) */
.resumen-card {
    background: #ffffff;
    border-radius: 20px;
    border: 1px solid #e2e8f0;
    padding: 28px 22px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.03);
    text-align: center;
}
.resumen-card .av {
    width: 88px;
    height: 88px;
    border-radius: 50%;
    margin: 0 auto 16px;
    background: linear-gradient(135deg, #0284c7, #0369a1);
    color: #fff;
    font-size: 34px;
    font-weight: 800;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 6px 18px rgba(2,132,199,0.25);
    border: 4px solid #ffffff;
    outline: 2px solid #bae6fd;
}
.resumen-card h3 { font-size: 19px; font-weight: 800; color: #0f172a; margin-bottom: 2px; }
.resumen-card .mail { color: #64748b; font-size: 13px; font-weight: 500; word-break: break-all; margin-bottom: 16px; }

.badge-role {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    border-radius: 20px;
    font-size: 11.5px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.badge-role.admin { background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; }
.badge-role.medico { background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; }
.badge-role.laboratorio { background: #fef3c7; color: #b45309; border: 1px solid #fde68a; }
.badge-role.recepcion { background: #f3e8ff; color: #7e22ce; border: 1px solid #e9d5ff; }
.badge-role.usuario { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }

.datos-list { margin-top: 22px; text-align: left; display: flex; flex-direction: column; gap: 10px; }
.datos-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 12px 14px;
    background: #f8fafc;
    border: 1px solid #f1f5f9;
    border-radius: 12px;
    font-size: 13px;
    transition: .2s;
}
.datos-item:hover { background: #f0f9ff; border-color: #e0f2fe; }
.datos-lbl { display: flex; align-items: center; gap: 8px; color: #64748b; font-weight: 600; }
.datos-val { font-weight: 800; color: #0f172a; }

.blood-tag {
    color: #dc2626;
    background: #fef2f2;
    padding: 3px 10px;
    border-radius: 8px;
    border: 1px solid #fca5a5;
    font-weight: 800;
}

.alert-e { background: #fef2f2; color: #dc2626; border: 1px solid #fca5a5; padding: 13px 16px; border-radius: 12px; margin-bottom: 20px; font-size: 14px; font-weight: 600; }

@media(max-width:900px) { .uf-wrap { grid-template-columns: 1fr; } .roles { grid-template-columns: 1fr; } }
</style>

<div style="margin-bottom:18px">
    <a href="usuarios.php" class="btn-cancel-link" style="padding:8px 14px; font-size:13px;">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
        <span>Volver a usuarios</span>
    </a>
</div>

<div class="uf-wrap uf">

    <div class="panel-form">
        <h2>Datos de la cuenta</h2>

        <?php if ($error): ?><div class="alert-e"><?= e($error) ?></div><?php endif; ?>

        <form method="POST">
            <input type="hidden" name="id" value="<?= e($user['id']) ?>">

            <div class="field">
                <label class="lbl" for="nombre">Nombre completo *</label>
                <input type="text" id="nombre" name="nombre" value="<?= e($user['nombre']) ?>" required>
            </div>

            <div class="field">
                <label class="lbl" for="correo">Correo electrónico *</label>
                <input type="email" id="correo" name="correo" value="<?= e($user['correo']) ?>" required>
            </div>

            <div class="field">
                <label class="lbl" for="unidad_id">Unidad / Hospital asignado *</label>
                <select id="unidad_id" name="unidad_id" required style="width:100%;padding:12px 14px;border:1.5px solid #cbd5e1;border-radius:12px;font-size:14px;font-family:inherit;background:#fff;color:#0f172a;">
                    <?php $uActual = (int)($user['unidad_id'] ?? 1); ?>
                    <?php if (!empty($unidades)): ?>
                        <?php foreach ($unidades as $u): ?>
                            <option value="<?= (int)$u['id'] ?>" <?= $uActual === (int)$u['id'] ? 'selected' : '' ?>>
                                <?= e($u['codigo'] . ' - ' . $u['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <option value="1" selected>Almacén Central (ID 1)</option>
                    <?php endif; ?>
                </select>
            </div>
            <div class="field">
                <label class="lbl">Tipo de acceso / Rol hospitalario *</label>
                <div class="roles">

                    <label class="role">
                        <input type="radio" name="rol" value="administrador" <?= in_array($rolActual, ['admin','administrador'], true) ? 'checked' : '' ?> <?= $esYo ? 'disabled' : '' ?>>
                        <div class="box">
                            <div class="ic"><?= icono('settings', 22) ?></div>
                            <b>Administrador</b>
                            <small>Control global del sistema, usuarios, unidades y reportes.</small>
                        </div>
                    </label>

                    <label class="role">
                        <input type="radio" name="rol" value="almacen" <?= $rolActual === 'almacen' ? 'checked' : '' ?> <?= $esYo ? 'disabled' : '' ?>>
                        <div class="box">
                            <div class="ic"><?= icono('flask', 22) ?></div>
                            <b>Almacén</b>
                            <small>Gestiona entradas, lotes, autorización y envíos desde Almacén Central.</small>
                        </div>
                    </label>

                    <label class="role">
                        <input type="radio" name="rol" value="responsable_unidad" <?= $rolActual === 'responsable_unidad' ? 'checked' : '' ?> <?= $esYo ? 'disabled' : '' ?>>
                        <div class="box">
                            <div class="ic"><?= icono('user', 22) ?></div>
                            <b>Responsable de unidad</b>
                            <small>Solicita insumos, confirma recepciones y supervisa su hospital.</small>
                        </div>
                    </label>

                    <label class="role">
                        <input type="radio" name="rol" value="personal_unidad" <?= $rolActual === 'personal_unidad' ? 'checked' : '' ?> <?= $esYo ? 'disabled' : '' ?>>
                        <div class="box">
                            <div class="ic"><?= icono('user', 22) ?></div>
                            <b>Personal de unidad</b>
                            <small>Registra atenciones, consumos y consulta existencias de su unidad.</small>
                        </div>
                    </label>

                    <label class="role">
                        <input type="radio" name="rol" value="consulta" <?= $rolActual === 'consulta' ? 'checked' : '' ?> <?= $esYo ? 'disabled' : '' ?>>
                        <div class="box">
                            <div class="ic"><?= icono('calendar', 22) ?></div>
                            <b>Consulta</b>
                            <small>Solo lectura para revisar existencias, movimientos y reportes.</small>
                        </div>
                    </label>

                </div>

                <?php if ($esYo): ?>
                    <input type="hidden" name="rol" value="<?= e($rolActual) ?>">
                    <div class="nota">Esta es tu propia cuenta: no puedes cambiar tu tipo de acceso para evitar perder privilegios de administrador.</div>
                <?php endif; ?>
            </div>

            <div class="actions">
                <button type="submit" class="btn-update-submit">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                    <span>Actualizar usuario</span>
                </button>
                <a href="usuarios.php" class="btn-cancel-link">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    <span>Cancelar</span>
                </a>
            </div>
        </form>
    </div>

    <!-- TARJETAS LATERAL RESUMEN MEJORADA -->
    <aside class="resumen-card">
        <div class="av">
            <?php if (!empty($user['imagen'])): ?>
                <img src="<?= e($BASE ?? '') ?>uploads/<?= e($user['imagen']) ?>" alt="Foto" style="width:100%;height:100%;border-radius:50%;object-fit:cover;" onerror="this.remove()">
            <?php else: ?>
                <?= e(strtoupper(mb_substr($user['nombre'], 0, 1))) ?>
            <?php endif; ?>
        </div>
        <h3><?= e($user['nombre']) ?></h3>
        <div class="mail"><?= e($user['correo']) ?></div>
        
        <?php 
            $badgeMap = [
                'admin'              => ['admin',       'Administrador'],
                'administrador'      => ['admin',       'Administrador'],
                'almacen'            => ['laboratorio', 'Almacén'],
                'gestor'             => ['laboratorio', 'Gestor de unidad'],
                'responsable_unidad' => ['medico',      'Responsable de unidad'],
                'personal_unidad'    => ['recepcion',   'Personal de unidad'],
                'consulta'           => ['usuario',     'Consulta'],
                'medico'      => ['medico',      'Médico Evaluador'],
                'laboratorio' => ['laboratorio', 'Laboratorio / Químico'],
                'recepcion'   => ['recepcion',   'Recepción'],
                'usuario'     => ['usuario',     'Usuario / Donante']
            ];
            $bData = $badgeMap[$rolActual] ?? ['usuario', ucfirst($rolActual)];
        ?>
        <span class="badge-role <?= $bData[0] ?>">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="10"/></svg>
            <?= $bData[1] ?>
        </span>

        <div class="datos-list">
            <div class="datos-item">
                <span class="datos-lbl">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    ID Usuario
                </span>
                <span class="datos-val">#<?= e($user['id']) ?></span>
            </div>

            <div class="datos-item">
                <span class="datos-lbl">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                    Teléfono
                </span>
                <span class="datos-val"><?= e($user['telefono'] ?: 'No registrado') ?></span>
            </div>

            <div class="datos-item">
                <span class="datos-lbl">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="2.5"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
                    Tipo Sangre
                </span>
                <span class="datos-val">
                    <?php if (!empty($user['tipo_sanguineo'])): ?>
                        <span class="blood-tag"><?= e($user['tipo_sanguineo']) ?></span>
                    <?php else: ?>
                        <span style="color:#94a3b8; font-weight:600;">No asignado</span>
                    <?php endif; ?>
                </span>
            </div>

            <div class="datos-item">
                <span class="datos-lbl">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                    Ciudad
                </span>
                <span class="datos-val"><?= e($user['ciudad'] ?: 'No registrada') ?></span>
            </div>
        </div>
    </aside>

</div>

<?php require "layout/footer.php"; ?>