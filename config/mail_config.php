<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/mailer.php';

function cq2_send_password_reset_otp(string $recipient, string $otp, string $role): bool
{
    return sendOtpMail($recipient, $otp, $role);
}
