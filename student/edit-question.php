<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_student();
$currentUser = current_user();
$pdo = db();

$questionId = (int) ($_GET['id'] ?? $_POST['question_id'] ?? 0);
if ($questionId <= 0) {
    flash_set('error', 'Invalid question identifier.');
    redirect('student/my-questions.php');
}

// Fetch existing question and verify ownership
try {
    $stmt = $pdo->prepare('SELECT * FROM questions WHERE id = :id AND author_id = :uid LIMIT 1');
    $stmt->execute(['id' => $questionId, 'uid' => $currentUser['id']]);
    $question = $stmt->fetch();

    if (!$question) {
        flash_set('error', 'Question not found or you do not have permission to edit it.');
        redirect('student/my-questions.php');
    }
} catch (Throwable $e) {
    flash_set('error', 'Database error: ' . $e->getMessage());
    redirect('student/my-questions.php');
}

// Fetch categories for dropdown
$categories = [];
try {
    $categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
} catch (Throwable $e) {
    $categories = [];
}

// Handle Form Update
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();

    $title = trim((string) ($_POST['title'] ?? ''));
    $categoryId = (int) ($_POST['category_id'] ?? 0);
    $body = trim((string) ($_POST['body'] ?? ''));
    $tags = trim((string) ($_POST['tags'] ?? ''));

    $errors = [];
    if (mb_strlen($title) < 10 || mb_strlen($title) > 200) {
        $errors[] = 'Question title must be between 10 and 200 characters.';
    }
    if ($categoryId <= 0) {
        $errors[] = 'Please select a valid subject category.';
    }
    if (mb_strlen($body) < 20) {
        $errors[] = 'Please provide more detail in your question body (at least 20 characters).';
    }

    if (empty($errors)) {
        try {
            $upStmt = $pdo->prepare(
                'UPDATE questions 
                 SET title = :title, category_id = :cat, body = :body, tags = :tags, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND author_id = :uid'
            );
            $upStmt->execute([
                'title' => $title,
                'cat'   => $categoryId,
                'body'  => $body,
                'tags'  => ($tags !== '') ? mb_substr($tags, 0, 255) : null,
                'id'    => $questionId,
                'uid'   => $currentUser['id']
            ]);

            flash_set('success', 'Your question has been updated successfully.');
            redirect('student/question.php?id=' . $questionId);
        } catch (Throwable $e) {
            $errors[] = 'Failed to update question: ' . $e->getMessage();
        }
    }

    if (!empty($errors)) {
        flash_set('error', implode(' ', $errors));
    }
}

$activePage = 'my-questions';
$title = 'Edit Question · Q2';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap app-container">
    <?= flash_render() ?>

    <div class="app-3col-grid">
        <!-- 1. LEFT SIDEBAR -->
        <?php require __DIR__ . '/../includes/sidebar.php'; ?>

        <!-- 2. CENTER CONTENT: EDIT QUESTION -->
        <main id="main" class="feed-main">
            <div class="form-card">
                <div style="margin-bottom:20px;border-bottom:1px solid var(--border-light);padding-bottom:16px;">
                    <a href="<?= e(path_to('student/my-questions.php')) ?>" style="font-size:12px;color:var(--text-muted);text-decoration:none;">
                        &larr; Back to My Questions
                    </a>
                    <h1 style="font-size:22px;font-weight:800;margin:8px 0 4px;">Edit Academic Question</h1>
                    <p style="color:var(--text-muted);font-size:13px;margin:0;">
                        Improve clarity, add missing code snippets, or revise your question tags.
                    </p>
                </div>

                <form method="POST" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="question_id" value="<?= (int) $question['id'] ?>">

                    <div class="form-group">
                        <label for="title">Question Title <span style="color:var(--error);">*</span></label>
                        <input 
                            type="text" 
                            id="title" 
                            name="title" 
                            value="<?= e($_POST['title'] ?? $question['title']) ?>" 
                            required 
                            minlength="10" 
                            maxlength="200"
                        >
                        <small class="form-hint">Summarize your query clearly (e.g. "How does B+ tree rebalancing work in DBMS?").</small>
                    </div>

                    <div class="form-group">
                        <label for="category_id">Subject Category <span style="color:var(--error);">*</span></label>
                        <select id="category_id" name="category_id" required>
                            <option value="">-- Choose Subject --</option>
                            <?php foreach ($categories as $cat): ?>
                                <?php $selected = ($cat['id'] == ($_POST['category_id'] ?? $question['category_id'])) ? 'selected' : ''; ?>
                                <option value="<?= (int) $cat['id'] ?>" <?= $selected ?>>
                                    <?= e($cat['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="body">Question Body &amp; Code Details <span style="color:var(--error);">*</span></label>
                        <textarea 
                            id="body" 
                            name="body" 
                            rows="8" 
                            required 
                            minlength="20"
                        ><?= e($_POST['body'] ?? $question['body']) ?></textarea>
                        <small class="form-hint">Include what you tried, compiler errors, or lecture context.</small>
                    </div>

                    <div class="form-group">
                        <label for="tags">Tags (Comma-separated)</label>
                        <input 
                            type="text" 
                            id="tags" 
                            name="tags" 
                            value="<?= e($_POST['tags'] ?? $question['tags'] ?? '') ?>" 
                            placeholder="e.g. b-tree, index, storage, sql"
                            maxlength="255"
                        >
                        <small class="form-hint">Separate keywords with commas for better search discoverability.</small>
                    </div>

                    <div style="display:flex;gap:12px;margin-top:24px;">
                        <button type="submit" class="button primary">Save Changes</button>
                        <a href="<?= e(path_to('student/my-questions.php')) ?>" class="button secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </main>

        <!-- 3. RIGHT SIDEBAR -->
        <?php require __DIR__ . '/../includes/right-sidebar.php'; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
