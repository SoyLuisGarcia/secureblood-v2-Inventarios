<?php
require_once "../config/database.php";

$db = $conexion;

$nombre    = trim($_POST['nombre'] ?? '');
$correo    = trim($_POST['correo'] ?? '');
$password  = $_POST['password'] ?? '';
$rol       = strtolower(trim($_POST['rol'] ?? 'personal_unidad'));
$unidad_id = isset($_POST['unidad_id']) ? (int)$_POST['unidad_id'] : 1;

$hash = password_hash($password, PASSWORD_DEFAULT);

$sql = "INSERT INTO users(nombre, correo, password, rol, permiso, unidad_id)
        VALUES(?, ?, ?, ?, ?, ?)";

$stmt = $db->prepare($sql);
$stmt->execute([
    $nombre,
    $correo,
    $hash,
    $rol,
    $rol,
    $unidad_id
]);

header("Location: ../public/usuarios.php");
exit;