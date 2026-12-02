<?php

declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#2E69FF">
    <title><?= e($title ?? 'Q2 — College Academic Community Portal') ?></title>
    <meta name="description" content="Q2 — College Academic Community Portal. Ask. Learn. Share. Grow Together.">
    
    <!-- Google Inter Font -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <!-- Design System Stylesheets -->
    <link rel="stylesheet" href="<?= e(path_to('assets/css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(path_to('assets/css/responsive.css')) ?>">

    <script>
        window.CQ2_BASE_URL = '<?= e(app_base_url()) ?>';
        window.CQ2_CSRF_TOKEN = '<?= e(csrf_token()) ?>';
    </script>
    <script src="<?= e(path_to('assets/js/main.js')) ?>" defer></script>
</head>
<body>
<a class="skip-to-content" href="#main">Skip to main content</a>
<?php require __DIR__ . '/navbar.php'; ?>
