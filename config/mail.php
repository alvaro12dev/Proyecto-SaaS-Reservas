<?php
require_once __DIR__ . '/env.php';

cargarVariablesEntorno(dirname(__DIR__));

return [
    'host' => getenv('MAIL_HOST') ?: 'smtp.gmail.com',
    'port' => (int) (getenv('MAIL_PORT') ?: 587),
    'username' => getenv('MAIL_USERNAME') ?: '',
    'password' => getenv('MAIL_PASSWORD') ?: '',
    'encryption' => getenv('MAIL_ENCRYPTION') ?: 'tls',
    'timeout' => (int) (getenv('MAIL_TIMEOUT') ?: 5),
    'from_email' => getenv('MAIL_FROM_EMAIL') ?: (getenv('MAIL_USERNAME') ?: ''),
    'from_name' => getenv('MAIL_FROM_NAME') ?: 'Sistema de Citas',
];
