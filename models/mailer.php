<?php

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

function cargarPHPMailer(): bool
{
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (file_exists($autoload)) {
        require_once $autoload;
        if (class_exists(PHPMailer::class)) {
            return true;
        }
    }

    $phpmailer = dirname(__DIR__) . '/libs/PHPMailer/src/PHPMailer.php';
    $smtp = dirname(__DIR__) . '/libs/PHPMailer/src/SMTP.php';
    $exception = dirname(__DIR__) . '/libs/PHPMailer/src/Exception.php';

    if (file_exists($phpmailer) && file_exists($smtp) && file_exists($exception)) {
        require_once $exception;
        require_once $phpmailer;
        require_once $smtp;
        return true;
    }

    return false;
}

function enviarCorreoBase(string $destinatario, string $nombreCliente, string $asunto, string $titulo, string $intro, array $cita): bool
{
    if (!cargarPHPMailer()) {
        return false;
    }

    $config = require dirname(__DIR__) . '/config/mail.php';

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $config['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $config['username'];
        $mail->Password = $config['password'];
        $mail->SMTPSecure = $config['encryption'] ?? 'tls';
        $mail->Port = (int) $config['port'];
        $mail->CharSet = 'UTF-8';
        $mail->Timeout = (int) ($config['timeout'] ?? 5);

        $fromEmail = $config['from_email'] ?? $config['username'];
        $fromName = $config['from_name'] ?? 'Reservas SaaS';

        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($destinatario, $nombreCliente);

        $mail->isHTML(true);
        $mail->Subject = $asunto;
        $mail->Body =
            '<h2>' . htmlspecialchars($titulo) . '</h2>' .
            '<p>' . htmlspecialchars($intro) . '</p>' .
            '<p><strong>Cliente:</strong> ' . htmlspecialchars($nombreCliente) . '</p>' .
            '<p><strong>Fecha:</strong> ' . htmlspecialchars($cita['fecha']) . '</p>' .
            '<p><strong>Hora:</strong> ' . htmlspecialchars($cita['hora_inicio']) . ' - ' . htmlspecialchars($cita['hora_fin']) . '</p>' .
            '<p><strong>Estado:</strong> ' . htmlspecialchars($cita['estado']) . '</p>';
        $mail->AltBody =
            $titulo . "\n" .
            $intro . "\n" .
            "Cliente: {$nombreCliente}\n" .
            "Fecha: {$cita['fecha']}\n" .
            "Hora: {$cita['hora_inicio']} - {$cita['hora_fin']}\n" .
            "Estado: {$cita['estado']}";

        $mail->send();
        return true;
    } catch (Throwable $e) {
        error_log('Error al enviar correo de cita: ' . $e->getMessage());
        return false;
    }
}

function enviarCorreoReservaRecibida(string $destinatario, string $nombreCliente, array $cita): bool
{
    return enviarCorreoBase(
        $destinatario,
        $nombreCliente,
        'Reserva recibida',
        'Hemos recibido tu reserva',
        'Tu reserva esta pendiente de confirmacion por parte del negocio.',
        $cita
    );
}

function enviarCorreoCitaConfirmada(string $destinatario, string $nombreCliente, array $cita): bool
{
    $cita['estado'] = 'confirmada';

    return enviarCorreoBase(
        $destinatario,
        $nombreCliente,
        'Cita confirmada',
        'Tu cita ha sido confirmada',
        'El negocio ha confirmado tu cita.',
        $cita
    );
}

function enviarCorreoCita(string $destinatario, string $nombreCliente, array $cita): bool
{
    if (($cita['estado'] ?? '') === 'confirmada') {
        return enviarCorreoCitaConfirmada($destinatario, $nombreCliente, $cita);
    }

    return enviarCorreoReservaRecibida($destinatario, $nombreCliente, $cita);
}
