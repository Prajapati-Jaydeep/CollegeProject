<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/platform_database.php';
require_once __DIR__ . '/tenant.php';
require_once __DIR__ . '/../config/mail_config.php';

function password_reset_normalize_role(string $role): ?string
{
    return in_array($role, ['student', 'admin'], true) ? $role : null;
}

function password_reset_find_account(string $email, string $role, ?int $collegeId = null): ?array
{
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || password_reset_normalize_role($role) === null) {
        return null;
    }

    if ($role === 'student') {
        $preferredCollegeId = $collegeId !== null && $collegeId > 0 ? $collegeId : null;
        $rosterMatches = student_roster_matches_by_email($email, $preferredCollegeId);
        if (count($rosterMatches) !== 1) {
            return null;
        }

        $rosterMatch = $rosterMatches[0];
        $student = $rosterMatch['student'];
        if (!(bool) $student['is_registered']) {
            return null;
        }

        $resolvedCollegeId = (int) $rosterMatch['college_id'];
        $pdo = tenant_db_for_college_id($resolvedCollegeId);
        $stmt = $pdo->prepare(
            'SELECT id,email,role
             FROM users
             WHERE LOWER(TRIM(email))=:email
               AND allowed_student_id=:allowed_student_id
               AND role="student"
               AND is_active=1
             LIMIT 1'
        );
        $stmt->execute([
            'email' => $email,
            'allowed_student_id' => (int) $student['id'],
        ]);
        $user = $stmt->fetch();
        return $user ? [
            'pdo' => $pdo,
            'user_id' => (int) $user['id'],
            'email' => $email,
            'role' => $role,
            'college_id' => $resolvedCollegeId,
        ] : null;
    }

    $platform = platform_db();
    $indexedAdminQuery = $platform->prepare(
        'SELECT DISTINCT a.college_id
         FROM tenant_admin_accounts a
         JOIN colleges c ON c.id=a.college_id
         JOIN tenant_database_registry r ON r.college_id=c.id
         WHERE LOWER(TRIM(a.email))=:email
           AND c.registration_status="APPROVED"
           AND c.activation_status="ACTIVE"
           AND r.provisioning_status="SUCCESS"'
    );
    $indexedAdminQuery->execute(['email' => $email]);
    $indexedCollegeIds = array_map('intval', $indexedAdminQuery->fetchAll(PDO::FETCH_COLUMN));

    $applicationQuery = $platform->prepare(
        'SELECT DISTINCT c.id
         FROM college_admin_applications a
         JOIN colleges c ON c.id=a.college_id
         JOIN tenant_database_registry r ON r.college_id=c.id
         WHERE LOWER(TRIM(a.official_email))=:email
           AND a.password_hash IS NOT NULL
           AND a.verification_status IN ("VERIFIED","ACTIVE")
           AND c.registration_status="APPROVED"
           AND c.activation_status="ACTIVE"
           AND r.provisioning_status="SUCCESS"'
    );
    $applicationQuery->execute(['email' => $email]);
    $applicationCollegeIds = array_map('intval', $applicationQuery->fetchAll(PDO::FETCH_COLUMN));

    $candidateCollegeIds = array_values(array_unique(array_merge($indexedCollegeIds, $applicationCollegeIds)));
    if ($collegeId !== null && $collegeId > 0) {
        $candidateCollegeIds = array_values(array_filter(
            $candidateCollegeIds,
            static fn (int $candidateCollegeId): bool => $candidateCollegeId === $collegeId
        ));
    }
    if (count($candidateCollegeIds) !== 1) {
        return null;
    }

    $resolvedCollegeId = $candidateCollegeIds[0];
    $tenantPdo = tenant_db_for_college_id($resolvedCollegeId);
    $tenantUserQuery = $tenantPdo->prepare(
        'SELECT id,email
         FROM users
         WHERE LOWER(TRIM(email))=:email
           AND role IN ("college_head","COLLEGE_HEAD_ADMIN","COLLEGE_HEAD","COLLEGE_ADMIN","admin")
           AND is_active=1
         LIMIT 1'
    );
    $tenantUserQuery->execute(['email' => $email]);
    $tenantUser = $tenantUserQuery->fetch();
    if (!$tenantUser) {
        return null;
    }

    return [
        'pdo' => $tenantPdo,
        'user_id' => (int) $tenantUser['id'],
        'email' => $email,
        'role' => $role,
        'college_id' => $resolvedCollegeId,
        'sync_platform_application' => in_array($resolvedCollegeId, $applicationCollegeIds, true),
    ];
}

function password_reset_issue_otp(string $email, string $role): int
{
    $account = password_reset_find_account($email, $role);
    if (!$account) {
        return 0;
    }

    $pdo = $account['pdo'];
    $email = (string) $account['email'];
    $cooldown = $pdo->prepare(
        'SELECT id
         FROM password_resets
         WHERE LOWER(TRIM(email))=:email
           AND user_role=:role
           AND created_at >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 60 SECOND)
         ORDER BY id DESC
         LIMIT 1'
    );
    $cooldown->execute(['email' => $email, 'role' => $role]);
    if ($cooldown->fetchColumn()) {
        return (int) $account['college_id'];
    }

    $pdo->beginTransaction();
    try {
        $delete = $pdo->prepare('DELETE FROM password_resets WHERE LOWER(TRIM(email))=:email AND user_role=:role');
        $delete->execute(['email' => $email, 'role' => $role]);

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $insert = $pdo->prepare(
            'INSERT INTO password_resets (email,user_role,otp_hash,expires_at)
             VALUES (:email,:role,:otp_hash,DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 10 MINUTE))'
        );
        $insert->execute([
            'email' => $email,
            'role' => $role,
            'otp_hash' => password_hash($otp, PASSWORD_DEFAULT),
        ]);
        $resetId = (int) $pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    if (!sendOtpMail($email, $otp, $role)) {
        $invalidate = $pdo->prepare('UPDATE password_resets SET used_at=CURRENT_TIMESTAMP WHERE id=:id');
        $invalidate->execute(['id' => $resetId]);
    }

    return (int) $account['college_id'];
}

function password_reset_storage(array $flow): PDO
{
    $role = password_reset_normalize_role((string) ($flow['role'] ?? ''));
    $collegeId = (int) ($flow['college_id'] ?? 0);
    if ($role === null || $collegeId < 0) {
        throw new RuntimeException('The password recovery session is invalid.');
    }

    return $collegeId > 0 ? tenant_db_for_college_id($collegeId) : db();
}

function password_reset_verify_otp(array $flow, string $otp): ?int
{
    if (!preg_match('/^\d{6}$/', $otp)) {
        return null;
    }

    $email = strtolower(trim((string) ($flow['email'] ?? '')));
    $role = password_reset_normalize_role((string) ($flow['role'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $role === null) {
        return null;
    }

    $pdo = password_reset_storage($flow);
    $pdo->beginTransaction();
    try {
        $query = $pdo->prepare(
            'SELECT id,otp_hash,attempts
             FROM password_resets
            WHERE LOWER(TRIM(email))=:email
               AND user_role=:role
               AND used_at IS NULL
               AND expires_at>CURRENT_TIMESTAMP
               AND attempts<5
             ORDER BY id DESC
             LIMIT 1
             FOR UPDATE'
        );
        $query->execute(['email' => $email, 'role' => $role]);
        $reset = $query->fetch();
        if (!$reset) {
            $pdo->commit();
            return null;
        }

        $resetId = (int) $reset['id'];
        if (!password_verify($otp, (string) $reset['otp_hash'])) {
            $attempt = $pdo->prepare(
                'UPDATE password_resets
                 SET used_at=IF(attempts>=4,CURRENT_TIMESTAMP,used_at),
                     attempts=attempts+1
                 WHERE id=:id'
            );
            $attempt->execute(['id' => $resetId]);
            $pdo->commit();
            return null;
        }

        $consume = $pdo->prepare(
            'UPDATE password_resets SET used_at=CURRENT_TIMESTAMP WHERE id=:id AND used_at IS NULL'
        );
        $consume->execute(['id' => $resetId]);
        if ($consume->rowCount() !== 1) {
            $pdo->rollBack();
            return null;
        }

        $pdo->commit();
        return $resetId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function password_reset_update_password(array $flow, int $resetId, string $newPassword): bool
{
    $email = strtolower(trim((string) ($flow['email'] ?? '')));
    $role = password_reset_normalize_role((string) ($flow['role'] ?? ''));
    $collegeId = (int) ($flow['college_id'] ?? 0);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $role === null) {
        return false;
    }

    $account = password_reset_find_account($email, $role, $collegeId > 0 ? $collegeId : null);
    if (!$account) {
        return false;
    }

    $pdo = $account['pdo'];
    $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
    $platform = null;
    $previousApplicationHash = null;
    if (!empty($account['sync_platform_application'])) {
        $platform = platform_db();
    }

    $pdo->beginTransaction();
    if ($platform instanceof PDO) {
        $platform->beginTransaction();
    }

    try {
        $resetQuery = $pdo->prepare(
            'SELECT id
             FROM password_resets
             WHERE id=:id
               AND LOWER(TRIM(email))=:email
               AND user_role=:role
               AND used_at IS NOT NULL
               AND expires_at>CURRENT_TIMESTAMP
             LIMIT 1'
        );
        $resetQuery->execute(['id' => $resetId, 'email' => $email, 'role' => $role]);
        if (!$resetQuery->fetchColumn()) {
            $pdo->rollBack();
            if ($platform instanceof PDO && $platform->inTransaction()) {
                $platform->rollBack();
            }
            return false;
        }

        if ($role === 'student') {
            $updateUser = $pdo->prepare(
                'UPDATE users
                 SET password_hash=:password_hash
                 WHERE id=:id AND LOWER(TRIM(email))=:email
                   AND role="student" AND is_active=1'
            );
        } else {
            $updateUser = $pdo->prepare(
                'UPDATE users
                 SET password_hash=:password_hash
                 WHERE id=:id
                   AND LOWER(TRIM(email))=:email
                   AND role IN ("admin","college_head","COLLEGE_HEAD_ADMIN","COLLEGE_ADMIN","COLLEGE_HEAD")
                   AND is_active=1'
            );
        }
        $updateUser->execute([
            'password_hash' => $passwordHash,
            'id' => (int) $account['user_id'],
            'email' => $email,
        ]);
        if ($updateUser->rowCount() !== 1) {
            throw new RuntimeException('The password could not be updated for this account.');
        }

        if ($platform instanceof PDO) {
            $applicationQuery = $platform->prepare(
                'SELECT password_hash
                 FROM college_admin_applications
                 WHERE college_id=:college_id AND LOWER(TRIM(official_email))=:email
                 LIMIT 1
                 FOR UPDATE'
            );
            $applicationQuery->execute(['college_id' => $collegeId, 'email' => $email]);
            $previousApplicationHash = $applicationQuery->fetchColumn();
            if (!is_string($previousApplicationHash) || $previousApplicationHash === '') {
                throw new RuntimeException('The college administrator recovery record is unavailable.');
            }

            $updateApplication = $platform->prepare(
                'UPDATE college_admin_applications
                 SET password_hash=:password_hash
                 WHERE college_id=:college_id AND LOWER(TRIM(official_email))=:email'
            );
            $updateApplication->execute([
                'password_hash' => $passwordHash,
                'college_id' => $collegeId,
                'email' => $email,
            ]);
            if ($updateApplication->rowCount() !== 1) {
                throw new RuntimeException('The college administrator password could not be synchronized.');
            }

            $platform->commit();
            try {
                $pdo->commit();
            } catch (Throwable $commitError) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                try {
                    $platform->beginTransaction();
                    $restoreApplication = $platform->prepare(
                        'UPDATE college_admin_applications
                         SET password_hash=:password_hash
                         WHERE college_id=:college_id AND LOWER(TRIM(official_email))=:email'
                    );
                    $restoreApplication->execute([
                        'password_hash' => $previousApplicationHash,
                        'college_id' => $collegeId,
                        'email' => $email,
                    ]);
                    $platform->commit();
                } catch (Throwable $restoreError) {
                    if ($platform->inTransaction()) {
                        $platform->rollBack();
                    }
                    error_log('CQ2 password reset compensation failed: ' . $restoreError->getMessage());
                }
                throw $commitError;
            }
        } else {
            $pdo->commit();
        }

        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($platform instanceof PDO && $platform->inTransaction()) {
            $platform->rollBack();
        }
        throw $e;
    }
}
