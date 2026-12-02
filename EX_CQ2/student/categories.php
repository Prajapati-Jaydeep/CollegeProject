<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_student();
$currentUser = current_user();

$categories = [];
try {
    $pdo = db();
    $stmt = $pdo->query(
        'SELECT 
            c.id, c.name, c.slug, c.description,
            COUNT(q.id) as question_count
         FROM categories c
         LEFT JOIN questions q ON c.id = q.category_id AND q.status != "hidden"
         GROUP BY c.id, c.name, c.slug, c.description
         ORDER BY question_count DESC, c.name ASC'
    );
    $categories = $stmt->fetchAll();
} catch (Throwable $e) {
    flash_set('error', 'Error loading categories: ' . $e->getMessage());
}

$activePage = 'categories';
$title = 'Academic Subjects · Q2';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap app-container">
    <?= flash_render() ?>

    <div class="app-3col-grid">
        <!-- 1. LEFT SIDEBAR -->
        <?php require __DIR__ . '/../includes/sidebar.php'; ?>

        <!-- 2. CENTER CONTENT: SUBJECT CATEGORIES -->
        <main id="main" class="feed-main">
            <div class="feed-header">
                <div>
                    <h1>Academic Subjects &amp; Disciplines</h1>
                    <p style="margin:4px 0 0;font-size:13px;color:var(--text-muted);">
                        Explore coursework topics, programming languages, and engineering concepts across the School of Computer Science curriculum.
                    </p>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(260px, 1fr));gap:16px;">
                <?php foreach ($categories as $cat): ?>
                    <article class="widget-card" style="display:flex;flex-direction:column;justify-content:space-between;transition:var(--transition);border-radius:var(--radius-lg);">
                        <div>
                            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
                                <h2 style="font-size:16px;font-weight:750;margin:0;">
                                    <a href="<?= e(path_to('student/dashboard.php?category=' . urlencode($cat['slug']))) ?>" style="color:var(--text-main);">
                                        <?= e($cat['name']) ?>
                                    </a>
                                </h2>
                                <span class="tag-label" style="background:var(--primary-light);color:var(--primary);border-color:var(--primary-border);">
                                    <?= (int) $cat['question_count'] ?> <?= ((int)$cat['question_count'] === 1) ? 'Query' : 'Queries' ?>
                                </span>
                            </div>
                            <p style="font-size:13px;color:var(--text-muted);line-height:1.5;margin-bottom:16px;">
                                <?= e($cat['description'] ?: 'Computer Science departmental course topic.') ?>
                            </p>
                        </div>

                        <div style="display:flex;gap:8px;border-top:1px solid var(--border-light);padding-top:12px;">
                            <a href="<?= e(path_to('student/dashboard.php?category=' . urlencode($cat['slug']))) ?>" class="button secondary compact" style="flex:1;">
                                <span>Browse Feed</span>
                            </a>
                            <a href="<?= e(path_to('student/ask-question.php?category_id=' . (int) $cat['id'])) ?>" class="button primary compact" title="Ask question in this subject">
                                <span>+ Ask</span>
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </main>

        <!-- 3. RIGHT SIDEBAR -->
        <?php require __DIR__ . '/../includes/right-sidebar.php'; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
