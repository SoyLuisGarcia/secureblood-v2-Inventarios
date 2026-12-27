-- =========================================================
-- Esquema de Inventarios ATR - Hospitales
-- Archivo: BACK/config/inventarios_schema.sql
-- =========================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Unidades (Almacén Central + 9 unidades hospitalarias)
CREATE TABLE IF NOT EXISTS unidades (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(20) NOT NULL UNIQUE,
    nombre VARCHAR(150) NOT NULL,
    tipo ENUM('central','hospital') NOT NULL DEFAULT 'hospital',
    municipio VARCHAR(100) NULL,
    direccion VARCHAR(255) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO unidades (codigo, nombre, tipo) VALUES
('CEN-00', 'Almacén Central', 'central'),
('HOSP-01', 'Hospital Gilberto Gomez Maza', 'hospital'),
('HOSP-02', 'HG Maria Ignacia Gandulfo Comitán', 'hospital'),
('HOSP-03', 'Hospital de la Mujer Comitán', 'hospital'),
('HOSP-04', 'HG Palenque', 'hospital'),
('HOSP-05', 'HG Bicentenario Villaflores', 'hospital'),
('HOSP-06', 'HG Tapachula', 'hospital'),
('HOSP-07', 'HG Reforma', 'hospital'),
('HOSP-08', 'HMN Dr. Rafael Pascacio Gamboa', 'hospital'),
('HOSP-09', 'Unidad Hospitalaria 9', 'hospital');

-- 2. Catálogo de insumos
CREATE TABLE IF NOT EXISTS insumos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(50) NOT NULL UNIQUE,
    nombre VARCHAR(180) NOT NULL,
    categoria VARCHAR(80) NULL,
    unidad_medida VARCHAR(40) NOT NULL DEFAULT 'pieza',
    stock_minimo INT NOT NULL DEFAULT 0,
    requiere_lote TINYINT(1) NOT NULL DEFAULT 1,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Lotes de insumos
CREATE TABLE IF NOT EXISTS insumo_lotes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    insumo_id INT NOT NULL,
    numero_lote VARCHAR(80) NOT NULL,
    fecha_caducidad DATE NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_insumo_lote (insumo_id, numero_lote),
    CONSTRAINT fk_lotes_insumo FOREIGN KEY (insumo_id) REFERENCES insumos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Existencias actuales por unidad e insumo/lote
CREATE TABLE IF NOT EXISTS existencias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    unidad_id INT NOT NULL,
    insumo_id INT NOT NULL,
    lote_id INT NULL,
    cantidad INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_existencia (unidad_id, insumo_id, lote_id),
    CONSTRAINT fk_exist_unidad FOREIGN KEY (unidad_id) REFERENCES unidades(id),
    CONSTRAINT fk_exist_insumo FOREIGN KEY (insumo_id) REFERENCES insumos(id),
    CONSTRAINT fk_exist_lote FOREIGN KEY (lote_id) REFERENCES insumo_lotes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Kardex / Movimientos de inventario
CREATE TABLE IF NOT EXISTS movimientos_inventario (
    id INT AUTO_INCREMENT PRIMARY KEY,
    unidad_id INT NOT NULL,
    insumo_id INT NOT NULL,
    lote_id INT NULL,
    tipo ENUM('entrada','salida','envio','recepcion','consumo','ajuste','prestamo') NOT NULL,
    cantidad INT NOT NULL,
    referencia_tipo VARCHAR(40) NULL,
    referencia_id INT NULL,
    observaciones VARCHAR(255) NULL,
    usuario_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mov_unidad FOREIGN KEY (unidad_id) REFERENCES unidades(id),
    CONSTRAINT fk_mov_insumo FOREIGN KEY (insumo_id) REFERENCES insumos(id),
    CONSTRAINT fk_mov_lote FOREIGN KEY (lote_id) REFERENCES insumo_lotes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Solicitudes de insumos
CREATE TABLE IF NOT EXISTS solicitudes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    folio VARCHAR(40) NOT NULL UNIQUE,
    unidad_solicitante_id INT NOT NULL,
    usuario_id INT NULL,
    estado ENUM('pendiente','autorizada','en_envio','parcial','surtida','rechazada','cancelada') NOT NULL DEFAULT 'pendiente',
    observaciones TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_sol_unidad FOREIGN KEY (unidad_solicitante_id) REFERENCES unidades(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Detalles de solicitud
CREATE TABLE IF NOT EXISTS solicitud_detalles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    solicitud_id INT NOT NULL,
    insumo_id INT NOT NULL,
    cantidad_solicitada INT NOT NULL,
    cantidad_autorizada INT NOT NULL DEFAULT 0,
    CONSTRAINT fk_soldet_sol FOREIGN KEY (solicitud_id) REFERENCES solicitudes(id) ON DELETE CASCADE,
    CONSTRAINT fk_soldet_insumo FOREIGN KEY (insumo_id) REFERENCES insumos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8. Envíos y detalles
CREATE TABLE IF NOT EXISTS envios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    folio VARCHAR(40) NOT NULL UNIQUE,
    solicitud_id INT NULL,
    unidad_origen_id INT NOT NULL,
    unidad_destino_id INT NOT NULL,
    token_qr VARCHAR(100) NULL UNIQUE,
    estado ENUM('preparado','en_transito','recibido_parcial','recibido','cancelado') NOT NULL DEFAULT 'en_transito',
    usuario_id INT NULL,
    observaciones TEXT NULL,
    fecha_envio TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_env_sol FOREIGN KEY (solicitud_id) REFERENCES solicitudes(id),
    CONSTRAINT fk_env_origen FOREIGN KEY (unidad_origen_id) REFERENCES unidades(id),
    CONSTRAINT fk_env_destino FOREIGN KEY (unidad_destino_id) REFERENCES unidades(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS envio_detalles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    envio_id INT NOT NULL,
    insumo_id INT NOT NULL,
    lote_id INT NULL,
    cantidad_enviada INT NOT NULL,
    CONSTRAINT fk_envdet_envio FOREIGN KEY (envio_id) REFERENCES envios(id) ON DELETE CASCADE,
    CONSTRAINT fk_envdet_insumo FOREIGN KEY (insumo_id) REFERENCES insumos(id),
    CONSTRAINT fk_envdet_lote FOREIGN KEY (lote_id) REFERENCES insumo_lotes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9. Recepciones y detalles
CREATE TABLE IF NOT EXISTS recepciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    envio_id INT NOT NULL,
    unidad_id INT NOT NULL,
    tipo ENUM('qr','manual') NOT NULL DEFAULT 'manual',
    estado ENUM('completa','parcial','con_incidencia') NOT NULL DEFAULT 'completa',
    usuario_id INT NULL,
    observaciones TEXT NULL,
    fecha_recepcion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_rec_envio FOREIGN KEY (envio_id) REFERENCES envios(id),
    CONSTRAINT fk_rec_unidad FOREIGN KEY (unidad_id) REFERENCES unidades(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS recepcion_detalles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    recepcion_id INT NOT NULL,
    insumo_id INT NOT NULL,
    lote_id INT NULL,
    cantidad_recibida INT NOT NULL,
    cantidad_faltante INT NOT NULL DEFAULT 0,
    observacion VARCHAR(255) NULL,
    CONSTRAINT fk_recdet_rec FOREIGN KEY (recepcion_id) REFERENCES recepciones(id) ON DELETE CASCADE,
    CONSTRAINT fk_recdet_insumo FOREIGN KEY (insumo_id) REFERENCES insumos(id),
    CONSTRAINT fk_recdet_lote FOREIGN KEY (lote_id) REFERENCES insumo_lotes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10. Atenciones y consumos
CREATE TABLE IF NOT EXISTS atenciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    folio VARCHAR(40) NOT NULL UNIQUE,
    unidad_id INT NOT NULL,
    paciente_nombre VARCHAR(180) NULL,
    tipo_estudio VARCHAR(120) NULL,
    usuario_id INT NULL,
    observaciones TEXT NULL,
    fecha_atencion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_aten_unidad FOREIGN KEY (unidad_id) REFERENCES unidades(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS atencion_consumos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    atencion_id INT NOT NULL,
    insumo_id INT NOT NULL,
    lote_id INT NULL,
    cantidad INT NOT NULL,
    CONSTRAINT fk_atcon_aten FOREIGN KEY (atencion_id) REFERENCES atenciones(id) ON DELETE CASCADE,
    CONSTRAINT fk_atcon_insumo FOREIGN KEY (insumo_id) REFERENCES insumos(id),
    CONSTRAINT fk_atcon_lote FOREIGN KEY (lote_id) REFERENCES insumo_lotes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;