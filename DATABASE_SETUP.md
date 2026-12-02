# CQ² (College Quick Query Portal) — Database Setup & Architecture Guide

**Platform:** CQ² — Shreyarth University · School of Computer Science  
**Target Environment:** XAMPP on Windows (Apache 2.4, PHP 8.2+, MySQL 8.0 / MariaDB 10.4)  
**Database Name:** `cq2_portal`  
**Character Set:** `utf8mb4`  
**Collation:** `utf8mb4_unicode_ci`  

---

## Result Portal Migration

After importing the base database, apply:

```text
database/migrations/2026_11_28_add_result_portal.sql
```

This creates the result subject catalog, semester records, subject marks, result announcements, and audit logs. The migration reuses `allowed_students` and `users` and should be run with a user that has CREATE and foreign-key privileges.

A backup named `database/backups/cq2_portal_before_results_20261128.sql` was created before the result portal implementation. See `RESULT_PORTAL_GUIDE.md` for workflow details.

After the result portal migration, apply:

```text
database/migrations/2026_11_28_add_notification_sources.sql
```

This adds a unique notification source key so result and announcement alerts cannot be duplicated for the same recipient.

---

## 1. Quick Setup Instructions

### Method A: Automated Setup (Recommended — 1 Click)
1. Start **Apache** and **MySQL** in your **XAMPP Control Panel**.
2. Open your web browser and navigate to:
   ```text
   http://localhost/CQ2/dev/setup-db.php
   ```
3. The script will automatically connect to MySQL, create the `cq2_portal` database if it doesn't exist, execute all table definitions, insert official seed roster records, seed subject categories, create default accounts, and perform automatic column migrations.

---

### Method B: Manual Import via phpMyAdmin
1. Open `http://localhost/phpmyadmin/` in your browser.
2. Click **New** in the left sidebar and enter database name: `cq2_portal` (Collation: `utf8mb4_unicode_ci`).
3. Click the **Import** tab at the top.
4. Click **Choose File** and select:
   ```text
   C:\xampp\htdocs\CQ2\database\cq2_database.sql
   ```
5. Click **Import** at the bottom of the page.

---

## 2. Database Schema & Tables Overview

CQ² utilizes 10 fully relational InnoDB tables with foreign key cascades:

```
+------------------+       +---------------+
| allowed_students | <---- |     users     |
+------------------+       +---------------+
                             |           |
                             v           v
                    +-----------+   +---------+
                    | questions |   | answers |
                    +-----------+   +---------+
                          |              |
                          +-------+------+
                                  |
                                  v
                             +---------+
                             |  votes  |
                             +---------+
```

| Table Name | Description | Key Columns |
| :--- | :--- | :--- |
| **`allowed_students`** | Official university roster used for student registration verification. | `id`, `enrollment_no` (UNIQUE), `full_name`, `email` (UNIQUE), `course`, `semester`, `is_registered` |
| **`users`** | Registered students and platform administrators. | `id`, `allowed_student_id` (FK), `full_name`, `email` (UNIQUE), `password_hash`, `role`, `avatar`, `phone`, `bio` |
| **`categories`** | Academic subject categories (DSA, Java, DBMS, Web Dev, etc.). | `id`, `name` (UNIQUE), `slug` (UNIQUE), `description`, `icon` |
| **`questions`** | Academic queries submitted by verified students. | `id`, `author_id` (FK), `category_id` (FK), `title`, `body`, `tags`, `views`, `status` |
| **`answers`** | Classmate and senior responses to questions. | `id`, `question_id` (FK), `author_id` (FK), `body`, `is_accepted`, `is_hidden` |
| **`comments`** | Discussion and clarification comments on answers. | `id`, `answer_id` (FK), `author_id` (FK), `body`, `is_hidden` |
| **`votes`** | Upvotes (+1) and Downvotes (-1) for questions and answers. | `id`, `user_id` (FK), `question_id` (FK), `answer_id` (FK), `value` (CHECK -1, 1) |
| **`bookmarks`** | Saved questions for student study and exam preparation. | `id`, `user_id` (FK), `question_id` (FK), `created_at` |
| **`notifications`** | Dynamic CQ² activity and targeted academic alerts. | `id`, `recipient_id` (FK), `sender_id` (FK), `question_id` (FK), `source_type`, `source_id`, `message`, `type`, `read_at` |
| **`reports`** | Student violation and content moderation queue. | `id`, `reporter_id` (FK), `question_id`, `answer_id`, `comment_id`, `reason`, `status` |

---

## 3. Configuration & Credentials

Central database settings are configured in [config/database.php](file:///C:/xampp/htdocs/CQ2/config/database.php):

```php
$host = getenv('CQ2_DB_HOST') ?: 'localhost';
$port = (int) (getenv('CQ2_DB_PORT') ?: 3306);
$user = getenv('CQ2_DB_USER') ?: 'root';
$pass = getenv('CQ2_DB_PASSWORD') ?: ''; // Default empty password for XAMPP
$dbName = getenv('CQ2_DB_NAME') ?: 'cq2_portal';
```

### Pre-Seeded Default Accounts

| Role | Email | Password | Purpose |
| :--- | :--- | :--- | :--- |
| **Admin** | `admin@shreyarth.edu` | `Admin@123` | Portal administration, roster import, content moderation |
| **Student** | `aarav.patel@shreyarth.edu` | `Student@123` | Pre-registered verified student account |

### Pre-Enrolled Roster for Testing New Registrations
- `diya.sharma@shreyarth.edu` (SU2024CS002, BCA Sem 4)
- `rohan.mehta@shreyarth.edu` (SU2024CS003, B.Tech CS Sem 6)
- `ananya.iyer@shreyarth.edu` (SU2024CS004, MCA Sem 2)

---

## 4. Backup & Restoration

### Backup Database via Command Prompt
```bash
c:\xampp\mysql\bin\mysqldump.exe -u root cq2_portal > C:\xampp\htdocs\CQ2\database\cq2_backup.sql
```

### Restore Database
```bash
c:\xampp\mysql\bin\mysql.exe -u root cq2_portal < C:\xampp\htdocs\CQ2\database\cq2_backup.sql
```
