<?php

declare(strict_types=1);

function captcha_purpose_is_valid(string $purpose): bool
{
    return in_array($purpose, [
        'student_login',
        'admin_login',
        'student_registration',
        'result_lookup',
        'admin_result_submission',
        'admin_result_import',
    ], true);
}

function captcha_generate(string $purpose): string
{
    if (!captcha_purpose_is_valid($purpose)) {
        throw new InvalidArgumentException('Unsupported CAPTCHA purpose.');
    }

    $characters = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    $code = '';
    for ($i = 0; $i < 5; $i++) {
        $code .= $characters[random_int(0, strlen($characters) - 1)];
    }

    $_SESSION['cq2_captcha'][$purpose] = [
        'hash' => password_hash(strtolower($code), PASSWORD_DEFAULT),
        'expires_at' => time() + 300,
        'attempts' => 0,
    ];

    return $code;
}

function captcha_verify(string $purpose, string $answer): bool
{
    if (!captcha_purpose_is_valid($purpose)) {
        return false;
    }

    $challenge = $_SESSION['cq2_captcha'][$purpose] ?? null;
    if (!is_array($challenge) || empty($challenge['hash'])) {
        return false;
    }

    if (time() > (int) ($challenge['expires_at'] ?? 0)) {
        unset($_SESSION['cq2_captcha'][$purpose]);
        return false;
    }

    $challenge['attempts'] = (int) ($challenge['attempts'] ?? 0) + 1;
    if ($challenge['attempts'] > 8) {
        unset($_SESSION['cq2_captcha'][$purpose]);
        return false;
    }
    $_SESSION['cq2_captcha'][$purpose] = $challenge;

    $normalizedAnswer = strtolower((string) preg_replace('/\s+/', '', trim($answer)));
    if ($normalizedAnswer === '' || !password_verify($normalizedAnswer, (string) $challenge['hash'])) {
        return false;
    }

    unset($_SESSION['cq2_captcha'][$purpose]);
    return true;
}

function captcha_widget(string $purpose, string $inputId): string
{
    if (!captcha_purpose_is_valid($purpose) || !preg_match('/^[a-z][a-z0-9_-]*$/', $inputId)) {
        throw new InvalidArgumentException('Invalid CAPTCHA widget configuration.');
    }

    $imageId = $inputId . '-image';
    $hintId = $inputId . '-hint';
    $imageUrl = path_to('auth/captcha.php?purpose=' . rawurlencode($purpose));

    return '<div class="form-group captcha-widget">'
        . '<label for="' . e($inputId) . '">Security check</label>'
        . '<div class="captcha-challenge-row">'
        . '<img id="' . e($imageId) . '" src="' . e($imageUrl) . '" alt="CAPTCHA challenge image" width="300" height="60">'
        . '<button type="button" class="button secondary compact captcha-refresh"'
        . ' data-captcha-target="' . e($imageId) . '" data-captcha-url="' . e($imageUrl) . '"'
        . ' aria-label="Refresh CAPTCHA challenge">Refresh code</button>'
        . '</div>'
        . '<input class="captcha-input" id="' . e($inputId) . '" name="captcha" type="text"'
        . ' inputmode="text" autocapitalize="characters" autocomplete="off" spellcheck="false"'
        . ' maxlength="12" required aria-describedby="' . e($hintId) . '">'
        . '<small class="form-hint" id="' . e($hintId) . '">Enter the 5-character code. Letter case and spaces are ignored.</small>'
        . '</div>';
}
