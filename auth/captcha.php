<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/captcha.php';

$purpose = trim((string) ($_GET['purpose'] ?? ''));
if (!captcha_purpose_is_valid($purpose)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Invalid CAPTCHA purpose.');
}

$code = captcha_generate($purpose);
header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$noise = '';
for ($i = 0; $i < 12; $i++) {
    $x1 = random_int(5, 295);
    $y1 = random_int(5, 55);
    $noise .= '<line x1="' . $x1 . '" y1="' . $y1 . '" x2="' . ($x1 + random_int(-20, 20))
        . '" y2="' . ($y1 + random_int(-12, 12)) . '" stroke="#94a3b8" stroke-width="1"/>';
}

echo '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="60" viewBox="0 0 300 60">';
echo '<rect width="300" height="60" rx="8" fill="#f8fafc"/>' . $noise;
for ($i = 0; $i < strlen($code); $i++) {
    $x = 35 + ($i * 48);
    $angle = random_int(-18, 18);
    echo '<text x="' . $x . '" y="' . random_int(38, 45)
        . '" font-family="Arial,sans-serif" font-size="34" font-weight="700" fill="#1e293b"'
        . ' transform="rotate(' . $angle . ' ' . $x . ' 38)">' . e($code[$i]) . '</text>';
}
echo '</svg>';
