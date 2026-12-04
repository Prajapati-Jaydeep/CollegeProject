<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/platform_database.php';
require_once __DIR__ . '/includes/platform.php';

$error = '';
$reference = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();

    $collegeName = trim((string) ($_POST['college_name'] ?? ''));
    $institutionType = trim((string) ($_POST['institution_type'] ?? ''));
    $officialEmail = strtolower(trim((string) ($_POST['official_email'] ?? '')));
    $headName = trim((string) ($_POST['head_name'] ?? ''));
    $headEmail = strtolower(trim((string) ($_POST['head_email'] ?? '')));
    $headPassword = (string) ($_POST['head_password'] ?? '');
    $headConfirm = (string) ($_POST['head_confirm_password'] ?? '');
    $primaryColor = (string) ($_POST['primary_color'] ?? '#2E69FF');
    $secondaryColor = (string) ($_POST['secondary_color'] ?? '#1F2937');
    $tagline = trim((string) ($_POST['tagline'] ?? ''));

    if ($collegeName === '' || mb_strlen($collegeName, 'UTF-8') > 200 || $institutionType === '' || !filter_var($officialEmail, FILTER_VALIDATE_EMAIL)) {
        $error = 'Provide the institution name, type, and a valid official email.';
    } elseif (mb_strlen($tagline, 'UTF-8') > 180) {
        $error = 'The institution tagline must be 180 characters or fewer.';
    } elseif ($headName === '' || !filter_var($headEmail, FILTER_VALIDATE_EMAIL)) {
        $error = 'Provide the proposed Head Admin name and official email.';
    } elseif (strlen($headPassword) < 12 || !hash_equals($headPassword, $headConfirm)) {
        $error = 'Use a 12-character password and confirm it correctly.';
    } elseif (!preg_match('/^#[0-9A-Fa-f]{6}$/', $primaryColor) || !preg_match('/^#[0-9A-Fa-f]{6}$/', $secondaryColor)) {
        $error = 'Brand colors must use valid hexadecimal values.';
    } else {
        $logoPath = null;
        if (isset($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['logo'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $error = 'The college logo could not be uploaded.';
            } elseif ($file['size'] > 2 * 1024 * 1024) {
                $error = 'The college logo must not exceed 2 MB.';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']);
                if (!in_array($mime, ['image/jpeg','image/png','image/webp'], true)) {
                    $error = 'The logo must be a JPEG, PNG, or WebP image.';
                } else {
                    $image = @getimagesize($file['tmp_name']);
                    if (!$image || $image[0] > 3000 || $image[1] > 3000) {
                        $error = 'The logo image dimensions are invalid.';
                    } else {
                        $directory = __DIR__ . '/uploads/college-registration';
                        if (!is_dir($directory) && !mkdir($directory, 0750, true)) {
                            $error = 'Unable to prepare secure logo storage.';
                        } else {
                            $extension = match ($mime) {
                                'image/jpeg' => 'jpg',
                                'image/png' => 'png',
                                'image/webp' => 'webp',
                            };
                            $filename = 'college-' . bin2hex(random_bytes(12)) . '.' . $extension;
                            if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $filename)) {
                                $error = 'Unable to store the college logo.';
                            } else {
                                $logoPath = 'uploads/college-registration/' . $filename;
                            }
                        }
                    }
                }
            }
        }

        if ($error === '') {
            try {
                $pdo = platform_db();
                $pdo->beginTransaction();
                $reference = 'CQ2-' . strtoupper(bin2hex(random_bytes(5)));
                $uuid = platform_uuid();
                $stmt = $pdo->prepare(
                    'INSERT INTO colleges
                     (college_uuid,college_code,college_name,institution_type,institution_short_name,
                      institution_display_name,tagline,official_email,phone,website,established_year,country,state,city,
                      address,postal_code,accreditation_id,logo_path,
                      primary_color,secondary_color,registration_status,activation_status,registration_reference)
                     VALUES (:uuid,:code,:name,:type,:short_name,:display_name,:tagline,:official_email,:phone,:website,
                             :established_year,:country,:state,:city,:address,:postal_code,:accreditation_id,
                             :logo_path,:primary_color,:secondary_color,"PENDING_APPROVAL","INACTIVE",:reference)'
                );
                $stmt->execute([
                    'uuid' => $uuid,
                    'code' => college_code($collegeName),
                    'name' => $collegeName,
                    'type' => $institutionType,
                    'short_name' => trim((string) ($_POST['short_name'] ?? '')),
                    'display_name' => trim((string) ($_POST['display_name'] ?? $collegeName)),
                    'tagline' => $tagline !== '' ? $tagline : null,
                    'official_email' => $officialEmail,
                    'phone' => trim((string) ($_POST['phone'] ?? '')),
                    'website' => trim((string) ($_POST['website'] ?? '')),
                    'established_year' => ((int) ($_POST['established_year'] ?? 0)) ?: null,
                    'country' => trim((string) ($_POST['country'] ?? '')),
                    'state' => trim((string) ($_POST['state'] ?? '')),
                    'city' => trim((string) ($_POST['city'] ?? '')),
                    'address' => trim((string) ($_POST['address'] ?? '')),
                    'postal_code' => trim((string) ($_POST['postal_code'] ?? '')),
                    'accreditation_id' => trim((string) ($_POST['accreditation_id'] ?? '')),
                    'logo_path' => $logoPath,
                    'primary_color' => strtoupper($primaryColor),
                    'secondary_color' => strtoupper($secondaryColor),
                    'reference' => $reference,
                ]);
                $collegeId = (int) $pdo->lastInsertId();

                $application = $pdo->prepare(
                    'INSERT INTO college_admin_applications
                     (college_id,full_name,designation,employee_id,official_email,phone,password_hash,verification_status)
                     VALUES (:college_id,:full_name,:designation,:employee_id,:email,:phone,:password_hash,"PENDING")'
                );
                $application->execute([
                    'college_id' => $collegeId,
                    'full_name' => $headName,
                    'designation' => trim((string) ($_POST['head_designation'] ?? '')),
                    'employee_id' => trim((string) ($_POST['head_employee_id'] ?? '')),
                    'email' => $headEmail,
                    'phone' => trim((string) ($_POST['head_phone'] ?? '')),
                    'password_hash' => password_hash($headPassword, PASSWORD_DEFAULT),
                ]);

                $pdo->commit();
                platform_audit(null, $collegeId, 'COLLEGE_REGISTRATION_SUBMITTED', ['reference' => $reference]);
                flash_set('success', 'Registration submitted. Reference: ' . $reference);
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('CQ2 college registration failed: ' . $e->getMessage());
                $error = 'The registration could not be submitted. Please try again.';
            }
        }
    }
}

$title = 'Register a College — CQ2';
require __DIR__ . '/includes/header.php';
?>
<main class="wrap auth-wrap" id="main">
  <section class="auth-card" style="max-width:820px;width:100%;">
    <div class="auth-card-header">
      <span class="auth-badge">COLLEGE REGISTRATION</span>
      <h1>Bring your institution to CQ2</h1>
      <p class="auth-sub">Submit the institution and proposed Head Admin details for platform review.</p>
    </div>
    <?= flash_render() ?>
    <?php if ($error !== ''): ?><div class="alert-banner alert-error"><span class="alert-icon">!</span><span class="alert-text"><?= e($error) ?></span></div><?php endif; ?>
    <?php if ($reference !== ''): ?>
      <div class="alert-banner alert-success"><span class="alert-icon">✓</span><span class="alert-text">Registration submitted successfully. Your reference number is <strong><?= e($reference) ?></strong>.</span></div>
    <?php endif; ?>
    <form method="POST" enctype="multipart/form-data" class="auth-form">
      <?= csrf_field() ?>
      <h2>1. Institution information</h2>
      <div class="student-roster-edit-grid">
        <div class="form-group"><label for="college_name">Official College / University Name *</label><input id="college_name" name="college_name" maxlength="200" required></div>
        <div class="form-group"><label for="institution_type">Institution Type *</label><select id="institution_type" name="institution_type" required><option value="">Select</option><option>College</option><option>University</option><option>Institute</option><option>Other</option></select></div>
        <div class="form-group"><label for="official_email">Official Institution Email *</label><input id="official_email" type="email" name="official_email" required></div>
        <div class="form-group"><label for="phone">Contact Number</label><input id="phone" name="phone"></div>
        <div class="form-group"><label for="website">Website</label><input id="website" type="url" name="website"></div>
        <div class="form-group"><label for="established_year">Established Year</label><input id="established_year" type="number" name="established_year" min="1000" max="<?= date('Y') ?>"></div>
        <div class="form-group"><label for="country">Country</label><input id="country" name="country"></div>
        <div class="form-group"><label for="state">State</label><input id="state" name="state"></div>
        <div class="form-group"><label for="city">City</label><input id="city" name="city"></div>
        <div class="form-group"><label for="postal_code">Postal Code</label><input id="postal_code" name="postal_code"></div>
        <div class="form-group" style="grid-column:1/-1;"><label for="address">Complete Address</label><textarea id="address" name="address" rows="3"></textarea></div>
        <div class="form-group"><label for="accreditation_id">Registration / Accreditation ID</label><input id="accreditation_id" name="accreditation_id"></div>
      </div>

      <h2>2. College branding</h2>
      <div class="student-roster-edit-grid">
        <div class="form-group"><label for="short_name">Institution Short Name</label><input id="short_name" name="short_name" maxlength="80"></div>
        <div class="form-group"><label for="display_name">Institution Display Name</label><input id="display_name" name="display_name" maxlength="200"></div>
        <div class="form-group" style="grid-column:1/-1;"><label for="tagline">Institution Tagline</label><input id="tagline" name="tagline" maxlength="180"></div>
        <div class="form-group"><label for="primary_color">Primary Brand Color</label><input id="primary_color" type="color" name="primary_color" value="#2E69FF"></div>
        <div class="form-group"><label for="secondary_color">Secondary Brand Color</label><input id="secondary_color" type="color" name="secondary_color" value="#1F2937"></div>
        <div class="form-group" style="grid-column:1/-1;"><label for="logo">College Logo (JPEG, PNG or WebP; max 2 MB)</label><input id="logo" type="file" name="logo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"></div>
      </div>

      <h2>3. Proposed College Head Admin</h2>
      <div class="student-roster-edit-grid">
        <div class="form-group"><label for="head_name">Full Name *</label><input id="head_name" name="head_name" required></div>
        <div class="form-group"><label for="head_designation">Official Designation</label><input id="head_designation" name="head_designation"></div>
        <div class="form-group"><label for="head_employee_id">Employee ID</label><input id="head_employee_id" name="head_employee_id"></div>
        <div class="form-group"><label for="head_email">Official College Email *</label><input id="head_email" type="email" name="head_email" required></div>
        <div class="form-group"><label for="head_phone">Phone Number</label><input id="head_phone" name="head_phone"></div>
        <div class="form-group"><label for="head_password">Password *</label><input id="head_password" type="password" name="head_password" minlength="12" required autocomplete="new-password"></div>
        <div class="form-group"><label for="head_confirm_password">Confirm Password *</label><input id="head_confirm_password" type="password" name="head_confirm_password" minlength="12" required autocomplete="new-password"></div>
      </div>

      <button type="submit" class="button primary">Submit for review</button>
    </form>
  </section>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
