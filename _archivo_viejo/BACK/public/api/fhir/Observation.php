<?php
// BACK/public/api/fhir/Observation.php
require_once 'auth.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../config/seguridad.php';

authenticate_api();

// Se requiere el ID del paciente/usuario (ejemplo: ?patient=4)
$pacienteId = isset($_GET['patient']) ? intval($_GET['patient']) : null;

if (!$pacienteId) {
    http_response_code(400);
    echo json_encode([
        "resourceType" => "OperationOutcome",
        "issue" => [[
            "severity" => "error",
            "code" => "invalid",
            "diagnostics" => "Falta el parámetro obligatorio 'patient' (ejemplo: ?patient=4)."
        ]]
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// Función auxiliar para descifrar AES-256-CBC o devolver el dato en texto plano
function descifrarSignoVital($datoCifrado) {
    if (empty($datoCifrado)) return null;
    $data = base64_decode($datoCifrado, true);
    if ($data !== false && strlen($data) > 16) {
        $ivLength = openssl_cipher_iv_length('aes-256-cbc');
        $iv = substr($data, 0, $ivLength);
        $encryptedText = substr($data, $ivLength);
        $key = defined('ENCRYPTION_KEY') ? ENCRYPTION_KEY : 'SecureBlood_HIPAA_SecretKey_2026_AES256#';
        $decrypted = openssl_decrypt($encryptedText, 'aes-256-cbc', $key, 0, $iv);
        if ($decrypted !== false) return $decrypted;
    }
    return $datoCifrado;
}

try {
    $db = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Consulta flexible para asociar evaluaciones por ID de usuario o paciente
    $stmt = $db->prepare("SELECT e.*, c.user_id 
                          FROM evaluaciones_citas e 
                          INNER JOIN citas c ON e.cita_id = c.id 
                          WHERE c.user_id = ? OR c.id = ?");
    $stmt->execute([$pacienteId, $pacienteId]);
    $evaluaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $bundle = [
        "resourceType" => "Bundle",
        "type" => "searchset",
        "total" => 0,
        "entry" => []
    ];

    foreach ($evaluaciones as $row) {
        $fechaObs = !empty($row['fecha_evaluacion']) 
            ? date('Y-m-d\TH:i:s\Z', strtotime($row['fecha_evaluacion'])) 
            : (!empty($row['created_at']) ? date('Y-m-d\TH:i:s\Z', strtotime($row['created_at'])) : date('Y-m-d\TH:i:s\Z'));

        // 1. Temperatura Corporal (LOINC: 8310-5)
        $tempVal = isset($row['temperatura']) ? descifrarSignoVital($row['temperatura']) : null;
        if (!empty($tempVal) && is_numeric($tempVal)) {
            $bundle['entry'][] = [
                "resource" => [
                    "resourceType" => "Observation",
                    "id" => "temp-" . $row['id'],
                    "status" => "final",
                    "code" => [
                        "coding" => [["system" => "http://loinc.org", "code" => "8310-5", "display" => "Body temperature"]]
                    ],
                    "subject" => ["reference" => "Patient/" . $pacienteId],
                    "effectiveDateTime" => $fechaObs,
                    "valueQuantity" => [
                        "value" => floatval($tempVal),
                        "unit" => "Cel",
                        "system" => "http://unitsofmeasure.org",
                        "code" => "Cel"
                    ]
                ]
            ];
        }

        // 2. Hemoglobina (LOINC: 718-7)
        $hemoVal = isset($row['hemoglobina']) ? descifrarSignoVital($row['hemoglobina']) : null;
        if (!empty($hemoVal) && is_numeric($hemoVal)) {
            $bundle['entry'][] = [
                "resource" => [
                    "resourceType" => "Observation",
                    "id" => "hemo-" . $row['id'],
                    "status" => "final",
                    "code" => [
                        "coding" => [["system" => "http://loinc.org", "code" => "718-7", "display" => "Hemoglobin [Mass/volume] in Blood"]]
                    ],
                    "subject" => ["reference" => "Patient/" . $pacienteId],
                    "effectiveDateTime" => $fechaObs,
                    "valueQuantity" => [
                        "value" => floatval($hemoVal),
                        "unit" => "g/dL",
                        "system" => "http://unitsofmeasure.org",
                        "code" => "g/dL"
                    ]
                ]
            ];
        }

        // 3. Frecuencia Cardíaca / Pulso (LOINC: 8867-4)
        $pulsoVal = isset($row['pulso_fc']) ? descifrarSignoVital($row['pulso_fc']) : null;
        if (!empty($pulsoVal) && is_numeric($pulsoVal)) {
            $bundle['entry'][] = [
                "resource" => [
                    "resourceType" => "Observation",
                    "id" => "pulso-" . $row['id'],
                    "status" => "final",
                    "code" => [
                        "coding" => [["system" => "http://loinc.org", "code" => "8867-4", "display" => "Heart rate"]]
                    ],
                    "subject" => ["reference" => "Patient/" . $pacienteId],
                    "effectiveDateTime" => $fechaObs,
                    "valueQuantity" => [
                        "value" => floatval($pulsoVal),
                        "unit" => "/min",
                        "system" => "http://unitsofmeasure.org",
                        "code" => "/min"
                    ]
                ]
            ];
        }
    }

    $bundle['total'] = count($bundle['entry']);

    http_response_code(200);
    echo json_encode($bundle, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

    // Auditoría ISO 27001
    sg_registrar_bitacora(
        $db, 
        'hospital_externo_api', 
        'API_FHIR_ACCESO', 
        'Consulta de observaciones clínicas FHIR para el paciente ID ' . $pacienteId . '. IP: ' . sg_obtener_ip_real()
    );

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        "resourceType" => "OperationOutcome",
        "issue" => [["severity" => "fatal", "code" => "exception", "diagnostics" => "Error interno al consultar las evaluaciones clínicas."]]
    ]);
}
?>