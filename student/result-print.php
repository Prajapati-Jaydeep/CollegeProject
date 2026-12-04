<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/result_helpers.php';
require_once __DIR__ . '/../includes/branding.php';

require_login();
$currentUser = current_user();
$id = (int) ($_GET['id'] ?? 0);
if (!is_student() || !$currentUser['allowed_student_id'] || $id <= 0) {
    http_response_code(403);
    exit('Access denied.');
}
$pdo = db();
$stmt = $pdo->prepare(
    'SELECT sr.*, s.full_name, s.enrollment_no
     FROM student_results sr JOIN allowed_students s ON s.id = sr.student_id
     WHERE sr.id = :id AND sr.student_id = :student_id'
);
$stmt->execute(['id' => $id, 'student_id' => $currentUser['allowed_student_id']]);
$result = $stmt->fetch();
if (!$result || !result_is_visible($result)) {
    http_response_code(404);
    exit('Result is unavailable.');
}
$marksStmt = $pdo->prepare('SELECT * FROM result_subject_marks WHERE student_result_id = :id ORDER BY id');
$marksStmt->execute(['id' => $id]);
$marks = $marksStmt->fetchAll();
$collegeBranding = current_college_branding();
?>
<!doctype html>
<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Result — <?= e($result['enrollment_no']) ?></title>
<style>
body{font-family:Arial,sans-serif;color:var(--college-accent,#172033);margin:24px}.sheet{max-width:900px;margin:auto;border:1px solid #d7dee8;padding:28px}.center{text-align:center}.muted{color:#64748b}.college-logo{display:block;width:64px;height:64px;object-fit:contain;margin:0 auto 8px}.college-tagline{margin:0 0 8px;color:#64748b}.grid{display:grid;grid-template-columns:1fr 1fr;gap:8px 24px;margin:18px 0}.grid div{border-bottom:1px solid #edf1f5;padding:6px 0}table{width:100%;border-collapse:collapse;font-size:12px}th,td{border:1px solid #d7dee8;padding:7px;text-align:left}th{background:var(--primary-light,#eef4ff)}.summary{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-top:16px}.summary div{border:1px solid #d7dee8;padding:10px;text-align:center}@media print{body{margin:0}.sheet{border:0}.no-print{display:none}}@media(max-width:600px){body{margin:8px}.sheet{padding:12px}.grid,.summary{grid-template-columns:1fr 1fr}.table-wrap{overflow-x:auto}}
</style></head><body style="<?= e(branding_css_variables($collegeBranding)) ?>">
<div class="sheet">
<div class="center">
<?php if ($collegeBranding['logo_url']): ?><img class="college-logo" src="<?= e($collegeBranding['logo_url']) ?>" alt=""><?php endif; ?>
<strong>Q2 - COLLEGE ACADEMIC COMMUNITY PORTAL</strong>
<h1 style="margin:8px 0 2px;"><?= e($collegeBranding['name']) ?></h1>
<p class="college-tagline"><?= e($collegeBranding['tagline']) ?></p>
<div class="muted"><?= e($result['examination_name']) ?></div>
</div>
<div class="grid">
<div><strong>Student:</strong> <?= e($result['full_name']) ?></div><div><strong>Enrollment:</strong> <?= e($result['enrollment_no']) ?></div>
<div><strong>Course:</strong> <?= e($result['course']) ?></div><div><strong>Semester:</strong> <?= (int) $result['semester'] ?></div>
<div><strong>Academic Year:</strong> <?= e($result['academic_year']) ?></div><div><strong>Declaration Date:</strong> <?= e(!empty($result['declaration_date']) ? date('d M Y', strtotime($result['declaration_date'])) : '—') ?></div>
</div>
<div class="table-wrap"><table><thead><tr><th>Code</th><th>Subject</th><th>Internal</th><th>External</th><th>Practical</th><th>Total</th><th>Credits</th><th>Grade</th><th>Points</th></tr></thead><tbody>
<?php foreach ($marks as $mark): ?><tr><td><?= e($mark['subject_code']) ?></td><td><?= e($mark['subject_name']) ?></td><td><?= e((string) ($mark['internal_marks'] ?? '—')) ?></td><td><?= e((string) ($mark['external_marks'] ?? '—')) ?></td><td><?= e((string) ($mark['practical_marks'] ?? '—')) ?></td><td><?= e((string) ($mark['total_marks'] ?? '—')) ?></td><td><?= e((string) $mark['credits']) ?></td><td><?= e((string) ($mark['grade'] ?? '—')) ?></td><td><?= e((string) ($mark['grade_points'] ?? '—')) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<div class="summary"><div><strong><?= e((string) ($result['total_marks'] ?? '—')) ?> / <?= e((string) ($result['maximum_marks'] ?? '—')) ?></strong><br><small>Total Marks</small></div><div><strong><?= e((string) ($result['percentage'] ?? '—')) ?>%</strong><br><small>Percentage</small></div><div><strong><?= e((string) ($result['sgpa'] ?? '—')) ?></strong><br><small>SGPA</small></div><div><strong><?= e((string) ($result['cgpa'] ?? '—')) ?></strong><br><small>CGPA</small></div></div>
<p><strong>Result Status:</strong> <?= e($result['result_status']) ?></p>
<?php if (!empty($result['backlog_subjects'])): ?><p><strong>Backlogs:</strong> <?= e($result['backlog_subjects']) ?></p><?php endif; ?>
<p class="muted" style="font-size:11px;">Q2 result document. This document should be used with the official university records where required.</p>
<button class="no-print" onclick="window.print()" style="padding:10px 16px;">Print / Save as PDF</button>
</div></body></html>
