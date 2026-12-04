-- =============================================================================
-- CQ² (College Quick Query Portal) — Database Schema & Initial Data
-- Designed for: Shreyarth University · School of Computer Science
-- Compatibility: MySQL 8.0+ / MariaDB 10.4+ (XAMPP default)
-- Database Name: cq2_portal
-- =============================================================================

CREATE DATABASE IF NOT EXISTS `cq2_portal` 
CHARACTER SET utf8mb4 
COLLATE utf8mb4_unicode_ci;

USE `cq2_portal`;

-- Disable foreign key checks during schema creation
SET FOREIGN_KEY_CHECKS = 0;

-- -----------------------------------------------------------------------------
-- 1. allowed_students (Official College Roster)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `allowed_students`;
CREATE TABLE `allowed_students` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `enrollment_no` VARCHAR(40) NOT NULL UNIQUE,
    `full_name` VARCHAR(150) NOT NULL,
    `email` VARCHAR(254) NOT NULL UNIQUE,
    `course` VARCHAR(120) NOT NULL,
    `semester` TINYINT UNSIGNED NOT NULL CHECK (`semester` > 0),
    `is_registered` BOOLEAN NOT NULL DEFAULT FALSE,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_roster_email` (`email`),
    KEY `idx_roster_enrollment` (`enrollment_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. users (Authenticated Students & Administrators)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `allowed_student_id` BIGINT UNSIGNED NULL,
    `full_name` VARCHAR(150) NOT NULL,
    `email` VARCHAR(254) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('student','admin','faculty','college_head','COLLEGE_HEAD_ADMIN','COLLEGE_ADMIN','PLATFORM_SUPER_ADMIN') NOT NULL DEFAULT 'student',
    `avatar` VARCHAR(255) NULL,
        `phone` VARCHAR(25) NULL,
    `bio` TEXT NULL,
    `designation` VARCHAR(100) NULL,
    `department` VARCHAR(150) NULL,
    `head_admin_id` BIGINT UNSIGNED NULL,
    `expertise` VARCHAR(255) NULL,
    `is_active` BOOLEAN NOT NULL DEFAULT TRUE,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_user_email` (`email`),
    KEY `idx_user_role` (`role`),
    KEY `idx_user_head_scope` (`head_admin_id`,`role`,`is_active`),
    CONSTRAINT `fk_user_head_admin`
        FOREIGN KEY (`head_admin_id`)
        REFERENCES `users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT `fk_user_allowed_student` 
        FOREIGN KEY (`allowed_student_id`) 
        REFERENCES `allowed_students` (`id`) 
        ON DELETE SET NULL 
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Password recovery OTPs (the OTP itself is never stored)
CREATE TABLE IF NOT EXISTS `password_resets` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(254) NOT NULL,
    `user_role` ENUM('student', 'admin') NOT NULL DEFAULT 'student',
    `otp_hash` VARCHAR(255) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `used_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_password_resets_email_role_created` (`email`, `user_role`, `created_at`),
    INDEX `idx_password_resets_expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. categories (Academic subjects & tags)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `categories`;
CREATE TABLE `categories` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL UNIQUE,
    `slug` VARCHAR(110) NOT NULL UNIQUE,
    `description` VARCHAR(255) NULL,
    `icon` VARCHAR(50) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_category_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4. questions (Academic queries posted by students)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `questions`;
CREATE TABLE `questions` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `author_id` BIGINT UNSIGNED NOT NULL,
    `category_id` BIGINT UNSIGNED NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `body` TEXT NOT NULL,
    `tags` VARCHAR(255) NULL,
    `views` INT UNSIGNED NOT NULL DEFAULT 0,
    `status` ENUM('open', 'closed', 'hidden') NOT NULL DEFAULT 'open',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_question_category` (`category_id`, `created_at`),
    KEY `idx_question_author` (`author_id`, `created_at`),
    KEY `idx_question_status` (`status`),
    FULLTEXT KEY `ft_question_search` (`title`, `body`),
    CONSTRAINT `fk_question_author` 
        FOREIGN KEY (`author_id`) 
        REFERENCES `users` (`id`) 
        ON DELETE CASCADE,
    CONSTRAINT `fk_question_category` 
        FOREIGN KEY (`category_id`) 
        REFERENCES `categories` (`id`) 
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 5. answers (Responses provided by students)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `answers`;
CREATE TABLE `answers` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `question_id` BIGINT UNSIGNED NOT NULL,
    `author_id` BIGINT UNSIGNED NOT NULL,
    `body` TEXT NOT NULL,
    `is_accepted` BOOLEAN NOT NULL DEFAULT FALSE,
    `is_hidden` BOOLEAN NOT NULL DEFAULT FALSE,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_answer_question` (`question_id`, `created_at`),
    KEY `idx_answer_author` (`author_id`),
    CONSTRAINT `fk_answer_question` 
        FOREIGN KEY (`question_id`) 
        REFERENCES `questions` (`id`) 
        ON DELETE CASCADE,
    CONSTRAINT `fk_answer_author` 
        FOREIGN KEY (`author_id`) 
        REFERENCES `users` (`id`) 
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 6. comments (Discussion comments on answers)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `comments`;
CREATE TABLE `comments` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `answer_id` BIGINT UNSIGNED NOT NULL,
    `author_id` BIGINT UNSIGNED NOT NULL,
    `body` TEXT NOT NULL,
    `is_accepted` BOOLEAN NOT NULL DEFAULT FALSE,
    `is_hidden` BOOLEAN NOT NULL DEFAULT FALSE,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_comment_answer` (`answer_id`, `created_at`),
    CONSTRAINT `fk_comment_answer` 
        FOREIGN KEY (`answer_id`) 
        REFERENCES `answers` (`id`) 
        ON DELETE CASCADE,
    CONSTRAINT `fk_comment_author` 
        FOREIGN KEY (`author_id`) 
        REFERENCES `users` (`id`) 
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 7. votes (Upvotes and Downvotes for questions and answers)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `votes`;
CREATE TABLE `votes` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `question_id` BIGINT UNSIGNED NULL,
    `answer_id` BIGINT UNSIGNED NULL,
    `value` TINYINT NOT NULL CHECK (`value` IN (-1, 1)),
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_vote_user_question` (`user_id`, `question_id`),
    UNIQUE KEY `idx_vote_user_answer` (`user_id`, `answer_id`),
    CONSTRAINT `fk_vote_user` 
        FOREIGN KEY (`user_id`) 
        REFERENCES `users` (`id`) 
        ON DELETE CASCADE,
    CONSTRAINT `fk_vote_question` 
        FOREIGN KEY (`question_id`) 
        REFERENCES `questions` (`id`) 
        ON DELETE CASCADE,
    CONSTRAINT `fk_vote_answer` 
        FOREIGN KEY (`answer_id`) 
        REFERENCES `answers` (`id`) 
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 8. bookmarks (Saved questions for quick student access)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `bookmarks`;
CREATE TABLE `bookmarks` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `question_id` BIGINT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_bookmark_user_question` (`user_id`, `question_id`),
    CONSTRAINT `fk_bookmark_user` 
        FOREIGN KEY (`user_id`) 
        REFERENCES `users` (`id`) 
        ON DELETE CASCADE,
    CONSTRAINT `fk_bookmark_question` 
        FOREIGN KEY (`question_id`) 
        REFERENCES `questions` (`id`) 
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 9. notifications (Real-time in-app alerts for interactions)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `recipient_id` BIGINT UNSIGNED NOT NULL,
    `sender_id` BIGINT UNSIGNED NULL,
    `question_id` BIGINT UNSIGNED NULL,
    `type` VARCHAR(50) NOT NULL DEFAULT 'interaction',
    `source_type` VARCHAR(30) NULL,
    `source_id` BIGINT UNSIGNED NULL,
    `message` VARCHAR(255) NOT NULL,
    `read_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_notification_recipient` (`recipient_id`, `read_at`, `created_at`),
    UNIQUE KEY `uq_notification_recipient_source` (`recipient_id`, `source_type`, `source_id`),
    CONSTRAINT `fk_notification_recipient` 
        FOREIGN KEY (`recipient_id`) 
        REFERENCES `users` (`id`) 
        ON DELETE CASCADE,
    CONSTRAINT `fk_notification_sender` 
        FOREIGN KEY (`sender_id`) 
        REFERENCES `users` (`id`) 
        ON DELETE SET NULL,
    CONSTRAINT `fk_notification_question` 
        FOREIGN KEY (`question_id`) 
        REFERENCES `questions` (`id`) 
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 10. reports (Content moderation system)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `reports`;
CREATE TABLE `reports` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `reporter_id` BIGINT UNSIGNED NOT NULL,
    `question_id` BIGINT UNSIGNED NULL,
    `answer_id` BIGINT UNSIGNED NULL,
    `comment_id` BIGINT UNSIGNED NULL,
    `reason` VARCHAR(255) NOT NULL,
    `status` ENUM('pending', 'resolved', 'dismissed') NOT NULL DEFAULT 'pending',
    `admin_notes` TEXT NULL,
    `reviewed_by` BIGINT UNSIGNED NULL,
    `reviewed_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_report_status` (`status`, `created_at`),
    CONSTRAINT `fk_report_reporter` 
        FOREIGN KEY (`reporter_id`) 
        REFERENCES `users` (`id`) 
        ON DELETE CASCADE,
    CONSTRAINT `fk_report_question` 
        FOREIGN KEY (`question_id`) 
        REFERENCES `questions` (`id`) 
        ON DELETE CASCADE,
    CONSTRAINT `fk_report_answer` 
        FOREIGN KEY (`answer_id`) 
        REFERENCES `answers` (`id`) 
        ON DELETE CASCADE,
    CONSTRAINT `fk_report_comment` 
        FOREIGN KEY (`comment_id`) 
        REFERENCES `comments` (`id`) 
        ON DELETE CASCADE,
    CONSTRAINT `fk_report_reviewed_by` 
        FOREIGN KEY (`reviewed_by`) 
        REFERENCES `users` (`id`) 
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Enable foreign key checks
SET FOREIGN_KEY_CHECKS = 1;

-- =============================================================================
-- SEED DATA
-- =============================================================================

-- 1. Default Categories (Computer Science Academic Subjects)
INSERT INTO `categories` (`name`, `slug`, `description`, `icon`) VALUES
('Advanced Java', 'advanced-java', 'Object-oriented programming, multithreading, collections, Servlets, and JSP.', 'coffee'),
('PHP', 'php', 'Server-side web development, PDO, session handling, and backend architectures.', 'code'),
('Linux', 'linux', 'Kernel basics, shell scripting, command line utilities, permissions, and servers.', 'terminal'),
('Software Engineering', 'software-engineering', 'SDLC methodologies, Agile, UML modeling, design patterns, and testing.', 'layers'),
('Database Management', 'database-management', 'Relational database design, SQL optimization, normalization, and transactions.', 'database'),
('Computer Networks', 'computer-networks', 'OSI model, TCP/IP, routing protocols, socket programming, and network security.', 'network'),
('Python', 'python', 'Data structures, scripting, OOP, Flask/Django, and scientific computation.', 'cpu'),
('Web Development', 'web-development', 'HTML5 semantic markup, modern CSS layouts, JavaScript ES6+, and responsive UI.', 'globe'),
('Artificial Intelligence', 'artificial-intelligence', 'Search algorithms, heuristic analysis, machine learning basics, and neural nets.', 'zap')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- 2. Official Student Roster (Shreyarth University Roster Seed)
-- Note: is_registered = 0 for unregistered students
INSERT INTO `allowed_students` (`enrollment_no`, `full_name`, `email`, `course`, `semester`, `is_registered`) VALUES
('SU2024CS001', 'Aarav Patel', 'aarav.patel@shreyarth.edu', 'B.Tech Computer Science', 4, 1),
('SU2024CS002', 'Diya Sharma', 'diya.sharma@shreyarth.edu', 'B.Tech Computer Science', 4, 0),
('SU2024CS003', 'Ananya Shah', 'ananya.shah@shreyarth.edu', 'B.Tech Computer Science', 3, 0),
('SU2024CS004', 'Rohan Mehta', 'rohan.mehta@shreyarth.edu', 'BCA', 2, 0),
('SU2024CS005', 'Pooja Joshi', 'pooja.joshi@shreyarth.edu', 'B.Tech Computer Science', 6, 0)
ON DUPLICATE KEY UPDATE `full_name` = VALUES(`full_name`);

-- 3. Initial Accounts
-- Admin 1: admin@shreyarth.edu | Password: Admin@123 (Rahul Sharma - Senior Faculty Coordinator)
-- Admin 2: priya.patel@shreyarth.edu | Password: Admin@123 (Priya Patel - Faculty Mentor & Systems Specialist)
-- Student 1: aarav.patel@shreyarth.edu | Password: Student@123 (Aarav Patel)
INSERT INTO `users` (`id`, `allowed_student_id`, `full_name`, `email`, `password_hash`, `role`, `avatar`, `phone`, `bio`, `designation`, `department`, `expertise`, `is_active`) VALUES
(1, NULL, 'Rahul Sharma', 'admin@shreyarth.edu', '$2y$10$i/iR1Dg03OJR.n5Yybc/k.yAi4ozJA1JOrOdyBnDRQ5d/rShSJ91u', 'admin', NULL, '+91 98765 43210', 'Senior Faculty Coordinator & Academic Mentor for School of Computer Science. Helping students master relational database design, server-side architecture, and full-stack software engineering.', 'Senior Faculty Coordinator & Academic Mentor', 'School of Computer Science', 'Advanced Java, PHP, MySQL, Web Development', 1),
(2, 1, 'Aarav Patel', 'aarav.patel@shreyarth.edu', '$2y$10$a1NcuPDQClssLG8pYojOcOIOW6GtP4/WSTOu7jPmDTfAEoQVfswgi', 'student', NULL, '+91 98765 12345', 'B.Tech CS Student passionate about Systems & Web Development.', 'Student Researcher', 'School of Computer Science', 'Data Structures, C++, Web Development', 1),
(3, NULL, 'Priya Patel', 'priya.patel@shreyarth.edu', '$2y$10$i/iR1Dg03OJR.n5Yybc/k.yAi4ozJA1JOrOdyBnDRQ5d/rShSJ91u', 'admin', NULL, '+91 98765 43211', 'Faculty Mentor & Systems Specialist. Passionate about computer networking, Linux systems programming, cybersecurity fundamentals, and distributed architectures.', 'Faculty Mentor & Systems Specialist', 'School of Computer Science', 'Computer Networks, Linux, Cybersecurity, Python', 1)
ON DUPLICATE KEY UPDATE `full_name` = VALUES(`full_name`), `designation` = VALUES(`designation`), `department` = VALUES(`department`), `expertise` = VALUES(`expertise`), `phone` = VALUES(`phone`), `bio` = VALUES(`bio`);

-- 4. Sample Academic Question & Answer (Demonstrating live feed)
INSERT INTO `questions` (`id`, `author_id`, `category_id`, `title`, `body`, `tags`, `views`, `status`) VALUES
(1, 2, 5, 'When should I use an SQL JOIN instead of a correlated subquery?', 'In Database Management, I frequently encounter scenarios where both an INNER JOIN and an EXISTS/IN subquery achieve the same result. What are the performance implications and when is one preferred over the other in MySQL?', 'sql,database,optimization', 18, 'open')
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`);

INSERT INTO `answers` (`id`, `question_id`, `author_id`, `body`) VALUES
(1, 1, 1, 'Generally, modern MySQL query optimizers can rewrite certain correlated subqueries into joins. However, explicit JOINs are almost always preferred when you need columns from multiple tables. Use EXISTS when you only need to check for presence and want the optimizer to short-circuit upon finding the first match.')
ON DUPLICATE KEY UPDATE `body` = VALUES(`body`);
