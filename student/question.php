<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_login();
$currentUser = current_user();
$pdo = db();

$questionId = (int) ($_GET['id'] ?? 0);
if ($questionId <= 0) {
    flash_set('error', 'Invalid question requested.');
    redirect('student/dashboard.php');
}

// 1. Handle Answer Submission
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'post_answer') {
    require_csrf();
    $answerBody = trim((string) ($_POST['answer_body'] ?? ''));
    $answerLength = mb_strlen($answerBody, 'UTF-8');

    if ($answerBody === '' || preg_match('/^[\p{Z}\s]*$/u', $answerBody) === 1) {
        flash_set('error', 'Please enter an answer before posting.');
    } elseif ($answerLength > 300) {
        flash_set('error', 'Answers cannot exceed 300 characters.');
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

// 2. Handle Comment Submission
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

// 3. Handle Accept Answer Toggle (Only Question Author)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_accepted') {
    require_csrf();
    $answerId = (int) ($_POST['answer_id'] ?? 0);

    // Verify question ownership
    $qCheck = $pdo->prepare('SELECT author_id FROM questions WHERE id = :qid LIMIT 1');
    $qCheck->execute(['qid' => $questionId]);
    $qOwner = $qCheck->fetch();

    if ($qOwner && (int)$qOwner['author_id'] === $currentUser['id']) {
        try {
            $currentStatus = $pdo->prepare('SELECT is_accepted, author_id FROM answers WHERE id = :aid AND question_id = :qid');
            $currentStatus->execute(['aid' => $answerId, 'qid' => $questionId]);
            $ansRow = $currentStatus->fetch();

            if ($ansRow) {
                $isCurrentlyAccepted = (bool)$ansRow['is_accepted'];
                if ($isCurrentlyAccepted) {
                    // Unmark
                    $pdo->prepare('UPDATE answers SET is_accepted = 0 WHERE id = :aid')->execute(['aid' => $answerId]);
                    flash_set('success', 'Answer un-marked as accepted.');
                } else {
                    // Unmark any previously accepted answer for this question first
                    $pdo->prepare('UPDATE answers SET is_accepted = 0 WHERE question_id = :qid')->execute(['qid' => $questionId]);
                    // Mark this answer as accepted
                    $pdo->prepare('UPDATE answers SET is_accepted = 1 WHERE id = :aid')->execute(['aid' => $answerId]);

                    // Send notification to the answer author
                    if ((int)$ansRow['author_id'] !== $currentUser['id']) {
                        $notifStmt = $pdo->prepare(
                            'INSERT INTO notifications (recipient_id, sender_id, question_id, message, type)
                             VALUES (:recip, :sender, :qid, :msg, "system")'
                        );
                        $notifStmt->execute([
                            'recip'  => (int)$ansRow['author_id'],
                            'sender' => $currentUser['id'],
                            'qid'    => $questionId,
                            'msg'    => 'Your answer was marked as the accepted solution by the question author!'
                        ]);
                    }
                    flash_set('success', 'Answer marked as accepted solution!');
                }
            }
        } catch (Throwable $e) {
            flash_set('error', 'Error updating answer status: ' . $e->getMessage());
        }
    } else {
        flash_set('error', 'Only the student who asked this question can accept an answer.');
    }
    redirect('student/question.php?id=' . $questionId . '#answer-' . $answerId);
}

// 4. Handle Delete Answer (Author or Admin)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_answer') {
    require_csrf();
    $answerId = (int) ($_POST['answer_id'] ?? 0);

    try {
        if (is_admin()) {
            $delStmt = $pdo->prepare('DELETE FROM answers WHERE id = :aid AND question_id = :qid');
            $delStmt->execute(['aid' => $answerId, 'qid' => $questionId]);
        } else {
            $delStmt = $pdo->prepare('DELETE FROM answers WHERE id = :aid AND question_id = :qid AND author_id = :uid');
            $delStmt->execute(['aid' => $answerId, 'qid' => $questionId, 'uid' => $currentUser['id']]);
        }
        flash_set('success', 'Answer deleted.');
    } catch (Throwable $e) {
        flash_set('error', 'Failed to delete answer: ' . $e->getMessage());
    }
    redirect('student/question.php?id=' . $questionId);
}

// Increment View Counter
try {
    $viewStmt = $pdo->prepare('UPDATE questions SET views = views + 1 WHERE id = :id');
    $viewStmt->execute(['id' => $questionId]);
} catch (Throwable) {
    // Non-fatal
}

// Fetch Question Details
$stmt = $pdo->prepare(
    'SELECT 
        q.id, q.title, q.body, q.tags, q.views, q.status, q.created_at, q.author_id,
        c.name as category_name, c.slug as category_slug,
        u.full_name as author_name, u.avatar as author_avatar, u.role as author_role,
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

// Fetch Answers (Accepted answers first, then highest votes, then chronological)
$ansQuery = $pdo->prepare(
    'SELECT 
        a.id, a.body, a.is_accepted, a.created_at, a.author_id,
        u.full_name as author_name, u.avatar as author_avatar, u.role as author_role,
        s.course, s.semester,
        (SELECT COALESCE(SUM(v.value), 0) FROM votes v WHERE v.answer_id = a.id) as vote_score,
        (SELECT v.value FROM votes v WHERE v.answer_id = a.id AND v.user_id = :uid LIMIT 1) as user_vote
     FROM answers a
     JOIN users u ON a.author_id = u.id
     LEFT JOIN allowed_students s ON u.allowed_student_id = s.id
     WHERE a.question_id = :qid AND a.is_hidden = 0
     ORDER BY a.is_accepted DESC, vote_score DESC, a.created_at ASC'
);
$ansQuery->execute(['qid' => $questionId, 'uid' => $currentUser['id']]);
$answers = $ansQuery->fetchAll();

// Fetch Comments for all answers
$commentsByAnswer = [];
if (!empty($answers)) {
    $answerIds = array_column($answers, 'id');
    $inClause = implode(',', array_map('intval', $answerIds));
    $comQuery = $pdo->query(
        "SELECT c.id, c.answer_id, c.body, c.created_at, c.author_id, u.full_name as author_name, u.avatar as author_avatar, u.role as author_role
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
                        <?= render_avatar($question['author_avatar'] ?? null, $question['author_name'], 40) ?>
                        <div class="q-author-info">
                            <?php if (($question['author_role'] ?? '') === 'admin'): ?>
                                <b><a href="<?= e(path_to('admin/profile.php?id=' . (int) $question['author_id'])) ?>"><?= e($question['author_name']) ?></a></b>
                            <?php else: ?>
                                <b><?= e($question['author_name']) ?></b>
                            <?php endif; ?>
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
                                aria-label="Upvote question"
                                aria-pressed="<?= ((int)$question['user_vote'] === 1) ? 'true' : 'false' ?>"
                                title="Upvote"
                            >
                                ▲
                            </button>
                            <span class="vote-score"><?= (int) $question['vote_score'] ?></span>
                            <button 
                                type="button" 
                                class="vote-btn <?= ((int)$question['user_vote'] === -1) ? 'active-down' : '' ?>" 
                                data-type="question" 
                                data-id="<?= (int) $question['id'] ?>" 
                                data-val="-1"
                                aria-label="Downvote question"
                                aria-pressed="<?= ((int)$question['user_vote'] === -1) ? 'true' : 'false' ?>"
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

                        <?php if ((int)$question['author_id'] === $currentUser['id']): ?>
                            <a href="<?= e(path_to('student/edit-question.php?id=' . (int) $question['id'])) ?>" class="q-action-btn" title="Edit your question">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                <span>Edit</span>
                            </a>
                        <?php endif; ?>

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

                    <div style="font-size:12px;color:var(--text-muted);display:flex;align-items:center;gap:12px;">
                        <span><?= (int) $question['views'] ?> views</span>
                        <span class="status-badge <?= $question['status'] === 'open' ? 'open' : 'closed' ?>">
                            <?= strtoupper(e($question['status'])) ?>
                        </span>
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
                        <article class="answer-card <?= !empty($ans['is_accepted']) ? 'accepted-answer-card' : '' ?>" id="answer-<?= (int) $ans['id'] ?>" style="<?= !empty($ans['is_accepted']) ? 'border:2px solid #10B981;background:#F0FDF4;' : '' ?>">
                            <div class="q-author-row">
                                <div class="q-author-meta">
                                    <?= render_avatar($ans['author_avatar'] ?? null, $ans['author_name'], 32) ?>
                                    <div class="q-author-info">
                                        <?php if (($ans['author_role'] ?? '') === 'admin'): ?>
                                            <b><a href="<?= e(path_to('admin/profile.php?id=' . (int) $ans['author_id'])) ?>"><?= e($ans['author_name']) ?></a></b>
                                        <?php else: ?>
                                            <b><?= e($ans['author_name']) ?></b>
                                        <?php endif; ?>
                                        <small>
                                            <?= e($ans['course'] ?: 'Student') ?>
                                            <?= $ans['semester'] ? ('· Sem ' . (int)$ans['semester']) : '' ?>
                                            · <?= time_ago($ans['created_at']) ?>
                                        </small>
                                    </div>
                                </div>

                                <div style="display:flex;align-items:center;gap:8px;">
                                    <?php if (!empty($ans['is_accepted'])): ?>
                                        <span style="display:inline-flex;align-items:center;gap:4px;background:#D1FAE5;color:#047857;border-radius:20px;padding:3px 10px;font-size:11px;font-weight:750;">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                                            Accepted Solution
                                        </span>
                                    <?php endif; ?>

                                    <?php if ((int)$ans['author_id'] === $currentUser['id'] || is_admin()): ?>
                                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Permanently delete your answer?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_answer">
                                            <input type="hidden" name="answer_id" value="<?= (int) $ans['id'] ?>">
                                            <button type="submit" class="q-action-btn" style="color:var(--error);font-size:11px;padding:3px 8px;">
                                                Delete
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <button 
                                        type="button" 
                                        class="q-action-btn"
                                        onclick="reportContent('answer', <?= (int) $ans['id'] ?>)"
                                        style="padding:3px 8px;font-size:11px;"
                                    >
                                        Report
                                    </button>
                                </div>
                            </div>

                            <div class="answer-body"><?= nl2br(e($ans['body'])) ?></div>

                            <div class="q-footer" style="padding-top: 10px;">
                                <div style="display:flex;align-items:center;gap:12px;">
                                    <div class="vote-pill">
                                        <button 
                                            type="button" 
                                            class="vote-btn <?= ((int)$ans['user_vote'] === 1) ? 'active-up' : '' ?>" 
                                            data-type="answer" 
                                            data-id="<?= (int) $ans['id'] ?>" 
                                            data-val="1"
                                            aria-label="Upvote answer"
                                            aria-pressed="<?= ((int)$ans['user_vote'] === 1) ? 'true' : 'false' ?>"
                                            title="Upvote answer"
                                        >
                                            ▲
                                        </button>
                                        <span class="vote-score"><?= (int) $ans['vote_score'] ?></span>
                                        <button 
                                            type="button" 
                                            class="vote-btn <?= ((int)$ans['user_vote'] === -1) ? 'active-down' : '' ?>" 
                                            data-type="answer" 
                                            data-id="<?= (int) $ans['id'] ?>" 
                                            data-val="-1"
                                            aria-label="Downvote answer"
                                            aria-pressed="<?= ((int)$ans['user_vote'] === -1) ? 'true' : 'false' ?>"
                                            title="Downvote answer"
                                        >
                                            ▼
                                        </button>
                                    </div>

                                    <?php if ((int)$question['author_id'] === $currentUser['id']): ?>
                                        <form method="POST" action="" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle_accepted">
                                            <input type="hidden" name="answer_id" value="<?= (int) $ans['id'] ?>">
                                            <button 
                                                type="submit" 
                                                class="button secondary compact" 
                                                style="font-size:11px;padding:4px 10px;<?= !empty($ans['is_accepted']) ? 'border-color:#10B981;color:#047857;' : '' ?>"
                                            >
                                                <?= !empty($ans['is_accepted']) ? '✓ Accepted Solution (Click to Unmark)' : 'Mark as Accepted Solution' ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Comments list -->
                            <?php $comments = $commentsByAnswer[$ans['id']] ?? []; ?>
                            <div class="comments-container">
                                <?php if (!empty($comments)): ?>
                                    <div style="margin-bottom: 8px;">
                                        <?php foreach ($comments as $com): ?>
                                            <div class="comment-item">
                                                <?= render_avatar($com['author_avatar'] ?? null, $com['author_name'], 18) ?>
                                                <?php if (($com['author_role'] ?? '') === 'admin'): ?>
                                                    <span class="comment-author"><a href="<?= e(path_to('admin/profile.php?id=' . (int) $com['author_id'])) ?>"><?= e($com['author_name']) ?></a>:</span>
                                                <?php else: ?>
                                                    <span class="comment-author"><?= e($com['author_name']) ?>:</span>
                                                <?php endif; ?>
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
                                        maxlength="500"
                                    >
                                    <button type="submit" class="button secondary compact" style="font-size:11px;padding:4px 10px;">
                                        Comment
                                    </button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>

            <!-- Submit Answer Form -->
            <?php if ($question['status'] === 'closed'): ?>
                <div class="alert-banner alert-warning" style="margin-bottom: 24px;">
                    <span class="alert-icon">ℹ</span>
                    <span class="alert-text">This question has been marked as resolved/closed by the author. New answers are disabled.</span>
                </div>
            <?php else: ?>
                <div class="form-card" style="margin-bottom: 32px;">
                    <h3 style="font-size:16px;font-weight:750;margin:0 0 12px;">Your Answer</h3>
                    <p style="font-size:13px;color:var(--text-muted);margin:0 0 16px;">
                        Provide a step-by-step academic explanation, pseudocode, or reference lecture notes.
                    </p>

                    <form method="POST" action="" id="answerForm">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="post_answer">

                        <div class="form-group">
                            <textarea 
                                id="answer_body"
                                name="answer_body" 
                                rows="6" 
                                placeholder="Write your clear, constructive answer here..." 
                                required
                                maxlength="300"
                                aria-describedby="answerCharacterCounter answerHelp"
                            ></textarea>
                            <div class="answer-composer-meta">
                                <small class="form-hint" id="answerHelp">Up to 300 characters. Short answers are welcome; whitespace-only answers are not accepted.</small>
                                <small class="answer-character-counter" id="answerCharacterCounter" aria-live="polite">0/300</small>
                            </div>
                        </div>

                        <button type="submit" class="button primary">
                            <span>Post Your Answer</span>
                        </button>
                    </form>
                </div>
            <?php endif; ?>
        </main>

        <!-- 3. RIGHT SIDEBAR -->
        <?php require __DIR__ . '/../includes/right-sidebar.php'; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
