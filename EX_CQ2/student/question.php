<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_student();
$currentUser = current_user();

$questionId = (int) ($_GET['id'] ?? 0);
if ($questionId <= 0) {
    flash_set('error', 'Invalid question specified.');
    redirect('student/dashboard.php');
}

$pdo = db();

// Handle New Answer Submission
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'post_answer') {
    require_csrf();
    $answerBody = trim((string) ($_POST['answer_body'] ?? ''));

    if ($answerBody === '') {
        flash_set('error', 'Answer text cannot be empty.');
    } elseif (mb_strlen($answerBody) < 10) {
        flash_set('error', 'Please provide a more informative explanation (at least 10 characters).');
    } else {
        try {
            $pdo->beginTransaction();

            $ansStmt = $pdo->prepare(
                'INSERT INTO answers (question_id, author_id, body) 
                 VALUES (:qid, :aid, :body)'
            );
            $ansStmt->execute([
                'qid'  => $questionId,
                'aid'  => $currentUser['id'],
                'body' => $answerBody
            ]);

            // Notify Question Author (if not replying to own question)
            $qAuthorStmt = $pdo->prepare('SELECT author_id, title FROM questions WHERE id = :qid LIMIT 1');
            $qAuthorStmt->execute(['qid' => $questionId]);
            $qData = $qAuthorStmt->fetch();

            if ($qData && (int)$qData['author_id'] !== $currentUser['id']) {
                $notifStmt = $pdo->prepare(
                    'INSERT INTO notifications (recipient_id, sender_id, question_id, message, type)
                     VALUES (:recip, :sender, :qid, :msg, "answer")'
                );
                $notifStmt->execute([
                    'recip'  => (int) $qData['author_id'],
                    'sender' => $currentUser['id'],
                    'qid'    => $questionId,
                    'msg'    => $currentUser['name'] . ' answered your question: "' . truncate($qData['title'], 50) . '"'
                ]);
            }

            $pdo->commit();
            flash_set('success', 'Your answer has been submitted.');
            redirect('student/question.php?id=' . $questionId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash_set('error', 'Failed to save answer: ' . $e->getMessage());
        }
    }
}

// Handle Comment Submission
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'post_comment') {
    require_csrf();
    $answerId = (int) ($_POST['answer_id'] ?? 0);
    $commentBody = trim((string) ($_POST['comment_body'] ?? ''));

    if ($answerId > 0 && $commentBody !== '') {
        try {
            $comStmt = $pdo->prepare(
                'INSERT INTO comments (answer_id, author_id, body) 
                 VALUES (:aid, :author, :body)'
            );
            $comStmt->execute([
                'aid'    => $answerId,
                'author' => $currentUser['id'],
                'body'   => $commentBody
            ]);

            flash_set('success', 'Comment added.');
            redirect('student/question.php?id=' . $questionId . '#answer-' . $answerId);
        } catch (Throwable $e) {
            flash_set('error', 'Failed to add comment: ' . $e->getMessage());
        }
    }
}

// Increment View Counter
try {
    $pdo->prepare('UPDATE questions SET views = views + 1 WHERE id = :id')->execute(['id' => $questionId]);
} catch (Throwable) {}

// Fetch Question Details
$stmt = $pdo->prepare(
    'SELECT 
        q.id, q.title, q.body, q.tags, q.views, q.status, q.created_at, q.author_id,
        c.name as category_name, c.slug as category_slug,
        u.full_name as author_name,
        s.course, s.semester,
        (SELECT COALESCE(SUM(v.value), 0) FROM votes v WHERE v.question_id = q.id) as vote_score,
        (SELECT v.value FROM votes v WHERE v.question_id = q.id AND v.user_id = :uid LIMIT 1) as user_vote,
        (SELECT COUNT(*) FROM bookmarks b WHERE b.question_id = q.id AND b.user_id = :uid2) as is_bookmarked
     FROM questions q
     JOIN categories c ON q.category_id = c.id
     JOIN users u ON q.author_id = u.id
     LEFT JOIN allowed_students s ON u.allowed_student_id = s.id
     WHERE q.id = :id AND q.status != "hidden"
     LIMIT 1'
);
$stmt->execute([
    'id'   => $questionId,
    'uid'  => $currentUser['id'],
    'uid2' => $currentUser['id']
]);
$question = $stmt->fetch();

if (!$question) {
    flash_set('error', 'The requested question was not found or is no longer available.');
    redirect('student/dashboard.php');
}

// Fetch Answers
$ansQuery = $pdo->prepare(
    'SELECT 
        a.id, a.body, a.created_at, a.author_id,
        u.full_name as author_name,
        s.course, s.semester,
        (SELECT COALESCE(SUM(v.value), 0) FROM votes v WHERE v.answer_id = a.id) as vote_score,
        (SELECT v.value FROM votes v WHERE v.answer_id = a.id AND v.user_id = :uid LIMIT 1) as user_vote
     FROM answers a
     JOIN users u ON a.author_id = u.id
     LEFT JOIN allowed_students s ON u.allowed_student_id = s.id
     WHERE a.question_id = :qid AND a.is_hidden = 0
     ORDER BY vote_score DESC, a.created_at ASC'
);
$ansQuery->execute(['qid' => $questionId, 'uid' => $currentUser['id']]);
$answers = $ansQuery->fetchAll();

// Fetch Comments for all answers
$commentsByAnswer = [];
if (!empty($answers)) {
    $answerIds = array_column($answers, 'id');
    $inClause = implode(',', array_map('intval', $answerIds));
    $comQuery = $pdo->query(
        "SELECT c.id, c.answer_id, c.body, c.created_at, u.full_name as author_name 
         FROM comments c 
         JOIN users u ON c.author_id = u.id 
         WHERE c.answer_id IN ({$inClause}) AND c.is_hidden = 0 
         ORDER BY c.created_at ASC"
    );
    while ($com = $comQuery->fetch()) {
        $commentsByAnswer[$com['answer_id']][] = $com;
    }
}

$title = $question['title'] . ' · Q2';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap app-container">
    <?= flash_render() ?>

    <div class="app-3col-grid">
        <!-- 1. LEFT SIDEBAR -->
        <?php require __DIR__ . '/../includes/sidebar.php'; ?>

        <!-- 2. CENTER CONTENT: QUESTION & ANSWERS -->
        <main id="main" class="feed-main">
            <!-- Question Box -->
            <article class="question-detail-box">
                <div class="detail-header-meta">
                    <div class="q-author-meta">
                        <span class="avatar-badge" style="background:<?= avatar_bg($question['author_name']) ?>;">
                            <?= user_initials($question['author_name']) ?>
                        </span>
                        <div class="q-author-info">
                            <b><?= e($question['author_name']) ?></b>
                            <small>
                                <?= e($question['course'] ?: 'Computer Science') ?>
                                <?= $question['semester'] ? ('· Sem ' . (int)$question['semester']) : '' ?>
                                · Asked <?= time_ago($question['created_at']) ?>
                            </small>
                        </div>
                    </div>

                    <a href="<?= e(path_to('student/dashboard.php?category=' . urlencode($question['category_slug']))) ?>" class="q-category-tag">
                        <?= e($question['category_name']) ?>
                    </a>
                </div>

                <h1 class="detail-title"><?= e($question['title']) ?></h1>

                <div class="detail-body"><?= nl2br(e($question['body'])) ?></div>

                <?php if (!empty($question['tags'])): ?>
                    <div class="q-tags" style="margin-bottom: 20px;">
                        <?php foreach (explode(',', $question['tags']) as $tag): ?>
                            <?php $trimmed = trim($tag); if ($trimmed !== ''): ?>
                                <span class="tag-label">#<?= e($trimmed) ?></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="q-footer">
                    <div class="q-actions-left">
                        <div class="vote-pill">
                            <button 
                                type="button" 
                                class="vote-btn <?= ((int)$question['user_vote'] === 1) ? 'active-up' : '' ?>" 
                                data-type="question" 
                                data-id="<?= (int) $question['id'] ?>" 
                                data-val="1"
                                title="Upvote"
                            >
                                ▲
                            </button>
                            <span class="vote-score"><?= (int) $question['vote_score'] ?></span>
                            <button 
                                type="button" 
                                class="vote-btn" 
                                data-type="question" 
                                data-id="<?= (int) $question['id'] ?>" 
                                data-val="-1"
                                title="Downvote"
                            >
                                ▼
                            </button>
                        </div>

                        <button 
                            type="button" 
                            class="q-action-btn bookmark-btn <?= ((int)$question['is_bookmarked'] > 0) ? 'active-bookmark' : '' ?>"
                            data-id="<?= (int) $question['id'] ?>"
                            title="Bookmark question"
                        >
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m19 21-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                            <span class="bm-text"><?= ((int)$question['is_bookmarked'] > 0) ? 'Saved' : 'Bookmark' ?></span>
                        </button>

                        <button 
                            type="button" 
                            class="q-action-btn"
                            onclick="reportContent('question', <?= (int) $question['id'] ?>)"
                            title="Report inappropriate content"
                        >
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>
                            <span>Report</span>
                        </button>
                    </div>

                    <div style="font-size:12px;color:var(--text-muted);">
                        <span><?= (int) $question['views'] ?> views</span>
                    </div>
                </div>
            </article>

            <!-- Answers Section -->
            <section aria-labelledby="answers-heading" style="margin-bottom: 24px;">
                <h2 id="answers-heading" class="answers-section-title">
                    <span><?= count($answers) ?> <?= count($answers) === 1 ? 'Answer' : 'Answers' ?></span>
                </h2>

                <?php if (empty($answers)): ?>
                    <div class="empty-state" style="padding:32px 20px;margin-bottom:20px;">
                        <p style="margin-bottom:0;">No classmate has answered this question yet. Share what you know below!</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($answers as $ans): ?>
                        <article class="answer-card" id="answer-<?= (int) $ans['id'] ?>">
                            <div class="q-author-row">
                                <div class="q-author-meta">
                                    <span class="avatar-badge" style="width:32px;height:32px;font-size:12px;background:<?= avatar_bg($ans['author_name']) ?>;">
                                        <?= user_initials($ans['author_name']) ?>
                                    </span>
                                    <div class="q-author-info">
                                        <b><?= e($ans['author_name']) ?></b>
                                        <small>
                                            <?= e($ans['course'] ?: 'Student') ?>
                                            <?= $ans['semester'] ? ('· Sem ' . (int)$ans['semester']) : '' ?>
                                            · <?= time_ago($ans['created_at']) ?>
                                        </small>
                                    </div>
                                </div>

                                <button 
                                    type="button" 
                                    class="q-action-btn"
                                    onclick="reportContent('answer', <?= (int) $ans['id'] ?>)"
                                    style="padding:4px 8px;font-size:11px;"
                                >
                                    Report
                                </button>
                            </div>

                            <div class="answer-body"><?= nl2br(e($ans['body'])) ?></div>

                            <div class="q-footer" style="padding-top: 10px;">
                                <div class="vote-pill">
                                    <button 
                                        type="button" 
                                        class="vote-btn <?= ((int)$ans['user_vote'] === 1) ? 'active-up' : '' ?>" 
                                        data-type="answer" 
                                        data-id="<?= (int) $ans['id'] ?>" 
                                        data-val="1"
                                        title="Upvote answer"
                                    >
                                        ▲
                                    </button>
                                    <span class="vote-score"><?= (int) $ans['vote_score'] ?></span>
                                    <button 
                                        type="button" 
                                        class="vote-btn" 
                                        data-type="answer" 
                                        data-id="<?= (int) $ans['id'] ?>" 
                                        data-val="-1"
                                        title="Downvote answer"
                                    >
                                        ▼
                                    </button>
                                </div>
                            </div>

                            <!-- Comments list -->
                            <?php $comments = $commentsByAnswer[$ans['id']] ?? []; ?>
                            <div class="comments-container">
                                <?php if (!empty($comments)): ?>
                                    <div style="margin-bottom: 8px;">
                                        <?php foreach ($comments as $com): ?>
                                            <div class="comment-item">
                                                <span class="comment-author"><?= e($com['author_name']) ?>:</span>
                                                <span><?= e($com['body']) ?></span>
                                                <span class="comment-date"><?= time_ago($com['created_at']) ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <!-- Quick comment form -->
                                <form method="POST" action="" class="comment-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="post_comment">
                                    <input type="hidden" name="answer_id" value="<?= (int) $ans['id'] ?>">
                                    <input 
                                        type="text" 
                                        name="comment_body" 
                                        class="comment-input" 
                                        placeholder="Add a polite clarification or reply..." 
                                        required
                                    >
                                    <button type="submit" class="button secondary compact">Reply</button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>

            <!-- Post Your Answer Card -->
            <section class="post-answer-box" aria-labelledby="post-answer-heading">
                <h3 id="post-answer-heading" style="font-size:18px;font-weight:800;margin-bottom:12px;">Submit Your Answer</h3>
                <p style="color:var(--text-muted);font-size:13px;margin-bottom:16px;">
                    Provide step-by-step logic, code explanation, or references to help your classmate understand the concept.
                </p>

                <form method="POST" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="post_answer">

                    <div class="form-group">
                        <textarea 
                            name="answer_body" 
                            rows="6" 
                            placeholder="Type your complete answer here..."
                            required
                        ></textarea>
                    </div>

                    <button type="submit" class="button primary">
                        <span>Post Your Answer</span>
                        <span aria-hidden="true">&rarr;</span>
                    </button>
                </form>
            </section>
        </main>

        <!-- 3. RIGHT SIDEBAR -->
        <?php require __DIR__ . '/../includes/right-sidebar.php'; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
