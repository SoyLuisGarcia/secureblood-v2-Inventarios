<?php
require_once "../middleware/auth.php";
require_once "../config/database.php";

$id = (int)$_SESSION['user']['id'];

// AUTOMIGRACIÓN: Garantiza las columnas de NIP y estatus de configuración
try {
    if (!$conexion->query("SHOW COLUMNS FROM users LIKE 'nip_firma'")->fetch()) {
        $conexion->exec("ALTER TABLE users ADD COLUMN nip_firma VARCHAR(10) DEFAULT NULL");
    }
    if (!$conexion->query("SHOW COLUMNS FROM users LIKE 'nip_configurado'")->fetch()) {
        $conexion->exec("ALTER TABLE users ADD COLUMN nip_configurado TINYINT DEFAULT 0");
    }
} catch (Throwable $e) {
    error_log("Error al verificar columnas de NIP: " . $e->getMessage());
}

$stmt = $conexion->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Verificación estricta de estatus
$esNipConfigurado = ((int)($user['nip_configurado'] ?? 0) === 1);

// Generar NIP Temporal inicial ÚNICAMENTE si nunca se ha asignado un NIP ni configurado
if (empty($user['nip_firma']) && !$esNipConfigurado) {
    $nipTemporalGenerado = sprintf("%04d", mt_rand(1000, 9999));
    $upTemp = $conexion->prepare("UPDATE users SET nip_firma = ?, nip_configurado = 0 WHERE id = ?");
    $upTemp->execute([$nipTemporalGenerado, $id]);
    $user['nip_firma'] = $nipTemporalGenerado;
    $esNipConfigurado = false;
}

$esAdmin = (($_SESSION['user']['permiso'] ?? '') === 'admin');
$tema = $esAdmin
    ? '--pf:#17b3cf;--pf-dark:#0f93ab;--pf-soft:#e8f8fb;'
    : '--pf:#c1121f;--pf-dark:#8f0d1f;--pf-soft:#fdecee;';

$tiposSangre = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$pageTitle = "Editar perfil";
$pageSub   = "Actualiza tu información personal";
$active    = "perfil";
require $esAdmin ? "layout/header.php" : "layout/header_user.php";
?>

<style>
.ep-page{max-width:860px;margin:0 auto}
.ep-card{background:#fff;border-radius:20px;box-shadow:0 10px 30px rgba(0,0,0,.08);padding:34px}
.ep-card h2{font-size:26px;margin-bottom:4px}
.ep-card .sub{color:#8a8d99;font-size:14.5px;margin-bottom:26px}
.ep-top{display:flex;align-items:center;gap:22px;margin-bottom:28px;flex-wrap:wrap}
.ep-avatar{width:96px;height:96px;border-radius:50%;overflow:hidden;border:4px solid #fff;box-shadow:0 4px 14px rgba(0,0,0,.2);background:linear-gradient(135deg,var(--pf),var(--pf-dark));color:#fff;font-size:38px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.ep-avatar img{width:100%;height:100%;object-fit:cover}
.ep-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}
.ep-grid .full{grid-column:1/-1}
.ep-card label{display:block;font-size:13px;font-weight:600;color:#555;margin-bottom:6px}

/* PREVENCIÓN DE AUTORRELLENADO DEL NAVEGADOR Y ALINEACIÓN DE OJO */
.field-input-group {
    position: relative;
    width: 100%;
}
.field-input-group input, .ep-card select {
    width: 100%;
    padding: 12px 45px 12px 14px !important;
    border: 1.5px solid #e2e2e8;
    border-radius: 12px;
    font-size: 14.5px;
    font-family: inherit;
    background: #fff;
    outline: none;
    transition: .2s;
    box-sizing: border-box;
}

/* Máscara de puntos CSS para evitar que Chrome/Brave confundan el NIP con la contraseña de la cuenta */
.nip-masked {
    -webkit-text-security: disc;
    -moz-text-security: disc;
    font-weight: 800;
    letter-spacing: 4px;
}
.nip-masked.revealed {
    -webkit-text-security: none;
    -moz-text-security: none;
    letter-spacing: normal;
    font-weight: normal;
}

.ep-card input[type=file] {
    width: 100%;
    padding: 9px;
    border: 1.5px dashed #cfd0d8;
    border-radius: 12px;
    font-size: 14px;
    background: #fafafb;
}
.field-input-group input:focus, .ep-card select:focus {
    border-color: var(--pf);
    box-shadow: 0 0 0 3px var(--pf-soft);
}

.btn-eye-toggle {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    background: transparent;
    border: none;
    color: #64748b;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 4px;
    width: 28px;
    height: 28px;
    z-index: 5;
}
.btn-eye-toggle:hover { color: var(--pf); }

.ep-btns{display:flex;gap:12px;flex-wrap:wrap;margin-top:28px}
.ep-b{padding:12px 30px;border-radius:30px;font-size:15px;font-weight:700;border:none;cursor:pointer;font-family:inherit;background:var(--pf);color:#fff;transition:.2s;display:inline-block;text-decoration:none}
.ep-b:hover{transform:translateY(-2px);box-shadow:0 8px 18px rgba(0,0,0,.2)}
.ep-b.alt{background:#fff;color:var(--pf);border:2px solid var(--pf);padding:10px 28px}
.ep-b.alt:hover{background:var(--pf-soft);box-shadow:none}

.badge-nip-temp {
    background: #fef2f2;
    border: 1.5px solid #fecaca;
    color: #991b1b;
    padding: 14px 18px;
    border-radius: 12px;
    font-size: 13.5px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.badge-nip-ok {
    background: #f0fdf4;
    border: 1.5px solid #bbf7d0;
    color: #166534;
    padding: 14px 18px;
    border-radius: 12px;
    font-size: 13.5px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 12px;
}

@media(max-width:700px){.ep-grid{grid-template-columns:1fr}.ep-card{padding:24px}}
</style>

<div class="ep-page" style="<?= $tema ?>">
    <div class="ep-card">
        <h2>Editar perfil</h2>
        <p class="sub">Modifica tus datos y guarda los cambios.</p>

        <!-- VISUALIZACIÓN DE MENSAJES FLASH DE ERROR / ÉXITO -->
        <?php if ($flash): ?>
            <div style="padding:14px 18px;border-radius:12px;margin-bottom:20px;font-weight:600;font-size:14.5px;<?= $flash[0] === 'ok' ? 'background:#dcf5e9;color:#17935a' : 'background:#fde0e4;color:#c4263c' ?>">
                <?= e($flash[1]) ?>
            </div>
        <?php endif; ?>

        <form action="actualizar_perfil.php" method="POST" enctype="multipart/form-data" autocomplete="off" onsubmit="return validarCambioNipForm();">
            <input type="hidden" name="id" value="<?= e($user['id']) ?>">

            <!-- TRAP: ELEMENTOS DE ENGAÑO CONTRA AUTOFUL DEL NAVEGADOR -->
            <input type="text" name="fake_username_remember" style="display:none;" tabindex="-1" aria-hidden="true">
            <input type="password" name="fake_password_remember" style="display:none;" tabindex="-1" aria-hidden="true">

            <div class="ep-top">
                <div class="ep-avatar" id="vista">
                    <?php if (!empty($user['imagen'])): ?>
                        <img src="<?= e($BASE) ?>uploads/<?= e($user['imagen']) ?>" alt="Foto" onerror="this.remove()">
                    <?php else: ?>
                        <?= e(strtoupper(mb_substr($user['nombre'], 0, 1))) ?>
                    <?php endif; ?>
                </div>
                <div style="flex:1;min-width:220px">
                    <label>Foto de perfil</label>
                    <input type="file" name="imagen" id="imagen" accept="image/*">
                </div>
            </div>

            <div class="ep-grid">
                <div>
                    <label>Nombre Completo * (Solo letras)</label>
                    <div class="field-input-group">
                        <input type="text" name="nombre" value="<?= e($user['nombre']) ?>" 
                               oninput="this.value = this.value.replace(/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s\.\'-]/g, '');" required>
                    </div>
                </div>
                <div>
                    <label>Correo Electrónico *</label>
                    <div class="field-input-group">
                        <input type="email" name="correo" value="<?= e($user['correo']) ?>" required>
                    </div>
                </div>
                <div>
                    <label>Teléfono Móvil * (10 dígitos)</label>
                    <div class="field-input-group">
                        <input type="text" name="telefono" value="<?= e($user['telefono']) ?>" 
                               inputmode="numeric" pattern="[0-9]{10}" maxlength="10" title="Ingresa un número telefónico de 10 dígitos" 
                               oninput="this.value = this.value.replace(/[^0-9]/g, '');" required>
                    </div>
                </div>
                <div>
                    <label>Tipo sanguíneo *</label>
                    <select name="tipo_sanguineo" required>
                        <?php foreach ($tiposSangre as $t): ?>
                            <option value="<?= $t ?>" <?= ($user['tipo_sanguineo'] ?? '') === $t ? 'selected' : '' ?>><?= $t ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="full">
                    <label>Ciudad / Municipio</label>
                    <div class="field-input-group">
                        <input type="text" name="ciudad" value="<?= e($user['ciudad'] ?? '') ?>" 
                               oninput="this.value = this.value.replace(/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s\.\'-]/g, '');" placeholder="Ej. Tuxtla Gutiérrez">
                    </div>
                </div>

                <!-- SECCIÓN DE FIRMA DIGITAL Y NIP SANITARIO -->
                <div class="full" id="seccion-nip" style="margin-top:24px; padding-top:24px; border-top:1.5px dashed #e2e2e8;">
                    <div style="display:flex; align-items:center; gap:10px; margin-bottom:8px;">
                        <div style="color:var(--pf);"><?= function_exists('icono') ? icono('shield', 22) : '' ?></div>
                        <h3 style="font-size:18px; color:#1e293b; margin:0;">Firma Digital y NIP Sanitario (NOM-253-SSA1 / NOM-035)</h3>
                    </div>
                    
                    <p style="font-size:13px; color:#64748b; margin-bottom:18px;">
                        Este NIP de 4 dígitos autoriza y sella legalmente tus firmas en reportes epidemiológicos.
                    </p>

                    <?php if (!$esNipConfigurado): ?>
                        <!-- AVISO VISIBLE ÚNICAMENTE CUANDO EL NIP ES TEMPORAL Y NO SE HA CONFIGURADO (PRIMERA VEZ) -->
                        <div class="badge-nip-temp">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                            <div>
                                <b>Tu NIP temporal de activación es: <span style="font-family:monospace; font-size:18px; text-decoration:underline;"><?= e($user['nip_firma']) ?></span></b><br>
                                <small>Ingresa este número en "NIP Actual" para reemplazarlo por tu NIP personal definitivo de 4 dígitos.</small>
                            </div>
                        </div>
                    <?php else: ?>
                        <!-- BANNER VERDE: NIP PERSONAL DEFINITIVO CONFIGURADO Y ACTIVO -->
                        <div class="badge-nip-ok">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                            <div>
                                <b>NIP Personal Configurado y Activo</b><br>
                                <small>Tu clave de firma está vinculada. Para modificarla, ingresa tu NIP personal actual a continuación.</small>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="ep-grid">
                        <div>
                            <label>NIP Actual <?= !$esNipConfigurado ? '(Temporal de Activación) *' : '(Personal Actual) *' ?></label>
                            <div class="field-input-group">
                                <input type="text" name="nip_actual" id="nip_actual" class="nip-masked" maxlength="4" inputmode="numeric" 
                                       autocomplete="off" readonly onfocus="this.removeAttribute('readonly');" 
                                       oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 4);" placeholder="••••">
                                <button type="button" class="btn-eye-toggle" onclick="toggleOjoVis('nip_actual')">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                </button>
                            </div>
                        </div>

                        <div>
                            <label>Nuevo NIP Personal (4 dígitos) *</label>
                            <div class="field-input-group">
                                <input type="text" name="nip_nuevo" id="nip_nuevo" class="nip-masked" maxlength="4" inputmode="numeric" 
                                       autocomplete="off" readonly onfocus="this.removeAttribute('readonly');" 
                                       oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 4);" placeholder="Ej. 5678">
                                <button type="button" class="btn-eye-toggle" onclick="toggleOjoVis('nip_nuevo')">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                </button>
                            </div>
                        </div>

                        <div class="full">
                            <label>Confirmar Nuevo NIP *</label>
                            <div class="field-input-group">
                                <input type="text" name="nip_confirmar" id="nip_confirmar" class="nip-masked" maxlength="4" inputmode="numeric" 
                                       autocomplete="off" readonly onfocus="this.removeAttribute('readonly');" 
                                       oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 4);" placeholder="Repite los 4 dígitos">
                                <button type="button" class="btn-eye-toggle" onclick="toggleOjoVis('nip_confirmar')">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                </button>
                            </div>
                        </div>

                        <div class="full" style="margin-top:8px;">
                            <label style="display:flex; align-items:flex-start; gap:10px; cursor:pointer; font-size:13px; color:#475569; font-weight:normal;">
                                <input type="checkbox" name="acepto_terminos_nip" id="acepto_terminos_nip" value="1" style="width:auto; margin-top:3px;">
                                <span>Acepto que mi NIP de 4 dígitos equivale a mi firma autógrafa para la autorización y sellado de reportes oficiales de vigilancia epidemiológica (SUIVE / NOM-035).</span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="ep-btns">
                <button type="submit" class="ep-b">Guardar cambios</button>
                <a href="perfil.php" class="ep-b alt">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<script>
document.getElementById('imagen').addEventListener('change', function(){
    var f = this.files[0];
    if (!f) return;
    var r = new FileReader();
    r.onload = function(ev){
        document.getElementById('vista').innerHTML = '<img src="' + ev.target.result + '" alt="Vista previa">';
    };
    r.readAsDataURL(f);
});

function toggleOjoVis(idCampo) {
    var campo = document.getElementById(idCampo);
    campo.classList.toggle('revealed');
}

function validarCambioNipForm() {
    var nipNuevo = document.getElementById('nip_nuevo').value.trim();
    var nipConf = document.getElementById('nip_confirmar').value.trim();
    var terms = document.getElementById('acepto_terminos_nip').checked;

    if (nipNuevo !== '' || nipConf !== '') {
        if (nipNuevo.length !== 4 || isNaN(nipNuevo)) {
            alert('El nuevo NIP debe tener exactamente 4 números.');
            return false;
        }
        if (nipNuevo !== nipConf) {
            alert('El nuevo NIP y su confirmación no coinciden. Revisa tus datos.');
            return false;
        }
        if (!terms) {
            alert('Debes aceptar los términos de firma autógrafa digital para guardar tu NIP.');
            return false;
        }
    }
    return true;
}
</script>

<?php require $esAdmin ? "layout/footer.php" : "layout/footer_user.php"; ?>