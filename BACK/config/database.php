<?php
date_default_timezone_set('America/Mexico_City');
/**
 * Configuracion de Base de Datos y Cifrado HIPAA Compliant
 * Plataforma SecureBlood
 */

define('DB_HOST', getenv('MYSQLHOST') ?: 'localhost');
define('DB_PORT', getenv('MYSQLPORT') ?: '3306');
define('DB_NAME', getenv('MYSQLDATABASE') ?: 'banco_sangre');
define('DB_USER', getenv('MYSQLUSER') ?: 'root');
define('DB_PASS', getenv('MYSQLPASSWORD') ?: '');

// Llave Maestra de Cifrado AES-256 para datos en reposo (HIPAA/PHI)
define('ENCRYPTION_KEY', 'SecureBlood_HIPAA_SecretKey_2026_AES256#');

try {
    $conexion = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
    try { $conexion->exec("SET time_zone = '-06:00'"); } catch (Throwable $e) {}
} catch (PDOException $e) {
    // Registro seguro de error sin exponer detalles sensibles en pantalla
    error_log("Error de conexión a la base de datos: " . $e->getMessage());
    die("Error crítico de sistema. Contacte al administrador de seguridad.");
}
?>
