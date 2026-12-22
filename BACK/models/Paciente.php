<?php
/**
 * Modelo Paciente - Cifrado HIPAA en Reposo (AES-256) Seguro por PDO
 * Plataforma SecureBlood
 */

class Paciente {

    private $conexion;

    public function __construct($db) {
        $this->conexion = $db;
        // Forzar a MySQL a utilizar AES-256 para cumplir con HIPAA
        $this->conexion->exec("SET block_encryption_mode = 'aes-256-ecb';");
    }

    // Listar pacientes descifrando el nombre protegido por PII
    public function listar() {
        $key = ENCRYPTION_KEY;
        $sql = "SELECT 
                    p.id,
                    CAST(AES_DECRYPT(p.nombre, ?) AS CHAR) AS nombre,
                    p.hospital,
                    p.tipo_sangre_id,
                    p.cantidad_requerida,
                    p.fecha_solicitud,
                    t.tipo 
                FROM pacientes p
                JOIN tipos_sangre t ON p.tipo_sangre_id = t.id";

        $stmt = $this->conexion->prepare($sql);
        $stmt->execute([$key]); // Pasamos la llave de forma segura
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Agregar paciente cifrando el nombre del paciente
    public function agregar($data) {
        $key = ENCRYPTION_KEY;
        $sql = "INSERT INTO pacientes (
                    nombre, 
                    hospital, 
                    tipo_sangre_id, 
                    cantidad_requerida, 
                    fecha_solicitud
                ) VALUES (
                    AES_ENCRYPT(?, ?), 
                    ?, 
                    ?, 
                    ?, 
                    NOW()
                )";

        $stmt = $this->conexion->prepare($sql);
        return $stmt->execute([
            $data['nombre'],
            $key, // Llave enviada por PDO Bind
            $data['hospital'],
            $data['tipo'],
            $data['cantidad']
        ]);
    }

    // Eliminar paciente por ID
    public function eliminar($id) {
        $stmt = $this->conexion->prepare("DELETE FROM pacientes WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
?>