<?php
class Insumo {
    private PDO $db;

    public function __construct(PDO $db) {
        $this->db = $db;
    }

    public function listar(bool $soloActivos = true): array {
        $sql = "SELECT * FROM insumos";
        if ($soloActivos) {
            $sql .= " WHERE activo = 1";
        }
        $sql .= " ORDER BY nombre ASC";
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerPorId(int $id): ?array {
        $st = $this->db->prepare("SELECT * FROM insumos WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function existeClave(string $clave, int $excluirId = 0): bool {
        if ($excluirId > 0) {
            $st = $this->db->prepare("SELECT COUNT(*) FROM insumos WHERE clave = ? AND id <> ?");
            $st->execute([$clave, $excluirId]);
        } else {
            $st = $this->db->prepare("SELECT COUNT(*) FROM insumos WHERE clave = ?");
            $st->execute([$clave]);
        }
        return ((int)$st->fetchColumn()) > 0;
    }

    public function crear(array $data): int {
        $clave = trim((string)($data['clave'] ?? $data['codigo'] ?? ''));
        if ($clave === '') {
            throw new InvalidArgumentException("La clave del insumo es obligatoria.");
        }
        if ($this->existeClave($clave)) {
            throw new InvalidArgumentException("Ya existe un insumo con la clave '{$clave}'.");
        }

        $sql = "INSERT INTO insumos (clave, nombre, categoria, unidad_medida, stock_minimo, activo)
                VALUES (?, ?, ?, ?, ?, 1)";
        $st = $this->db->prepare($sql);
        $st->execute([
            $clave,
            trim((string)($data['nombre'] ?? '')),
            trim((string)($data['categoria'] ?? 'Otros')),
            trim((string)($data['unidad_medida'] ?? 'Pieza')),
            (int)($data['stock_minimo'] ?? 0)
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function editar(int $id, array $data): bool {
        $clave = trim((string)($data['clave'] ?? $data['codigo'] ?? ''));
        if ($clave === '') {
            throw new InvalidArgumentException("La clave del insumo es obligatoria.");
        }
        if ($this->existeClave($clave, $id)) {
            throw new InvalidArgumentException("Ya existe otro insumo con la clave '{$clave}'.");
        }

        $sql = "UPDATE insumos
                SET clave = ?, nombre = ?, categoria = ?, unidad_medida = ?, stock_minimo = ?
                WHERE id = ?";
        $st = $this->db->prepare($sql);
        return $st->execute([
            $clave,
            trim((string)($data['nombre'] ?? '')),
            trim((string)($data['categoria'] ?? 'Otros')),
            trim((string)($data['unidad_medida'] ?? 'Pieza')),
            (int)($data['stock_minimo'] ?? 0),
            $id
        ]);
    }

    // Baja lógica (sin DELETE físico)
    public function desactivar(int $id): bool {
        $st = $this->db->prepare("UPDATE insumos SET activo = 0 WHERE id = ?");
        return $st->execute([$id]);
    }
}