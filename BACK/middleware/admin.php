<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user'])) {
    header("Location: ../public/login.php");
    exit;
}

$rolActual = strtolower(trim((string)($_SESSION['user']['rol'] ?? ($_SESSION['user']['permiso'] ?? ''))));
if (!in_array($rolActual, ['admin', 'administrador'], true)) {
    header("Location: ../public/dashboard.php");
    exit;
}
?>