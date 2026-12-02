<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_student();
$currentUser = current_user();
$pdo = db();

$bookmarks = [];
try {
    $stmt = $pdo->prepare(
        'SELECT 
            q.id, q.author_id, q.title, q.body, q.views, q.created_at, b.created_at as bookmarked_at,
            c.name as category_name, c.slug as category_slug,
            u.full_name as author_name, u.avatar as author_avatar, u.role as author_role,
            s.course, s.semester,
            (SELECT COUNT(*) FROM answers a WHERE a.question_id = q.id AND a.is_hidden = 0) as answer_count,
            (SELECT COALESCE(SUM(v.value), 0) FROM votes v WHERE v.question_id = q.id) as vote_score
         FROM bookmarks b
         JOIN questions q ON b.question_id = q.id
         JOIN categories c ON q.category_id = c.id
         JOIN users u ON q.author_id = u.id
         LEFT JOIN allowed_students s ON u.allowed_student_id = s.id
         WHERE b.user_id = :uid AND q.status != "hidden"
         ORDER BY b.created_at DESC'
    );
    $stmt->execute(['uid' => $currentUser['id']]);
    $bookmarks = $stmt->fetchAll();
} catch (Throwable $e) {
    flash_set('error', 'Error loading bookmarks: ' . $e->getMessage());
}

$activePage = 'bookmarks';
$title = 'Saved Bookmarks · Q2';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap app-container">
    <?= flash_render() ?>

    <div class="app-3col-grid">
        <!-- 1. LEFT SIDEBAR -->
        <?php require __DIR__ . '/../includes/sidebar.php'; ?>

        <!-- 2. CENTER CONTENT: BOOKMARKS -->
        <main id="main" class="feed-main">
            <div class="feed-header">
                <div>
                    <h1>Saved Bookmarks</h1>
                    <p style="margin:4px 0 0;font-size:13px;color:var(--text-muted);">
                        Quickly access useful questions, solutions, and exam preparation queries you saved.
                    </p>
                </div>
            </div>

            <div class="q-card-list">
                <?php if (empty($bookmarks)): ?>
                    <div class="empty-state">
                        <div class="empty-state-icon">
                            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m19 21-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                        </div>
                        <h3>No bookmarks saved yet</h3>
                        <p>Whenever you see a helpful question or solution in the feed, click the "Bookmark" button to save it here.</p>
                        <a href="<?= e(path_to('student/dashboard.php')) ?>" class="button secondary">
                            <span>Browse Campus Feed</span>
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($bookmarks as $q): ?>
                        <article class="q-card">
                            <div class="q-author-row">
                                <div class="q-author-meta">
                                    <?= render_avatar($q['author_avatar'] ?? null, $q['author_name'], 32) ?>
                                    <div class="q-author-info">
                                        <?php if (($q['author_role'] ?? '') === 'admin'): ?>
                                            <b><a href="<?= e(path_to('admin/profile.php?id=' . (int) $q['author_id'])) ?>"><?= e($q['author_name']) ?></a></b>
                                        <?php else: ?>
                                            <b><?= e($q['author_name']) ?></b>
                                        <?php endif; ?>
                                        <small><?= e($q['category_name']) ?> · Saved <?= time_ago($q['bookmarked_at']) ?></small>
                                    </div>
                                </div>

                                <button 
                                    type="button" 
                                    class="q-action-btn bookmark-btn active-bookmark"
                                    data-id="<?= (int) $q['id'] ?>"
                                    title="Remove from saved"
                                >
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m19 21-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                                    <span class="bm-text">Saved</span>
                                </button>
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
                                        <?= (int) $q['answer_count'] ?> Answers
                                    </span>
                                    <span class="divider">·</span>
                                    <span style="font-size:13px;color:var(--text-muted);">
                                        <?= (int) $q['vote_score'] ?> Votes
                                    </span>
                                </div>

                                <a href="<?= e(path_to('student/question.php?id=' . (int) $q['id'])) ?>" class="button secondary compact">
                                    <span>Read Discussion &rarr;</span>
                                </a>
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
