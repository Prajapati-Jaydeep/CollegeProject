<?php
$basePath = '../';
require __DIR__ . '/header.php';
$functionalForm = $functionalForm ?? false;
?>
<main class="wrap auth-wrap" id="main">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <section class="auth-card">
        <p class="section-label"><?= $functionalForm ? 'STUDENT ACCOUNT' : 'ACCOUNT' ?></p>
        <h1><?= e($title) ?></h1>
        <p><?= e($description) ?></p>
        <?php if ($functionalForm): ?>
        <?php $authMessage = $loginError ?? $registerError ?? ''; ?>
        <?php $authSuccess = $registerSuccess ?? ''; ?>
        <?php if ($authMessage !== ''): ?>
        <p class="banner" role="alert"><?= e($authMessage) ?></p>
        <?php elseif ($authSuccess !== ''): ?>
        <p class="banner" role="status"><?= e($authSuccess) ?></p>
        <?php endif; ?>
        <form method="POST" action="">
        <div class="fields">
        <?php foreach ($fields as $id => [$label, $type, $placeholder]): ?>
            <label for="<?= e($id) ?>"><?= e($label) ?></label>
            <input
                id="<?= e($id) ?>"
                name="<?= e($id) ?>"
                type="<?= e($type) ?>"
                placeholder="<?= e($placeholder) ?>"
                value="<?= $id === 'email' ? e($email) : '' ?>"
                autocomplete="<?= $id === 'email' ? 'email' : (!empty($newPasswordForm) ? 'new-password' : 'current-password') ?>"
                required
            >
        <?php endforeach; ?>
            <button class="button primary" type="submit"><?= e($submitLabel ?? 'Submit') ?></button>
        </div>
        </form>
        <?php else: ?>
        <div class="fields">
        <?php foreach ($fields as $id => [$label, $type, $placeholder]): ?>
            <label for="<?= e($id) ?>"><?= e($label) ?></label>
            <input id="<?= e($id) ?>" name="<?= e($id) ?>" type="<?= e($type) ?>" placeholder="<?= e($placeholder) ?>">
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="auth-links">
        <?php foreach ($links as $href => $label): ?>
            <a href="<?= e(path_to($href)) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
        </div>
    </section>
</main>
<?php require __DIR__ . '/footer.php'; ?>
