<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/result_helpers.php';

require_student();
$currentUser = current_user();

$categorySlug = trim((string) ($_GET['category'] ?? ''));
$sort = trim((string) ($_GET['sort'] ?? 'latest'));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$categoryInfo = null;
$questions = [];
$resultAnnouncements = [];
$totalQuestions = 0;
$dbError = null;

try {
    $pdo = db();
    if (is_student() && !empty($currentUser['allowed_student_id'])) {
        $resultAnnouncements = result_student_announcements($pdo, (int) $currentUser['allowed_student_id'], 5);
    }

    // Base WHERE conditions
    $where = ['q.status != "hidden"'];
    $params = [
        'current_user_id'  => $currentUser['id'],
        'current_user_id2' => $currentUser['id'],
    ];

    if ($categorySlug !== '') {
        $catStmt = $pdo->prepare('SELECT id, name, slug, description FROM categories WHERE slug = :slug LIMIT 1');
        $catStmt->execute(['slug' => $categorySlug]);
        $categoryInfo = $catStmt->fetch();
        if ($categoryInfo) {
            $where[] = 'q.category_id = :cat_id';
            $params['cat_id'] = $categoryInfo['id'];
        }
    }

    if ($sort === 'unanswered') {
        $where[] = '(SELECT COUNT(*) FROM answers a WHERE a.question_id = q.id AND a.is_hidden = 0) = 0';
    }

    $whereSql = implode(' AND ', $where);

    // Count total questions for pagination
    // Remove the extra parameters for count query
    $countParams = [];
    if (isset($params['cat_id'])) {
        $countParams['cat_id'] = $params['cat_id'];
    }
    $countSql = "SELECT COUNT(*) FROM questions q WHERE {$whereSql}";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($countParams);
    $totalQuestions = (int) $countStmt->fetchColumn();

    // Sorting
    $orderSql = match($sort) {
        'popular' => 'vote_score DESC, answer_count DESC, q.created_at DESC',
        'unanswered' => 'q.created_at DESC',
        default => 'q.created_at DESC'
    };

    $sql = "SELECT 
                q.id, q.title, q.body, q.tags, q.views, q.status, q.created_at,
                c.name as category_name, c.slug as category_slug,
                u.id as author_id, u.full_name as author_name, u.avatar as author_avatar, u.role as author_role,
                s.course, s.semester,
                (SELECT COUNT(*) FROM answers a WHERE a.question_id = q.id AND a.is_hidden = 0) as answer_count,
                (SELECT COALESCE(SUM(v.value), 0) FROM votes v WHERE v.question_id = q.id) as vote_score,
                (SELECT v.value FROM votes v WHERE v.question_id = q.id AND v.user_id = :current_user_id LIMIT 1) as user_vote,
                (SELECT COUNT(*) FROM bookmarks b WHERE b.question_id = q.id AND b.user_id = :current_user_id2) as is_bookmarked
            FROM questions q
            JOIN categories c ON q.category_id = c.id
            JOIN users u ON q.author_id = u.id
            LEFT JOIN allowed_students s ON u.allowed_student_id = s.id
            WHERE {$whereSql}
            ORDER BY {$orderSql}
            LIMIT {$perPage} OFFSET {$offset}";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $questions = $stmt->fetchAll();

} catch (PDOException $e) {
    error_log('Feed load error: ' . $e->getMessage());
    $dbError = 'Database error: please make sure MySQL is running in XAMPP.';
} catch (RuntimeException $e) {
    $dbError = $e->getMessage();
}

$totalPages = max(1, (int) ceil($totalQuestions / $perPage));
$activePage = 'home';
$title = $categoryInfo ? ($categoryInfo['name'] . ' · Subject Feed') : 'Student Feed';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap app-container">
    <?= flash_render() ?>

    <?php if ($dbError): ?>
        <div class="alert-banner alert-error" role="alert">
            <span class="alert-icon">✕</span>
            <span class="alert-text"><?= e($dbError) ?></span>
        </div>
    <?php endif; ?>

    <div class="app-3col-grid">
        <!-- 1. LEFT SIDEBAR -->
        <?php require __DIR__ . '/../includes/sidebar.php'; ?>

        <!-- 2. CENTER FEED CONTENT -->
        <main id="main" class="feed-main">
            <div class="feed-header">
                <div>
                    <h1><?= $categoryInfo ? e($categoryInfo['name']) : 'Campus Academic Feed' ?></h1>
                    <?php if ($categoryInfo && !empty($categoryInfo['description'])): ?>
                        <p style="margin:4px 0 0;font-size:13px;color:var(--text-muted);"><?= e($categoryInfo['description']) ?></p>
                    <?php endif; ?>
                </div>

                <!-- Sorting tabs -->
                <div class="feed-tabs">
                    <?php
                        $catParam = $categorySlug ? ('&category=' . urlencode($categorySlug)) : '';
                    ?>
                    <a href="?sort=latest<?= $catParam ?>" class="feed-tab <?= $sort === 'latest' ? 'active' : '' ?>">Latest</a>
                    <a href="?sort=popular<?= $catParam ?>" class="feed-tab <?= $sort === 'popular' ? 'active' : '' ?>">Top Voted</a>
                    <a href="?sort=unanswered<?= $catParam ?>" class="feed-tab <?= $sort === 'unanswered' ? 'active' : '' ?>">Unanswered</a>
                </div>
            </div>

            <section class="table-card campus-announcements" aria-labelledby="campus-announcements-title">
                <div class="table-header">
                    <h2 id="campus-announcements-title">Important University Announcements</h2>
                    <a href="<?= e(path_to('student/results.php')) ?>">Academic results &rarr;</a>
                </div>
                <?php if ($resultAnnouncements): ?>
                    <div class="campus-announcement-list">
                        <?php foreach ($resultAnnouncements as $announcement):
                            $annExamType = result_normalize_exam_type((string) ($announcement['examination_type'] ?? ''));
                            $annLink = 'student/results.php';
                            if (!empty($announcement['semester'])) {
                                $annLink .= '?semester=' . (int) $announcement['semester'];
                                if ($annExamType !== '') {
                                    $annLink .= '&exam_type=' . urlencode($annExamType);
                                }
                            }
                        ?>
                            <article class="campus-announcement">
                                <div class="campus-announcement-heading">
                                    <div>
                                        <strong><?= e($announcement['title'] ?: ($announcement['examination_name'] ?: 'Campus announcement')) ?></strong>
                                        <?php if ($annExamType !== ''): ?>
                                            <?= result_status_badge($annExamType) ?>
                                        <?php endif; ?>
                                        <?php if ($announcement['semester'] !== null): ?>
                                            <span>Semester <?= (int) $announcement['semester'] ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <time datetime="<?= e(date('c', strtotime($announcement['created_at']))) ?>"><?= e(date('M j, Y', strtotime($announcement['created_at']))) ?></time>
                                </div>
                                <p><?= nl2br(e($announcement['announcement_message'])) ?></p>
                                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
                                    <?php if (!empty($announcement['expected_date'])): ?>
                                        <small>Expected Date: <strong><?= e(date('M j, Y', strtotime($announcement['expected_date']))) ?></strong><?= !empty($announcement['expected_time']) ? ' at ' . e(date('g:i A', strtotime($announcement['expected_time']))) : '' ?></small>
                                    <?php else: ?>
                                        <small><?= e(str_replace('_', ' ', (string) ($announcement['announcement_type'] ?? 'NOTICE'))) ?></small>
                                    <?php endif; ?>
                                    <a class="button secondary compact" href="<?= e(path_to($annLink)) ?>">View Details &rarr;</a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="campus-announcements-empty">There are no current announcements for your course and semester.</p>
                <?php endif; ?>
            </section>

            <!-- Question Cards List -->
            <div class="q-card-list">
                <?php if (empty($questions)): ?>
                    <div class="empty-state">
                        <div class="empty-state-icon">
                            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                        </div>
                        <h3>No questions found in this feed</h3>
                        <p>Be the first classmate to post a query in this section and get help from your college community.</p>
                        <a href="<?= e(path_to('student/ask-question.php' . ($categoryInfo ? ('?category_id=' . $categoryInfo['id']) : ''))) ?>" class="button primary">
                            <span>+ Ask a Question</span>
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($questions as $q): ?>
                        <article class="q-card">
                            <div class="q-author-row">
                                <div class="q-author-meta">
                                    <?= render_avatar($q['author_avatar'] ?? null, $q['author_name'], 36) ?>
                                    <div class="q-author-info">
                                        <?php if (($q['author_role'] ?? '') === 'admin'): ?>
                                            <b><a href="<?= e(path_to('admin/profile.php?id=' . (int) $q['author_id'])) ?>"><?= e($q['author_name']) ?></a></b>
                                        <?php else: ?>
                                            <b><?= e($q['author_name']) ?></b>
                                        <?php endif; ?>
                                        <small>
                                            <?= e($q['course'] ?: 'Computer Science') ?>
                                            <?= $q['semester'] ? ('· Sem ' . (int)$q['semester']) : '' ?>
                                            · <?= time_ago($q['created_at']) ?>
                                        </small>
                                    </div>
                                </div>
                                <a href="?category=<?= urlencode($q['category_slug']) ?>" class="q-category-tag">
                                    <?= e($q['category_name']) ?>
                                </a>
                            </div>

                            <h2 class="q-title">
                                <a href="<?= e(path_to('student/question.php?id=' . (int) $q['id'])) ?>">
                                    <?= e($q['title']) ?>
                                </a>
                            </h2>

                            <p class="q-snippet">
                                <?= e(truncate($q['body'], 190)) ?>
                            </p>

                            <?php if (!empty($q['tags'])): ?>
                                <div class="q-tags">
                                    <?php foreach (explode(',', $q['tags']) as $tag): ?>
                                        <?php $trimmed = trim($tag); if ($trimmed !== ''): ?>
                                            <span class="tag-label">#<?= e($trimmed) ?></span>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="q-footer">
                                <div class="q-actions-left">
                                    <!-- Voting widget -->
                                    <div class="vote-pill">
                                        <button 
                                            type="button" 
                                            class="vote-btn <?= ((int)$q['user_vote'] === 1) ? 'active-up' : '' ?>" 
                                            data-type="question" 
                                            data-id="<?= (int) $q['id'] ?>" 
                                            data-val="1"
                                            aria-label="Upvote question"
                                            aria-pressed="<?= ((int)$q['user_vote'] === 1) ? 'true' : 'false' ?>"
                                            title="Upvote"
                                        >
                                            ▲
                                        </button>
                                        <span class="vote-score"><?= (int) $q['vote_score'] ?></span>
                                        <button 
                                            type="button" 
                                            class="vote-btn <?= ((int)$q['user_vote'] === -1) ? 'active-down' : '' ?>"
                                            data-type="question" 
                                            data-id="<?= (int) $q['id'] ?>" 
                                            data-val="-1"
                                            aria-label="Downvote question"
                                            aria-pressed="<?= ((int)$q['user_vote'] === -1) ? 'true' : 'false' ?>"
                                            title="Downvote"
                                        >
                                            ▼
                                        </button>
                                    </div>

                                    <!-- Answers count badge -->
                                    <a href="<?= e(path_to('student/question.php?id=' . (int) $q['id'])) ?>" class="q-action-btn">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                                        <span><?= (int) $q['answer_count'] ?> <?= ((int)$q['answer_count'] === 1) ? 'Answer' : 'Answers' ?></span>
                                    </a>

                                    <!-- Bookmark button -->
                                    <button 
                                        type="button" 
                                        class="q-action-btn bookmark-btn <?= ((int)$q['is_bookmarked'] > 0) ? 'active-bookmark' : '' ?>"
                                        data-id="<?= (int) $q['id'] ?>"
                                        title="Bookmark question"
                                    >
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m19 21-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                                        <span class="bm-text"><?= ((int)$q['is_bookmarked'] > 0) ? 'Saved' : 'Bookmark' ?></span>
                                    </button>
                                </div>

                                <a href="<?= e(path_to('student/question.php?id=' . (int) $q['id'])) ?>" class="button secondary compact">
                                    <span>Read Discussion &rarr;</span>
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <div style="display:flex;justify-content:center;gap:8px;margin-top:24px;">
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <a 
                            href="?page=<?= $p ?>&sort=<?= urlencode($sort) ?><?= $categorySlug ? ('&category=' . urlencode($categorySlug)) : '' ?>" 
                            class="button <?= $p === $page ? 'primary' : 'secondary' ?> compact"
                        >
                            <?= $p ?>
                        </a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        </main>

        <!-- 3. RIGHT SIDEBAR -->
        <?php require __DIR__ . '/../includes/right-sidebar.php'; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
