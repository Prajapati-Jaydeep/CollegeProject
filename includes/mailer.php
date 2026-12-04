<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

function sendOtpMail(string $toEmail, string $otpCode, string $userRole): bool
{
    $toEmail = strtolower(trim($toEmail));
    $userRole = strtolower(trim($userRole));
    if (
        !filter_var($toEmail, FILTER_VALIDATE_EMAIL)
        || !preg_match('/^\d{6}$/', $otpCode)
        || !in_array($userRole, ['admin', 'student'], true)
    ) {
        error_log('CQ2 password reset email was not sent: invalid recipient, role, or OTP format.');
        return false;
    }

    $username = trim((string) (getenv('CQ2_SMTP_USERNAME') ?: ''));
    $appPassword = preg_replace('/\s+/', '', (string) (getenv('CQ2_SMTP_APP_PASSWORD') ?: ''));
    $fromEmail = trim((string) (getenv('CQ2_MAIL_FROM') ?: $username));
    $fromName = trim((string) (getenv('CQ2_MAIL_FROM_NAME') ?: 'Q2 Academic Community'));
    $smtpHost = trim((string) (getenv('CQ2_SMTP_HOST') ?: 'smtp.gmail.com'));
    $smtpPort = (int) (getenv('CQ2_SMTP_PORT') ?: 587);

    if (
        $username === ''
        || $appPassword === ''
        || !filter_var($username, FILTER_VALIDATE_EMAIL)
        || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)
        || !in_array($smtpPort, [465, 587], true)
    ) {
        error_log('CQ2 password reset email was not sent: SMTP environment configuration is incomplete or invalid.');
        return false;
    }

    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        error_log('CQ2 password reset email was not sent: Composer dependencies are missing; run composer install.');
        return false;
    }
    require_once $autoload;

    if (!class_exists(PHPMailer::class)) {
        error_log('CQ2 password reset email was not sent: PHPMailer is not installed.');
        return false;
    }

    $roleLabel = $userRole === 'admin' ? 'administrator' : 'student';

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $smtpHost;
        $mail->SMTPAuth = true;
        $mail->Username = $username;
        $mail->Password = $appPassword;
        $mail->Port = $smtpPort;
        $mail->SMTPSecure = $smtpPort === 465
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->SMTPDebug = 0;
        $mail->Timeout = 15;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($toEmail);
        $mail->isHTML(true);
        $mail->Subject = 'Q2 password reset verification code';
        $mail->Body = '<!doctype html><html lang="en"><body>'
            . '<p>A password reset was requested for your Q2 ' . htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') . ' account.</p>'
            . '<p>Your six-digit verification code is:</p>'
            . '<p style="font-size:24px;font-weight:bold;letter-spacing:5px">'
            . htmlspecialchars($otpCode, ENT_QUOTES, 'UTF-8')
            . '</p><p>This code expires in 10 minutes and can be used once. '
            . 'If you did not request this, you can ignore this email.</p>'
            . '</body></html>';
        $mail->AltBody = "A password reset was requested for your Q2 {$roleLabel} account.\n\n"
            . "Your verification code is: {$otpCode}\n\n"
            . 'This code expires in 10 minutes and can be used once. '
            . 'If you did not request this, you can ignore this email.';
        $mail->send();
        return true;
    } catch (Throwable $e) {
        error_log('CQ2 password reset SMTP failure (' . get_class($e) . '): ' . $e->getMessage());
        return false;
    }
}
