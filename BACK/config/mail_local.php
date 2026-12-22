<?php
/* config/mail.local.php - Configuración unificada SMTP (Servidor / Producción) */

define('MAIL_MODO', 'smtp');
define('MAIL_DEBUG', false); // Mantener en false al subir a producción

// Configuración de Gmail
define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_PORT', 587);
define('MAIL_SEGURIDAD', 'tls');
define('MAIL_USUARIO', 'securebloodtg@gmail.com');
define('MAIL_PASSWORD', 'qqrt twcx gnwa fulq'); 
define('MAIL_DE_CORREO', 'securebloodtg@gmail.com');
define('MAIL_DE_NOMBRE', 'SecureBlood - Banco de Sangre');

// Descomentar esta línea ÚNICAMENTE si tu hosting final (Hostinger, Hostgator, cPanel) bloquea la verificación del certificado TLS.
// define('MAIL_SSL_VERIFICAR', false);