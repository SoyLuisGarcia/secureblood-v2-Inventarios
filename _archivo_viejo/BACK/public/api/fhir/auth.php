<?php
// BACK/public/api/fhir/auth.php
header("Content-Type: application/fhir+json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Authorization, Content-Type");

function authenticate_api() {
    $headers = apache_request_headers();
    $authHeader = isset($headers['Authorization']) ? $headers['Authorization'] : '';
    
    // En producción, este token (o API Key) se valida contra tu base de datos o mediante JWT.
    // Usaremos una llave maestra simulada para la conexión hospitalaria B2B.
    $validToken = "Bearer " . (defined('FHIR_API_KEY') ? FHIR_API_KEY : 'hospital_secure_token_2026');

    if ($authHeader !== $validToken) {
        http_response_code(401);
        echo json_encode([
            "resourceType" => "OperationOutcome",
            "issue" => [[
                "severity" => "error",
                "code" => "security",
                "diagnostics" => "Token de acceso B2B inválido o faltante."
            ]]
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
}
?>