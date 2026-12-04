<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/password_reset.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    redirect('auth/forgot_password.php');
}
require_csrf();

$flow = $_SESSION['cq2_password_reset_flow'] ?? null;
if (
    !is_array($flow)
    || password_reset_normalize_role((string) ($flow['role'] ?? '')) === null
    || (int) ($flow['requested_at'] ?? 0) + 900 <= time()
) {
    unset($_SESSION['cq2_password_reset_flow'], $_SESSION['cq2_password_reset_verified']);
    flash_set('error', 'Your verification session expired. Request a new code.');
    redirect('auth/forgot_password.php');
}

try {
    $resetId = password_reset_verify_otp($flow, trim((string) ($_POST['otp'] ?? '')));
    if ($resetId === null) {
        flash_set('error', 'The code is invalid, expired, or has reached its attempt limit.');
        redirect('auth/forgot_password.php?role=' . $flow['role'] . '&step=otp');
    }

    if (!session_regenerate_id(true)) {
        throw new RuntimeException('The recovery session could not be secured.');
    }
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['cq2_password_reset_verified'] = [
        'reset_id' => $resetId,
        'role' => $flow['role'],
        'verified_until' => time() + 600,
    ];
    redirect('auth/forgot_password.php?role=' . $flow['role'] . '&step=reset');
} catch (PDOException $e) {
    error_log('CQ2 OTP verification database error: ' . $e->getMessage());
    flash_set('error', 'Password recovery is temporarily unavailable. Please try again later.');
    redirect('auth/forgot_password.php?role=' . $flow['role'] . '&step=otp');
} catch (RuntimeException $e) {
    error_log('CQ2 OTP verification error: ' . $e->getMessage());
    flash_set('error', 'Password recovery is temporarily unavailable. Please try again later.');
    redirect('auth/forgot_password.php?role=' . $flow['role'] . '&step=otp');
}
