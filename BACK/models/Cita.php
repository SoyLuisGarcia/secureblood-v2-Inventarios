<?php
/**
 * Modelo Cita - Cifrado HIPAA en Reposo (AES-256) con codificación Hexadecimal
 */
class Cita {

    private $conn;

    public function __construct($db){
        $this->conn = $db;
    }

    // AGENDAR CITA CON CIFRADO AES-256 Y FORMATO HEXADECIMAL (PHI)
    public function agendar($user_id, $fecha, $hora, $tipo_donacion, $sede, $peso, $donado_antes, $medicamentos, $cirugia, $tipo_donante){
        
        $key = defined('ENCRYPTION_KEY') ? ENCRYPTION_KEY : 'SecureBlood_HIPAA_SecretKey_2026_AES256#';

        // HEX(AES_ENCRYPT(?, ?)) evita que MySQL rechace los bytes binarios en columnas UTF-8
        $sql = "INSERT INTO citas 
        (user_id, fecha, hora, tipo_donacion, sede, peso, donado_antes, medicamentos, cirugia, tipo_donante, estado)
        VALUES (?, ?, ?, ?, ?, HEX(AES_ENCRYPT(?, ?)), ?, HEX(AES_ENCRYPT(?, ?)), HEX(AES_ENCRYPT(?, ?)), ?, 'Pendiente')";

        $stmt = $this->conn->prepare($sql);

        return $stmt->execute([
            $user_id,
            $fecha,
            $hora,
            $tipo_donacion,
            $sede,
            (string)($peso ?? ''), $key,
            $donado_antes,
            (string)($medicamentos ?? ''), $key,
            (string)($cirugia ?? ''), $key,
            $tipo_donante
        ]);
    }

    // OBTENER CITAS DEL USUARIO DESCIFRANDO EN TIEMPO DE EJECUCIÓN (PHI)
    public function getByUser($user_id){
        
        $key = defined('ENCRYPTION_KEY') ? ENCRYPTION_KEY : 'SecureBlood_HIPAA_SecretKey_2026_AES256#';

        // COALESCE evalúa descifrado Hexadecimal, descifrado Binario o texto plano
        $sql = "SELECT citas.*,
                       COALESCE(CAST(AES_DECRYPT(UNHEX(peso), ?) AS CHAR), CAST(AES_DECRYPT(peso, ?) AS CHAR), peso) AS peso,
                       COALESCE(CAST(AES_DECRYPT(UNHEX(medicamentos), ?) AS CHAR), CAST(AES_DECRYPT(medicamentos, ?) AS CHAR), medicamentos) AS medicamentos,
                       COALESCE(CAST(AES_DECRYPT(UNHEX(cirugia), ?) AS CHAR), CAST(AES_DECRYPT(cirugia, ?) AS CHAR), cirugia) AS cirugia
                FROM citas 
                WHERE user_id = ?
                ORDER BY id DESC";
                
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([$key, $key, $key, $key, $key, $key, $user_id]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

}