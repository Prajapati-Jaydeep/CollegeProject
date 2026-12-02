<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_admin();
$pdo = db();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? 'save';
    $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'delete' && $id) {
        $pdo->prepare('UPDATE result_subjects_catalog SET active=0 WHERE id=:id')->execute(['id'=>$id]);
        flash_set('success','Subject deactivated.');
    } else {
        $code = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
        $name = trim((string) ($_POST['subject_name'] ?? ''));
        $course = trim((string) ($_POST['course'] ?? ''));
        $semester = (int) ($_POST['semester'] ?? 0);
        $credits = (float) ($_POST['credits'] ?? 0);
        if ($code === '' || $name === '' || $course === '' || $semester < 1) flash_set('error','Code, name, course and semester are required.');
        else {
            $cStmt = $pdo->prepare('SELECT id FROM courses WHERE LOWER(TRIM(course_name)) = LOWER(TRIM(:c)) LIMIT 1');
            $cStmt->execute(['c' => $course]);
            $courseId = (int) $cStmt->fetchColumn();
            if ($courseId === 0) {
                $courseCode = strtoupper(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $course), '-'));
                $pdo->prepare('INSERT IGNORE INTO courses (course_name, course_code, duration_semesters, status) VALUES (:n, :c, 6, "ACTIVE")')
                    ->execute(['n' => $course, 'c' => $courseCode ?: 'CRS-' . substr(md5($course), 0, 5)]);
                $cStmt->execute(['c' => $course]);
                $courseId = (int) $cStmt->fetchColumn() ?: null;
            }
            $semesterId = null;
            if ($courseId) {
                $sStmt = $pdo->prepare('SELECT id FROM semesters WHERE course_id = :cid AND semester_number = :num LIMIT 1');
                $sStmt->execute(['cid' => $courseId, 'num' => $semester]);
                $semesterId = (int) $sStmt->fetchColumn();
                if ($semesterId === 0) {
                    $pdo->prepare('INSERT IGNORE INTO semesters (course_id, semester_number, semester_name, status) VALUES (:cid, :num, :sname, "ACTIVE")')
                        ->execute(['cid' => $courseId, 'num' => $semester, 'sname' => 'Semester ' . $semester]);
                    $sStmt->execute(['cid' => $courseId, 'num' => $semester]);
                    $semesterId = (int) $sStmt->fetchColumn() ?: null;
                }
            }
            if ($id) $pdo->prepare('UPDATE result_subjects_catalog SET subject_code=:code,subject_name=:name,course=:course,course_id=:cid,semester=:semester,semester_id=:sid,credits=:credits,active=1 WHERE id=:id')->execute(['code'=>$code,'name'=>$name,'course'=>$course,'cid'=>$courseId,'semester'=>$semester,'sid'=>$semesterId,'credits'=>$credits,'id'=>$id]);
            else $pdo->prepare('INSERT INTO result_subjects_catalog (subject_code,subject_name,course,course_id,semester,semester_id,credits) VALUES (:code,:name,:course,:cid,:semester,:sid,:credits) ON DUPLICATE KEY UPDATE subject_name=:name,course_id=:cid,semester_id=:sid,credits=:credits,active=1')->execute(['code'=>$code,'name'=>$name,'course'=>$course,'cid'=>$courseId,'semester'=>$semester,'sid'=>$semesterId,'credits'=>$credits]);
            flash_set('success','Subject saved.');
        }
    }
    redirect('admin/subjects.php');
}
$subjects = $pdo->query('SELECT * FROM result_subjects_catalog WHERE active=1 ORDER BY course,semester,subject_code')->fetchAll();
$adminActive='results'; $title='Manage Subjects · Q2'; require __DIR__.'/../includes/header.php';
?>
<div class="wrap admin-container"><div class="admin-grid"><?php require __DIR__.'/../includes/admin-sidebar.php'; ?><main id="main"><?= flash_render() ?><div class="feed-header"><div><span class="auth-badge admin-badge">RESULT ADMINISTRATION</span><h1>Manage Subjects</h1></div><a class="button secondary compact" href="<?= e(path_to('admin/results.php')) ?>">← Results</a></div>
<form method="post" class="table-card"><?= csrf_field() ?><div class="form-grid"><div class="form-group"><label>Subject Code</label><input name="subject_code" required></div><div class="form-group"><label>Subject Name</label><input name="subject_name" required></div><div class="form-group"><label>Course</label><input name="course" required></div><div class="form-group"><label>Semester</label><input name="semester" type="number" min="1" max="255" required></div><div class="form-group"><label>Credits</label><input name="credits" type="number" step="0.01" value="0"></div></div><button class="button primary" type="submit">Save Subject</button></form>
<div class="table-card" style="margin-top:18px;"><div class="table-responsive"><table class="data-table"><thead><tr><th>Code</th><th>Name</th><th>Course</th><th>Semester</th><th>Credits</th><th>Action</th></tr></thead><tbody><?php foreach($subjects as $s): ?><tr><td><?= e($s['subject_code']) ?></td><td><?= e($s['subject_name']) ?></td><td><?= e($s['course']) ?></td><td><?= (int)$s['semester'] ?></td><td><?= e((string)$s['credits']) ?></td><td><form method="post" style="display:inline;" onsubmit="return confirm('Deactivate this subject?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="button danger compact">Deactivate</button></form></td></tr><?php endforeach; ?><?php if(!$subjects): ?><tr><td colspan="6">No subjects configured.</td></tr><?php endif; ?></tbody></table></div></div>
</main></div></div><?php require __DIR__.'/../includes/footer.php'; ?>
