<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_admin();
$pdo = db();

// Handle moderation actions
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $aid = (int) ($_POST['answer_id'] ?? 0);

    if ($aid > 0) {
        if ($action === 'toggle_visibility') {
            $isHidden = (int) ($_POST['is_hidden'] ?? 0);
            $newHidden = ($isHidden === 1) ? 0 : 1;
            $stmt = $pdo->prepare('UPDATE answers SET is_hidden = :h WHERE id = :id');
            $stmt->execute(['h' => $newHidden, 'id' => $aid]);
            flash_set('success', 'Answer status updated.');
        } elseif ($action === 'delete_answer') {
            $stmt = $pdo->prepare('DELETE FROM answers WHERE id = :id');
            $stmt->execute(['id' => $aid]);
            flash_set('success', 'Answer deleted permanently.');
        }
    }
    redirect('admin/answers.php');
}

$answers = [];
try {
    $stmt = $pdo->query(
        'SELECT 
            a.id, a.body, a.is_hidden, a.created_at,
            q.id as question_id, q.title as question_title,
            u.full_name as author_name,
            (SELECT COALESCE(SUM(v.value), 0) FROM votes v WHERE v.answer_id = a.id) as vote_score
         FROM answers a
         JOIN questions q ON a.question_id = q.id
         JOIN users u ON a.author_id = u.id
         ORDER BY a.created_at DESC
         LIMIT 100'
    );
    $answers = $stmt->fetchAll();
} catch (Throwable $e) {
    flash_set('error', 'Query error: ' . $e->getMessage());
}

$adminActive = 'answers';
$title = 'Manage Answers · Admin Q2';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap admin-container">
    <?= flash_render() ?>

    <div class="admin-grid">
        <!-- 1. ADMIN SIDEBAR -->
        <?php require __DIR__ . '/../includes/admin-sidebar.php'; ?>

        <!-- 2. MAIN CONTENT -->
        <main id="main" class="answers-moderation-main">
            <div style="margin-bottom:20px;">
                <h1 style="font-size:24px;font-weight:850;margin:0 0 4px;">Student Answers Moderation</h1>
                <p style="color:var(--text-muted);font-size:13px;margin:0;">
                    Review contributed answers, inspect peer explanations, or hide non-compliant submissions.
                </p>
            </div>

            <div class="table-card answers-table-card">
                <div class="table-header">
                    <h2>Answers Log (<?= count($answers) ?>)</h2>
                </div>
                <div class="table-responsive answers-table-scroll" role="region" aria-label="Answers log table; scroll horizontally on small screens" tabindex="0">
                    <table class="data-table answers-log-table">
                        <thead>
                            <tr>
                                <th class="answers-question-column">Question Title</th>
                                <th class="answers-content-column">Answer Content</th>
                                <th class="answers-contributor-column">Contributor</th>
                                <th class="answers-votes-column">Votes</th>
                                <th class="answers-status-column">Status</th>
                                <th class="answers-submitted-column">Submitted</th>
                                <th class="answers-actions-column">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($answers)): ?>
                                <tr><td colspan="7" style="text-align:center;padding:28px;color:var(--text-muted);">No answers submitted yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($answers as $a): ?>
                                    <tr>
                                        <td class="answers-question-column">
                                            <a href="<?= e(path_to('student/question.php?id=' . (int) $a['question_id'])) ?>" target="_blank" style="font-weight:700;">
                                                <?= e(truncate($a['question_title'], 40)) ?>
                                            </a>
                                        </td>
                                        <td class="answers-content-column"><?= e(truncate($a['body'], 70)) ?></td>
                                        <td class="answers-contributor-column"><?= e($a['author_name']) ?></td>
                                        <td class="answers-votes-column"><?= (int) $a['vote_score'] ?></td>
                                        <td class="answers-status-column">
                                            <span class="status-badge <?= (bool)$a['is_hidden'] ? 'hidden' : 'open' ?>">
                                                <?= (bool)$a['is_hidden'] ? 'HIDDEN' : 'VISIBLE' ?>
                                            </span>
                                        </td>
                                        <td class="answers-submitted-column"><?= time_ago($a['created_at']) ?></td>
                                        <td class="answers-actions-column">
                                            <div class="answers-actions">
                                                <form method="POST" action="" class="answers-action-form">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="toggle_visibility">
                                                    <input type="hidden" name="answer_id" value="<?= (int) $a['id'] ?>">
                                                    <input type="hidden" name="is_hidden" value="<?= (int) $a['is_hidden'] ?>">
                                                    <button type="submit" class="button secondary compact answers-action-button">
                                                        <?= (bool)$a['is_hidden'] ? 'Unhide' : 'Hide' ?>
                                                    </button>
                                                </form>

                                                <form method="POST" action="" class="answers-action-form" onsubmit="return confirm('Permanently delete this answer?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="delete_answer">
                                                    <input type="hidden" name="answer_id" value="<?= (int) $a['id'] ?>">
                                                    <button type="submit" class="button danger compact answers-action-button">
                                                        Delete
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
