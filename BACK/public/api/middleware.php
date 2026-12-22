<?php
/* =====================================================================
   api/middleware.php - Verificador de peticiones seguras con Bearer JWT
   ===================================================================== */
require_once __DIR__ . "/../config/jwt.php";

function requerir_jwt() {
    $token = jwt_obtener_bearer_token();

    if (!$token) {
        http_response_code(401);
        echo json_encode(["status" => "error", "message" => "Acceso denegado. Falta la cabecera Authorization: Bearer <token>"]);
        exit;
    }

    list($valido, $resultado) = jwt_validar($token);

    if (!$valido) {
        http_response_code(401);
        echo json_encode(["status" => "error", "message" => $resultado]);
        exit;
    }

    return $resultado; // Devuelve los datos del usuario autenticado
}