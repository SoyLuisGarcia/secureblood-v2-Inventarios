<?php
// BACK/public/api/fhir/Patient.php
require_once 'auth.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../config/seguridad.php';

authenticate_api();

$id = isset($_GET['id']) ? intval($_GET['id']) : null;

try {
    $db = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    
    // Consulta descifrando campos con fallback automático a texto plano (COALESCE)
    $sql = "SELECT id, curp, nombre, 
            COALESCE(CAST(AES_DECRYPT(telefono, ?) AS CHAR), telefono) as telefono_descifrado, 
            COALESCE(CAST(AES_DECRYPT(direccion, ?) AS CHAR), direccion) as direccion_descifrada, 
            tipo_sangre_id 
            FROM donantes";
            
    if ($id) {
        $sql .= " WHERE id = ?";
        $stmt = $db->prepare($sql);
        $stmt->execute([ENCRYPTION_KEY, ENCRYPTION_KEY, $id]);
    } else {
        $stmt = $db->prepare($sql);
        $stmt->execute([ENCRYPTION_KEY, ENCRYPTION_KEY]);
    }

    $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $bundle = [
        "resourceType" => "Bundle",
        "type" => "searchset",
        "total" => count($resultados),
        "entry" => []
    ];

    foreach ($resultados as $row) {
        $patientResource = [
            "fullUrl" => "https://tubancosangre.com/api/fhir/Patient/" . $row['id'],
            "resource" => [
                "resourceType" => "Patient",
                "id" => (string)$row['id'],
                "identifier" => [
                    [
                        "system" => "urn:oid:2.16.840.1.113883.4.636", // OID oficial para CURP en México
                        "value" => !empty($row['curp']) ? $row['curp'] : null
                    ]
                ],
                "name" => [
                    [
                        "use" => "official",
                        "text" => $row['nombre']
                    ]
                ],
                "telecom" => [
                    [
                        "system" => "phone",
                        "value" => !empty($row['telefono_descifrado']) ? $row['telefono_descifrado'] : null,
                        "use" => "mobile"
                    ]
                ],
                "address" => [
                    [
                        "text" => !empty($row['direccion_descifrada']) ? $row['direccion_descifrada'] : null
                    ]
                ]
            ]
        ];
        $bundle['entry'][] = $patientResource;
    }

    http_response_code(200);
    echo json_encode($id && count($resultados) === 1 ? $bundle['entry'][0]['resource'] : $bundle, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

    // Registro de auditoría ISO 27001
    sg_registrar_bitacora(
        $db, 
        'hospital_externo_api', 
        'API_FHIR_ACCESO', 
        'Consulta B2B exitosa al endpoint Patient. IP: ' . sg_obtener_ip_real()
    );

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "resourceType" => "OperationOutcome",
        "issue" => [["severity" => "fatal", "code" => "exception", "diagnostics" => "Error interno de base de datos."]]
    ]);
}
?>