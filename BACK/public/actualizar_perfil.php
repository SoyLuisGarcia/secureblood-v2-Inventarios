<?php
session_start();
require_once "../config/database.php";

$db = $conexion;

// AUTO-MIGRACIÓN PREVENTIVA DE ESTRUCTURA EN BD
try {
    if (!$db->query("SHOW COLUMNS FROM users LIKE 'nip_firma'")->fetch()) {
        $db->exec("ALTER TABLE users ADD COLUMN nip_firma VARCHAR(10) DEFAULT NULL");
    }
    if (!$db->query("SHOW COLUMNS FROM users LIKE 'nip_configurado'")->fetch()) {
        $db->exec("ALTER TABLE users ADD COLUMN nip_configurado TINYINT DEFAULT 0");
    }
} catch (Throwable $e) {
    error_log("Error al verificar columnas en actualizar_perfil.php: " . $e->getMessage());
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $id       = (int)$_POST['id'];
    $nombre   = trim($_POST['nombre'] ?? '');
    $correo   = trim($_POST['correo'] ?? '');
    $telefono = trim($_POST['telefono'] ?? '');
    $tipo     = trim($_POST['tipo_sanguineo'] ?? '');
    $ciudad   = trim($_POST['ciudad'] ?? '');

    // ==========================================
    // PROCESAMIENTO DEL NIP SANITARIO (NOM-035)
    // ==========================================
    $nipNuevo     = trim($_POST['nip_nuevo'] ?? '');
    $nipActual    = trim($_POST['nip_actual'] ?? '');
    $nipConfirmar = trim($_POST['nip_confirmar'] ?? '');

    if (!empty($nipNuevo)) {
        // 1. Cargo el NIP registrado en la base de datos
        $stNip = $db->prepare("SELECT nip_firma, nip_configurado FROM users WHERE id = ?");
        $stNip->execute([$id]);
        $rowNip = $stNip->fetch(PDO::FETCH_ASSOC);
        $nipBase = $rowNip['nip_firma'] ?? '';

        // 2. Verifico que el NIP actual coincida exactamente
        if ($nipActual !== $nipBase) {
            $_SESSION['flash'] = ['err', 'El NIP actual ingresado es incorrecto. Verifícalo reingresando los 4 dígitos.'];
            header("Location: editar_perfil.php#seccion-nip");
            exit;
        }

        // 3. Verifico coincidencias de 4 dígitos y guardo marcando nip_configurado = 1
        if ($nipNuevo === $nipConfirmar && strlen($nipNuevo) === 4 && ctype_digit($nipNuevo)) {
            $upNip = $db->prepare("UPDATE users SET nip_firma = ?, nip_configurado = 1 WHERE id = ?");
            $upNip->execute([$nipNuevo, $id]);
            
            // Actualización inmediata en sesión
            $_SESSION['user']['nip_firma'] = $nipNuevo;
            $_SESSION['user']['nip_configurado'] = 1;
        } else {
            $_SESSION['flash'] = ['err', 'El nuevo NIP debe tener 4 dígitos numéricos y coincidir en ambos campos.'];
            header("Location: editar_perfil.php#seccion-nip");
            exit;
        }
    }

    $imagenNombre = null;

    /* Verificar si se subió imagen */
    if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] == 0) {

        $carpeta = "uploads/";

        /* crear carpeta si no existe */
        if (!is_dir($carpeta)) {
            mkdir($carpeta, 0777, true);
        }

        $imagenNombre = time() . "_" . basename($_FILES['imagen']['name']);
        $ruta = $carpeta . $imagenNombre;

        move_uploaded_file($_FILES['imagen']['tmp_name'], $ruta);

        $sql = "UPDATE users 
                SET nombre=?, correo=?, telefono=?, tipo_sanguineo=?, ciudad=?, imagen=? 
                WHERE id=?";

        $stmt = $db->prepare($sql);
        $stmt->execute([$nombre, $correo, $telefono, $tipo, $ciudad, $imagenNombre, $id]);

    } else {

        $sql = "UPDATE users 
                SET nombre=?, correo=?, telefono=?, tipo_sanguineo=?, ciudad=? 
                WHERE id=?";

        $stmt = $db->prepare($sql);
        $stmt->execute([$nombre, $correo, $telefono, $tipo, $ciudad, $id]);
    }

    /* actualizar datos en sesión */
    $_SESSION['user']['nombre'] = $nombre;
    $_SESSION['user']['correo'] = $correo;

    $_SESSION['flash'] = ['ok', 'Perfil y NIP actualizados correctamente.'];
    header("Location: perfil.php");
    exit;
}
?>