<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/captcha.php';
require_once __DIR__ . '/../includes/result_import_helpers.php';

require_admin();
$pdo = db();
$preview = $_SESSION['result_import_preview'] ?? null;

if (isset($_GET['download_template'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="cq2_result_import_template.csv"');
    echo "enrollment_no,course,semester,academic_year,examination_name,result_status,subject_code,subject_name,internal_marks,internal_max_marks,external_marks,external_max_marks,practical_marks,practical_max_marks,credits,grade,grade_points,sgpa,cgpa,total_marks,maximum_marks\n";
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? 'preview';
    if ($action === 'confirm' && $preview && (int) ($preview['version'] ?? 0) !== 2) {
        unset($_SESSION['result_import_preview']);
        flash_set('error', 'This saved preview uses an older format. Upload the CSV again before importing.');
        redirect('admin/import-results.php');
    }
    if ($action === 'confirm' && $preview && !captcha_verify('admin_result_import', (string) ($_POST['captcha'] ?? ''))) {
        flash_set('error', 'The security code is incorrect or expired. Refresh the code and try again.');
        redirect('admin/import-results.php');
    }

    if ($action === 'clear') {
        unset($_SESSION['result_import_preview']);
        $preview = null;
        flash_set('success', 'Import preview cleared.');
    } elseif ($action === 'confirm' && $preview) {
        $valid = $preview['valid'] ?? [];
        if (!$valid) {
            flash_set('error', 'There are no valid rows to import.');
        } else {
            try {
                $pdo->beginTransaction();
                $insertResult = $pdo->prepare(
                    'INSERT INTO student_results (student_id,course,semester,academic_year,examination_name,examination_type,attempt_number,total_marks,maximum_marks,percentage,sgpa,cgpa,total_credits,credits_earned,result_status,publication_status,declaration_date,created_by,updated_by)
                     VALUES (:student_id,:course,:semester,:academic_year,:examination_name,:examination_type,1,:total_marks,:maximum_marks,:percentage,:sgpa,:cgpa,:total_credits,:credits_earned,:result_status,"DRAFT",NULL,:created_by,:updated_by)
                     ON DUPLICATE KEY UPDATE total_marks=VALUES(total_marks),maximum_marks=VALUES(maximum_marks),percentage=VALUES(percentage),sgpa=VALUES(sgpa),cgpa=VALUES(cgpa),total_credits=VALUES(total_credits),credits_earned=VALUES(credits_earned),result_status=VALUES(result_status),updated_by=VALUES(updated_by)'
                );
                $insertMark = $pdo->prepare(
                    'INSERT INTO result_subject_marks (student_result_id,subject_code,subject_name,internal_marks,internal_max_marks,external_marks,external_max_marks,practical_marks,practical_max_marks,total_marks,maximum_marks,credits,grade,grade_points,subject_status)
                     VALUES (:rid,:code,:name,:internal,:internal_max,:external,:external_max,:practical,:practical_max,:total,:maximum,:credits,:grade,:points,:status)'
                );
                $imported = 0;
                foreach ($valid as $record) {
                    $totalCredits = 0.0;
                    foreach ($record['subjects'] as $subject) $totalCredits += (float) $subject['credits'];
                    $percentage = $record['maximum_marks'] > 0 ? round($record['total_marks'] / $record['maximum_marks'] * 100, 2) : null;
                    $examTypeVal = $record['examination_type'] ?? 'FINAL_SEM';
                    $insertResult->execute([
                        'student_id' => $record['student_id'], 'course' => $record['course'], 'semester' => $record['semester'],
                        'academic_year' => $record['academic_year'], 'examination_name' => $record['examination_name'],
                        'examination_type' => $examTypeVal,
                        'total_marks' => $record['total_marks'], 'maximum_marks' => $record['maximum_marks'] ?: null,
                        'percentage' => $percentage, 'sgpa' => $record['sgpa'], 'cgpa' => $record['cgpa'],
                        'total_credits' => $totalCredits, 'credits_earned' => $totalCredits,
                        'result_status' => $record['result_status'],
                        'created_by' => (int) $_SESSION['user_id'],
                        'updated_by' => (int) $_SESSION['user_id'],
                    ]);
                    $ridStmt = $pdo->prepare('SELECT id FROM student_results WHERE student_id=:sid AND course=:course AND semester=:semester AND academic_year=:year AND examination_type=:etype AND examination_name=:exam AND attempt_number=1');
                    $ridStmt->execute(['sid'=>$record['student_id'],'course'=>$record['course'],'semester'=>$record['semester'],'year'=>$record['academic_year'],'etype'=>$examTypeVal,'exam'=>$record['examination_name']]);
                    $rid = (int) $ridStmt->fetchColumn();
                    $pdo->prepare('DELETE FROM result_subject_marks WHERE student_result_id=:id')->execute(['id'=>$rid]);
                    foreach ($record['subjects'] as $subject) {
                        $subjectTotal = (float) $subject['internal_marks'] + (float) $subject['external_marks'] + (float) $subject['practical_marks'];
                        $subjectMax = (float) $subject['internal_max_marks'] + (float) $subject['external_max_marks'] + (float) $subject['practical_max_marks'];
                        $insertMark->execute([
                            'rid'=>$rid,'code'=>$subject['subject_code'],'name'=>$subject['subject_name'],
                            'internal'=>$subject['internal_marks'] !== '' ? $subject['internal_marks'] : null,
                            'internal_max'=>$subject['internal_max_marks'] !== '' ? $subject['internal_max_marks'] : null,
                            'external'=>$subject['external_marks'] !== '' ? $subject['external_marks'] : null,
                            'external_max'=>$subject['external_max_marks'] !== '' ? $subject['external_max_marks'] : null,
                            'practical'=>$subject['practical_marks'] !== '' ? $subject['practical_marks'] : null,
                            'practical_max'=>$subject['practical_max_marks'] !== '' ? $subject['practical_max_marks'] : null,
                            'total'=>$subjectTotal ?: null,'maximum'=>$subjectMax ?: null,'credits'=>$subject['credits'],
                            'grade'=>$subject['grade'] ?: null,'points'=>$subject['grade_points'] !== '' ? $subject['grade_points'] : null,
                            'status'=>$subject['result_status'],
                        ]);
                    }
                    $imported++;
                }
                $pdo->commit();
                unset($_SESSION['result_import_preview']);
                $preview = null;
                flash_set('success', "Imported {$imported} draft result record(s). Review and publish each result in Manage Results before it appears in the student portal.");
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('Bulk result import failed: ' . $e->getMessage());
                $message = 'Import failed and no partial records were saved. The error was logged.';
                if (getenv('CQ2_DEBUG') === '1') {
                    $message .= ' Debug: ' . $e->getMessage();
                }
                flash_set('error', $message);
            }
        }
    } elseif ($action === 'preview') {
        if (!isset($_FILES['csv']) || ($_FILES['csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            flash_set('error','Choose a valid CSV file.');
        } elseif ($_FILES['csv']['size'] > 5 * 1024 * 1024) {
            flash_set('error','CSV file exceeds the 5 MB limit.');
        } else {
            $handle = fopen($_FILES['csv']['tmp_name'], 'rb');
            if ($handle === false) {
                flash_set('error', 'Could not open the uploaded CSV file.');
                redirect('admin/import-results.php');
            }
            $preview = result_import_preview_csv($pdo, $handle);
            fclose($handle);
            $_SESSION['result_import_preview'] = $preview;
            if ($preview['errors']) {
                flash_set('error', implode(' ', $preview['errors']));
            } else {
                flash_set('success','CSV preview generated. Review all records before importing.');
            }
        }
    }
    redirect('admin/import-results.php');
}
$adminActive='results'; $title='Bulk Result Import · Q2'; require __DIR__.'/../includes/header.php';
?>
<div class="wrap admin-container"><div class="admin-grid"><?php require __DIR__.'/../includes/admin-sidebar.php'; ?><main id="main"><?= flash_render() ?><div class="feed-header"><div><span class="auth-badge admin-badge">RESULT ADMINISTRATION</span><h1>Bulk CSV Import</h1></div><a class="button secondary compact" href="<?= e(path_to('admin/import-results.php?download_template=1')) ?>">Download Template</a></div>
<div class="table-card"><form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="preview"><div class="form-group"><label>CSV File (maximum 5 MB)</label><input type="file" name="csv" accept=".csv,text/csv" required></div><button class="button primary" type="submit">Preview Import</button></form></div>
<?php if ($preview): ?>
<div class="stat-grid" style="margin-top:18px;"><div class="stat-card"><div><div class="stat-val"><?= (int)$preview['total'] ?></div><div class="stat-lbl">Total Rows</div></div></div><div class="stat-card"><div><div class="stat-val"><?= count($preview['valid']) ?></div><div class="stat-lbl">Valid Records</div></div></div><div class="stat-card"><div><div class="stat-val"><?= count($preview['invalid']) ?></div><div class="stat-lbl">Invalid Records</div></div></div><div class="stat-card"><div><div class="stat-val"><?= count($preview['duplicates']) ?></div><div class="stat-lbl">Duplicates</div></div></div></div>
<?php if (!empty($preview['errors'])): ?><div class="alert-banner alert-error" role="alert"><span class="alert-icon">!</span><span class="alert-text"><?= e(implode(' ', $preview['errors'])) ?></span></div><?php endif; ?>
<?php if ($preview['invalid']): ?><div class="table-card" style="margin-top:18px;"><h2>Validation Errors</h2><div class="table-responsive"><table class="data-table"><thead><tr><th>Line</th><th>Enrollment</th><th>Errors</th></tr></thead><tbody><?php foreach($preview['invalid'] as $v): ?><tr><td><?= (int)$v['line'] ?></td><td><?= e($v['data']['enrollment_no'] ?? '') ?></td><td><?= e(implode('; ', $v['errors'])) ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<?php if ($preview['duplicates']): ?><div class="table-card" style="margin-top:18px;"><h2>Duplicate Subject Rows Skipped</h2><div class="table-responsive"><table class="data-table"><thead><tr><th>Line</th><th>Result / Subject Key</th><th>Reason</th></tr></thead><tbody><?php foreach ($preview['duplicates'] as $duplicate): ?><tr><td><?= (int) $duplicate['line'] ?></td><td><?= e($duplicate['key']) ?></td><td><?= e($duplicate['errors']) ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<div class="table-card" style="margin-top:18px;"><h2>Valid Import Preview</h2><div class="table-responsive"><table class="data-table"><thead><tr><th>Enrollment</th><th>Course</th><th>Semester</th><th>Year</th><th>Exam</th><th>Subjects</th><th>Status</th></tr></thead><tbody><?php foreach($preview['valid'] as $v): ?><tr><td><?= e($v['enrollment_no']) ?></td><td><?= e($v['course']) ?></td><td><?= (int)$v['semester'] ?></td><td><?= e($v['academic_year']) ?></td><td><?= e($v['examination_name']) ?></td><td><?= count($v['subjects']) ?></td><td><?= e($v['result_status']) ?></td></tr><?php endforeach; ?></tbody></table></div>
<div class="bulk-result-import-actions">
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="confirm">
        <?= captcha_widget('admin_result_import', 'admin-result-import-captcha') ?>
        <button class="button primary" type="submit" <?= count($preview['invalid']) || !empty($preview['errors']) || !$preview['valid'] ? 'disabled' : '' ?>>Confirm Import</button>
    </form>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="clear">
        <button class="button secondary" type="submit">Clear Preview</button>
    </form>
</div>
<?php if(count($preview['invalid'])):?><p style="color:var(--error);">Invalid rows must be corrected and uploaded again. They will not be imported.</p><?php endif; ?></div>
<?php endif; ?>
</main></div></div><?php require __DIR__.'/../includes/footer.php'; ?>
