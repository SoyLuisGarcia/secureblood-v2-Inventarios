<?php
/* =====================================================================
   api/login.php - Endpoint REST API para autenticación JWT
   ===================================================================== */

// CABECERAS CORS PARA PERMITIR PETICIONES DESDE CUALQUIER ORIGEN (Navegador/ngrok/Móvil)
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With, ngrok-skip-browser-warning");
header("Content-Type: application/json; charset=UTF-8");

// Manejo de la petición preflight (OPTIONS) enviada por los navegadores
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Método no permitido. Use POST."]);
    exit;
}

require_once "../../config/database.php";
require_once "../../config/seguridad.php";
require_once "../../config/jwt.php";
require_once "../../models/User.php";

$data = json_decode(file_get_contents("php://input"), true) ?? $_POST;

$correoIn = trim($data['correo'] ?? '');
$passIn   = $data['password'] ?? '';

if (empty($correoIn) || empty($passIn)) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Debe proporcionar correo y contraseña."]);
    exit;
}

try {
    $db = $conexion;
    $clave = strtolower($correoIn);

    // 1. Validar si está bloqueado
    $resta = sg_bloqueo_restante($db, $clave);
    if ($resta > 0) {
        $min = (int)ceil($resta / 60);
        http_response_code(423); // Locked
        echo json_encode(["status" => "error", "message" => "Acceso bloqueado. Intente en $min minuto(s)."]);
        exit;
    }

    // 2. Autenticar usuario
    $userModel = new User($db);
    $user = $userModel->login($correoIn, $passIn);

    if ($user) {
        sg_limpiar_intentos($db, $clave);
        
        $rol = strtolower(trim($user['rol'] ?? ($user['permiso'] ?? 'usuario')));

        // Registrar en bitácora
        sg_registrar_bitacora($db, $correoIn, 'LOGIN_API_EXITO', 'Inicio de sesión exitoso vía API JWT', $user['id'], $rol);

        // Generar Payload y Token JWT
        $payload = [
            "id"     => $user['id'],
            "nombre" => $user['nombre'],
            "correo" => $user['correo'],
            "rol"    => $rol
        ];

        $token = jwt_generar($payload, 120); // Válido por 2 horas

        http_response_code(200);
        echo json_encode([
            "status" => "success",
            "message" => "Autenticación exitosa",
            "token_type" => "Bearer",
            "token" => $token,
            "user" => $payload
        ]);
        exit;
    } else {
        // Registrar intento fallido en bitácora
        sg_registrar_bitacora($db, $correoIn, 'LOGIN_API_FALLO', 'Intento de inicio de sesión fallido vía API JWT');

        // Respuesta genérica unificada
        http_response_code(401);
        echo json_encode([
            "status" => "error",
            "message" => "Correo o contraseña incorrectos"
        ]);
        exit;
    }

    // 3. Fallo de credenciales
    $r = sg_registrar_fallo($db, $clave);
    sg_registrar_bitacora($db, $correoIn, 'LOGIN_API_FALLIDO', 'Credenciales incorrectas vía API JWT');

    http_response_code(401); // Unauthorized
    echo json_encode([
        "status" => "error", 
        "message" => "Correo o contraseña incorrectos.",
        "intentos_restantes" => $r['quedan']
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Error interno en el servidor: " . $e->getMessage()]);
}