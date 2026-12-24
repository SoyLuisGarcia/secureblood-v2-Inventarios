<?php
require_once "../middleware/auth.php";
require_once "../config/database.php";

if (!in_array(strtolower(trim($_SESSION['user']['rol'] ?? ($_SESSION['user']['permiso'] ?? ''))), ['admin', 'administrador'], true)) {
    header("Location: dashboard.php");
    exit;
}

$db = $conexion;
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

/* Devuelve el valor correcto para la columna rol/permiso según cómo esté definida en tu tabla.
   Si la columna no existe devuelve null (y simplemente no se toca). */
function valorColumna(PDO $db, $col, $rol)
{
    $c = $db->query("SHOW COLUMNS FROM users LIKE '$col'")->fetch(PDO::FETCH_ASSOC);
    if (!$c) return null;
    if (stripos($c['Type'], 'enum(') === 0) {
        preg_match_all("/'([^']*)'/", $c['Type'], $m);
        $vals = $m[1];
        if (in_array($rol, $vals, true)) return $rol;
        if ($rol === 'admin') return null;
        foreach (['usuario', 'user', 'paciente', 'donante'] as $v) {
            if (in_array($v, $vals, true)) return $v;
        }
        foreach ($vals as $v) { if ($v !== 'admin') return $v; }
    }
    return $rol;
}

/* Guarda la contraseña igual que el resto del sistema:
   si ya hay contraseñas cifradas (bcrypt) en la tabla, cifra la nueva; si no, la guarda como hasta ahora. */
function prepararPassword(PDO $db, $plain)
{
    $hay = $db->query('SELECT COUNT(*) FROM users WHERE password LIKE \'$2y$%\' OR password LIKE \'$2a$%\'')->fetchColumn();
    return $hay ? password_hash($plain, PASSWORD_DEFAULT) : $plain;
}

$unidades = [];
try {
    $unidades = $db->query("SELECT id, codigo, nombre, tipo FROM unidades WHERE activo = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $unidades = []; }

$rolesValidos = ['administrador', 'almacen', 'gestor', 'responsable_unidad', 'personal_unidad', 'consulta', 'admin', 'usuario'];
$error     = '';
$rolSel    = strtolower(trim($_POST['rol'] ?? 'personal_unidad'));
if (!in_array($rolSel, $rolesValidos, true)) { $rolSel = 'personal_unidad'; }
$unidadSel = (int)($_POST['unidad_id'] ?? ($unidades[0]['id'] ?? 1));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre   = trim($_POST['nombre'] ?? '');
    $correo   = trim($_POST['correo'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($nombre === '' || $correo === '' || strlen($password) < 6) {
        $error = 'Completa todos los campos. La contraseña debe tener al menos 6 caracteres.';
    } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $error = 'Escribe un correo válido.';
    } else {
        try {
            $st = $db->prepare("SELECT COUNT(*) FROM users WHERE correo = ?");
            $st->execute([$correo]);
            if ($st->fetchColumn() > 0) {
                $error = 'Ya existe un usuario con ese correo.';
            } else {
                $campos = ['nombre' => $nombre, 'correo' => $correo, 'password' => prepararPassword($db, $password), 'unidad_id' => $unidadSel];
                $vr = valorColumna($db, 'rol', $rolSel);     if ($vr !== null) $campos['rol'] = $vr;
                $vp = valorColumna($db, 'permiso', $rolSel); if ($vp !== null) $campos['permiso'] = $vp;

                $sql = "INSERT INTO users(`" . implode('`,`', array_keys($campos)) . "`) VALUES(" . rtrim(str_repeat('?,', count($campos)), ',') . ")";
                $db->prepare($sql)->execute(array_values($campos));

                $_SESSION['flash'] = ['ok', 'Usuario creado correctamente.'];
                header("Location: usuarios.php");
                exit;
            }
        } catch (PDOException $ex) {
            $error = 'No se pudo guardar el usuario. Revisa los datos e intenta de nuevo.';
        }
    }
}


$pageTitle = "Agregar usuario";
$pageSub   = "Crea una nueva cuenta y define su tipo de acceso";
$active    = "usuarios";
require "layout/header.php";
?>

<style>
.uf-wrap{display:grid;grid-template-columns:1.5fr .8fr;gap:22px;align-items:start}
.uf label.lbl{display:block;font-size:13px;font-weight:600;color:#4a5568;margin-bottom:6px}
.uf input[type=text],.uf input[type=email],.uf input[type=password]{width:100%;padding:12px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:14.5px;font-family:inherit;background:#fff;color:var(--text);outline:none;transition:.2s}
.uf input:focus{border-color:var(--primary);box-shadow:0 0 0 3px rgba(23,179,207,.15)}
.uf .row{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.uf .field{margin-bottom:18px}
.uf .pw{position:relative}
.uf .pw input{padding-right:84px}
.uf .pw button{position:absolute;right:8px;top:50%;transform:translateY(-50%);border:none;background:#eef2f6;color:#4a5568;font-size:12.5px;font-weight:600;padding:6px 12px;border-radius:8px;cursor:pointer;font-family:inherit}
.uf .pw button:hover{background:#dfe7ee}
.uf .hint{font-size:12.5px;color:var(--muted);margin-top:5px}
.roles{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.role{position:relative;cursor:pointer;display:block}
.role input{position:absolute;opacity:0;pointer-events:none}
.role .box{border:2px solid #e8edf2;border-radius:14px;padding:18px;background:#fff;transition:.2s;height:100%}
.role .box .ic{width:44px;height:44px;border-radius:12px;background:#eef2f6;color:#6b7a8c;display:flex;align-items:center;justify-content:center;margin-bottom:10px;transition:.2s}
.role .box b{display:block;font-size:15.5px;margin-bottom:3px}
.role .box small{color:var(--muted);font-size:12.5px;line-height:1.4;display:block}
.role:hover .box{border-color:#b8e8f1}
.role input:checked + .box{border-color:var(--primary);background:#e8f8fb;box-shadow:0 6px 16px rgba(23,179,207,.2)}
.role input:checked + .box .ic{background:var(--primary);color:#fff}
.actions{display:flex;gap:12px;flex-wrap:wrap;margin-top:8px}
.tips{list-style:none}
.tips li{padding:10px 0 10px 28px;position:relative;font-size:14px;color:#4a5568;border-bottom:1px dashed #e8edf2}
.tips li:last-child{border:none}
.tips li::before{content:"";position:absolute;left:0;top:16px;width:10px;height:10px;border-radius:50%;background:var(--primary)}
.alert-e{background:#fde0e4;color:#c4263c;padding:13px 16px;border-radius:12px;margin-bottom:18px;font-size:14.5px;font-weight:500}
@media(max-width:900px){.uf-wrap{grid-template-columns:1fr}.uf .row,.roles{grid-template-columns:1fr}}
</style>

<div style="margin-bottom:18px">
    <a href="usuarios.php" class="btn btn-ghost btn-sm">&larr; Volver a usuarios</a>
</div>

<div class="uf-wrap uf">

    <div class="panel">
        <div class="panel-head"><h2>Datos del nuevo usuario</h2></div>

        <?php if ($error): ?><div class="alert-e"><?= e($error) ?></div><?php endif; ?>

        <form method="POST" id="frmUsuario">

            <div class="field">
                <label class="lbl" for="nombre">Nombre completo</label>
                <input type="text" id="nombre" name="nombre" placeholder="Nombre del usuario" value="<?= e($_POST['nombre'] ?? '') ?>" required>
            </div>

            <div class="field">
                <label class="lbl" for="correo">Correo electrónico</label>
                <input type="email" id="correo" name="correo" placeholder="nombre@correo.com" value="<?= e($_POST['correo'] ?? '') ?>" required>
            </div>

            <div class="row">
                <div class="field">
                    <label class="lbl" for="password">Contraseña</label>
                    <div class="pw">
                        <input type="password" id="password" name="password" placeholder="Mínimo 6 caracteres" minlength="6" autocomplete="new-password" required>
                        <button type="button" data-for="password">Mostrar</button>
                    </div>
                </div>
                <div class="field">
                    <label class="lbl" for="password2">Confirmar contraseña</label>
                    <div class="pw">
                        <input type="password" id="password2" placeholder="Repite la contraseña" autocomplete="new-password" required>
                        <button type="button" data-for="password2">Mostrar</button>
                    </div>
                </div>
            </div>

            <div class="field">
                <label class="lbl" for="unidad_id">Unidad / Hospital asignado</label>
                <select id="unidad_id" name="unidad_id" required style="width:100%;padding:12px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:14.5px;font-family:inherit;background:#fff;color:var(--text);">
                    <?php if (!empty($unidades)): ?>
                        <?php foreach ($unidades as $u): ?>
                            <option value="<?= (int)$u['id'] ?>" <?= $unidadSel === (int)$u['id'] ? 'selected' : '' ?>>
                                <?= e($u['codigo'] . ' - ' . $u['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <option value="1" selected>Almacén Central (ID 1)</option>
                    <?php endif; ?>
                </select>
            </div>
            <div class="field">
                <label class="lbl">Rol en el sistema</label>
                <div class="roles">
                    <label class="role">
                        <input type="radio" name="rol" value="administrador" <?= in_array($rolSel, ['admin','administrador'], true) ? 'checked' : '' ?>>
                        <div class="box">
                            <div class="ic"><?= icono('settings', 22) ?></div>
                            <b>Administrador</b>
                            <small>Control global del sistema, usuarios, unidades y reportes.</small>
                        </div>
                    </label>
                    <label class="role">
                        <input type="radio" name="rol" value="almacen" <?= $rolSel === 'almacen' ? 'checked' : '' ?>>
                        <div class="box">
                            <div class="ic"><?= icono('flask', 22) ?></div>
                            <b>Almacén</b>
                            <small>Gestiona entradas, lotes, autorización y envíos desde Almacén Central.</small>
                        </div>
                    </label>
                    <label class="role">
                        <input type="radio" name="rol" value="responsable_unidad" <?= $rolSel === 'responsable_unidad' ? 'checked' : '' ?>>
                        <div class="box">
                            <div class="ic"><?= icono('user', 22) ?></div>
                            <b>Responsable de unidad</b>
                            <small>Solicita insumos, confirma recepciones y supervisa su hospital.</small>
                        </div>
                    </label>
                    <label class="role">
                        <input type="radio" name="rol" value="personal_unidad" <?= $rolSel === 'personal_unidad' ? 'checked' : '' ?>>
                        <div class="box">
                            <div class="ic"><?= icono('user', 22) ?></div>
                            <b>Personal de unidad</b>
                            <small>Registra atenciones, consumos y consulta existencias de su unidad.</small>
                        </div>
                    </label>
                    <label class="role">
                        <input type="radio" name="rol" value="consulta" <?= $rolSel === 'consulta' ? 'checked' : '' ?>>
                        <div class="box">
                            <div class="ic"><?= icono('calendar', 22) ?></div>
                            <b>Consulta</b>
                            <small>Solo lectura para revisar existencias, movimientos y reportes.</small>
                        </div>
                    </label>
                </div>
            </div>

            <div class="actions">
                <button type="submit" class="btn">Guardar usuario</button>
                <a href="usuarios.php" class="btn btn-ghost">Cancelar</a>
            </div>
        </form>
    </div>

    <aside class="panel">
        <div class="panel-head"><h2>Antes de guardar</h2></div>
        <ul class="tips">
            <li>El correo debe ser único: no puede repetirse con otra cuenta.</li>
            <li>La contraseña debe tener al menos 6 caracteres.</li>
            <li>Asigna el acceso de administrador solo a personal de confianza.</li>
            <li>El usuario podrá completar su perfil después desde Ajustes.</li>
        </ul>
    </aside>
</div>

<script>
document.querySelectorAll('.pw button').forEach(function(b){
    b.addEventListener('click', function(){
        var i = document.getElementById(b.getAttribute('data-for'));
        var ver = i.type === 'password';
        i.type = ver ? 'text' : 'password';
        b.textContent = ver ? 'Ocultar' : 'Mostrar';
    });
});
var p1 = document.getElementById('password'), p2 = document.getElementById('password2');
function revisar(){ p2.setCustomValidity(p1.value === p2.value ? '' : 'Las contraseñas no coinciden'); }
p1.addEventListener('input', revisar);
p2.addEventListener('input', revisar);
</script>

<?php require "layout/footer.php"; ?>