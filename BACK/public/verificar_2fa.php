<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Si no hay una autenticación pendiente, no debe estar aquí
if (!isset($_SESSION['2fa_pending_user'])) {
    header("Location: login.php");
    exit;
}

$error = $_SESSION['error_2fa'] ?? null;
unset($_SESSION['error_2fa']);

$correoPendiente = $_SESSION['2fa_pending_user']['correo'] ?? 'tu correo';
// Ocultar parcialmente el correo (ej. d***o@gmail.com)
$partesCorreo = explode('@', $correoPendiente);
$correoOculto = substr($partesCorreo[0], 0, 2) . '***@' . ($partesCorreo[1] ?? '');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verificación de Seguridad (2FA) - Banco de Sangre</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        body {
            background-color: #f4f6f9;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .card-2fa {
            max-width: 420px;
            width: 100%;
            border: none;
            border-radius: 16px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.08);
            background: #ffffff;
            padding: 2.5rem 2rem;
        }
        .icon-shield {
            font-size: 3.5rem;
            color: #b02a37;
        }
        .otp-container {
            display: flex;
            gap: 8px;
            justify-content: center;
            margin: 1.5rem 0;
        }
        .otp-input {
            width: 48px;
            height: 56px;
            text-align: center;
            font-size: 1.5rem;
            font-weight: 700;
            border: 2px solid #dee2e6;
            border-radius: 10px;
            transition: all 0.2s ease;
        }
        .otp-input:focus {
            border-color: #b02a37;
            box-shadow: 0 0 0 0.25rem rgba(176, 42, 55, 0.25);
            outline: none;
        }
        .btn-primary-custom {
            background-color: #b02a37;
            border: none;
            border-radius: 10px;
            padding: 0.75rem;
            font-weight: 600;
            width: 100%;
            transition: background 0.2s;
        }
        .btn-primary-custom:hover {
            background-color: #8b1e28;
        }
    </style>
</head>
<body>

<div class="card-2fa text-center">
    <div class="mb-2">
        <i class="bi bi-shield-lock-fill icon-shield"></i>
    </div>
    <h4 class="fw-bold text-dark mb-1">Verificación en 2 pasos</h4>
    <p class="text-muted small">Hemos enviado un código de 6 dígitos a<br><strong class="text-dark"><?= htmlspecialchars($correoOculto) ?></strong></p>

    <?php if ($error): ?>
        <div class="alert alert-info py-2 small" role="alert">
            <i class="bi bi-info-circle-fill me-1"></i> <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form action="../controllers/AuthController.php" method="POST" id="form2fa">
        <input type="hidden" name="action" value="verify_2fa">
        <input type="hidden" name="code" id="fullCode">

        <div class="otp-container">
            <input type="text" class="otp-input" maxlength="1" pattern="\d" inputmode="numeric" required autofocus>
            <input type="text" class="otp-input" maxlength="1" pattern="\d" inputmode="numeric" required>
            <input type="text" class="otp-input" maxlength="1" pattern="\d" inputmode="numeric" required>
            <input type="text" class="otp-input" maxlength="1" pattern="\d" inputmode="numeric" required>
            <input type="text" class="otp-input" maxlength="1" pattern="\d" inputmode="numeric" required>
            <input type="text" class="otp-input" maxlength="1" pattern="\d" inputmode="numeric" required>
        </div>

        <div class="form-check text-start mb-3 ms-1">
            <input class="form-check-input" type="checkbox" name="remember_device" id="rememberDevice" value="1">
            <label class="form-check-label small text-muted" for="rememberDevice">
                Recordar este equipo por 30 días
            </label>
        </div>

        <button type="submit" class="btn btn-primary-custom text-white mb-3">
            <i class="bi bi-check-circle-fill me-1"></i> Verificar e ingresar
        </button>
    </form>

    <div class="d-flex justify-content-between align-items-center mt-2 px-1">
        <a href="login.php" class="text-decoration-none small text-muted">
            <i class="bi bi-arrow-left"></i> Cancelar
        </a>
        <form action="../controllers/AuthController.php" method="POST" class="d-inline">
            <input type="hidden" name="action" value="resend_2fa">
            <button type="submit" class="btn btn-link btn-sm text-decoration-none p-0 text-danger fw-semibold">
                <i class="bi bi-arrow-clockwise"></i> Reenviar código
            </button>
        </form>
    </div>
</div>

<script>
    const inputs = document.querySelectorAll('.otp-input');
    const form = document.getElementById('form2fa');
    const fullCodeInput = document.getElementById('fullCode');

    inputs.forEach((input, index) => {
        // Auto-avanzar al presionar tecla
        input.addEventListener('input', (e) => {
            if (e.target.value.length === 1 && index < inputs.length - 1) {
                inputs[index + 1].focus();
            }
        });

        // Retroceder con Backspace
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Backspace' && !e.target.value && index > 0) {
                inputs[index - 1].focus();
            }
        });

        // Soporte para pegar el código completo (Ctrl+V)
        input.addEventListener('paste', (e) => {
            e.preventDefault();
            const pasteData = e.clipboardData.getData('text').trim().slice(0, 6);
            if (/^\d+$/.test(pasteData)) {
                pasteData.split('').forEach((char, i) => {
                    if (inputs[i]) inputs[i].value = char;
                });
                inputs[Math.min(pasteData.length, inputs.length - 1)].focus();
            }
        });
    });

    // Unir los 6 dígitos en un solo campo oculto antes de enviar
    form.addEventListener('submit', (e) => {
        let code = '';
        inputs.forEach(input => code += input.value);
        fullCodeInput.value = code;
    });
</script>

</body>
</html>