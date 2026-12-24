<?php
require_once "../config/database.php";

$db = $conexion;

$id        = (int)($_POST['id'] ?? 0);
$nombre    = trim($_POST['nombre'] ?? '');
$correo    = trim($_POST['correo'] ?? '');
$rol       = strtolower(trim($_POST['rol'] ?? 'personal_unidad'));
$unidad_id = isset($_POST['unidad_id']) ? (int)$_POST['unidad_id'] : 1;

$sql = "UPDATE users
        SET nombre = ?, correo = ?, rol = ?, permiso = ?, unidad_id = ?
        WHERE id = ?";

$stmt = $db->prepare($sql);
$stmt->execute([
    $nombre,
    $correo,
    $rol,
    $rol,
    $unidad_id,
    $id
]);

header("Location: ../public/usuarios.php");
exit;