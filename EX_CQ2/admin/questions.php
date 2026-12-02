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
    $qid = (int) ($_POST['question_id'] ?? 0);

    if ($qid > 0) {
        if ($action === 'toggle_visibility') {
            $currentStatus = $_POST['current_status'] ?? 'open';
            $newStatus = ($currentStatus === 'hidden') ? 'open' : 'hidden';
            $stmt = $pdo->prepare('UPDATE questions SET status = :st WHERE id = :id');
            $stmt->execute(['st' => $newStatus, 'id' => $qid]);
            flash_set('success', 'Question status changed to ' . strtoupper($newStatus));
        } elseif ($action === 'delete_question') {
            $stmt = $pdo->prepare('DELETE FROM questions WHERE id = :id');
            $stmt->execute(['id' => $qid]);
            flash_set('success', 'Question #' . $qid . ' deleted permanently.');
        }
    }
    redirect('admin/questions.php');
}

// Search and Filter
$search = trim((string) ($_GET['search'] ?? ''));
$status = trim((string) ($_GET['status'] ?? 'all'));
$catId = (int) ($_GET['category_id'] ?? 0);

$where = ['1=1'];
$params = [];

if ($search !== '') {
    $where[] = '(q.title LIKE :s1 OR u.full_name LIKE :s2)';
    $params['s1'] = '%' . $search . '%';
    $params['s2'] = '%' . $search . '%';
}

if ($status !== 'all' && in_array($status, ['open', 'closed', 'hidden'], true)) {
    $where[] = 'q.status = :status';
    $params['status'] = $status;
}

if ($catId > 0) {
    $where[] = 'q.category_id = :cat';
    $params['cat'] = $catId;
}

$whereSql = implode(' AND ', $where);

$questions = [];
$categories = [];

try {
    $categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();

    $stmt = $pdo->prepare(
        "SELECT 
            q.id, q.title, q.status, q.views, q.created_at,
            c.name as category_name,
            u.full_name as author_name,
            (SELECT COUNT(*) FROM answers a WHERE a.question_id = q.id) as answer_count,
            (SELECT COALESCE(SUM(v.value), 0) FROM votes v WHERE v.question_id = q.id) as vote_score
         FROM questions q
         JOIN categories c ON q.category_id = c.id
         JOIN users u ON q.author_id = u.id
         WHERE {$whereSql}
         ORDER BY q.created_at DESC
         LIMIT 100"
    );
    $stmt->execute($params);
    $questions = $stmt->fetchAll();
} catch (Throwable $e) {
    flash_set('error', 'Query failed: ' . $e->getMessage());
}

$adminActive = 'questions';
$title = 'Manage Questions · Admin Q2';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap admin-container">
    <?= flash_render() ?>

    <div class="admin-grid">
        <!-- 1. ADMIN SIDEBAR -->
        <?php require __DIR__ . '/../includes/admin-sidebar.php'; ?>

        <!-- 2. MAIN CONTENT -->
        <main id="main">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:12px;">
                <div>
                    <h1 style="font-size:24px;font-weight:850;margin:0 0 4px;">Academic Queries Moderation</h1>
                    <p style="color:var(--text-muted);font-size:13px;margin:0;">
                        Monitor, inspect, hide or remove questions across all academic subjects.
                    </p>
                </div>
            </div>

            <!-- Filter Controls -->
            <div class="form-card" style="padding:14px;margin-bottom:18px;">
                <form method="GET" action="" style="display:flex;gap:12px;flex-wrap:wrap;">
                    <input 
                        type="search" 
                        name="search" 
                        placeholder="Search question title or student author..." 
                        value="<?= e($search) ?>" 
                        style="flex:1;min-width:240px;height:38px;padding:6px 12px;"
                    >
                    <select name="status" style="width:140px;height:38px;padding:6px 10px;">
                        <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
                        <option value="open" <?= $status === 'open' ? 'selected' : '' ?>>Open</option>
                        <option value="closed" <?= $status === 'closed' ? 'selected' : '' ?>>Closed</option>
                        <option value="hidden" <?= $status === 'hidden' ? 'selected' : '' ?>>Hidden</option>
                    </select>

                    <select name="category_id" style="width:180px;height:38px;padding:6px 10px;">
                        <option value="0">All Subjects</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= $catId === (int) $cat['id'] ? 'selected' : '' ?>>
                                <?= e($cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button type="submit" class="button primary compact">Filter</button>
                    <?php if ($search !== '' || $status !== 'all' || $catId > 0): ?>
                        <a href="questions.php" class="button secondary compact">Reset</a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Questions Table -->
            <div class="table-card">
                <div class="table-header">
                    <h2>Questions List (<?= count($questions) ?>)</h2>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Subject</th>
                                <th>Title</th>
                                <th>Author</th>
                                <th>Answers</th>
                                <th>Votes</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($questions)): ?>
                                <tr><td colspan="7" style="text-align:center;padding:28px;color:var(--text-muted);">No questions match the current filter.</td></tr>
                            <?php else: ?>
                                <?php foreach ($questions as $q): ?>
                                    <tr>
                                        <td><span class="tag-label"><?= e($q['category_name']) ?></span></td>
                                        <td>
                                            <a href="<?= e(path_to('student/question.php?id=' . (int) $q['id'])) ?>" target="_blank" style="font-weight:700;color:var(--text-main);">
                                                <?= e(truncate($q['title'], 55)) ?>
                                            </a>
                                        </td>
                                        <td><?= e($q['author_name']) ?></td>
                                        <td><?= (int) $q['answer_count'] ?></td>
                                        <td><?= (int) $q['vote_score'] ?></td>
                                        <td>
                                            <span class="status-badge <?= e($q['status']) ?>">
                                                <?= strtoupper(e($q['status'])) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div style="display:flex;gap:6px;">
                                                <form method="POST" action="" style="display:inline;">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="toggle_visibility">
                                                    <input type="hidden" name="question_id" value="<?= (int) $q['id'] ?>">
                                                    <input type="hidden" name="current_status" value="<?= e($q['status']) ?>">
                                                    <button type="submit" class="button secondary compact" style="font-size:11px;padding:4px 8px;">
                                                        <?= $q['status'] === 'hidden' ? 'Unhide' : 'Hide' ?>
                                                    </button>
                                                </form>

                                                <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Permanently delete this question and all its answers?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="delete_question">
                                                    <input type="hidden" name="question_id" value="<?= (int) $q['id'] ?>">
                                                    <button type="submit" class="button danger compact" style="font-size:11px;padding:4px 8px;">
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
