<?php
/* =====================================================================
   config/seguridad.php
   - Bloqueo de login tras varios intentos fallidos
   - Tokens para recuperar la contraseÃ±a por correo
   - BitÃ¡cora de accesos y movimientos
   ===================================================================== */
require_once __DIR__ . '/mail.php';

const LOGIN_MAX_INTENTOS = 3;    // intentos fallidos antes de bloquear
const LOGIN_BLOQUEO_MIN  = 15;   // minutos de bloqueo
const LOGIN_VENTANA_SEG  = 3600; // si pasa mÃ¡s de 1 hora desde el Ãºltimo fallo, el contador se reinicia
const RESET_VIGENCIA_MIN = 30;   // minutos que vale el enlace del correo
const RESET_ESPERA_SEG   = 60;   // segundos mÃ­nimos entre un correo de recuperaciÃ³n y otro

/* ---------- Helper de Red e IP ---------- */

function sg_obtener_ip_real() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'Desconocida';

    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $ip = trim($ips[0]);
    } elseif (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        $ip = $_SERVER['HTTP_CLIENT_IP'];
    }

    if ($ip === '::1' || $ip === '127.0.0.1') {
        return '127.0.0.1 (Localhost)';
    }

    return $ip;
}

/* ---------- Tablas ---------- */
function sg_tablas(PDO $db)
{
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;

    $db->exec("CREATE TABLE IF NOT EXISTS login_intentos (
        correo          VARCHAR(190) NOT NULL PRIMARY KEY,
        intentos        INT NOT NULL DEFAULT 0,
        bloqueado_hasta INT NOT NULL DEFAULT 0,
        ultimo          INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->exec("CREATE TABLE IF NOT EXISTS password_resets (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        correo     VARCHAR(190) NOT NULL,
        token_hash CHAR(64) NOT NULL,
        expira     INT NOT NULL,
        usado      TINYINT NOT NULL DEFAULT 0,
        creado     INT NOT NULL,
        INDEX (correo),
        UNIQUE (token_hash)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    try {
        $columna = $db->query("SHOW COLUMNS FROM users LIKE 'password_updated_at'")->fetch();
        if (!$columna) {
            $db->exec("ALTER TABLE users ADD COLUMN password_updated_at DATETIME DEFAULT CURRENT_TIMESTAMP");
        }
    } catch (Throwable $e) {}
}

/* ---------- Bloqueo por intentos fallidos ---------- */

function sg_bloqueo_restante(PDO $db, $correo)
{
    sg_tablas($db);
    $st = $db->prepare("SELECT bloqueado_hasta FROM login_intentos WHERE correo = ?");
    $st->execute([$correo]);
    return max(0, (int)$st->fetchColumn() - time());
}

function sg_registrar_fallo(PDO $db, $correo)
{
    sg_tablas($db);
    $st = $db->prepare("SELECT intentos, bloqueado_hasta, ultimo FROM login_intentos WHERE correo = ?");
    $st->execute([$correo]);
    $r = $st->fetch(PDO::FETCH_ASSOC);

    $intentos = $r ? (int)$r['intentos'] : 0;
    $hasta    = $r ? (int)$r['bloqueado_hasta'] : 0;
    $ultimo   = $r ? (int)$r['ultimo'] : 0;
    $ahora    = time();

    if ($hasta > $ahora) {
        return ['bloqueado' => true, 'recien' => false, 'quedan' => 0, 'segundos' => $hasta - $ahora];
    }
    if ($hasta > 0 || ($ultimo && $ahora - $ultimo > LOGIN_VENTANA_SEG)) {
        $intentos = 0;
    }

    $intentos++;
    $nuevoHasta = 0;
    if ($intentos >= LOGIN_MAX_INTENTOS) {
        $nuevoHasta = $ahora + LOGIN_BLOQUEO_MIN * 60;
    }

    $up = $db->prepare("INSERT INTO login_intentos (correo, intentos, bloqueado_hasta, ultimo) VALUES (?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE intentos = VALUES(intentos), bloqueado_hasta = VALUES(bloqueado_hasta), ultimo = VALUES(ultimo)");
    $up->execute([$correo, $intentos, $nuevoHasta, $ahora]);

    if ($nuevoHasta > 0) {
        return ['bloqueado' => true, 'recien' => true, 'quedan' => 0, 'segundos' => LOGIN_BLOQUEO_MIN * 60];
    }
    return ['bloqueado' => false, 'recien' => false, 'quedan' => LOGIN_MAX_INTENTOS - $intentos, 'segundos' => 0];
}

function sg_limpiar_intentos(PDO $db, $correo)
{
    sg_tablas($db);
    $db->prepare("DELETE FROM login_intentos WHERE correo = ?")->execute([$correo]);
}

/* ---------- RecuperaciÃ³n de contraseÃ±a ---------- */

function sg_url_restablecer($token)
{
    $baseUrl = defined('APP_URL') && APP_URL !== '' 
        ? APP_URL 
        : 'https://secureblood-v2-inventarios-production.up.railway.app/BACK/public';

    return rtrim($baseUrl, '/') . '/restablecer_password.php?token=' . urlencode($token);
}

function sg_crear_token(PDO $db, $correo)
{
    sg_tablas($db);
    $db->prepare("UPDATE password_resets SET usado = 1 WHERE correo = ? AND usado = 0")->execute([$correo]);

    $token = bin2hex(random_bytes(32));
    $db->prepare("INSERT INTO password_resets (correo, token_hash, expira, usado, creado) VALUES (?, ?, ?, 0, ?)")
       ->execute([$correo, hash('sha256', $token), time() + RESET_VIGENCIA_MIN * 60, time()]);
    return $token;
}

function sg_enviar_recuperacion(PDO $db, $correo, $motivo = 'olvido')
{
    sg_tablas($db);

    $st = $db->prepare("SELECT nombre, correo FROM users WHERE LOWER(correo) = ? LIMIT 1");
    $st->execute([$correo]);
    $u = $st->fetch(PDO::FETCH_ASSOC);
    if (!$u) return ['no_existe', ''];

    $st = $db->prepare("SELECT MAX(creado) FROM password_resets WHERE correo = ?");
    $st->execute([$correo]);
    $ult = (int)$st->fetchColumn();
    if ($ult && time() - $ult < RESET_ESPERA_SEG) return ['espera', ''];

    $token = sg_crear_token($db, $correo);
    
    sg_registrar_bitacora(
        $db, 
        $u['correo'], 
        'SOLICITUD_RECUPERACION', 
        'El usuario solicitÃ³ restablecer su contraseÃ±a'
    );

    [$html, $texto] = correoRecuperarPassword($u['nombre'], sg_url_restablecer($token), RESET_VIGENCIA_MIN, $motivo);
    [$ok, $detalle] = enviarCorreo($u['correo'], 'Cambia tu contraseÃ±a - Banco de Sangre', $html, $texto);

    return [$ok ? 'enviado' : 'error', $detalle];
}

function sg_validar_token(PDO $db, $token)
{
    sg_tablas($db);
    if (!preg_match('/^[a-f0-9]{64}$/', (string)$token)) return null;
    $st = $db->prepare("SELECT correo FROM password_resets WHERE token_hash = ? AND usado = 0 AND expira > ?");
    $st->execute([hash('sha256', $token), time()]);
    $c = $st->fetchColumn();
    return $c ? $c : null;
}

function sg_validarPassword($p)
{
    $faltan = [];
    if (mb_strlen($p) < 8)                    $faltan[] = 'mÃ­nimo 8 caracteres';
    if (strlen($p) > 72)                      $faltan[] = 'mÃ¡ximo 72 caracteres';
    if (!preg_match('/\p{Lu}/u', $p))         $faltan[] = 'una letra mayÃºscula';
    if (!preg_match('/\p{Ll}/u', $p))         $faltan[] = 'una letra minÃºscula';
    if (!preg_match('/\d/', $p))              $faltan[] = 'un nÃºmero';
    if (!preg_match('/[^\p{L}\p{N}]/u', $p))  $faltan[] = 'un carÃ¡cter especial';
    return $faltan;
}

function sg_prepararPassword(PDO $db, $plain)
{
    return password_hash($plain, PASSWORD_DEFAULT);
}

function sg_cambiar_password(PDO $db, $correo, $plain)
{
    $nuevo = sg_prepararPassword($db, $plain);
    $db->prepare("UPDATE users SET password = ?, password_updated_at = NOW() WHERE LOWER(correo) = ?")->execute([$nuevo, $correo]);
    $db->prepare("UPDATE password_resets SET usado = 1 WHERE correo = ?")->execute([$correo]);
    
    sg_registrar_bitacora(
        $db, 
        $correo, 
        'PASSWORD_RESTABLECIDA', 
        'ContraseÃ±a actualizada exitosamente'
    );
    
    sg_limpiar_intentos($db, $correo);
}

/* ---------- BitÃ¡cora de Accesos ---------- */
function sg_registrar_bitacora(PDO $db, $correo, $accion, $detalles, $usuario_id = null, $rol = null) {
    try {
        $ip = sg_obtener_ip_real();
        $st = $db->prepare("INSERT INTO bitacora_accesos (usuario_id, correo, rol, accion, ip_direccion, detalles) VALUES (?, ?, ?, ?, ?, ?)");
                $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        if ($ua !== '' && strpos((string)$detalles, 'Navegador:') === false) {
            $nav = 'Otro';
            if (stripos($ua, 'Edg/') !== false) $nav = 'Edge';
            elseif (stripos($ua, 'Chrome/') !== false) $nav = 'Chrome';
            elseif (stripos($ua, 'Firefox/') !== false) $nav = 'Firefox';
            elseif (stripos($ua, 'Safari/') !== false) $nav = 'Safari';
            $os = 'Desconocido';
            if (stripos($ua, 'Windows') !== false) $os = 'Windows';
            elseif (stripos($ua, 'Android') !== false) $os = 'Android';
            elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) $os = 'iOS';
            elseif (stripos($ua, 'Mac OS') !== false) $os = 'macOS';
            elseif (stripos($ua, 'Linux') !== false) $os = 'Linux';
            $detalles = trim(($detalles ? $detalles . ' | ' : '') . "Navegador: $nav ($os)");
        }
        $st->execute([$usuario_id, $correo, $rol, $accion, $ip, $detalles]);
    } catch (Throwable $e) {
        error_log('[BITACORA] Error al registrar: ' . $e->getMessage());
    }
}