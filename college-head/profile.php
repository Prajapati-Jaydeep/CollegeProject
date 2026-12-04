<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/platform_database.php';
require_once __DIR__ . '/../includes/tenant.php';
require_once __DIR__ . '/../includes/branding.php';

require_college_head();

$collegeId = (int) ($_SESSION['college_id'] ?? 0);
$headId = (int) $_SESSION['user_id'];
$tenantPdo = tenant_db();
$platformPdo = platform_db();
$error = '';

$headStmt = $tenantPdo->prepare(
    "SELECT id,full_name,email,phone,designation
     FROM users
     WHERE id=:id AND role='college_head'
     LIMIT 1"
);
$headStmt->execute(['id' => $headId]);
$head = $headStmt->fetch();
if (!$head) {
    throw new RuntimeException('The College Head profile could not be found.');
}

$collegeStmt = $platformPdo->prepare(
    'SELECT college_name,institution_short_name,institution_display_name,tagline,
            logo_path,primary_color,secondary_color
     FROM colleges
     WHERE id=:id
     LIMIT 1'
);
$collegeStmt->execute(['id' => $collegeId]);
$college = $collegeStmt->fetch();
if (!$college) {
    throw new RuntimeException('The college branding record could not be found.');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();

    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $designation = trim((string) ($_POST['designation'] ?? ''));
    $collegeName = trim((string) ($_POST['college_name'] ?? ''));
    $shortName = trim((string) ($_POST['short_name'] ?? ''));
    $tagline = trim((string) ($_POST['tagline'] ?? ''));
    $primaryColor = (string) ($_POST['primary_color'] ?? '');
    $secondaryColor = (string) ($_POST['secondary_color'] ?? '');
    $logoPath = (string) ($college['logo_path'] ?? '');
    $logoUpload = $_FILES['logo'] ?? null;

    if (mb_strlen($fullName, 'UTF-8') < 2 || mb_strlen($fullName, 'UTF-8') > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter your name and a valid email address.';
    } elseif (strlen($email) > 254 || strlen($phone) > 30 || strlen($designation) > 100) {
        $error = 'Check the email, phone, and designation lengths and try again.';
    } elseif ($collegeName === '' || mb_strlen($collegeName, 'UTF-8') > 200 || mb_strlen($shortName, 'UTF-8') > 80) {
        $error = 'Enter the official college or university name.';
    } elseif (strlen($tagline) > 180) {
        $error = 'The tagline must be 180 characters or fewer.';
    } elseif (!preg_match('/^#[0-9A-Fa-f]{6}$/', $primaryColor) || !preg_match('/^#[0-9A-Fa-f]{6}$/', $secondaryColor)) {
        $error = 'Choose valid six-digit hexadecimal theme colors.';
    } else {
        $uploadError = $logoUpload['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($uploadError !== UPLOAD_ERR_NO_FILE) {
            if ($uploadError !== UPLOAD_ERR_OK) {
                $error = 'The logo could not be uploaded.';
            } elseif (($logoUpload['size'] ?? 0) > 2 * 1024 * 1024) {
                $error = 'The logo must not exceed 2 MB.';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file((string) $logoUpload['tmp_name']);
                $image = @getimagesize((string) $logoUpload['tmp_name']);
                if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                    $error = 'The logo must be a JPEG, PNG, or WebP image.';
                } elseif (!$image || $image[0] > 3000 || $image[1] > 3000) {
                    $error = 'The logo image dimensions are invalid.';
                } else {
                    $directory = __DIR__ . '/../uploads/college-branding';
                    if (!is_dir($directory) && !mkdir($directory, 0750, true)) {
                        $error = 'Unable to prepare secure logo storage.';
                    } else {
                        $extension = match ($mime) {
                            'image/jpeg' => 'jpg',
                            'image/png' => 'png',
                            'image/webp' => 'webp',
                        };
                        $filename = 'college-' . bin2hex(random_bytes(12)) . '.' . $extension;
                        if (!move_uploaded_file((string) $logoUpload['tmp_name'], $directory . '/' . $filename)) {
                            $error = 'Unable to store the college logo.';
                        } else {
                            $logoPath = 'uploads/college-branding/' . $filename;
                        }
                    }
                }
            }
        } elseif (!empty($_POST['remove_logo'])) {
            $logoPath = '';
        }

        if ($error === '') {
            try {
                $platformApplicationStmt = $platformPdo->prepare(
                    'SELECT id FROM college_admin_applications
                     WHERE college_id=:college_id AND LOWER(official_email)=:email
                     LIMIT 1'
                );
                $platformApplicationStmt->execute(['college_id' => $collegeId, 'email' => strtolower((string) $head['email'])]);
                $applicationId = (int) $platformApplicationStmt->fetchColumn();
                if ($applicationId <= 0) {
                    throw new RuntimeException('The College Head login record could not be synchronized. Contact the platform administrator.');
                }

                $tenantPdo->beginTransaction();
                $platformPdo->beginTransaction();

                $updateHead = $tenantPdo->prepare(
                    "UPDATE users
                     SET full_name=:full_name,email=:email,phone=:phone,designation=:designation
                     WHERE id=:id AND role='college_head'"
                );
                $updateHead->execute([
                    'full_name' => $fullName,
                    'email' => $email,
                    'phone' => $phone !== '' ? $phone : null,
                    'designation' => $designation !== '' ? $designation : null,
                    'id' => $headId,
                ]);

                $updateApplication = $platformPdo->prepare(
                    'UPDATE college_admin_applications
                     SET full_name=:full_name,official_email=:email,phone=:phone,designation=:designation
                     WHERE id=:id AND college_id=:college_id'
                );
                $updateApplication->execute([
                    'full_name' => $fullName,
                    'email' => $email,
                    'phone' => $phone !== '' ? $phone : null,
                    'designation' => $designation !== '' ? $designation : null,
                    'id' => $applicationId,
                    'college_id' => $collegeId,
                ]);

                $updateCollege = $platformPdo->prepare(
                    'UPDATE colleges
                     SET college_name=:college_name,institution_short_name=:short_name,
                         institution_display_name=:display_name,tagline=:tagline,logo_path=:logo_path,
                         primary_color=:primary_color,secondary_color=:secondary_color
                     WHERE id=:id'
                );
                $updateCollege->execute([
                    'college_name' => $collegeName,
                    'short_name' => $shortName !== '' ? $shortName : null,
                    'display_name' => $shortName !== '' ? $shortName : $collegeName,
                    'tagline' => $tagline !== '' ? $tagline : null,
                    'logo_path' => $logoPath !== '' ? $logoPath : null,
                    'primary_color' => strtoupper($primaryColor),
                    'secondary_color' => strtoupper($secondaryColor),
                    'id' => $collegeId,
                ]);

                $tenantPdo->commit();
                $platformPdo->commit();
                $_SESSION['user_name'] = $fullName;
                $_SESSION['user_email'] = $email;
                $_SESSION['user_phone'] = $phone !== '' ? $phone : null;
                flash_set('success', 'Your profile and college branding have been updated.');
                redirect('college-head/profile.php');
            } catch (RuntimeException $e) {
                if ($tenantPdo->inTransaction()) {
                    $tenantPdo->rollBack();
                }
                if ($platformPdo->inTransaction()) {
                    $platformPdo->rollBack();
                }
                $error = $e->getMessage();
            } catch (PDOException $e) {
                if ($tenantPdo->inTransaction()) {
                    $tenantPdo->rollBack();
                }
                if ($platformPdo->inTransaction()) {
                    $platformPdo->rollBack();
                }
                error_log('College Head profile update failed: ' . $e->getMessage());
                $error = (string) $e->getCode() === '23000'
                    ? 'That email address is already in use in this college.'
                    : 'The profile or branding could not be saved. Please try again.';
            }
        }
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $error !== '') {
    $head['full_name'] = trim((string) ($_POST['full_name'] ?? $head['full_name']));
    $head['email'] = trim((string) ($_POST['email'] ?? $head['email']));
    $head['phone'] = trim((string) ($_POST['phone'] ?? $head['phone']));
    $head['designation'] = trim((string) ($_POST['designation'] ?? $head['designation']));
    $college['college_name'] = trim((string) ($_POST['college_name'] ?? $college['college_name']));
    $college['institution_short_name'] = trim((string) ($_POST['short_name'] ?? $college['institution_short_name']));
    $college['tagline'] = trim((string) ($_POST['tagline'] ?? $college['tagline']));
    $college['primary_color'] = branding_valid_color($_POST['primary_color'] ?? null, '#2E69FF');
    $college['secondary_color'] = branding_valid_color($_POST['secondary_color'] ?? null, '#1F2937');
}

$collegeHeadActive = 'profile';
$title = 'College Head Profile & Branding · CQ2';
require __DIR__ . '/../includes/header.php';
?>
<div class="wrap admin-container">
  <?= flash_render() ?>
  <div class="admin-grid">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <main id="main">
      <h1>College Head Profile &amp; Branding</h1>
      <p>Update your staff profile and the college identity shared across this portal.</p>
      <?php if ($error !== ''): ?><div class="alert-banner alert-error" role="alert"><span class="alert-icon">!</span><span class="alert-text"><?= e($error) ?></span></div><?php endif; ?>
      <form method="POST" enctype="multipart/form-data" class="auth-form table-card">
        <?= csrf_field() ?>
        <h2>College Head profile</h2>
        <div class="student-roster-edit-grid">
          <div class="form-group"><label for="full_name">Full name *</label><input id="full_name" name="full_name" maxlength="150" value="<?= e($head['full_name']) ?>" required></div>
          <div class="form-group"><label for="email">Email *</label><input id="email" type="email" name="email" maxlength="254" value="<?= e($head['email']) ?>" required></div>
          <div class="form-group"><label for="phone">Contact number</label><input id="phone" name="phone" maxlength="30" value="<?= e($head['phone'] ?? '') ?>"></div>
          <div class="form-group"><label for="designation">Designation</label><input id="designation" name="designation" maxlength="100" value="<?= e($head['designation'] ?? '') ?>" placeholder="e.g. Dean, Principal"></div>
          <div class="form-group"><label>Role</label><input value="College Head" readonly></div>
          <div class="form-group"><label>College association</label><input value="<?= e($college['college_name']) ?>" readonly></div>
        </div>

        <h2>College / university identity</h2>
        <div class="student-roster-edit-grid">
          <div class="form-group"><label for="college_name">Official college / university name *</label><input id="college_name" name="college_name" maxlength="200" value="<?= e($college['college_name']) ?>" required></div>
          <div class="form-group"><label for="short_name">Short name</label><input id="short_name" name="short_name" maxlength="80" value="<?= e($college['institution_short_name'] ?? '') ?>"></div>
          <div class="form-group" style="grid-column:1/-1;"><label for="tagline">Tagline</label><input id="tagline" name="tagline" maxlength="180" value="<?= e($college['tagline'] ?? '') ?>" placeholder="A short message shown with your college identity"></div>
          <div class="form-group"><label for="logo">College logo (JPEG, PNG or WebP; max 2 MB)</label><input id="logo" type="file" name="logo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
            <?php if (!empty($college['logo_path'])): ?><small class="form-hint">A logo is currently set. <label><input type="checkbox" name="remove_logo" value="1"> Remove logo and use short-name initials</label></small><?php endif; ?>
          </div>
          <div class="form-group"><label for="primary_color">Primary theme color</label><input id="primary_color" type="color" name="primary_color" value="<?= e(branding_valid_color($college['primary_color'] ?? null, '#2E69FF')) ?>"></div>
          <div class="form-group"><label for="secondary_color">Accent / secondary color</label><input id="secondary_color" type="color" name="secondary_color" value="<?= e(branding_valid_color($college['secondary_color'] ?? null, '#1F2937')) ?>"></div>
        </div>
        <button class="button primary" type="submit">Save profile and branding</button>
      </form>
    </main>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
