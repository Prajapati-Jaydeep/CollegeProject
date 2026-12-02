<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/attendance_helpers.php';

require_student();
if (is_admin()) {
    redirect('admin/attendance.php');
}
$currentUser = current_user();
$studentId = (int) ($currentUser['allowed_student_id'] ?? 0);
if ($studentId <= 0) {
    http_response_code(403);
    exit('Your account is not linked to an official student record.');
}

$pdo = db();
$thresholds = attendance_thresholds($pdo);
$studentStmt = $pdo->prepare(
    'SELECT s.id, s.enrollment_no, s.full_name AS roster_name, s.course, s.semester,
            u.full_name AS display_name
     FROM allowed_students s
     JOIN users u ON u.allowed_student_id = s.id AND u.id = :user_id AND u.role = "student"
     WHERE s.id = :student_id LIMIT 1'
);
$studentStmt->execute(['user_id' => $currentUser['id'], 'student_id' => $studentId]);
$student = $studentStmt->fetch();
if (!$student) {
    http_response_code(403);
    exit('Attendance is unavailable for this account.');
}

$periodStmt = $pdo->prepare(
    'SELECT i.id, i.period_name, i.period_type, i.period_start, i.period_end, i.academic_year,
            i.semester, i.import_mode, i.is_current, i.uploaded_at, COUNT(r.id) AS subject_count
     FROM attendance_imports i
     JOIN attendance_import_rows r ON r.import_id = i.id AND r.student_id = :student_id AND r.is_valid = 1
     WHERE i.is_current = 1
     GROUP BY i.id, i.period_name, i.period_type, i.period_start, i.period_end,
              i.academic_year, i.semester, i.import_mode, i.is_current, i.uploaded_at
     ORDER BY i.period_end DESC, i.uploaded_at DESC'
);
$periodStmt->execute(['student_id' => $studentId]);
$periods = $periodStmt->fetchAll();

$requestedImportId = (int) ($_GET['import_id'] ?? 0);
$selectedImport = null;
if ($requestedImportId > 0) {
    $selectedStmt = $pdo->prepare(
        'SELECT i.*
         FROM attendance_imports i
         JOIN attendance_import_rows r ON r.import_id = i.id AND r.student_id = :student_id AND r.is_valid = 1
         WHERE i.id = :import_id LIMIT 1'
    );
    $selectedStmt->execute(['student_id' => $studentId, 'import_id' => $requestedImportId]);
    $selectedImport = $selectedStmt->fetch() ?: null;
}
if (!$selectedImport && $periods) {
    $selectedImport = $periods[0];
}

$rows = [];
if ($selectedImport) {
    $rowsStmt = $pdo->prepare(
        'SELECT r.id AS row_id, r.subject_id, r.subject_name, r.theory_attended, r.theory_total,
                r.practical_attended, r.practical_total, i.period_name, i.period_start, i.period_end,
                i.academic_year, i.semester, i.import_mode, i.uploaded_at
         FROM attendance_import_rows r
         JOIN attendance_imports i ON i.id = r.import_id
         WHERE r.import_id = :import_id AND r.student_id = :student_id AND r.is_valid = 1
         ORDER BY r.subject_name'
    );
    $rowsStmt->execute(['import_id' => (int) $selectedImport['id'], 'student_id' => $studentId]);
    $rows = $rowsStmt->fetchAll();
}

$selectedSubjectId = (int) ($_GET['subject_id'] ?? 0);
$selectedSubject = null;
foreach ($rows as $row) {
    if ($selectedSubjectId > 0 && (int) $row['subject_id'] === $selectedSubjectId) {
        $selectedSubject = $row;
        break;
    }
}
$history = [];
if ($selectedSubject && $selectedImport) {
    $historyStmt = $pdo->prepare(
        'SELECT r.theory_attended, r.theory_total, r.practical_attended, r.practical_total,
                i.id AS import_id, i.period_name, i.period_start, i.period_end, i.import_mode, i.uploaded_at
         FROM attendance_import_rows r
         JOIN attendance_imports i ON i.id = r.import_id
         WHERE r.student_id = :student_id AND r.subject_id = :subject_id AND r.is_valid = 1
           AND i.academic_year = :academic_year AND i.semester = :semester
           AND i.import_mode = :import_mode AND i.is_current = 1
         ORDER BY i.period_end ASC, i.uploaded_at ASC'
    );
    $historyStmt->execute([
        'student_id' => $studentId,
        'subject_id' => $selectedSubjectId,
        'academic_year' => $selectedImport['academic_year'],
        'semester' => $selectedImport['semester'],
        'import_mode' => $selectedImport['import_mode'],
    ]);
    $history = $historyStmt->fetchAll();
}

$totals = [
    'theory_attended' => 0, 'theory_total' => 0,
    'practical_attended' => 0, 'practical_total' => 0,
];
foreach ($rows as $row) {
    foreach (['theory', 'practical'] as $type) {
        $attendedKey = $type . '_attended';
        $totalKey = $type . '_total';
        if ($row[$attendedKey] !== null && $row[$totalKey] !== null) {
            $totals[$attendedKey] += (int) $row[$attendedKey];
            $totals[$totalKey] += (int) $row[$totalKey];
        }
    }
}
$theoryPercentage = attendance_percentage($totals['theory_attended'], $totals['theory_total']);
$practicalPercentage = attendance_percentage($totals['practical_attended'], $totals['practical_total']);
$totalAttended = $totals['theory_attended'] + $totals['practical_attended'];
$totalLectures = $totals['theory_total'] + $totals['practical_total'];
$overallPercentage = attendance_percentage($totalAttended, $totalLectures);
$belowCount = 0;
foreach ($rows as $row) {
    $subjectTheory = attendance_percentage($row['theory_attended'] === null ? null : (int) $row['theory_attended'], $row['theory_total'] === null ? null : (int) $row['theory_total']);
    $subjectPractical = attendance_percentage($row['practical_attended'] === null ? null : (int) $row['practical_attended'], $row['practical_total'] === null ? null : (int) $row['practical_total']);
    if (($subjectTheory !== null && $subjectTheory < $thresholds['minimum']) || ($subjectPractical !== null && $subjectPractical < $thresholds['minimum'])) {
        $belowCount++;
    }
}

$activePage = 'attendance';
$title = 'My Attendance · Q2';
require __DIR__ . '/../includes/header.php';
?>
<div class="wrap app-container">
    <?= flash_render() ?>
    <div class="app-3col-grid">
        <?php require __DIR__ . '/../includes/sidebar.php'; ?>
        <main id="main" class="feed-main">
            <div class="feed-header">
                <div>
                    <span class="auth-badge">ACADEMIC RECORD</span>
                    <h1>My Attendance</h1>
                    <p class="attendance-subtitle"><?= e($student['display_name']) ?> · <?= e($student['course']) ?> · Semester <?= (int) $student['semester'] ?></p>
                </div>
            </div>

            <?php if (!$selectedImport): ?>
                <div class="empty-state attendance-empty">
                    <h2>No attendance data yet</h2>
                    <p>Attendance will appear here after your college administrator imports a report linked to your enrollment number.</p>
                </div>
            <?php else: ?>
                <form method="get" class="form-card attendance-period-filter">
                    <label for="attendance-period-select">Attendance period</label>
                    <select id="attendance-period-select" name="import_id" onchange="this.form.submit()">
                        <?php foreach ($periods as $period): ?>
                            <option value="<?= (int) $period['id'] ?>" <?= (int) $selectedImport['id'] === (int) $period['id'] ? 'selected' : '' ?>>
                                <?= e($period['period_name']) ?> · <?= e($period['academic_year']) ?> · <?= e($period['import_mode']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>

                <div class="attendance-period-notice">
                    <strong><?= e($selectedImport['period_name']) ?> · <?= e($selectedImport['academic_year']) ?> · Semester <?= (int) $selectedImport['semester'] ?></strong>
                    <span><?= $selectedImport['import_mode'] === 'CUMULATIVE' ? 'Cumulative snapshot through ' . e(date('M j, Y', strtotime($selectedImport['period_end']))) . '. Totals are not added to earlier snapshots.' : 'Attendance recorded for this period only.' ?></span>
                    <small>Last updated <?= e(date('M j, Y g:i A', strtotime($selectedImport['uploaded_at']))) ?> · Minimum threshold <?= e(number_format($thresholds['minimum'], 2)) ?>%</small>
                </div>

                <?php if ($selectedSubject): ?>
                    <?php
                    $subjectTheoryPct = attendance_percentage($selectedSubject['theory_attended'] === null ? null : (int) $selectedSubject['theory_attended'], $selectedSubject['theory_total'] === null ? null : (int) $selectedSubject['theory_total']);
                    $subjectPracticalPct = attendance_percentage($selectedSubject['practical_attended'] === null ? null : (int) $selectedSubject['practical_attended'], $selectedSubject['practical_total'] === null ? null : (int) $selectedSubject['practical_total']);
                    $subjectAttended = (int) ($selectedSubject['theory_attended'] ?? 0) + (int) ($selectedSubject['practical_attended'] ?? 0);
                    $subjectTotal = (int) ($selectedSubject['theory_total'] ?? 0) + (int) ($selectedSubject['practical_total'] ?? 0);
                    $subjectOverall = attendance_percentage($subjectAttended, $subjectTotal);
                    $subjectRates = array_values(array_filter([$subjectTheoryPct, $subjectPracticalPct], static fn($rate): bool => $rate !== null));
                    $subjectStatus = attendance_status($subjectRates ? min($subjectRates) : null, $thresholds['minimum'], $thresholds['critical']);
                    ?>
                    <section class="table-card attendance-subject-detail">
                        <div class="table-header">
                            <div><h2><?= e($selectedSubject['subject_name']) ?></h2><p><?= e($selectedImport['period_name']) ?> · <?= e($selectedImport['import_mode']) ?> records</p></div>
                            <span class="attendance-status attendance-status-<?= strtolower($subjectStatus) ?>"><?= e(str_replace('_', ' ', $subjectStatus)) ?></span>
                        </div>
                        <div class="attendance-detail-grid">
                            <?php foreach ([
                                ['Theory', $selectedSubject['theory_attended'], $selectedSubject['theory_total'], $subjectTheoryPct],
                                ['Practical', $selectedSubject['practical_attended'], $selectedSubject['practical_total'], $subjectPracticalPct],
                            ] as [$label, $attended, $conducted, $percentage]): ?>
                                <article class="attendance-type-card">
                                    <h3><?= e($label) ?></h3>
                                    <p class="attendance-fraction"><?= $attended === null || $conducted === null ? 'Not included' : (int) $attended . ' / ' . (int) $conducted . ' sessions' ?></p>
                                    <strong><?= $percentage === null ? '—' : number_format($percentage, 2) . '%' ?></strong>
                                    <?php if ($percentage !== null): ?>
                                        <div class="attendance-progress" role="progressbar" aria-label="<?= e($label) ?> attendance" aria-valuenow="<?= e((string) $percentage) ?>" aria-valuemin="0" aria-valuemax="100">
                                            <span class="<?= $percentage < $thresholds['minimum'] ? 'is-low' : ($percentage <= $thresholds['minimum'] + 5 ? 'is-near' : '') ?>" style="width:<?= e((string) min(100, max(0, $percentage))) ?>%"></span>
                                        </div>
                                        <?php if ($percentage < $thresholds['minimum'] && $conducted > 0): ?>
                                            <?php $needed = attendance_required_consecutive((int) $attended, (int) $conducted, $thresholds['minimum']); ?>
                                            <small><?= $needed === null ? 'Threshold recovery estimate unavailable.' : 'Attend the next ' . $needed . ' consecutive sessions to reach the minimum (assuming no absences).' ?></small>
                                        <?php else: ?><small>Minimum required: <?= e(number_format($thresholds['minimum'], 2)) ?>%</small><?php endif; ?>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                        <div class="attendance-overall-line"><strong>Combined:</strong> <?= $subjectAttended ?> / <?= $subjectTotal ?> sessions · <?= $subjectOverall === null ? '—' : number_format($subjectOverall, 2) . '%' ?> <small>(attended theory + practical divided by total theory + practical sessions)</small></div>
                        <a class="button secondary compact" href="<?= e(path_to('student/attendance.php?import_id=' . (int) $selectedImport['id'])) ?>">Back to all subjects</a>
                    </section>

                    <section class="table-card attendance-history-panel">
                        <h2>Attendance History</h2>
                        <p>History is shown only for the same academic year, semester, and import mode.</p>
                        <?php if (!$history): ?><p>No other period history is available for this subject.</p><?php else: ?>
                            <div class="attendance-trend-list">
                                <?php foreach ($history as $historyRow):
                                    $historicAttended = (int) ($historyRow['theory_attended'] ?? 0) + (int) ($historyRow['practical_attended'] ?? 0);
                                    $historicTotal = (int) ($historyRow['theory_total'] ?? 0) + (int) ($historyRow['practical_total'] ?? 0);
                                    $historicPercentage = attendance_percentage($historicAttended, $historicTotal);
                                ?>
                                    <a class="attendance-trend-row" href="<?= e(path_to('student/attendance.php?import_id=' . (int) $historyRow['import_id'] . '&subject_id=' . $selectedSubjectId)) ?>">
                                        <span><?= e($historyRow['period_name']) ?></span><span><?= $historicAttended ?> / <?= $historicTotal ?></span><strong><?= $historicPercentage === null ? '—' : number_format($historicPercentage, 2) . '%' ?></strong>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php else: ?>
                    <section class="stat-grid attendance-overview-grid">
                        <article class="stat-card attendance-overview-card"><div><div class="stat-val"><?= $overallPercentage === null ? '—' : number_format($overallPercentage, 2) . '%' ?></div><div class="stat-lbl">Weighted Overall</div></div></article>
                        <article class="stat-card attendance-overview-card"><div><div class="stat-val"><?= $totalAttended ?> / <?= $totalLectures ?></div><div class="stat-lbl">Sessions Attended</div></div></article>
                        <article class="stat-card attendance-overview-card"><div><div class="stat-val"><?= $belowCount ?></div><div class="stat-lbl">Subjects Below Minimum</div></div></article>
                        <article class="stat-card attendance-overview-card"><div><div class="stat-val"><?= $theoryPercentage === null ? '—' : number_format($theoryPercentage, 2) . '%' ?></div><div class="stat-lbl">Theory Attendance</div></div></article>
                        <article class="stat-card attendance-overview-card"><div><div class="stat-val"><?= $practicalPercentage === null ? '—' : number_format($practicalPercentage, 2) . '%' ?></div><div class="stat-lbl">Practical Attendance</div></div></article>
                    </section>
                    <p class="attendance-calculation-note">Overall is weighted: total attended theory and practical sessions ÷ total conducted theory and practical sessions. Percentages are not averaged. Components with zero or missing totals are not evaluated.</p>
                    <section class="q-card-list attendance-subject-list">
                        <?php foreach ($rows as $row):
                            $rowTheory = attendance_percentage($row['theory_attended'] === null ? null : (int) $row['theory_attended'], $row['theory_total'] === null ? null : (int) $row['theory_total']);
                            $rowPractical = attendance_percentage($row['practical_attended'] === null ? null : (int) $row['practical_attended'], $row['practical_total'] === null ? null : (int) $row['practical_total']);
                            $subjectRates = array_values(array_filter([$rowTheory, $rowPractical], static fn($value): bool => $value !== null));
                            $rowStatus = attendance_status($subjectRates ? min($subjectRates) : null, $thresholds['minimum'], $thresholds['critical']);
                            $rowAttended = (int) ($row['theory_attended'] ?? 0) + (int) ($row['practical_attended'] ?? 0);
                            $rowConducted = (int) ($row['theory_total'] ?? 0) + (int) ($row['practical_total'] ?? 0);
                            $rowOverall = attendance_percentage($rowAttended, $rowConducted);
                        ?>
                            <article class="table-card attendance-subject-card">
                                <div class="table-header"><div><h2><?= e($row['subject_name']) ?></h2><p>Theory <?= e((string) ($row['theory_attended'] ?? '—')) ?>/<?= e((string) ($row['theory_total'] ?? '—')) ?> · Practical <?= e((string) ($row['practical_attended'] ?? '—')) ?>/<?= e((string) ($row['practical_total'] ?? '—')) ?></p></div><span class="attendance-status attendance-status-<?= strtolower($rowStatus) ?>"><?= e(str_replace('_', ' ', $rowStatus)) ?></span></div>
                                <div class="attendance-subject-summary">
                                    <div><small>Theory</small><strong><?= $rowTheory === null ? '—' : number_format($rowTheory, 2) . '%' ?></strong></div>
                                    <div><small>Practical</small><strong><?= $rowPractical === null ? '—' : number_format($rowPractical, 2) . '%' ?></strong></div>
                                    <div><small>Combined weighted</small><strong><?= $rowOverall === null ? '—' : number_format($rowOverall, 2) . '%' ?></strong></div>
                                    <a class="button secondary compact" href="<?= e(path_to('student/attendance.php?import_id=' . (int) $selectedImport['id'] . '&subject_id=' . (int) $row['subject_id'])) ?>">View details</a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </section>
                <?php endif; ?>
            <?php endif; ?>
        </main>
        <?php require __DIR__ . '/../includes/right-sidebar.php'; ?>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
