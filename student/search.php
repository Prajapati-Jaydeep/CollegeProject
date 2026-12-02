<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_student();
$currentUser = current_user();

$query = trim((string) ($_GET['q'] ?? ''));
$categoryId = (int) ($_GET['category_id'] ?? 0);

$results = [];
$categories = [];

try {
    $pdo = db();
    $categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();

    if ($query !== '') {
        $where = ['q.status != "hidden"'];
        $params = [
            'q1'   => '%' . $query . '%',
            'q2'   => '%' . $query . '%',
            'q3'   => '%' . $query . '%',
            'uid'  => $currentUser['id'],
            'uid2' => $currentUser['id']
        ];

        $where[] = '(q.title LIKE :q1 OR q.body LIKE :q2 OR q.tags LIKE :q3)';

        if ($categoryId > 0) {
            $where[] = 'q.category_id = :cat_id';
            $params['cat_id'] = $categoryId;
        }

        $whereSql = implode(' AND ', $where);

        $sql = "SELECT 
                    q.id, q.title, q.body, q.tags, q.views, q.created_at,
                    c.name as category_name, c.slug as category_slug,
                    u.id as author_id, u.full_name as author_name, u.avatar as author_avatar, u.role as author_role,
                    s.course, s.semester,
                    (SELECT COUNT(*) FROM answers a WHERE a.question_id = q.id AND a.is_hidden = 0) as answer_count,
                    (SELECT COALESCE(SUM(v.value), 0) FROM votes v WHERE v.question_id = q.id) as vote_score,
                    (SELECT COUNT(*) FROM bookmarks b WHERE b.question_id = q.id AND b.user_id = :uid) as is_bookmarked,
                    (SELECT v.value FROM votes v WHERE v.question_id = q.id AND v.user_id = :uid2 LIMIT 1) as user_vote
                FROM questions q
                JOIN categories c ON q.category_id = c.id
                JOIN users u ON q.author_id = u.id
                LEFT JOIN allowed_students s ON u.allowed_student_id = s.id
                WHERE {$whereSql}
                ORDER BY q.created_at DESC
                LIMIT 50";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll();
    }
} catch (Throwable $e) {
    flash_set('error', 'Search query failed: ' . $e->getMessage());
}

$activePage = 'discover';
$title = ($query !== '' ? ('Search: ' . $query) : 'Search Academic Queries') . ' · Q2';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap app-container">
    <?= flash_render() ?>

    <div class="app-3col-grid">
        <!-- 1. LEFT SIDEBAR -->
        <?php require __DIR__ . '/../includes/sidebar.php'; ?>

        <!-- 2. CENTER CONTENT: SEARCH -->
        <main id="main" class="feed-main">
            <div class="form-card search-form-card" style="margin-bottom:20px;padding:20px;">
                <form method="GET" action="" class="search-form">
                    <div class="search-query">
                        <svg class="search-input-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="7"></circle>
                            <path d="m20 20-4-4"></path>
                        </svg>
                        <input
                            type="search"
                            name="q"
                            aria-label="Search keywords, concepts, or code"
                            placeholder="Type keywords, concepts, or code queries..."
                            value="<?= e($query) ?>"
                            required
                            autofocus
                        >
                    </div>

                    <div class="search-subject">
                        <select name="category_id" aria-label="Filter by subject">
                            <option value="0">All Subjects</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['id'] ?>" <?= $categoryId === (int) $cat['id'] ? 'selected' : '' ?>>
                                    <?= e($cat['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" class="button primary search-submit">Search</button>
                </form>
            </div>

            <?php if ($query !== ''): ?>
                <div class="feed-header">
                    <div>
                        <h2 style="font-size:17px;font-weight:750;margin:0;">
                            Results for &ldquo;<?= e($query) ?>&rdquo; 
                            <span style="font-weight:normal;color:var(--text-muted);font-size:14px;">(<?= count($results) ?> <?= count($results) === 1 ? 'match' : 'matches' ?>)</span>
                        </h2>
                    </div>
                </div>

                <div class="q-card-list">
                    <?php if (empty($results)): ?>
                        <div class="empty-state">
                            <div class="empty-state-icon">
                                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                            </div>
                            <h3>No questions matched your search</h3>
                            <p>Try different keywords, check for spelling typos, or remove subject filters.</p>
                            <a href="<?= e(path_to('student/ask-question.php?title=' . urlencode($query))) ?>" class="button primary">
                                <span>+ Ask this Question</span>
                            </a>
                        </div>
                    <?php else: ?>
                        <?php foreach ($results as $q): ?>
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
                                            <small><?= e($q['category_name']) ?> · <?= time_ago($q['created_at']) ?></small>
                                        </div>
                                    </div>
                                    <span class="q-category-tag"><?= e($q['category_name']) ?></span>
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
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-state-icon">
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    </div>
                    <h3>Search Q2 Database</h3>
                    <p>Enter any topic (e.g. "binary search", "normalization", "threads", "foreign key") to discover discussions and solutions.</p>
                </div>
            <?php endif; ?>
        </main>

        <!-- 3. RIGHT SIDEBAR -->
        <?php require __DIR__ . '/../includes/right-sidebar.php'; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
