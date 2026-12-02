<?php
http_response_code(501);
$basePath = '../';
require __DIR__ . '/header.php';
?>
<main id="main" class="wrap planned">
    <p class="section-label">NOT AVAILABLE IN PHASE 1</p>
    <h1><?= e($title) ?></h1>
    <p>This route is reserved for a later release. No data or account actions are available here yet.</p>
    <a class="button secondary" href="<?= e(path_to('index.php')) ?>">Back to home</a>
</main>
<?php require __DIR__ . '/footer.php'; ?>
