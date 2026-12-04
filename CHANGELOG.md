# CQ² (College Quick Query Portal) — Changelog & Revision History

All notable changes, bug repairs, security enhancements, and UI upgrades made to the CQ² codebase are documented in this file.

---

## [2.2.0] - 2026-11-28 (Result Portal Module)

### Added
- Authenticated semester-wise student result history and protected result print/document pages.
- Public enrollment-number + server-side CAPTCHA result search with rate limiting and privacy-conscious output.
- Individual result management, publication/unpublication controls, subject management, announcements, CSV import preview, and audit history.
- Result portal navigation links and dynamic admin result counters.
- Database migration, import template, implementation guide, and QA test checklist.

### Security
- Student result access is scoped through the authenticated roster record.
- Public lookup hides unpublished/scheduled records and never exposes complete history.
- Result writes use prepared statements and transactions; published-result changes are audit logged.

## [2.1.1] — 2026-11-26 (Student & Admin Name Synchronization Fix)

### Fixed
- **Database Synchronization between Profile & Admin Roster (`student/profile.php` & `admin/students.php`):**
  - Resolved root cause where editing student name updated only `users.full_name` while `allowed_students.full_name` remained unchanged.
  - Implemented transactional two-table update on student profile edit so both `users` and `allowed_students` reflect updated name.
  - Added `COALESCE(u.full_name, s.full_name) as full_name` to `admin/students.php` query and expanded search across both tables.
  - Added automated reconciliation query syncing past mismatched records.
  - Displayed student avatar alongside full name in Admin Roster.

## [2.1.0] — 2026-11-26 (Autonomous Full-Portal Audit, Feature Completion & Polish)

### Added
- **Student Profile Suite (`student/profile.php`):**
  - Added user avatar upload with client-side image preview (`FileReader`).
  - Added image MIME type checking (`image/jpeg`, `image/png`, `image/webp`) and 2MB file size enforcement.
  - Added "Remove Photo" action restoring default initials avatar.
  - Added Full Name, Phone Number, and Academic Bio editing.
  - Added Change Password interface with current password verification and strength rules.
  - Added official university roster badges and locked academic records display.
- **Student Question Editor (`student/edit-question.php`):**
  - Created standalone author-only editor allowing students to update Question Title, Body, Subject Category, and Tags.
  - Enforced strict authorization preventing students from editing questions authored by others.
- **Accepted Answer System (`student/question.php`):**
  - Added "Mark as Accepted Solution" toggle button for the question author.
  - Added prominent green `✓ Accepted Solution` badge on accepted answer card.
  - Sorted accepted answers to the very top of the answer feed automatically.
  - Automated notification dispatched to the answer author when accepted.
- **Answer Deletion & Management:**
  - Added self-delete action for students to delete their own answers.
  - Added administrator delete permissions across all answers.
- **Universal Avatar Helper (`includes/functions.php`):**
  - Implemented `render_avatar(?string $avatar, string $name, int $size, string $extraClass)` supporting both uploaded images and colorful initials badges.
  - Implemented `save_uploaded_avatar()` and `delete_avatar_file()` with path-traversal sanitization.
- **Upload Hardening (`uploads/.htaccess`):**
  - Denied script and PHP execution in `uploads/` directory to neutralize malicious file uploads.
- **Roster Management Actions (`admin/students.php`):**
  - Added delete roster record action for administrator.
- **Automated Test Suite Expansion (`dev/test-suite.php`):**
  - Expanded test coverage from 37 to 44 automated unit and logic tests.

### Changed
- **Navigation Bar (`includes/navbar.php`):**
  - Replaced hardcoded initials with `render_avatar()` so uploaded student profile pictures appear immediately in the top navigation bar.
- **Campus Feed (`student/dashboard.php`):**
  - Integrated `render_avatar()` across all question cards in the feed.
- **Discussion Thread (`student/question.php`):**
  - Integrated `render_avatar()` across question author, answer authors, and comment contributors.
- **My Questions Hub (`student/my-questions.php`):**
  - Added "Edit" and "Delete" actions alongside status resolution toggles.
- **Bookmarks Hub (`student/bookmarks.php`):**
  - Integrated `render_avatar()` on saved question cards.
- **Database Diagnostic Script (`dev/setup-db.php`):**
  - Added automatic schema migration checks for `phone` in `users` and `is_accepted` in `answers`.

### Database Schema Updates
- Added `phone` VARCHAR(25) NULL column to `users` table.
- Added `is_accepted` BOOLEAN NOT NULL DEFAULT FALSE column to `answers` table.

---

## [2.0.0] — 2026-11-20 (Full Portal Architecture Rebuild & Repair)

### Added
- **Core Architecture:**
  - Relational schema in `database/cq2_database.sql` featuring 10 InnoDB tables with foreign key cascades.
  - Centralized PDO connection manager in `config/database.php` with fallback support.
  - Authentication engine in `includes/auth.php` with role guards (`require_login()`, `require_student()`, `require_admin()`).
  - Core utilities in `includes/functions.php` with `e()`, `app_base_url()`, `path_to()`, `time_ago()`, `user_initials()`.
- **Student Q&A Hub:**
  - 3-column Quora layout in `student/dashboard.php` with live DB questions and category filters.
  - Question composer in `student/ask-question.php`.
  - Question detail page in `student/question.php` with view counter, answers, comments, and reports.
  - AJAX voting endpoint in `student/vote.php` (+1/-1 toggle).
  - AJAX bookmarking endpoint in `student/bookmark-toggle.php`.
  - Real-time notifications hub in `student/notifications.php`.
- **Administrator Panel:**
  - Executive dashboard in `admin/dashboard.php` with live KPI metric cards.
  - Roster management in `admin/students.php` with manual entry and Bulk CSV Import auto-mapping.
  - Content moderation in `admin/questions.php` and `admin/answers.php`.
  - Category manager in `admin/categories.php` with pre-delete foreign key verification.
  - Moderation queue in `admin/reports.php`.
- **Automated Tools:**
  - Database installer in `dev/setup-db.php`.
  - Unit test suite in `dev/test-suite.php`.

### Fixed
- Fixed 501 Not Implemented stubs across all 15 student/admin pages.
- Fixed insecure login bypass by implementing BCRYPT hashing and `password_verify()`.
- Fixed `bookmarks` foreign key pointing to `answer_id` instead of `question_id`.
- Fixed roster verification loophole allowing unverified emails to register.
# 2026-12-02 — Multi-Tenant Platform Foundation

- Added central `cq2_platform` database schema.
- Added college registration workflow and upload validation.
- Added Platform Super Admin setup, login, dashboard, approval, rejection, suspension and reactivation.
- Added tenant database provisioning with migration replay and required-table verification.
- Added tenant connection resolution and platform audit logging.
- Added global control design styles and public college-registration navigation.
- Added full pre-change database backup.
