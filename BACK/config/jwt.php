<?php
/* =====================================================================
   config/jwt.php - Manejo nativo de JSON Web Tokens (JWT)
   ===================================================================== */

if (!defined('JWT_SECRET')) {
    define('JWT_SECRET', getenv('JWT_SECRET') ?: 'SecureBlood_Secret_Key_2026_x89#mPq!zL');
}

/* Función auxiliar para codificar en Base64Url */
function base64UrlEncode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/* Función auxiliar para decodificar Base64Url */
function base64UrlDecode($data) {
    return base64_decode(strtr($data, '-_', '+/'));
}

/* Generar un token JWT */
function jwt_generar($payload, $expiracionMinutos = 60) {
    $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
    
    $payload['iat'] = time();
    $payload['exp'] = time() + ($expiracionMinutos * 60);
    $payload = json_encode($payload);

    $base64UrlHeader  = base64UrlEncode($header);
    $base64UrlPayload = base64UrlEncode($payload);

    $signature = hash_hmac('sha256', $base64UrlHeader . "." . $base64UrlPayload, JWT_SECRET, true);
    $base64UrlSignature = base64UrlEncode($signature);

    return $base64UrlHeader . "." . $base64UrlPayload . "." . $base64UrlSignature;
}

/* Validar y decodificar un token JWT */
function jwt_validar($jwt) {
    $tokenParts = explode('.', $jwt);
    if (count($tokenParts) !== 3) {
        return [false, 'Formato de token no válido'];
    }

    $header    = base64UrlDecode($tokenParts[0]);
    $payload   = base64UrlDecode($tokenParts[1]);
    $signatureProvided = $tokenParts[2];

    // Verificar si expiró
    $payloadData = json_decode($payload, true);
    if (!$payloadData || !isset($payloadData['exp']) || $payloadData['exp'] < time()) {
        return [false, 'El token ha expirado o es inválido'];
    }

    // Recalcular la firma para validar la autenticidad
    $base64UrlHeader  = base64UrlEncode($header);
    $base64UrlPayload = base64UrlEncode($payload);
    $signature = hash_hmac('sha256', $base64UrlHeader . "." . $base64UrlPayload, JWT_SECRET, true);
    $base64UrlSignature = base64UrlEncode($signature);

    if (hash_equals($base64UrlSignature, $signatureProvided)) {
        return [true, $payloadData];
    }

    return [false, 'Firma de token no válida'];
}

/* Extraer el token de la cabecera HTTP "Authorization: Bearer <token>" */
function jwt_obtener_bearer_token() {
    $headers = null;
    if (isset($_SERVER['Authorization'])) {
        $headers = trim($_SERVER["Authorization"]);
    } else if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $headers = trim($_SERVER["HTTP_AUTHORIZATION"]);
    } elseif (function_exists('apache_request_headers')) {
        $requestHeaders = apache_request_headers();
        $requestHeaders = array_combine(array_map('ucwords', array_keys($requestHeaders)), array_values($requestHeaders));
        if (isset($requestHeaders['Authorization'])) {
            $headers = trim($requestHeaders['Authorization']);
        }
    }

    if (!empty($headers)) {
        if (preg_match('/Bearer\s(\S+)/i', $headers, $matches)) {
            return $matches[1];
        }
    }
    return null;
}