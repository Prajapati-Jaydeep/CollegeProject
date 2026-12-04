<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/platform_database.php';
require_once __DIR__ . '/auth.php';

function current_college_branding(): array
{
    static $branding = null;
    if ($branding !== null) {
        return $branding;
    }

    $branding = generic_college_branding();

    if (is_logged_in()) {
        $collegeId = filter_var(
            $_SESSION['college_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($collegeId === false) {
            error_log('CQ2 college branding unavailable: authenticated account has no college association.');
            return unavailable_college_branding($branding);
        }
    } else {
        $collegeId = verified_college_id_for_request();
    }
    if ($collegeId <= 0) {
        return $branding;
    }

    $stmt = platform_db()->prepare(
        'SELECT c.id,c.college_name,c.institution_short_name,c.tagline,
                c.logo_path,c.primary_color,c.secondary_color
         FROM colleges c
         JOIN tenant_database_registry r ON r.college_id=c.id
         WHERE c.id=:college_id
           AND c.registration_status="APPROVED"
           AND c.activation_status="ACTIVE"
           AND r.provisioning_status="SUCCESS"
         LIMIT 1'
    );
    $stmt->execute(['college_id' => $collegeId]);
    $college = $stmt->fetch();
    if (!$college) {
        error_log('CQ2 college branding unavailable for college ID ' . (int) $collegeId . '.');
        return unavailable_college_branding($branding);
    }

    $branding['college_id'] = (int) $college['id'];
    $branding['name'] = trim((string) $college['college_name']);
    $branding['short_name'] = trim((string) ($college['institution_short_name'] ?? ''));
    if ($branding['name'] === '') {
        error_log('CQ2 college branding record has no name for college ID ' . (int) $collegeId . '.');
        return unavailable_college_branding($branding);
    }
    $branding['tagline'] = trim((string) ($college['tagline'] ?: '')) ?: 'Academic community portal';
    $branding['primary_color'] = branding_valid_color($college['primary_color'] ?? null, '#2E69FF');
    $branding['secondary_color'] = branding_valid_color($college['secondary_color'] ?? null, '#1F2937');
    $branding['department_name'] = is_logged_in()
        ? trim((string) ($_SESSION['user_department'] ?? ''))
        : '';

    $logoPath = (string) ($college['logo_path'] ?? '');
    if ($logoPath !== '' && preg_match(
        '#^uploads/(?:college-branding/college-[a-f0-9]{24}\.(?:jpg|png|webp)|college-registration/college-[a-f0-9]{24}\.(?:jpg|png|webp))$#i',
        $logoPath
    )) {
        $logoFile = dirname(__DIR__) . DIRECTORY_SEPARATOR
            . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $logoPath);
        if (is_file($logoFile)) {
            $logoUrl = path_to($logoPath);
            $modifiedAt = @filemtime($logoFile);
            if ($modifiedAt !== false) {
                $logoUrl .= (str_contains($logoUrl, '?') ? '&' : '?') . 'v=' . $modifiedAt;
            }
            $branding['logo_url'] = $logoUrl;
        } else {
            error_log('CQ2 college logo file is unavailable for college ID ' . (int) $collegeId . '.');
        }
    } elseif ($logoPath !== '') {
        error_log('CQ2 college logo path is invalid for college ID ' . (int) $collegeId . '.');
    }
    $branding['configured'] = true;

    return $branding;
}

function unavailable_college_branding(array $branding): array
{
    $branding['college_id'] = 0;
    $branding['name'] = 'College association unavailable';
    $branding['short_name'] = '';
    $branding['tagline'] = 'Contact the platform administrator.';
    $branding['logo_url'] = null;
    $branding['configured'] = false;
    return $branding;
}

function generic_college_branding(): array
{
    return [
        'college_id' => 0,
        'name' => 'Q2 - College Academic Community Portal',
        'short_name' => 'Q2',
        'tagline' => 'Ask. Learn. Share. Grow Together.',
        'logo_url' => null,
        'primary_color' => '#2E69FF',
        'secondary_color' => '#1F2937',
        'department_name' => '',
        'configured' => false,
    ];
}

function verified_college_id_for_request(): int
{
    $requestHost = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $host = parse_url('http://' . $requestHost, PHP_URL_HOST);
    if (!is_string($host)) {
        return 0;
    }

    $host = strtolower(rtrim($host, '.'));
    if (
        $host === ''
        || in_array($host, ['localhost', '127.0.0.1'], true)
        || !preg_match('/^[a-z0-9.-]+$/', $host)
    ) {
        return 0;
    }

    $stmt = platform_db()->prepare(
        'SELECT c.id
         FROM college_domains d
         JOIN colleges c ON c.id=d.college_id
         JOIN tenant_database_registry r ON r.college_id=c.id
         WHERE LOWER(d.domain)=:domain
           AND d.verification_status="VERIFIED"
           AND c.registration_status="APPROVED"
           AND c.activation_status="ACTIVE"
           AND r.provisioning_status="SUCCESS"
         LIMIT 1'
    );
    $stmt->execute(['domain' => $host]);

    return (int) $stmt->fetchColumn();
}

function branding_valid_color(?string $value, string $fallback): string
{
    return $value !== null && preg_match('/^#[0-9a-fA-F]{6}$/', $value)
        ? strtoupper($value)
        : $fallback;
}

function branding_css_variables(array $branding): string
{
    $primary = branding_valid_color($branding['primary_color'] ?? null, '#2E69FF');
    $secondary = branding_valid_color($branding['secondary_color'] ?? null, '#1F2937');
    $hex = substr($primary, 1);
    $red = hexdec(substr($hex, 0, 2));
    $green = hexdec(substr($hex, 2, 2));
    $blue = hexdec(substr($hex, 4, 2));
    $luminance = (0.2126 * $red + 0.7152 * $green + 0.0722 * $blue) / 255;
    $textColor = $luminance > 0.62 ? '#111827' : '#FFFFFF';
    $hoverColor = sprintf(
        '#%02X%02X%02X',
        (int) round($red * 0.88),
        (int) round($green * 0.88),
        (int) round($blue * 0.88)
    );

    return '--primary:' . $primary
        . ';--primary-hover:' . $hoverColor
        . ';--primary-light:' . $primary . '1A'
        . ';--primary-border:' . $primary . '55'
        . ';--border-focus:' . $primary
        . ';--text-on-primary:' . $textColor
        . ';--college-accent:' . $secondary;
}
