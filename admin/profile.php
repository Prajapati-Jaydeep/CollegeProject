<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_login();
$currentUser = current_user();
$pdo = db();

$profileColumns = [
    'phone' => ['definition' => 'VARCHAR(25) NULL', 'after' => 'avatar'],
    'bio' => ['definition' => 'TEXT NULL', 'after' => 'phone'],
    'designation' => ['definition' => 'VARCHAR(100) NULL', 'after' => 'bio'],
    'department' => ['definition' => 'VARCHAR(150) NULL', 'after' => 'designation'],
    'expertise' => ['definition' => 'VARCHAR(255) NULL', 'after' => 'department'],
];

$manualAlterSql = null;
try {
    $columnRows = $pdo->query('SHOW COLUMNS FROM `users`')->fetchAll();
    $existingColumns = array_column($columnRows, 'Field');
    $missingColumns = array_diff(array_keys($profileColumns), $existingColumns);

    if ($missingColumns) {
        if (!is_admin()) {
            http_response_code(500);
            exit('Administrator profile schema is incomplete. Ask an administrator to apply the profile-fields migration.');
        }

        $alterClauses = [];
        foreach ($missingColumns as $column) {
            $definition = $profileColumns[$column];
            $alterClauses[] = "ADD COLUMN `{$column}` {$definition['definition']} AFTER `{$definition['after']}`";
        }
        $manualAlterSql = 'ALTER TABLE `users` ' . implode(', ', $alterClauses) . ';';
        $pdo->exec(rtrim($manualAlterSql, ';'));

        $columnRows = $pdo->query('SHOW COLUMNS FROM `users`')->fetchAll();
        $existingColumns = array_column($columnRows, 'Field');
        $stillMissing = array_diff(array_keys($profileColumns), $existingColumns);
        if ($stillMissing) {
            throw new RuntimeException('Profile columns were not created: ' . implode(', ', $stillMissing));
        }
    }
} catch (Throwable $e) {
    error_log('Admin profile schema migration failed: ' . $e->getMessage());
    http_response_code(500);
    $migrationMessage = 'Administrator profile schema update failed. Run database/migrations/2026_11_27_add_admin_profile_fields.sql '
        . 'as a database user with ALTER permission. Details were written to the PHP error log.';
    if ($manualAlterSql !== null) {
        $migrationMessage .= ' Missing-column SQL: ' . $manualAlterSql;
    }
    exit($migrationMessage);
}

$profileId = isset($_GET['id']) ? (int) $_GET['id'] : (int) $currentUser['id'];
if ($profileId <= 0) {
    $profileId = (int) $currentUser['id'];
}
$isOwnProfile = $profileId === (int) $currentUser['id'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    if (!$isOwnProfile || $currentUser['role'] !== 'admin') {
        http_response_code(403);
        die('You are not authorized to edit this profile.');
    }

    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'update_profile') {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $designation = trim((string) ($_POST['designation'] ?? ''));
        $department = trim((string) ($_POST['department'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $bio = trim((string) ($_POST['bio'] ?? ''));
        $expertise = trim((string) ($_POST['expertise'] ?? ''));
        $errors = [];

        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 150) {
            $errors[] = 'Full name must be between 2 and 150 characters.';
        }
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
            $errors[] = 'Please enter a valid contact number.';
        }
        if (mb_strlen($designation) > 100) {
            $errors[] = 'Designation cannot exceed 100 characters.';
        }
        if (mb_strlen($department) > 150) {
            $errors[] = 'Department cannot exceed 150 characters.';
        }
        if (mb_strlen($bio) > 1000) {
            $errors[] = 'Bio cannot exceed 1000 characters.';
        }
        if (mb_strlen($expertise) > 255) {
            $errors[] = 'Expertise cannot exceed 255 characters.';
        }

        if ($errors) {
            flash_set('error', implode(' ', $errors));
        } else {
            try {
                $stmt = $pdo->prepare(
                    'UPDATE users
                     SET full_name = :full_name, designation = :designation, department = :department,
                         phone = :phone, bio = :bio, expertise = :expertise
                     WHERE id = :id AND role = "admin"'
                );
                $stmt->execute([
                    'full_name' => $fullName,
                    'designation' => $designation !== '' ? $designation : null,
                    'department' => $department !== '' ? $department : null,
                    'phone' => $phone !== '' ? $phone : null,
                    'bio' => $bio !== '' ? $bio : null,
                    'expertise' => $expertise !== '' ? $expertise : null,
                    'id' => $profileId,
                ]);
                refresh_user_session($profileId);
                $_SESSION['user_name'] = $fullName;
                $_SESSION['user_phone'] = $phone !== '' ? $phone : null;
                $_SESSION['user_bio'] = $bio !== '' ? $bio : null;
                flash_set('success', 'Administrator profile updated successfully.');
            } catch (Throwable $e) {
                flash_set('error', 'Failed to update profile: ' . $e->getMessage());
            }
        }
        redirect('admin/profile.php#edit-profile');
    }

    if ($action === 'change_password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
        $errors = [];

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $errors[] = 'All password fields are required.';
        } elseif (strlen($newPassword) < 8) {
            $errors[] = 'New password must be at least 8 characters long.';
        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = 'New password and confirmation do not match.';
        }

        if ($errors) {
            flash_set('error', implode(' ', $errors));
        } else {
            try {
                $passwordStmt = $pdo->prepare(
                    'SELECT password_hash FROM users WHERE id = :id AND role = "admin" LIMIT 1'
                );
                $passwordStmt->execute(['id' => $profileId]);
                $passwordHash = $passwordStmt->fetchColumn();

                if (!$passwordHash || !password_verify($currentPassword, (string) $passwordHash)) {
                    flash_set('error', 'Current password is incorrect.');
                } else {
                    $updatePassword = $pdo->prepare(
                        'UPDATE users SET password_hash = :password_hash WHERE id = :id AND role = "admin"'
                    );
                    $updatePassword->execute([
                        'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                        'id' => $profileId,
                    ]);
                    session_regenerate_id(true);
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    flash_set('success', 'Administrator password updated successfully.');
                }
            } catch (Throwable $e) {
                error_log('Administrator password update failed: ' . $e->getMessage());
                flash_set('error', 'Could not update your password. Please try again.');
            }
        }
        redirect('admin/profile.php#password');
    }

    if ($action === 'upload_avatar') {
        try {
            $oldStmt = $pdo->prepare('SELECT avatar FROM users WHERE id = :id AND role = "admin"');
            $oldStmt->execute(['id' => $profileId]);
            $oldAvatar = $oldStmt->fetchColumn();
            $newAvatar = save_uploaded_avatar($_FILES['avatar'] ?? [], $profileId);
            $upStmt = $pdo->prepare('UPDATE users SET avatar = :avatar WHERE id = :id AND role = "admin"');
            $upStmt->execute(['avatar' => $newAvatar, 'id' => $profileId]);
            if (!empty($oldAvatar)) {
                delete_avatar_file((string) $oldAvatar);
            }
            refresh_user_session($profileId);
            if ($isOwnProfile) {
                $_SESSION['user_avatar'] = $newAvatar;
            }
            flash_set('success', 'Profile photo updated successfully.');
        } catch (Throwable $e) {
            flash_set('error', $e->getMessage());
        }
        redirect('admin/profile.php#photo');
    }

    if ($action === 'remove_avatar') {
        try {
            $oldStmt = $pdo->prepare('SELECT avatar FROM users WHERE id = :id AND role = "admin"');
            $oldStmt->execute(['id' => $profileId]);
            $oldAvatar = $oldStmt->fetchColumn();
            $upStmt = $pdo->prepare('UPDATE users SET avatar = NULL WHERE id = :id AND role = "admin"');
            $upStmt->execute(['id' => $profileId]);
            if (!empty($oldAvatar)) {
                delete_avatar_file((string) $oldAvatar);
            }
            refresh_user_session($profileId);
            if ($isOwnProfile) {
                $_SESSION['user_avatar'] = null;
            }
            flash_set('success', 'Profile photo removed.');
        } catch (Throwable $e) {
            flash_set('error', 'Failed to remove profile photo: ' . $e->getMessage());
        }
        redirect('admin/profile.php#photo');
    }
}

$profile = null;
$profileLoadError = null;
$stats = ['answers' => 0, 'questions' => 0, 'helpful_votes' => 0, 'activity' => 0];
$answers = [];
$questions = [];
$activity = [];

try {
    $profileStmt = $pdo->prepare(
        'SELECT id, full_name, email, avatar, phone, bio, designation, department, expertise, role, created_at
         FROM users WHERE id = :id AND role = "admin" LIMIT 1'
    );
    $profileStmt->execute(['id' => $profileId]);
    $profile = $profileStmt->fetch();

    if ($profile) {
        $answerStmt = $pdo->prepare('SELECT COUNT(*) FROM answers WHERE author_id = :id AND is_hidden = 0');
        $answerStmt->execute(['id' => $profileId]);
        $stats['answers'] = (int) $answerStmt->fetchColumn();

        $questionStmt = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE author_id = :id AND status != "hidden"');
        $questionStmt->execute(['id' => $profileId]);
        $stats['questions'] = (int) $questionStmt->fetchColumn();

        $voteStmt = $pdo->prepare(
            'SELECT
                (SELECT COALESCE(SUM(v.value), 0) FROM votes v JOIN answers a ON v.answer_id = a.id WHERE a.author_id = :aid)
                + (SELECT COALESCE(SUM(v.value), 0) FROM votes v JOIN questions q ON v.question_id = q.id WHERE q.author_id = :qid)'
        );
        $voteStmt->execute(['aid' => $profileId, 'qid' => $profileId]);
        $stats['helpful_votes'] = (int) $voteStmt->fetchColumn();
        $stats['activity'] = $stats['answers'] + $stats['questions'];

        $answerList = $pdo->prepare(
            'SELECT a.id, a.body, a.created_at, a.is_accepted, q.id AS question_id, q.title AS question_title
             FROM answers a JOIN questions q ON a.question_id = q.id
             WHERE a.author_id = :id AND a.is_hidden = 0
             ORDER BY a.created_at DESC LIMIT 20'
        );
        $answerList->execute(['id' => $profileId]);
        $answers = $answerList->fetchAll();

        $questionList = $pdo->prepare(
            'SELECT q.id, q.title, q.body, q.created_at, c.name AS category_name
             FROM questions q JOIN categories c ON q.category_id = c.id
             WHERE q.author_id = :id AND q.status != "hidden"
             ORDER BY q.created_at DESC LIMIT 20'
        );
        $questionList->execute(['id' => $profileId]);
        $questions = $questionList->fetchAll();

        $activity = array_merge(
            array_map(fn($row) => ['type' => 'answer', 'created_at' => $row['created_at'], 'row' => $row], $answers),
            array_map(fn($row) => ['type' => 'question', 'created_at' => $row['created_at'], 'row' => $row], $questions)
        );
        usort($activity, fn($a, $b) => strcmp((string) $b['created_at'], (string) $a['created_at']));
    }
} catch (Throwable $e) {
    error_log('Administrator profile load failed: ' . $e->getMessage());
    $profileLoadError = 'Could not load this administrator profile because of a database error.';
}

if (!$profile) {
    http_response_code($profileLoadError ? 500 : 404);
    $title = $profileLoadError ? 'Profile Load Error · Q2' : 'Administrator Profile Not Found · Q2';
} else {
    $title = $profile['full_name'] . ' · Administrator Profile · Q2';
}
$requestedTab = (string) ($_GET['tab'] ?? 'answers');
$tab = in_array($requestedTab, ['answers', 'questions', 'activity'], true) ? $requestedTab : 'answers';
$adminActive = 'profile';
require __DIR__ . '/../includes/header.php';
?>

<div class="wrap admin-container">
    <?= flash_render() ?>
    <div class="<?= $currentUser['role'] === 'admin' ? 'admin-grid' : 'app-3col-grid' ?>">
        <?php if ($currentUser['role'] === 'admin'): ?>
            <?php require __DIR__ . '/../includes/admin-sidebar.php'; ?>
        <?php else: ?>
            <?php require __DIR__ . '/../includes/sidebar.php'; ?>
        <?php endif; ?>
        <main id="main">
            <?php if ($profileLoadError): ?>
                <div class="empty-state" role="alert">
                    <h3>Administrator profile could not be loaded</h3>
                    <p>Please check the database schema and server log, then reload this page.</p>
                </div>
            <?php elseif (!$profile): ?>
                <div class="empty-state">
                    <h3>Administrator profile not found</h3>
                    <a href="<?= e(path_to('admin/dashboard.php')) ?>" class="button secondary">Back to dashboard</a>
                </div>
            <?php else: ?>
                <?php
                    $expertise = array_values(array_filter(array_map('trim', preg_split('/[,;]/', (string) ($profile['expertise'] ?? '')))));
                ?>
                <div class="profile-header-card" style="background:#fff;border:1px solid var(--border);border-radius:16px;padding:24px;box-shadow:var(--shadow-sm);margin-bottom:18px;">
                    <div style="display:flex;gap:20px;align-items:flex-start;flex-wrap:wrap;">
                        <?= render_avatar($profile['avatar'], $profile['full_name'], 112, 'profile-photo') ?>
                        <div style="flex:1;min-width:260px;">
                            <div style="display:flex;justify-content:space-between;gap:12px;align-items:flex-start;flex-wrap:wrap;">
                                <div>
                                    <span class="auth-badge admin-badge">ADMIN · MENTOR</span>
                                    <h1 style="margin:6px 0 2px;font-size:26px;"><?= e($profile['full_name']) ?></h1>
                                    <?php if (!empty($profile['designation'])): ?>
                                        <p style="margin:0;color:var(--primary);font-weight:700;font-size:14px;"><?= e($profile['designation']) ?></p>
                                    <?php endif; ?>
                                </div>
                                <?php if ($isOwnProfile): ?>
                                    <a href="#edit-profile" class="button primary compact" onclick="switchAdminProfileTab('edit-profile')">Edit Profile</a>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($profile['bio'])): ?>
                                <p style="margin:14px 0;color:var(--text-main);line-height:1.65;"><?= e($profile['bio']) ?></p>
                            <?php endif; ?>
                            <div style="display:flex;flex-wrap:wrap;gap:12px 18px;font-size:13px;color:var(--text-muted);">
                                <?php if (!empty($profile['department'])): ?><span><strong>Department:</strong> <?= e($profile['department']) ?></span><?php endif; ?>
                                <span><strong>Email:</strong> <?= e($profile['email']) ?></span>
                                <?php if ($isOwnProfile && !empty($profile['phone'])): ?><span><strong>Contact:</strong> <?= e($profile['phone']) ?></span><?php endif; ?>
                                <span><strong>Joined:</strong> <?= e(date('M j, Y', strtotime($profile['created_at']))) ?></span>
                            </div>
                            <?php if ($expertise): ?>
                                <div style="display:flex;flex-wrap:wrap;gap:7px;margin-top:14px;">
                                    <?php foreach ($expertise as $subject): ?>
                                        <span style="background:#EEF4FF;color:#2459C7;border:1px solid #D6E2FF;border-radius:999px;padding:5px 10px;font-size:12px;font-weight:700;"><?= e($subject) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="stat-grid" style="margin-bottom:18px;">
                    <div class="stat-card"><div><div class="stat-val"><?= $stats['answers'] ?></div><div class="stat-lbl">Answers Posted</div></div></div>
                    <div class="stat-card"><div><div class="stat-val"><?= $stats['questions'] ?></div><div class="stat-lbl">Questions Asked</div></div></div>
                    <div class="stat-card"><div><div class="stat-val"><?= $stats['helpful_votes'] ?></div><div class="stat-lbl">Helpful Votes</div></div></div>
                    <div class="stat-card"><div><div class="stat-val"><?= $stats['activity'] ?></div><div class="stat-lbl">Total Activity</div></div></div>
                </div>

                <div id="contributions" class="table-card" style="margin-bottom:18px;">
                    <div class="table-header" style="gap:8px;">
                        <div style="display:flex;gap:6px;">
                            <?php foreach (['answers' => 'Answers', 'questions' => 'Questions', 'activity' => 'Activity'] as $key => $label): ?>
                                <a href="?id=<?= (int) $profileId ?>&tab=<?= e($key) ?>" class="<?= $tab === $key ? 'button primary compact' : 'button secondary compact' ?>"><?= e($label) ?></a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div style="padding:16px;">
                        <?php if ($tab === 'answers'): ?>
                            <?php if (!$answers): ?><p style="color:var(--text-muted);">No answers contributed yet.</p><?php endif; ?>
                            <?php foreach ($answers as $answer): ?>
                                <div style="padding:14px 0;border-bottom:1px solid var(--border-light);">
                                    <a href="<?= e(path_to('student/question.php?id=' . (int) $answer['question_id'])) ?>" style="font-weight:800;color:var(--text-main);"><?= e($answer['question_title']) ?></a>
                                    <p style="margin:6px 0;color:var(--text-muted);line-height:1.55;"><?= e(truncate($answer['body'], 220)) ?></p>
                                    <small style="color:var(--text-muted);"><?= time_ago($answer['created_at']) ?><?= $answer['is_accepted'] ? ' · Accepted answer' : '' ?></small>
                                </div>
                            <?php endforeach; ?>
                        <?php elseif ($tab === 'questions'): ?>
                            <?php if (!$questions): ?><p style="color:var(--text-muted);">No questions asked yet.</p><?php endif; ?>
                            <?php foreach ($questions as $question): ?>
                                <div style="padding:14px 0;border-bottom:1px solid var(--border-light);">
                                    <a href="<?= e(path_to('student/question.php?id=' . (int) $question['id'])) ?>" style="font-weight:800;color:var(--text-main);"><?= e($question['title']) ?></a>
                                    <p style="margin:6px 0;color:var(--text-muted);"><?= e(truncate($question['body'], 220)) ?></p>
                                    <small style="color:var(--text-muted);"><?= e($question['category_name']) ?> · <?= time_ago($question['created_at']) ?></small>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <?php if (!$activity): ?><p style="color:var(--text-muted);">No activity yet.</p><?php endif; ?>
                            <?php foreach ($activity as $item): ?>
                                <?php if ($item['type'] === 'answer'): ?>
                                    <div style="padding:12px 0;border-bottom:1px solid var(--border-light);"><b>Answered</b> <?= e($item['row']['question_title']) ?> <small style="color:var(--text-muted);">· <?= time_ago($item['created_at']) ?></small></div>
                                <?php else: ?>
                                    <div style="padding:12px 0;border-bottom:1px solid var(--border-light);"><b>Asked</b> <?= e($item['row']['title']) ?> <small style="color:var(--text-muted);">· <?= time_ago($item['created_at']) ?></small></div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($isOwnProfile): ?>
                    <div class="profile-tab-bar" role="tablist" aria-label="Administrator profile settings">
                        <button type="button" class="profile-tab-item active" id="adminTabEdit" role="tab" aria-selected="true" aria-controls="edit-profile" onclick="switchAdminProfileTab('edit-profile')">Edit Profile</button>
                        <button type="button" class="profile-tab-item" id="adminTabPhoto" role="tab" aria-selected="false" aria-controls="photo" onclick="switchAdminProfileTab('photo')">Profile Photo</button>
                        <button type="button" class="profile-tab-item" id="adminTabPassword" role="tab" aria-selected="false" aria-controls="password" onclick="switchAdminProfileTab('password')">Account &amp; Password</button>
                        <button type="button" class="profile-tab-item" id="adminTabActivity" role="tab" aria-selected="false" aria-controls="activity" onclick="switchAdminProfileTab('activity')">Activity Summary</button>
                    </div>

                    <section id="edit-profile" class="form-card profile-tab-panel" role="tabpanel" aria-labelledby="adminTabEdit">
                        <div style="margin-bottom:20px;border-bottom:1px solid var(--border-light);padding-bottom:14px;">
                            <h2 style="font-size:18px;margin:0 0 4px;">Professional &amp; Personal Information</h2>
                            <p style="font-size:13px;color:var(--text-muted);margin:0;">Update the profile details shown across Q2. Your role and account email cannot be edited here.</p>
                        </div>
                        <form method="POST" action="" class="admin-profile-form" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update_profile">
                            <div class="form-group"><label for="full_name">Full name</label><input id="full_name" name="full_name" value="<?= e($profile['full_name']) ?>" maxlength="150" required></div>
                            <div class="form-group"><label for="designation">Designation</label><input id="designation" name="designation" value="<?= e($profile['designation'] ?? '') ?>" maxlength="100" placeholder="Faculty Mentor"></div>
                            <div class="form-group"><label for="department">Department</label><input id="department" name="department" value="<?= e($profile['department'] ?? '') ?>" maxlength="150" placeholder="Department or school"></div>
                            <div class="form-group"><label for="phone">Contact number</label><input id="phone" name="phone" type="tel" value="<?= e($profile['phone'] ?? '') ?>" maxlength="20" placeholder="Optional"></div>
                            <div class="form-group" style="grid-column:1/-1;"><label for="bio">Bio / About</label><textarea id="bio" name="bio" maxlength="1000" rows="5" placeholder="Share your mentoring interests and background"><?= e($profile['bio'] ?? '') ?></textarea><small class="form-hint">Up to 1000 characters.</small></div>
                            <div class="form-group" style="grid-column:1/-1;"><label for="expertise">Subjects / areas of expertise</label><input id="expertise" name="expertise" value="<?= e($profile['expertise'] ?? '') ?>" maxlength="255" placeholder="Advanced Java, PHP, MySQL"><small class="form-hint">Separate expertise areas with commas.</small></div>
                            <div style="grid-column:1/-1;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                <button type="submit" class="button primary">Save Changes</button>
                                <a href="<?= e(path_to('admin/profile.php')) ?>" class="button secondary">Cancel</a>
                                <span style="font-size:12px;color:var(--text-muted);">Account email: <?= e($profile['email']) ?></span>
                            </div>
                        </form>
                    </section>

                    <section id="photo" class="form-card profile-tab-panel" role="tabpanel" aria-labelledby="adminTabPhoto" aria-hidden="true" style="display:none;">
                        <div style="margin-bottom:20px;border-bottom:1px solid var(--border-light);padding-bottom:14px;">
                            <h2 style="font-size:18px;margin:0 0 4px;">Profile Photo</h2>
                            <p style="font-size:13px;color:var(--text-muted);margin:0;">Upload a JPG, PNG, or WebP image up to 2 MB.</p>
                        </div>
                        <div style="display:flex;align-items:center;gap:22px;flex-wrap:wrap;">
                            <div id="avatarPreview" style="width:104px;height:104px;overflow:hidden;border-radius:50%;border:4px solid #E8ECF2;box-shadow:var(--shadow-sm);">
                                <?= render_avatar($profile['avatar'], $profile['full_name'], 96) ?>
                            </div>
                            <div style="flex:1;min-width:240px;">
                                <form method="POST" enctype="multipart/form-data">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="upload_avatar">
                                    <div class="form-group"><label for="avatarFile">Choose a profile image</label><input type="file" id="avatarFile" name="avatar" accept="image/jpeg,image/png,image/webp" required></div>
                                    <button type="submit" class="button primary">Upload Photo</button>
                                </form>
                                <?php if (!empty($profile['avatar'])): ?>
                                    <form method="POST" style="margin-top:12px;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="remove_avatar">
                                        <button type="submit" class="button secondary" onclick="return confirm('Remove your profile photo?');">Remove Photo</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </section>

                    <section id="password" class="form-card profile-tab-panel" role="tabpanel" aria-labelledby="adminTabPassword" aria-hidden="true" style="display:none;">
                        <div style="margin-bottom:20px;border-bottom:1px solid var(--border-light);padding-bottom:14px;">
                            <h2 style="font-size:18px;margin:0 0 4px;">Account &amp; Password</h2>
                            <p style="font-size:13px;color:var(--text-muted);margin:0;">Verify your current password before choosing a new one.</p>
                        </div>
                        <form method="POST" action="" style="max-width:540px;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="change_password">
                            <div class="form-group"><label for="current_password">Current password</label><input id="current_password" name="current_password" type="password" autocomplete="current-password" required></div>
                            <div class="form-group"><label for="new_password">New password</label><input id="new_password" name="new_password" type="password" autocomplete="new-password" minlength="8" required><small class="form-hint">At least 8 characters.</small></div>
                            <div class="form-group"><label for="confirm_password">Confirm new password</label><input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" minlength="8" required></div>
                            <button type="submit" class="button primary">Update Password</button>
                        </form>
                        <hr style="border:0;border-top:1px solid var(--border-light);margin:24px 0;">
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
                            <div><strong>Signed in as <?= e($profile['email']) ?></strong><p style="font-size:12px;color:var(--text-muted);margin:4px 0 0;">Administrator session · <?= e($profile['designation'] ?: 'Administrator') ?></p></div>
                            <a href="<?= e(path_to('auth/logout.php')) ?>" class="button secondary" style="color:var(--error);">Log Out</a>
                        </div>
                    </section>

                    <section id="activity" class="form-card profile-tab-panel" role="tabpanel" aria-labelledby="adminTabActivity" aria-hidden="true" style="display:none;">
                        <h2 style="font-size:18px;margin:0 0 6px;">Activity Summary</h2>
                        <p style="font-size:13px;color:var(--text-muted);margin:0 0 16px;">Your contributions and helpful activity in Q2.</p>
                        <div class="stat-grid" style="margin-bottom:18px;">
                            <div class="stat-card"><div><div class="stat-val"><?= $stats['answers'] ?></div><div class="stat-lbl">Answers</div></div></div>
                            <div class="stat-card"><div><div class="stat-val"><?= $stats['questions'] ?></div><div class="stat-lbl">Questions</div></div></div>
                            <div class="stat-card"><div><div class="stat-val"><?= $stats['helpful_votes'] ?></div><div class="stat-lbl">Helpful Votes</div></div></div>
                            <div class="stat-card"><div><div class="stat-val"><?= $stats['activity'] ?></div><div class="stat-lbl">Total Activity</div></div></div>
                        </div>
                        <a href="#contributions" class="button secondary">Browse my contributions</a>
                    </section>

                    <script>
                    function switchAdminProfileTab(tabId) {
                        const validTabs = ['edit-profile', 'photo', 'password', 'activity'];
                        if (!validTabs.includes(tabId)) tabId = 'edit-profile';
                        validTabs.forEach((id) => {
                            const panel = document.getElementById(id);
                            const button = document.getElementById({
                                'edit-profile': 'adminTabEdit',
                                'photo': 'adminTabPhoto',
                                'password': 'adminTabPassword',
                                'activity': 'adminTabActivity'
                            }[id]);
                            const active = id === tabId;
                            if (panel) {
                                panel.style.display = active ? 'block' : 'none';
                                panel.setAttribute('aria-hidden', active ? 'false' : 'true');
                            }
                            if (button) {
                                button.classList.toggle('active', active);
                                button.setAttribute('aria-selected', active ? 'true' : 'false');
                            }
                        });
                        if (history.replaceState) history.replaceState(null, '', '#' + tabId);
                    }

                    document.addEventListener('DOMContentLoaded', () => {
                        const hash = window.location.hash.slice(1);
                        const tabId = ['edit-profile', 'photo', 'password', 'activity'].includes(hash) ? hash : 'edit-profile';
                        switchAdminProfileTab(tabId);
                        if (tabId !== 'edit-profile' || hash === 'edit-profile') {
                            requestAnimationFrame(() => document.getElementById(tabId)?.scrollIntoView({ block: 'start' }));
                        }
                    });

                    document.getElementById('avatarFile')?.addEventListener('change', function () {
                        const file = this.files && this.files[0];
                        if (!file) return;
                        if (file.size > 2 * 1024 * 1024 || !['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                            alert('Choose a JPG, PNG, or WebP image smaller than 2 MB.');
                            this.value = '';
                            return;
                        }
                        const preview = document.getElementById('avatarPreview');
                        const url = URL.createObjectURL(file);
                        preview.innerHTML = '<img src="' + url + '" alt="Profile photo preview" style="width:96px;height:96px;border-radius:50%;object-fit:cover;">';
                    });
                    </script>
                <?php endif; ?>
            <?php endif; ?>
        </main>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
