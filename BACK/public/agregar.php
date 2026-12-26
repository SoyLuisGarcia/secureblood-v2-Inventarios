
<?php

require '../config/database.php';
require_once '../controllers/inventarioController.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$tabla = $_GET['tabla'] ?? '';
$error = null;

// Controlador de inventario
$controller = new InventarioController($conexion);

// Procesar formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // AGREGAR DONANTE
    if ($tabla === "donantes") {

        $stmt = $conexion->prepare("
            INSERT INTO donantes
                (nombre, edad, tipo_sangre_id, fecha_registro)
            VALUES (?, ?, ?, NOW())
        ");

        $stmt->execute([
            $_POST['nombre'],
            $_POST['edad'],
            $_POST['tipo']
        ]);

        header("Location: donantes.php");
        exit;
    }

    // REGISTRAR ENTRADA DE INVENTARIO
    if ($tabla === "inventario") {

        $data = [
            'insumo_id' => $_POST['insumo_id'] ?? null,
            'cantidad' => $_POST['cantidad'] ?? null,
            'lote' => $_POST['lote'] ?? null,
            'fecha_caducidad' => $_POST['fecha_caducidad'] ?? null,
            'observaciones' => $_POST['observaciones'] ?? null,
            'usuario_id' => $_SESSION['usuario_id'] ?? null
        ];

        $resultado = $controller->registrarEntrada($data);

        if ($resultado['success']) {
            header("Location: inventario.php?mensaje=entrada_exitosa");
            exit;
        }

        $error = $resultado['message'];
    }
}
?>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

<div class="container mt-5">

<?php if ($tabla === "donantes"): ?>

    <h3>Agregar Donante</h3>

    <form method="POST">

        <input type="text" name="nombre"
            placeholder="Nombre"
            class="form-control mb-3" required>

        <input type="number" name="edad"
            placeholder="Edad"
            class="form-control mb-3" required>

        <select name="tipo" class="form-control mb-3" required>

            <?php
            $tipos = $conexion->query("
                SELECT * FROM tipos_sangre
            ")->fetchAll(PDO::FETCH_ASSOC);

            foreach ($tipos as $t):
            ?>

                <option value="<?= $t['id'] ?>">
                    <?= htmlspecialchars($t['tipo']) ?>
                </option>

            <?php endforeach; ?>

        </select>

        <button class="btn btn-danger w-100">
            Guardar donante
        </button>

    </form>

<?php elseif ($tabla === "inventario"): ?>

    <h3>Registrar entrada de inventario</h3>

    <?php if ($error): ?>
        <div class="alert alert-danger">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <label class="form-label">Insumo</label>

        <select name="insumo_id" class="form-select mb-3" required>

            <option value="">Seleccionar insumo</option>

            <?php
            $insumos = $conexion->query("
                SELECT id, clave, nombre, requiere_lote
                FROM insumos
                WHERE activo = 1
                ORDER BY nombre
            ")->fetchAll(PDO::FETCH_ASSOC);

            foreach ($insumos as $insumo):
            ?>

                <option
                    value="<?= $insumo['id'] ?>"
                    data-lote="<?= $insumo['requiere_lote'] ?>"
                >
                    <?= htmlspecialchars($insumo['clave'] . ' - ' . $insumo['nombre']) ?>
                </option>

            <?php endforeach; ?>

        </select>

        <label class="form-label">Cantidad</label>

        <input
            type="number"
            name="cantidad"
            min="1"
            step="1"
            class="form-control mb-3"
            placeholder="Cantidad recibida"
            required
        >

        <label class="form-label">Número de lote</label>

        <input
            type="text"
            name="lote"
            id="lote"
            maxlength="80"
            class="form-control mb-3"
            placeholder="Número de lote"
        >

        <label class="form-label">Fecha de caducidad</label>

        <input
            type="date"
            name="fecha_caducidad"
            class="form-control mb-3"
        >

        <label class="form-label">Observaciones</label>

        <textarea
            name="observaciones"
            class="form-control mb-3"
            maxlength="255"
            placeholder="Observaciones de la entrada"
        ></textarea>

        <button type="submit" class="btn btn-success w-100">
            Registrar entrada
        </button>

    </form>

<?php else: ?>

    <div class="alert alert-warning">
        Tabla no válida.
    </div>

<?php endif; ?>

</div>

<script>
const selector = document.querySelector('[name="insumo_id"]');
const campoLote = document.getElementById('lote');

if (selector && campoLote) {

    function actualizarLote() {
        const opcion = selector.options[selector.selectedIndex];
        const requiereLote = opcion?.dataset.lote === '1';

        campoLote.required = requiereLote;
    }

    selector.addEventListener('change', actualizarLote);
    actualizarLote();
}
</script>
