<?php
/**
 * Modelo EvaluacionCita - Cifrado HIPAA en Reposo (AES-256-CBC)
 * Plataforma SecureBlood
 * 
 * Gestiona el registro del triaje médico, signos vitales y dictamen.
 */

class EvaluacionCita {

    private $conexion;
    private $metodo_cifrado = "aes-256-cbc";

    public function __construct($db) {
        $this->conexion = $db;
    }

    /**
     * Encripta la Información de Salud Protegida (PHI) usando AES-256-CBC y un IV dinámico.
     */
    private function encriptarPHI($datos_texto) {
        if ($datos_texto === null || $datos_texto === '') return null;

        // Se usa la constante ENCRYPTION_KEY ya definida en tu sistema.
        // Se aplica SHA-256 para asegurar que la llave tenga exactamente 32 bytes requeridos por AES-256.
        $llave = hash('sha256', ENCRYPTION_KEY, true);
        
        $longitud_iv = openssl_cipher_iv_length($this->metodo_cifrado);
        $iv = openssl_random_pseudo_bytes($longitud_iv);

        $datos_cifrados = openssl_encrypt($datos_texto, $this->metodo_cifrado, $llave, 0, $iv);

        return base64_encode($iv . $datos_cifrados);
    }

    /**
     * Desencripta la Información de Salud Protegida (PHI) en tiempo de ejecución.
     */
    private function desencriptarPHI($datos_codificados) {
        if (empty($datos_codificados)) return null;

        $llave = hash('sha256', ENCRYPTION_KEY, true);
        $datos_crudos = base64_decode($datos_codificados);
        
        $longitud_iv = openssl_cipher_iv_length($this->metodo_cifrado);
        $iv = substr($datos_crudos, 0, $longitud_iv);
        $datos_cifrados = substr($datos_crudos, $longitud_iv);

        return openssl_decrypt($datos_cifrados, $this->metodo_cifrado, $llave, 0, $iv);
    }

    /**
     * Registrar una nueva evaluación clínica (Triaje)
     * Cifra campos PHI a nivel PHP antes de enviarlos a MySQL.
     */
    public function registrar($data) {
        $sql = "INSERT INTO evaluaciones_citas (
                    cita_id, 
                    user_id, 
                    evaluador_nombre, 
                    etapa_numero, 
                    dictamen, 
                    motivo_categoria, 
                    observaciones, 
                    hemoglobina, 
                    presion_arterial, 
                    pulso_fc, 
                    temperatura, 
                    horas_sueno, 
                    peso_kg, 
                    fecha_reevaluacion, 
                    hora_reevaluacion
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, 
                    ?, ?, ?, ?, ?, 
                    ?, ?, ?, ?
                )";

        $stmt = $this->conexion->prepare($sql);

        // Encriptar los campos PHI antes de la inserción
        $obs_cifrada   = $this->encriptarPHI($data['observaciones'] ?? null);
        $hemo_cifrada  = $this->encriptarPHI($data['hemoglobina'] ?? null);
        $pres_cifrada  = $this->encriptarPHI($data['presion_arterial'] ?? null);
        $pulso_cifrado = $this->encriptarPHI($data['pulso_fc'] ?? null);
        $temp_cifrada  = $this->encriptarPHI($data['temperatura'] ?? null);

        return $stmt->execute([
            $data['cita_id'],
            $data['user_id'],
            $data['evaluador_nombre'],
            $data['etapa_numero'] ?? 1,
            $data['dictamen'], 
            $data['motivo_categoria'] ?? null,
            $obs_cifrada, 
            $hemo_cifrada, 
            $pres_cifrada, 
            $pulso_cifrado, 
            $temp_cifrada, 
            $data['horas_sueno'] ?? null,
            $data['peso_kg'] ?? null,
            $data['fecha_reevaluacion'] ?? null,
            $data['hora_reevaluacion'] ?? null
        ]);
    }

    /**
     * Obtener todas las evaluaciones de un usuario específico
     * Descifra la información clínica en tiempo de ejecución.
     */
    public function obtenerPorUsuario($user_id) {
        $sql = "SELECT id,
                       cita_id,
                       evaluador_nombre,
                       etapa_numero,
                       dictamen,
                       motivo_categoria,
                       observaciones,
                       hemoglobina,
                       presion_arterial,
                       pulso_fc,
                       temperatura,
                       horas_sueno,
                       peso_kg,
                       fecha_reevaluacion,
                       creado_en
                FROM evaluaciones_citas 
                WHERE user_id = ?
                ORDER BY creado_en DESC";
                
        $stmt = $this->conexion->prepare($sql);
        $stmt->execute([$user_id]);

        $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Desencriptar los campos PHI para cada registro
        foreach ($resultados as &$fila) {
            $fila['observaciones']    = $this->desencriptarPHI($fila['observaciones']);
            $fila['hemoglobina']      = $this->desencriptarPHI($fila['hemoglobina']);
            $fila['presion_arterial'] = $this->desencriptarPHI($fila['presion_arterial']);
            $fila['pulso_fc']         = $this->desencriptarPHI($fila['pulso_fc']);
            $fila['temperatura']      = $this->desencriptarPHI($fila['temperatura']);
        }

        return $resultados;
    }
    
    /**
     * Obtener la evaluación clínica de una cita específica
     */
    public function obtenerPorCita($cita_id) {
        $sql = "SELECT id,
                       user_id,
                       evaluador_nombre,
                       dictamen,
                       motivo_categoria,
                       observaciones,
                       hemoglobina,
                       presion_arterial,
                       pulso_fc,
                       temperatura,
                       horas_sueno,
                       peso_kg,
                       fecha_reevaluacion,
                       creado_en
                FROM evaluaciones_citas 
                WHERE cita_id = ?";
                
        $stmt = $this->conexion->prepare($sql);
        $stmt->execute([$cita_id]);

        $fila = $stmt->fetch(PDO::FETCH_ASSOC);

        // Desencriptar los campos PHI si se encontró el registro
        if ($fila) {
            $fila['observaciones']    = $this->desencriptarPHI($fila['observaciones']);
            $fila['hemoglobina']      = $this->desencriptarPHI($fila['hemoglobina']);
            $fila['presion_arterial'] = $this->desencriptarPHI($fila['presion_arterial']);
            $fila['pulso_fc']         = $this->desencriptarPHI($fila['pulso_fc']);
            $fila['temperatura']      = $this->desencriptarPHI($fila['temperatura']);
        }

        return $fila;
    }
}
?>