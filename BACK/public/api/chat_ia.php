<?php
header('Content-Type: application/json; charset=utf-8');
session_start();

if (!isset($_SESSION['user'])) {
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$mensaje = trim($input['mensaje'] ?? '');

if (empty($mensaje)) {
    echo json_encode(['respuesta' => 'Por favor escribe tu consulta sobre el proceso de donación.']);
    exit;
}

$mensajeLower = mb_strtolower($mensaje, 'UTF-8');
$respuesta = "";

/* =========================================================
   MOTOR CLÍNICO DE RESPUESTA DIRECTA (NOM-253-SSA1-2012)
   ========================================================= */

if (preg_match('/(ibuprofeno|paracetamol|aspirina|naproxeno|analg[eé]sico)/i', $mensajeLower)) {
    $respuesta = "<b>Medicamentos y Analgésicos:</b> Para analgésicos comunes como paracetamol o ibuprofeno, se requiere suspender su uso de <b>48 a 72 horas antes</b> de donar plaquetas o sangre, ya que afectan la función plaquetaria.";
} elseif (preg_match('/(antibiotic|amoxicilina|infecci[oó]n|fiebre|gripe|diarrea)/i', $mensajeLower)) {
    $respuesta = "<b>Infecciones y Antibióticos:</b> Si tomaste antibióticos o tuviste fiebre/gripe, debes esperar un periodo de <b>14 días de diferimiento</b> posterior a la recuperación completa y fin del tratamiento.";
} elseif (preg_match('/(tatuaje|piercing|perforaci[oó]n|acupuntura)/i', $mensajeLower)) {
    $respuesta = "<b>Tatuajes y Perforaciones:</b> De acuerdo con la NOM-253, debes esperar un periodo de <b>12 meses</b> a partir de la realización de tu último tatuaje o piercing para poder donar.";
} elseif (preg_match('/(limpieza|diente|caries|extraccic[oó]n|dentista|resina)/i', $mensajeLower)) {
    $respuesta = "<b>Tratamientos Dentales:</b> Para limpiezas o resinas menores se requiere esperar <b>24 a 48 horas</b>. Si fue extracción dental o endodoncia con anestesia/antibiótico, el periodo es de <b>7 días</b>.";
} elseif (preg_match('/(ayuno|comer|cenar|grasa|desayuno)/i', $mensajeLower)) {
    $respuesta = "<b>Indicaciones de Ayuno:</b> Se requiere un ayuno ligero de <b>4 horas</b>. Evita lácteos, huevo, aguacate y comidas grasas en la cena previa. Puedes consumir agua, frutas ligeras o té dulce antes de acudir.";
} elseif (preg_match('/(horario|hora|atienden|atencic[oó]n)/i', $mensajeLower)) {
    $respuesta = "<b>Horarios de Recepción:</b> La recepción de donantes opera de <b>07:00 a 18:00 hrs</b> de Lunes a Sábado. Te recomendamos agendar tu cita en la pestaña de 'Agendar Cita'.";
} elseif (preg_match('/(requisito|edad|peso|ine|curp)/i', $mensajeLower)) {
    $respuesta = "<b>Requisitos Básicos:</b> Tener entre 18 y 65 años, peso mínimo de 50 kg, presentar identificación oficial vigente (INE/Pasaporte) y contar con tu CURP registrada en tu expediente.";
} else {
    $respuesta = "Hola. Como Asistente Clínico de <b>SecureBlood</b>, puedo orientarte sobre medicamentos, tiempos de diferimiento por tatuajes o cirugías, y preparación de ayuno según la <b>NOM-253-SSA1-2012</b>. ¿En qué tema tienes duda?";
}

echo json_encode(['respuesta' => $respuesta, 'status' => 'ok']);
exit;