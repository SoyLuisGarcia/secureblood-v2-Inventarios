<?php
session_start();
require_once '../config/database.php';
require_once '../models/EvaluacionCita.php';

// Validar que exista la sesión y sea médico/admin
if (empty($_SESSION['user']) || $_SESSION['user']['rol'] !== 'medico') {
    header("Location: ../public/login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $evaluacionModel = new EvaluacionCita($conexion);

    $datos = [
        'cita_id'          => $_POST['cita_id'] ?? null,
        'user_id'          => $_POST['user_id'] ?? null,
        'evaluador_nombre' => $_SESSION['user']['nombre'],
        'etapa_numero'     => 1,
        'dictamen'         => $_POST['dictamen'] ?? 'rechazado_definitivo',
        'motivo_categoria' => $_POST['motivo_categoria'] ?? null,
        'observaciones'    => $_POST['observaciones'] ?? '',
        'hemoglobina'      => $_POST['hemoglobina'] ?? '',
        'presion_arterial' => $_POST['presion_arterial'] ?? '',
        'pulso_fc'         => $_POST['pulso_fc'] ?? '',
        'temperatura'      => $_POST['temperatura'] ?? '',
        'horas_sueno'      => $_POST['horas_sueno'] ?? null,
        'peso_kg'          => $_POST['peso_kg'] ?? null
    ];

    try {
        if ($evaluacionModel->registrar($datos)) {
            // Éxito: Volver a la lista de citas o evaluaciones con mensaje positivo
            header("Location: ../public/evaluacion.php?status=success");
            exit;
        } else {
            throw new Exception("Error al guardar la evaluación médica.");
        }
    } catch (Exception $e) {
        error_log("[EvaluacionController] " . $e->getMessage());
        header("Location: ../public/evaluacion.php?status=error");
        exit;
    }
} else {
    header("Location: ../public/evaluacion.php");
    exit;
}