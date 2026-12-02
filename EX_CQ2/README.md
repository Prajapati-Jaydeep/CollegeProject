# CQ² — College Quick Query Portal

CQ² is a college-exclusive Q&A portal for the School of Computer Science at Shreyarth University. **Phase 1 is a foundation:** the homepage and account layout previews work; accounts and Q&A do not yet operate.

## Stack

HTML5, CSS3, vanilla JavaScript, core PHP 8.x with `pdo_mysql`, and MySQL 8.0.16+ (or modern XAMPP MariaDB with enforced `CHECK` constraints, e.g. 10.4+). Use XAMPP, phpMyAdmin, and Cursor. No framework or build step.

## Folders

| Path | Purpose |
| --- | --- |
| `index.php` | Responsive welcome page with links to account previews. |
| `includes/` | Shared HTML shell, navbar, footer, sidebar, escaping helpers, and preview templates. `auth.php` is reserved for Phase 2. |
| `auth/` | Login, register and password reset previews; logout is reserved. |
| `student/`, `admin/` | Reserved feature routes return HTTP 501. `admin/login.php` renders a read-only preview. |
| `assets/` | Base CSS, responsive breakpoints, JS entry point and an image directory. |
| `database/cq2_database.sql` | Installs all 10 tables with no seed users or roster records. |
| `config/database.php` | Lazy PDO factory. Landing and account previews don't require a database connection. |
| `dev/check-db.php` | CLI-only PDO smoke test. |
| `uploads/` | Empty, blocked from web access; no upload feature yet. |

## XAMPP setup

1. Extract the project so that the homepage is `C:\xampp\htdocs\CQ2\index.php`. Avoid a nested `CQ2\CQ2` folder. In Cursor, open `C:\xampp\htdocs\CQ2` with **File → Open Folder**.
2. In the XAMPP Control Panel, start **Apache** and **MySQL**. XAMPP may label MariaDB as MySQL.
3. Open [phpMyAdmin](http://localhost/phpmyadmin/), select **Import** from the server home page, choose `CQ2/database/cq2_database.sql`, keep format **SQL**, then click **Import** (or **Go**). Select `cq2_portal` on the left and check for 10 tables. Import once into a fresh database; do not run it over a populated database.
4. Open [the CQ² home page](http://localhost/CQ2/). If Apache is configured on another port, include it in the URL.

### Test it

- Click **Create an account** and **Log in**. Both pages should have styling and a prominent preview notice. Fields are disabled and nothing is submitted. Use the CQ² logo to return home.
- Try a 390 px viewport in browser DevTools. Cards should stack and the page should not scroll horizontally.
- If using PowerShell in Cursor, check the database from the project folder:

  ```powershell
  & 'C:\xampp\php\php.exe' .\dev\check-db.php
  ```

  This runs `SELECT 1` through PDO; expect `CQ2 database connection OK.` To lint every PHP file:

  ```powershell
  Get-ChildItem -Recurse -Filter *.php | ForEach-Object { & 'C:\xampp\php\php.exe' -l $_.FullName }
  ```

## Database and deployment notes

Local defaults: `localhost`, `cq2_portal`, `root`, empty password. On hosting, configure `CQ2_DB_HOST`, `CQ2_DB_NAME`, `CQ2_DB_USER`, and `CQ2_DB_PASSWORD` in the server environment; use a dedicated, least-privilege account. If your host supplies a database name and forbids creating databases, remove the initial `CREATE DATABASE` and `USE` lines from a deployment copy and import into the selected database. Do not commit real credentials or roster CSV files. Apache access rules block `config`, `database`, `includes`, `uploads`, and `dev`; verify these rules are honored, or move sensitive files outside the public document root before deployment. Disable PHP error display in production, log errors server-side, and use HTTPS.

## Next phases

1. **Authentication and roster**: Admin-only import of official roster data; use prepared statements. Normalize email consistently. Registration must require proof of mailbox ownership, then lock the matching roster row in a transaction (`SELECT ... FOR UPDATE`), reject missing or already-registered rows, insert a `student` with `password_hash()`, and set `is_registered = 1` before commit. The unique roster link and roster/email foreign key are additional safeguards; the flag is not automatically updated by the database. Admin accounts are provisioned separately, never by public registration. Add `password_verify()`, session rotation, student/admin guards, POST-only logout, CSRF tokens, validation and throttling. Password reset needs expiring, one-use tokens.
2. **Student experience**: Build questions, answers, comments, search, bookmarks, votes, and notifications.
3. **Moderation and launch**: Reports, admin tools, accessibility and security testing, backups, and hosting. Use visibility/status fields for moderation instead of hard-deleting content with dependent records.

The supplied Figma frame was not available for inspection in this workspace; this design uses the written visual brief.
