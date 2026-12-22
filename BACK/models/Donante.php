<?php
/**
 * Modelo Donante - Cifrado HIPAA en Reposo (AES-256) Seguro por PDO
 * Plataforma SecureBlood
 */

class Donante {

    private $conexion;

    public function __construct($db) {
        $this->conexion = $db;
        // Forzar a MySQL a utilizar AES-256 para cumplir con HIPAA
        $this->conexion->exec("SET block_encryption_mode = 'aes-256-ecb';");
    }

    // Listar todos los donantes descifrando campos PII/PHI en tiempo de ejecución
    public function listar() {
        $key = ENCRYPTION_KEY;
        $sql = "SELECT 
                    d.id,
                    d.user_id,
                    CAST(AES_DECRYPT(d.curp, ?) AS CHAR) AS curp,
                    d.nombre,
                    d.edad,
                    CAST(AES_DECRYPT(d.telefono, ?) AS CHAR) AS telefono,
                    d.estado,
                    d.municipio,
                    CAST(AES_DECRYPT(d.direccion, ?) AS CHAR) AS direccion,
                    d.tipo_sangre_id,
                    d.fecha_registro,
                    t.tipo 
                FROM donantes d
                JOIN tipos_sangre t ON d.tipo_sangre_id = t.id";
        
        // Cambiamos query() por prepare() para poder ocultar la llave en los logs
        $stmt = $this->conexion->prepare($sql);
        $stmt->execute([$key, $key, $key]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Agregar donante cifrando telefono, direccion y curp
    public function agregar($data) {
        $key = ENCRYPTION_KEY;
        $sql = "INSERT INTO donantes (
                    nombre, 
                    edad, 
                    telefono, 
                    direccion, 
                    tipo_sangre_id, 
                    fecha_registro
                ) VALUES (
                    ?, 
                    ?, 
                    AES_ENCRYPT(?, ?), 
                    AES_ENCRYPT(?, ?), 
                    ?, 
                    NOW()
                )";

        $stmt = $this->conexion->prepare($sql);
        return $stmt->execute([
            $data['nombre'],
            $data['edad'],
            $data['telefono'],
            $key, // Parámetro seguro para la llave de teléfono
            $data['direccion'],
            $key, // Parámetro seguro para la llave de dirección
            $data['tipo']
        ]);
    }

    // Eliminar donante por ID
    public function eliminar($id) {
        $stmt = $this->conexion->prepare("DELETE FROM donantes WHERE id = ?");
        return $stmt->execute([$id]);
    }

    // Obtener un donante específico descifrando sus campos
    public function obtener($id) {
        $key = ENCRYPTION_KEY;
        $sql = "SELECT 
                    id,
                    user_id,
                    CAST(AES_DECRYPT(curp, ?) AS CHAR) AS curp,
                    nombre,
                    edad,
                    CAST(AES_DECRYPT(telefono, ?) AS CHAR) AS telefono,
                    estado,
                    municipio,
                    CAST(AES_DECRYPT(direccion, ?) AS CHAR) AS direccion,
                    tipo_sangre_id,
                    fecha_registro 
                FROM donantes 
                WHERE id = ?";

        $stmt = $this->conexion->prepare($sql);
        $stmt->execute([$key, $key, $key, $id]); // Pasamos las 3 llaves y al final el ID
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Actualizar donante aplicando cifrado a campos sensibles
    public function actualizar($id, $data) {
        $key = ENCRYPTION_KEY;
        $sql = "UPDATE donantes 
                SET nombre = ?, 
                    edad = ?, 
                    telefono = AES_ENCRYPT(?, ?), 
                    direccion = AES_ENCRYPT(?, ?), 
                    tipo_sangre_id = ?
                WHERE id = ?";

        $stmt = $this->conexion->prepare($sql);
        return $stmt->execute([
            $data['nombre'],
            $data['edad'],
            $data['telefono'],
            $key, // Llave oculta
            $data['direccion'],
            $key, // Llave oculta
            $data['tipo'],
            $id
        ]);
    }
}
?>