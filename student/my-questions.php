<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_student();
$currentUser = current_user();
$pdo = db();

// Handle status toggle or deletion
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action'])) {
    require_csrf();
    $action = $_POST['action'];
    $qid = (int) ($_POST['question_id'] ?? 0);

    if ($action === 'toggle_status') {
        $newStatus = ($_POST['status'] === 'closed') ? 'closed' : 'open';
        try {
            $upStmt = $pdo->prepare('UPDATE questions SET status = :st WHERE id = :qid AND author_id = :uid');
            $upStmt->execute(['st' => $newStatus, 'qid' => $qid, 'uid' => $currentUser['id']]);
            flash_set('success', 'Question status updated.');
        } catch (Throwable $e) {
            flash_set('error', 'Failed to update status: ' . $e->getMessage());
        }
    } elseif ($action === 'delete_question') {
        try {
            $delStmt = $pdo->prepare('DELETE FROM questions WHERE id = :qid AND author_id = :uid');
            $delStmt->execute(['qid' => $qid, 'uid' => $currentUser['id']]);
            flash_set('success', 'Question deleted successfully.');
        } catch (Throwable $e) {
            flash_set('error', 'Failed to delete question: ' . $e->getMessage());
        }
    }
    redirect('student/my-questions.php');
}

// Fetch questions
$questions = [];
try {
    $stmt = $pdo->prepare(
        'SELECT 
            q.id, q.title, q.body, q.status, q.views, q.created_at,
            c.name as category_name, c.slug as category_slug,
            (SELECT COUNT(*) FROM answers a WHERE a.question_id = q.id AND a.is_hidden = 0) as answer_count,
            (SELECT COALESCE(SUM(v.value), 0) FROM votes v WHERE v.question_id = q.id) as vote_score
         FROM questions q
         JOIN categories c ON q.category_id = c.id
         WHERE q.author_id = :uid AND q.status != "hidden"
         ORDER BY q.created_at DESC'
    );
    $stmt->execute(['uid' => $currentUser['id']]);
    $questions = $stmt->fetchAll();
} catch (Throwable $e) {
    flash_set('error', 'Error loading your questions: ' . $e->getMessage());
}

$activePage = 'my-questions';
$title = 'My Questions · Q2';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap app-container">
    <?= flash_render() ?>

    <div class="app-3col-grid">
        <!-- 1. LEFT SIDEBAR -->
        <?php require __DIR__ . '/../includes/sidebar.php'; ?>

        <!-- 2. CENTER CONTENT: MY QUESTIONS -->
        <main id="main" class="feed-main">
            <div class="feed-header">
                <div>
                    <h1>My Questions</h1>
                    <p style="margin:4px 0 0;font-size:13px;color:var(--text-muted);">
                        Review answers, manage discussion statuses, or revisit your posted queries.
                    </p>
                </div>
                <a href="<?= e(path_to('student/ask-question.php')) ?>" class="button primary compact">
                    <span>+ Ask New</span>
                </a>
            </div>

            <div class="q-card-list">
                <?php if (empty($questions)): ?>
                    <div class="empty-state">
                        <div class="empty-state-icon">
                            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        </div>
                        <h3>You haven't posted any questions yet</h3>
                        <p>Have an academic query or stuck on code? Ask your classmates and seniors on Q2!</p>
                        <a href="<?= e(path_to('student/ask-question.php')) ?>" class="button primary">
                            <span>+ Ask Your First Question</span>
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($questions as $q): ?>
                        <article class="q-card">
                            <div class="q-author-row">
                                <span class="q-category-tag"><?= e($q['category_name']) ?></span>
                                <div style="display:flex;align-items:center;gap:8px;">
                                    <span class="status-badge <?= $q['status'] === 'open' ? 'open' : 'closed' ?>">
                                        <?= strtoupper(e($q['status'])) ?>
                                    </span>
                                    <small style="color:var(--text-muted);font-size:12px;"><?= time_ago($q['created_at']) ?></small>
                                </div>
                            </div>

                            <h2 class="q-title">
                                <a href="<?= e(path_to('student/question.php?id=' . (int) $q['id'])) ?>">
                                    <?= e($q['title']) ?>
                                </a>
                            </h2>

                            <p class="q-snippet"><?= e(truncate($q['body'], 180)) ?></p>

                            <div class="q-footer">
                                <div class="q-actions-left">
                                    <span style="font-size:13px;font-weight:700;color:var(--primary);">
                                        <?= (int) $q['answer_count'] ?> <?= ((int)$q['answer_count'] === 1) ? 'Answer' : 'Answers' ?>
                                    </span>
                                    <span class="divider">·</span>
                                    <span style="font-size:13px;color:var(--text-muted);">
                                        <?= (int) $q['vote_score'] ?> Votes
                                    </span>
                                    <span class="divider">·</span>
                                    <span style="font-size:13px;color:var(--text-muted);">
                                        <?= (int) $q['views'] ?> Views
                                    </span>
                                </div>

                                <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                                    <a href="<?= e(path_to('student/edit-question.php?id=' . (int) $q['id'])) ?>" class="button secondary compact" style="font-size:12px;">
                                        Edit
                                    </a>

                                    <form method="POST" action="" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="question_id" value="<?= (int) $q['id'] ?>">
                                        <input type="hidden" name="status" value="<?= $q['status'] === 'open' ? 'closed' : 'open' ?>">
                                        <button type="submit" class="button secondary compact" style="font-size:12px;">
                                            <?= $q['status'] === 'open' ? 'Resolve' : 'Reopen' ?>
                                        </button>
                                    </form>

                                    <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Are you sure you want to permanently delete this question?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_question">
                                        <input type="hidden" name="question_id" value="<?= (int) $q['id'] ?>">
                                        <button type="submit" class="button secondary compact" style="color:var(--error);border-color:#FCA5A5;font-size:12px;">
                                            Delete
                                        </button>
                                    </form>

                                    <a href="<?= e(path_to('student/question.php?id=' . (int) $q['id'])) ?>" class="button primary compact" style="font-size:12px;">
                                        <span>View &rarr;</span>
                                    </a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </main>

        <!-- 3. RIGHT SIDEBAR -->
        <?php require __DIR__ . '/../includes/right-sidebar.php'; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
