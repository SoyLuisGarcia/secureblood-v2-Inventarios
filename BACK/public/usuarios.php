<?php
require_once "../middleware/auth.php";
require_once "../config/database.php";

// Sanitización anti-XSS global
if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

requerirRol(['admin']);

$db = $conexion;
// Llave oculta: Evitamos exponer detalles internos en producción si ocurre un error SQL
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);

// AUTO-REPARACIÓN PREVENTIVA: Columna rol
try {
    if (!$db->query("SHOW COLUMNS FROM users LIKE 'rol'")->fetch()) {
        $db->exec("ALTER TABLE users ADD COLUMN rol VARCHAR(50) DEFAULT 'usuario'");
    }
} catch (Throwable $ex) {}

if (empty($_SESSION['csrf'])) { 
    $_SESSION['csrf'] = bin2hex(random_bytes(16)); 
}

/* Procesamiento blindado: Eliminar usuario */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'eliminar') {
    // Sanitización estricta de entrada
    $uid = filter_var($_POST['id'] ?? 0, FILTER_SANITIZE_NUMBER_INT);
    $uid = (int)$uid;
    $csrf_token = $_POST['token'] ?? '';

    if (!hash_equals($_SESSION['csrf'], $csrf_token)) {
        $_SESSION['flash'] = ['err', 'Intento de falsificación de petición (CSRF) bloqueado.'];
    } elseif ($uid === (int)($_SESSION['user']['id'] ?? 0)) {
        $_SESSION['flash'] = ['err', 'Operación denegada: No puedes eliminar tu propia cuenta.'];
    } elseif ($uid > 0) {
        try {
            // Arquitectura PDO pura con sentencias preparadas
            $st = $db->prepare("DELETE FROM users WHERE id = :id");
            $st->execute([':id' => $uid]);
            
            $_SESSION['flash'] = $st->rowCount()
                ? ['ok', 'Usuario eliminado correctamente del sistema.']
                : ['err', 'No se encontró el usuario o ya fue eliminado.'];
        } catch (PDOException $ex) {
            error_log("Error al eliminar usuario ID $uid: " . $ex->getMessage());
            $_SESSION['flash'] = ['err', 'Conflicto de integridad: El usuario tiene registros o citas asociadas.'];
        }
    }
    header("Location: usuarios.php");
    exit;
}

$users = $db->query("SELECT users.*, un.codigo AS unidad_codigo, un.nombre AS unidad_nombre FROM users LEFT JOIN unidades un ON un.id = users.unidad_id ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$pageTitle = "Gestión de Usuarios";
$pageSub   = "Administración de cuentas y asignación de roles hospitalarios";
$active    = "usuarios";
require "layout/header.php";
?>

<style>
.panel {
    background: #fff;
    border-radius: 16px;
    padding: 24px;
    box-shadow: 0 4px 18px rgba(0,0,0,.05);
    margin-bottom: 24px;
}
.panel-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 14px;
    margin-bottom: 18px;
    padding-bottom: 14px;
    border-bottom: 1px solid #eef1f5;
}
.panel-head h2 {
    font-size: 18px;
    font-weight: 600;
    color: var(--text);
}

.search {
    padding: 8px 14px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-size: 14px;
    outline: none;
    background: #fff;
    color: var(--text);
    min-width: 240px;
    transition: border-color 0.2s;
}
.search:focus {
    border-color: var(--primary);
}

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 8px 16px;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 500;
    border: none;
    cursor: pointer;
    text-decoration: none;
    transition: all 0.2s ease;
    background: var(--primary);
    color: #fff;
}
.btn:hover {
    background: var(--primary-dark);
}
.btn-sm {
    padding: 6px 12px;
    font-size: 13px;
    border-radius: 6px;
    background: #e2e8f0;
    color: #334155;
}
.btn-sm:hover {
    background: #cbd5e1;
}
.btn-danger {
    background: #fde8e8;
    color: var(--danger);
}
.btn-danger:hover {
    background: var(--danger);
    color: #fff;
}

.badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    text-align: center;
}
.b-info { background: #e0f2fe; color: #0284c7; }
.b-ok   { background: #dcfce7; color: #15803d; }
.b-warn { background: #fef3c7; color: #b45309; }
.b-ghost{ background: #f1f5f9; color: #64748b; }

.table-wrap {
    overflow-x: auto;
}
.tbl {
    width: 100%;
    border-collapse: collapse;
    text-align: left;
    font-size: 14px;
}
.tbl th {
    background: #f8fafc;
    color: var(--muted);
    font-weight: 600;
    padding: 12px 14px;
    border-bottom: 2px solid #eef1f5;
    white-space: nowrap;
}
.tbl td {
    padding: 12px 14px;
    border-bottom: 1px solid #eef1f5;
    color: var(--text);
}
.tbl tbody tr:hover {
    background: #f8fafc;
}

.empty {
    padding: 20px;
    text-align: center;
    color: var(--muted);
    background: #f8fafc;
    border-radius: 10px;
}
</style>

<?php if ($flash): ?>
    <div style="padding:14px 18px;border-radius:12px;margin-bottom:20px;font-weight:500;font-size:14.5px;<?= $flash[0] === 'ok' ? 'background:#dcf5e9;color:#17935a' : 'background:#fde0e4;color:#c4263c' ?>">
        <?= e($flash[1]) ?>
    </div>
<?php endif; ?>

<div class="panel">
    <div class="panel-head">
        <h2>Listado de usuarios (<?= count($users) ?>)</h2>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
            <input type="search" id="buscar" class="search" placeholder="Buscar por nombre, correo o rol..." onkeyup="filtrarUsuarios()">
            <a href="agregar_usuario.php" class="btn">Agregar usuario</a>
        </div>
    </div>

    <?php if (!$users): ?>
        <div class="empty">No hay usuarios registrados.</div>
    <?php else: ?>
    <div class="table-wrap">
    <table class="tbl" id="tablaUsers">
        <thead>
            <tr>
                <th>ID</th>
                <th>Nombre</th>
                <th>Correo</th>
                <th>Teléfono</th>
                <th>Unidad</th><th>Rol / Permiso</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u):
            $rolMostrar = !empty($u['rol']) ? $u['rol'] : (!empty($u['permiso']) ? $u['permiso'] : 'usuario');
            $rolMostrar = strtolower(trim($rolMostrar));
            $esYo = ((int)$u['id'] === (int)($_SESSION['user']['id'] ?? 0));
            
            $badgeCls = 'b-info';
            if (in_array($rolMostrar, ['admin','administrador'], true)) $badgeCls = 'b-info';
            elseif ($rolMostrar === 'almacen') $badgeCls = 'b-warn';
            elseif ($rolMostrar === 'gestor') $badgeCls = 'b-warning';
            elseif ($rolMostrar === 'responsable_unidad') $badgeCls = 'b-ok';
            elseif ($rolMostrar === 'personal_unidad') $badgeCls = 'b-info';
            elseif ($rolMostrar === 'consulta') $badgeCls = 'b-ghost';
            elseif ($rolMostrar === 'medico') $badgeCls = 'b-ok';
            elseif ($rolMostrar === 'laboratorio') $badgeCls = 'b-warn';
            elseif ($rolMostrar === 'recepcion') $badgeCls = 'b-info';
            else $badgeCls = 'b-ghost';
        ?>
            <tr>
                <td><b>#<?= e($u['id']) ?></b></td>
                <td><b><?= e($u['nombre']) ?></b></td>
                <td><?= e($u['correo']) ?></td>
                <td><?= e($u['telefono'] ?: '—') ?></td>
                <td><?= e(!empty($u['unidad_codigo']) ? $u['unidad_codigo'] . ' - ' . $u['unidad_nombre'] : 'Sin unidad') ?></td>
                <td><span class="badge <?= $badgeCls ?>"><?= e(ucfirst(str_replace('_', ' ', $rolMostrar))) ?></span></td>
                <td>
                    <a href="editar_usuario.php?id=<?= e($u['id']) ?>" class="btn btn-sm">Editar</a>
                    <?php if (!$esYo): ?>
                    <form method="POST" style="display:inline" onsubmit="return confirm('¿Eliminar a este usuario?')">
                        <input type="hidden" name="accion" value="eliminar">
                        <input type="hidden" name="id" value="<?= e($u['id']) ?>">
                        <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
                        <button type="submit" class="btn btn-sm btn-danger">Eliminar</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<script>
function filtrarUsuarios() {
    var input = document.getElementById("buscar");
    var filter = input.value.toUpperCase();
    var table = document.getElementById("tablaUsers");
    if (!table) return;
    var tr = table.getElementsByTagName("tr");
    for (var i = 1; i < tr.length; i++) {
        var txt = tr[i].textContent || tr[i].innerText;
        tr[i].style.display = (txt.toUpperCase().indexOf(filter) > -1) ? "" : "none";
    }
}
</script>

<?php require "layout/footer.php"; ?>