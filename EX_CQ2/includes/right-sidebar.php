<?php

declare(strict_types=1);

// Fetch top categories and trending questions for right widget sidebar
$topCategories = [];
$trendingQuestions = [];

try {
    $pdo = db();
    $catStmt = $pdo->query(
        'SELECT c.id, c.name, c.slug, COUNT(q.id) as question_count 
         FROM categories c 
         LEFT JOIN questions q ON c.id = q.category_id AND q.status != "hidden"
         GROUP BY c.id, c.name, c.slug 
         ORDER BY question_count DESC, c.name ASC 
         LIMIT 6'
    );
    $topCategories = $catStmt->fetchAll();

    $trendStmt = $pdo->query(
        'SELECT q.id, q.title, COUNT(a.id) as answer_count 
         FROM questions q 
         LEFT JOIN answers a ON q.id = a.question_id AND a.is_hidden = 0
         WHERE q.status != "hidden"
         GROUP BY q.id, q.title 
         ORDER BY q.views DESC, answer_count DESC 
         LIMIT 4'
    );
    $trendingQuestions = $trendStmt->fetchAll();
} catch (Throwable) {
    // Graceful fallback if database empty or initializing
}
?>
<aside class="app-sidebar-right" aria-label="Campus highlights and trending topics">
    <div class="community-box">
        <h4>Campus Academic Network</h4>
        <p>Q2 is restricted to verified students &amp; faculty of the <strong>School of Computer Science</strong> at <strong>Shreyarth University</strong>.</p>
    </div>

    <div class="widget-card">
        <div class="widget-title">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
            <span>Top Subjects</span>
        </div>
        <div class="category-pill-list">
            <?php foreach ($topCategories as $cat): ?>
                <a href="<?= e(path_to('student/dashboard.php?category=' . urlencode($cat['slug']))) ?>" class="category-pill">
                    <span><?= e($cat['name']) ?></span>
                    <span class="count"><?= (int) $cat['question_count'] ?></span>
                </a>
            <?php endforeach; ?>
            <?php if (empty($topCategories)): ?>
                <span style="font-size:12px;color:var(--text-muted);">Categories loading...</span>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($trendingQuestions)): ?>
    <div class="widget-card">
        <div class="widget-title">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
            <span>Trending Queries</span>
        </div>
        <div class="trending-list">
            <?php foreach ($trendingQuestions as $tq): ?>
                <div class="trending-item">
                    <a href="<?= e(path_to('student/question.php?id=' . (int) $tq['id'])) ?>">
                        <?= e(truncate($tq['title'], 65)) ?>
                    </a>
                    <div class="trending-meta">
                        <span><?= (int) $tq['answer_count'] ?> answers</span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="widget-card" style="background:#FAFBFD;">
        <div style="font-size:12px;color:var(--text-muted);line-height:1.5;">
            <strong style="color:var(--text-main);display:block;margin-bottom:4px;">Academic Honor Code</strong>
            Respect classmate questions. Avoid posting exam questions while in session. Cite references when answering.
        </div>
    </div>
</aside>
