<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_student();
$currentUser = current_user();

$errorMessage = '';
$titleInput = '';
$bodyInput = '';
$description = '';
$categoryIdInput = (int) ($_GET['category_id'] ?? 0);
$tagsInput = '';
$categories = [];

try {
    $pdo = db();
    $categories = $pdo->query('SELECT id, name, description FROM categories ORDER BY name ASC')->fetchAll();
} catch (Throwable $e) {
    $errorMessage = 'Database is currently unavailable: ' . $e->getMessage();
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();

    $titleInput = trim((string) ($_POST['title'] ?? ''));
    $description = (string) ($_POST['body'] ?? '');
    $bodyInput = trim($description);
    $categoryIdInput = (int) ($_POST['category_id'] ?? 0);
    $tagsInput = trim((string) ($_POST['tags'] ?? ''));

    // Validation
    if ($titleInput === '' || $bodyInput === '' || $categoryIdInput <= 0) {
        $errorMessage = 'Please complete all required fields (Title, Subject Category, and Detailed Query).';
    } elseif (mb_strlen($titleInput) < 10) {
        $errorMessage = 'Your question title is too brief. Please provide at least 10 characters describing the topic.';
    } elseif (mb_strlen($titleInput) > 200) {
        $errorMessage = 'Question title cannot exceed 200 characters.';
    } elseif (mb_strlen(trim($description)) < 20) {
        $errorMessage = 'Please provide more details in the description (at least 20 characters) so classmates can provide useful answers.';
    } else {
        try {
            $pdo = db();

            // Verify category exists
            $catCheck = $pdo->prepare('SELECT id FROM categories WHERE id = :id LIMIT 1');
            $catCheck->execute(['id' => $categoryIdInput]);
            if (!$catCheck->fetch()) {
                $errorMessage = 'Selected category does not exist. Please select a valid subject.';
            } else {
                // Sanitize tags
                $cleanTags = '';
                if ($tagsInput !== '') {
                    $rawTags = explode(',', $tagsInput);
                    $tagList = [];
                    foreach ($rawTags as $t) {
                        $t = trim(preg_replace('/[^a-zA-Z0-9_\-\s]/', '', $t));
                        if ($t !== '' && count($tagList) < 5) {
                            $tagList[] = strtolower($t);
                        }
                    }
                    $cleanTags = implode(',', $tagList);
                }

                $insertStmt = $pdo->prepare(
                    'INSERT INTO questions (author_id, category_id, title, body, tags, status)
                     VALUES (:author_id, :category_id, :title, :body, :tags, :status)'
                );
                $insertStmt->execute([
                    'author_id'   => $currentUser['id'],
                    'category_id' => $categoryIdInput,
                    'title'       => $titleInput,
                    'body'        => $bodyInput,
                    'tags'        => $cleanTags,
                    'status'      => 'open',
                ]);

                $newQuestionId = (int) $pdo->lastInsertId();
                flash_set('success', 'Your question has been published to the student feed!');
                redirect('student/question.php?id=' . $newQuestionId);
            }
        } catch (PDOException $e) {
            $errorInfo = $e->errorInfo ?? [];
            error_log(sprintf(
                'Ask question insert failed [SQLSTATE %s, driver code %s]: %s',
                $errorInfo[0] ?? (string) $e->getCode(),
                $errorInfo[1] ?? 'unknown',
                $e->getMessage()
            ));
            $errorMessage = 'Unable to save your question due to a database error.';
        }
    }
}

$activePage = 'ask';
$title = 'Ask a Question · Q2';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap app-container">
    <div class="app-3col-grid">
        <!-- 1. LEFT SIDEBAR -->
        <?php require __DIR__ . '/../includes/sidebar.php'; ?>

        <!-- 2. CENTER CONTENT: QUESTION EDITOR -->
        <main id="main" class="feed-main">
            <div class="form-card">
                <div style="border-bottom: 1px solid var(--border-light); padding-bottom: 16px; margin-bottom: 22px;">
                    <span class="auth-badge">ASK THE CAMPUS</span>
                    <h1 style="font-size:22px;font-weight:800;margin:6px 0;">Post an Academic Query</h1>
                    <p style="color:var(--text-muted);font-size:14px;margin-bottom:0;">
                        Submit questions related to your syllabus, coding assignments, lab work, or theoretical concepts.
                    </p>
                </div>

                <?= flash_render() ?>

                <?php if ($errorMessage !== ''): ?>
                    <div class="alert-banner alert-error" role="alert">
                        <span class="alert-icon">✕</span>
                        <span class="alert-text"><?= e($errorMessage) ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" novalidate>
                    <?= csrf_field() ?>

                    <div class="form-group">
                        <label for="title">Question Title <span style="color:var(--error);">*</span></label>
                        <input 
                            type="text" 
                            id="title" 
                            name="title" 
                            placeholder="e.g. How does Dijkstra's algorithm handle negative edge weights?" 
                            value="<?= e($titleInput) ?>" 
                            maxlength="200" 
                            required 
                            autofocus
                        >
                        <small class="form-hint">Write a specific, descriptive headline summarizing your academic query.</small>
                    </div>

                    <div class="form-group">
                        <label for="category_id">Subject / Category <span style="color:var(--error);">*</span></label>
                        <select id="category_id" name="category_id" required>
                            <option value="">-- Choose Relevant Subject --</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['id'] ?>" <?= $categoryIdInput === (int) $cat['id'] ? 'selected' : '' ?>>
                                    <?= e($cat['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="body">Detailed Explanation &amp; Code Snippets <span style="color:var(--error);">*</span></label>
                        <textarea 
                            id="body" 
                            name="body" 
                            rows="7" 
                            placeholder="Describe what you tried, what you expected, error messages, or code samples..."
                            required
                            aria-describedby="description-counter description-error"
                        ><?= e($description) ?></textarea>
                        <small id="description-counter" class="form-hint" aria-live="polite"><?= mb_strlen(trim($description)) ?> / 20 characters minimum</small>
                        <small id="description-error" class="form-hint" role="alert" hidden>Please provide more details in the description (at least 20 characters) so classmates can provide useful answers.</small>
                        <small class="form-hint">Markdown or plain text is accepted. Please avoid posting entire homework assignments without your own initial effort.</small>
                    </div>

                    <div class="form-group">
                        <label for="tags">Keywords / Tags <small style="color:var(--text-muted);font-weight:normal;">(Optional, comma-separated)</small></label>
                        <input 
                            type="text" 
                            id="tags" 
                            name="tags" 
                            placeholder="e.g. java, threading, deadlock" 
                            value="<?= e($tagsInput) ?>"
                        >
                    </div>

                    <div style="display:flex;gap:12px;margin-top:24px;">
                        <button type="submit" class="button primary" style="min-width:160px;">
                            <span>Publish Question</span>
                            <span aria-hidden="true">&rarr;</span>
                        </button>
                        <a href="<?= e(path_to('student/dashboard.php')) ?>" class="button secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </main>

        <!-- 3. RIGHT SIDEBAR -->
        <?php require __DIR__ . '/../includes/right-sidebar.php'; ?>
    </div>
</div>

<script>
    const descriptionField = document.getElementById('body');
    const descriptionCounter = document.getElementById('description-counter');
    const descriptionError = document.getElementById('description-error');
    const questionForm = descriptionField.form;

    function updateDescriptionCount() {
        const characterCount = Array.from(descriptionField.value.trim()).length;
        const minimumMet = characterCount >= 20;

        descriptionCounter.textContent = `${characterCount} / 20 characters minimum`;
        descriptionCounter.style.color = minimumMet ? 'var(--success)' : '';
        descriptionError.hidden = true;
        descriptionField.removeAttribute('aria-invalid');
    }

    descriptionField.addEventListener('input', updateDescriptionCount);
    questionForm.addEventListener('submit', (event) => {
        if (Array.from(descriptionField.value.trim()).length < 20) {
            event.preventDefault();
            descriptionError.hidden = false;
            descriptionField.setAttribute('aria-invalid', 'true');
            descriptionField.focus();
        }
    });

    updateDescriptionCount();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
