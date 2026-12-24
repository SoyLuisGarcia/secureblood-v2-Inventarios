<?php
/**
 * Modelo User - Cifrado HIPAA en Reposo (AES-256)
 */
class User {

    private $db;

    public function __construct($db) {
        $this->db = $db;
        $this->asegurarColumnaPasswordUpdated();
        $this->asegurarColumnaUnidadId();
    }

    private function asegurarColumnaPasswordUpdated() {
        try {
            $columna = $this->db->query("SHOW COLUMNS FROM users LIKE 'password_updated_at'")->fetch();
            if (!$columna) {
                $this->db->exec("ALTER TABLE users ADD COLUMN password_updated_at DATETIME DEFAULT CURRENT_TIMESTAMP");
            }
        } catch (Throwable $e) {
            error_log('[USER MODEL] Error comprobando columna password_updated_at: ' . $e->getMessage());
        }
    }

    private function asegurarColumnaUnidadId() {
        try {
            $columna = $this->db->query("SHOW COLUMNS FROM users LIKE 'unidad_id'")->fetch();
            if (!$columna) {
                $this->db->exec("ALTER TABLE users ADD COLUMN unidad_id INT NULL DEFAULT 1");
            }
        } catch (Throwable $e) {
            error_log('[USER MODEL] Error comprobando columna unidad_id: ' . $e->getMessage());
        }
    }

    private function sanitizarNombre($nombre) {
        $clean = preg_replace('/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s\.\'-]/u', '', (string)$nombre);
        return mb_convert_case(mb_strtolower(trim($clean), 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    }

    private function sanitizarTelefono($telefono) {
        return preg_replace('/\D/', '', (string)$telefono);
    }

    public function register($nombre, $correo, $telefono, $password, $unidadId = 1) {
        $nombreFormateado = $this->sanitizarNombre($nombre);
        $correoLimpio     = strtolower(trim($correo));
        $telLimpio        = $this->sanitizarTelefono($telefono);

        if (strlen($telLimpio) !== 10) {
            throw new Exception("El número telefónico debe tener exactamente 10 dígitos numéricos.");
        }
        if (empty($nombreFormateado)) {
            throw new Exception("El nombre ingresado no es válido (solo debe contener letras).");
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $key = ENCRYPTION_KEY;

        $check = $this->db->query("SELECT COUNT(*) FROM users WHERE rol='admin'");
        $adminExiste = $check->fetchColumn();

        $rol = ($adminExiste == 0) ? 'admin' : 'usuario';
        $permiso = ($rol === 'admin') ? 'admin' : 'usuario';

        try {
            $hasPermiso = $this->db->query("SHOW COLUMNS FROM users LIKE 'permiso'")->fetch();
            if ($hasPermiso) {
                $sql = "INSERT INTO users (nombre, correo, telefono, password, rol, permiso, unidad_id, password_updated_at) 
                        VALUES (?, ?, AES_ENCRYPT(?, '$key'), ?, ?, ?, ?, NOW())";
                $stmt = $this->db->prepare($sql);
                return $stmt->execute([$nombreFormateado, $correoLimpio, $telLimpio, $hash, $rol, $permiso, (int)$unidadId]);
            }
        } catch (Throwable $e) { }

        $sql = "INSERT INTO users (nombre, correo, telefono, password, rol, unidad_id, password_updated_at) 
                VALUES (?, ?, AES_ENCRYPT(?, '$key'), ?, ?, ?, NOW())";
        $stmt = $this->db->prepare($sql);

        return $stmt->execute([$nombreFormateado, $correoLimpio, $telLimpio, $hash, $rol, (int)$unidadId]);
    }

    public function promoverAdmin($id) {
        try {
            $sql = "UPDATE users SET rol='admin', permiso='admin' WHERE id=?";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([(int)$id]);
        } catch (Throwable $e) {
            $sqlFallback = "UPDATE users SET rol='admin' WHERE id=?";
            $stmtFallback = $this->db->prepare($sqlFallback);
            return $stmtFallback->execute([(int)$id]);
        }
    }

    public function login($correo, $password) {
        $correoLimpio = strtolower(trim($correo));
        $key = ENCRYPTION_KEY;
        
        // Seleccionamos todo y sobrescribimos las columnas sensibles con su versión desencriptada
        $sql = "SELECT users.*, 
                       CAST(AES_DECRYPT(telefono, '$key') AS CHAR) AS telefono,
                       CAST(AES_DECRYPT(ciudad, '$key') AS CHAR) AS ciudad,
                       CAST(AES_DECRYPT(tipo_sanguineo, '$key') AS CHAR) AS tipo_sanguineo,
                       CAST(AES_DECRYPT(curp, '$key') AS CHAR) AS curp
                FROM users WHERE LOWER(correo) = ?";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$correoLimpio]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password'])) {
            return $user;
        }
        return false;
    }

    public function getById($id){
        $key = ENCRYPTION_KEY;
        $sql = "SELECT users.*, 
                       CAST(AES_DECRYPT(telefono, '$key') AS CHAR) AS telefono,
                       CAST(AES_DECRYPT(ciudad, '$key') AS CHAR) AS ciudad,
                       CAST(AES_DECRYPT(tipo_sanguineo, '$key') AS CHAR) AS tipo_sanguineo,
                       CAST(AES_DECRYPT(curp, '$key') AS CHAR) AS curp
                FROM users WHERE id = ?";
                
        $stmt = $this->db->prepare($sql);
        $stmt->execute([(int)$id]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function actualizarPerfil($id, $nombre, $correo, $telefono, $ciudad = null, $tipoSanguineo = null) {
        $nombreFormateado = $this->sanitizarNombre($nombre);
        $correoLimpio     = strtolower(trim($correo));
        $telLimpio        = $this->sanitizarTelefono($telefono);
        $ciudadFormateada = $ciudad ? $this->sanitizarNombre($ciudad) : null;
        $key = ENCRYPTION_KEY;

        if (strlen($telLimpio) !== 10) {
            throw new Exception("El número telefónico debe contener exactamente 10 dígitos numéricos.");
        }

        $sql = "UPDATE users 
                SET nombre = ?, 
                    correo = ?, 
                    telefono = AES_ENCRYPT(?, '$key'), 
                    ciudad = COALESCE(AES_ENCRYPT(?, '$key'), ciudad), 
                    tipo_sanguineo = COALESCE(AES_ENCRYPT(?, '$key'), tipo_sanguineo) 
                WHERE id = ?";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([$nombreFormateado, $correoLimpio, $telLimpio, $ciudadFormateada, $tipoSanguineo, (int)$id]);
    }

    public function actualizarUnidad($id, $unidadId) {
        $sql = "UPDATE users SET unidad_id = ? WHERE id = ?";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([(int)$unidadId, (int)$id]);
    }

    public function actualizarPassword($id, $nuevaPassword) {
        $hash = password_hash($nuevaPassword, PASSWORD_DEFAULT);
        $sql = "UPDATE users SET password = ?, password_updated_at = NOW() WHERE id = ?";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([$hash, (int)$id]);
    }
}