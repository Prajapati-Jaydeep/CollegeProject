# CQ² — Comprehensive Test Cases & Execution Matrix

**System:** College Quick Query Portal (CQ²)  
**Environment:** Windows 10/11, XAMPP (Apache 2.4, PHP 8.2+, MySQL 8.0/MariaDB 10.4)  
**Execution Status Key:**
- **PASS**: Verified and fully working
- **FIXED & RETESTED**: Bug discovered, repaired, and retested successfully
- **FAIL**: Defect active
- **BLOCKED**: Blocked by external dependency

---

## 1. Authentication & Roster Verification

| Test ID | Module | Scenario | Expected Result | Status |
| :--- | :--- | :--- | :--- | :---: |
| **TC-AUTH-01** | Register | Student provides valid roster email (`diya.sharma@shreyarth.edu`) | System accepts registration, creates account in `users`, sets `is_registered = 1` | **FIXED & RETESTED** |
| **TC-AUTH-02** | Register | Student provides non-roster email (`unknown.student@gmail.com`) | System rejects with error: *"This email is not found in official roster"* | **PASS** |
| **TC-AUTH-03** | Register | Student provides already registered email | Rejects with error: *"An account with this email is already registered"* | **PASS** |
| **TC-AUTH-04** | Register | Password confirmation mismatch | Form displays validation error and prevents submission | **PASS** |
| **TC-AUTH-05** | Register | Password under 8 characters | Form displays minimum 8 character length error | **PASS** |
| **TC-AUTH-06** | Login | Valid student credentials | Redirects to `student/dashboard.php`, rotates session ID | **FIXED & RETESTED** |
| **TC-AUTH-07** | Login | Invalid password entered | Rejects with error: *"Invalid email address or password"* | **PASS** |
| **TC-AUTH-08** | Login | Empty email or password submitted | Form requires both fields before POST | **PASS** |
| **TC-AUTH-09** | Logout | Authenticated student clicks logout | Destroys session, deletes session cookie, redirects with flash | **PASS** |
| **TC-AUTH-10** | Access Control| Guest attempts to access `student/dashboard.php` | Intercepted by `require_login()`, redirected to login page | **PASS** |
| **TC-AUTH-11** | Access Control| Student attempts to access `admin/dashboard.php` | Intercepted by `require_admin()`, blocked and redirected | **PASS** |
| **TC-AUTH-12** | Admin Auth | Admin logs in via `admin/login.php` with `admin@shreyarth.edu` | Validated against role `admin`, redirects to Admin Dashboard | **PASS** |

---

## 2. Student Feed & Query Experience

| Test ID | Module | Scenario | Expected Result | Status |
| :--- | :--- | :--- | :--- | :---: |
| **TC-FEED-01** | Feed | Student navigates to `student/dashboard.php` | Displays 3-column Quora layout with active database questions | **PASS** |
| **TC-FEED-02** | Feed | Student switches tabs to "Top Voted" | Feed sorts questions by `vote_score DESC, answer_count DESC` | **PASS** |
| **TC-FEED-03** | Feed | Student switches tabs to "Unanswered" | Feed displays only questions where `answer_count = 0` | **PASS** |
| **TC-FEED-04** | Feed | Student clicks subject category in sidebar | Feed filters questions strictly for selected subject slug | **PASS** |
| **TC-FEED-05** | Feed | Empty feed condition (category with no questions) | Displays clean educational empty state with "Ask" CTA | **PASS** |
| **TC-FEED-06** | Pagination | Feed contains more than 10 questions | Generates Previous / Next pagination buttons correctly | **PASS** |

---

## 3. Question Authoring & Editing

| Test ID | Module | Scenario | Expected Result | Status |
| :--- | :--- | :--- | :--- | :---: |
| **TC-QST-01** | Ask Question| Student submits valid question with category, title, body, tags | Question persisted to DB, author receives flash, view redirected | **FIXED & RETESTED** |
| **TC-QST-02** | Ask Question| Student submits question with title under 10 characters | Validation error displayed: *"Title must be at least 10 chars"* | **PASS** |
| **TC-QST-03** | Ask Question| Student submits HTML/XSS script inside title or body | Safely escaped by `e()` / `htmlspecialchars` on render | **PASS** |
| **TC-QST-04** | Edit Question| Student edits own question via `student/edit-question.php` | Title, body, category, and tags updated with new timestamp | **FIXED & RETESTED** |
| **TC-QST-05** | Edit Question| Student attempts to edit another student's question | Access denied, redirected to `student/my-questions.php` | **FIXED & RETESTED** |
| **TC-QST-06** | Question Status| Student marks question as "Resolved / Closed" | Status set to `closed`, answer submission box disabled | **PASS** |
| **TC-QST-07** | Delete Question| Student deletes own question from `student/my-questions.php` | Question deleted with cascade removal of answers/votes | **FIXED & RETESTED** |

---

## 4. Answers, Accepted Answers & Comments

| Test ID | Module | Scenario | Expected Result | Status |
| :--- | :--- | :--- | :--- | :---: |
| **TC-ANS-01** | Post Answer | Student submits valid constructive answer on open question | Answer saved to DB, notification dispatched to question author | **PASS** |
| **TC-ANS-02** | Post Answer | Student submits answer on closed question | Form is disabled; server enforces closed state restriction | **PASS** |
| **TC-ANS-03** | Accept Answer| Question author clicks "Mark as Accepted Solution" | Answer marked `is_accepted = 1`, highlighted with green badge | **FIXED & RETESTED** |
| **TC-ANS-04** | Accept Answer| Non-owner student tries to accept answer | Server rejects with error: *"Only the author can accept answers"* | **FIXED & RETESTED** |
| **TC-ANS-05** | Delete Answer| Student deletes their own answer | Answer removed from discussion, answer count decremented | **FIXED & RETESTED** |
| **TC-ANS-06** | Comments | Student posts clarification comment under an answer | Comment saved and displayed in chronological order | **PASS** |

---

## 5. Voting & Bookmarks

| Test ID | Module | Scenario | Expected Result | Status |
| :--- | :--- | :--- | :--- | :---: |
| **TC-VOTE-01** | Voting | Student clicks Upvote (▲) on a question | AJAX increments score by 1, button turns active blue | **PASS** |
| **TC-VOTE-02** | Voting | Student clicks Upvote again (toggle off) | AJAX removes vote record, score decrements by 1 | **PASS** |
| **TC-VOTE-03** | Voting | Student switches vote from Upvote to Downvote (▼) | AJAX updates vote value to -1, score decrements by 2 | **PASS** |
| **TC-VOTE-04** | Duplicate Vote| Attempting to insert duplicate vote for same user/question | Prevented by MySQL `UNIQUE KEY (user_id, question_id)` | **PASS** |
| **TC-BMK-01** | Bookmarks | Student clicks "Bookmark" button | AJAX creates record in `bookmarks`, button changes to "Saved" | **PASS** |
| **TC-BMK-02** | Bookmarks | Student views `student/bookmarks.php` | Displays list of all bookmarked questions with answers count | **FIXED & RETESTED** |
| **TC-BMK-03** | Bookmarks | Student clicks "Saved" to unbookmark | Removes record from `bookmarks`, removed from saved list | **PASS** |

---

## 6. Student Profile & Settings

| Test ID | Module | Scenario | Expected Result | Status |
| :--- | :--- | :--- | :--- | :---: |
| **TC-PROF-01** | Profile Info | Student updates Full Name, Phone Number, and Bio | Changes saved to `users`, active session refreshed immediately | **FIXED & RETESTED** |
| **TC-PROF-02** | Profile Photo| Student uploads valid JPG/PNG/WebP image under 2MB | Uploaded to `uploads/avatars/`, displayed across navbar & cards | **FIXED & RETESTED** |
| **TC-PROF-03** | Profile Photo| Client-side preview before form submission | FileReader renders image preview instantly in browser | **FIXED & RETESTED** |
| **TC-PROF-04** | Profile Photo| Student uploads file exceeding 2MB | Rejected by upload validator: *"File exceeds 2MB limit"* | **FIXED & RETESTED** |
| **TC-PROF-05** | Profile Photo| Student uploads fake `.php` or executable script | Rejected by MIME check; `.htaccess` forbids execution | **FIXED & RETESTED** |
| **TC-PROF-06** | Profile Photo| Student clicks "Remove Photo" | Old image deleted from disk, default initials badge restored | **FIXED & RETESTED** |
| **TC-PROF-07** | Password | Student changes password with correct current password | Hash updated in DB with `password_hash(PASSWORD_BCRYPT)` | **FIXED & RETESTED** |
| **TC-PROF-08** | Password | Student enters incorrect current password | Update rejected: *"Current password was entered incorrectly"* | **FIXED & RETESTED** |
| **TC-PROF-09** | Locked Data | Student attempts to edit enrollment_no or course in HTML | Protected by backend: official roster fields are read-only | **PASS** |

---

## 7. Search & Discovery

| Test ID | Module | Scenario | Expected Result | Status |
| :--- | :--- | :--- | :--- | :---: |
| **TC-SRCH-01** | Search | Student searches for keyword (e.g. "binary") | Matches titles, descriptions, and tags case-insensitively | **PASS** |
| **TC-SRCH-02** | Search | Student filters search by Subject Category | Restricts results to selected category | **PASS** |
| **TC-SRCH-03** | Search | No results found for query | Shows friendly empty state with button to ask this question | **PASS** |
| **TC-SRCH-04** | Search | Special characters in search query (`<`, `>`, `%`, `'`) | Safely parameterized via PDO; no SQL errors or XSS | **PASS** |

---

## 8. Notifications & Content Moderation

| Test ID | Module | Scenario | Expected Result | Status |
| :--- | :--- | :--- | :--- | :---: |
| **TC-NOTIF-01**| Notifications| Answer submitted on student's question | Notification created in `notifications` table | **PASS** |
| **TC-NOTIF-02**| Notifications| Student opens `student/notifications.php` | Displays unread badges, marks notifications as read | **PASS** |
| **TC-NOTIF-03**| Moderation | Student clicks "Report" on question or answer | Report modal prompts reason, submitted to `reports` queue | **PASS** |
| **TC-MOD-01** | Admin Reports| Admin views `admin/reports.php` | Lists all pending reports with reporter name and content snippet| **PASS** |
| **TC-MOD-02** | Admin Reports| Admin clicks "Hide & Resolve" on reported question | Question status set to `hidden`, report marked `resolved` | **PASS** |
| **TC-MOD-03** | Admin Reports| Admin clicks "Dismiss" on report | Report marked `dismissed`, content remains visible | **PASS** |

---

## 9. Administrator Portal & Roster Operations

| Test ID | Module | Scenario | Expected Result | Status |
| :--- | :--- | :--- | :--- | :---: |
| **TC-ADM-01** | Dashboard | Admin views `admin/dashboard.php` | Displays real-time KPI counts (Students, Questions, Answers, Reports)| **PASS** |
| **TC-ADM-02** | Students | Admin adds single student to roster | New record created in `allowed_students` | **PASS** |
| **TC-ADM-03** | Bulk CSV | Admin uploads CSV with student roster | Auto-maps columns, inserts students, updates existing duplicates | **FIXED & RETESTED** |
| **TC-ADM-04** | Questions | Admin hides or deletes inappropriate question | Status toggles or record permanently deleted | **PASS** |
| **TC-ADM-05** | Categories | Admin creates new category (e.g. "Cloud Computing") | Category created with automatic slug generation | **PASS** |
| **TC-ADM-06** | Categories | Admin deletes category with existing questions | Blocked with warning: *"Cannot delete category with linked questions"* | **FIXED & RETESTED** |
| **TC-ADM-07** | Settings | Admin updates administrator password | Successfully verified and hashed with `PASSWORD_DEFAULT` | **PASS** |

---

## 10. Responsive & Viewport Testing

| Viewport | Device Class | Target Pages | Observed Behavior | Status |
| :--- | :--- | :--- | :--- | :---: |
| **1440px** | Large Desktop | Dashboard, Question, Admin | Full 3-column layout, left sidebar, right widgets visible | **PASS** |
| **1366px** | Standard Laptop | All Pages | Clean layout, proportional margins, no horizontal scroll | **PASS** |
| **1024px** | Tablet Landscape | Dashboard, Admin | 2-column layout, right sidebar widgets hide gracefully | **PASS** |
| **768px** | Tablet Portrait | Feed, Question, Profile | 1-column layout, mobile bottom bar appears, touch menus | **PASS** |
| **390px** | Mobile Standard (iPhone) | Feed, Ask, Profile | Cards compact, action buttons stack cleanly, bottom nav pinned | **PASS** |
| **360px** | Small Mobile (Android) | All Pages | Typography scales down, badges wrap without clipping | **PASS** |

---

## 11. Security Audit Summary

| Check | Vulnerability Category | Protection Mechanism | Status |
| :--- | :--- | :--- | :---: |
| **SQL Injection** | OWASP Top 10 A03 | 100% of queries use PDO prepared statements with parameter binding | **PASS** |
| **Cross-Site Scripting (XSS)** | OWASP Top 10 A03 | All output wrapped in `e()` (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`) | **PASS** |
| **Cross-Site Request Forgery** | OWASP Top 10 A01 | Hex-64 CSRF tokens generated per session and validated on all POSTs | **PASS** |
| **Authentication Bypass** | OWASP Top 10 A07 | Strict role separation (`is_student()`, `is_admin()`, `require_login()`) | **PASS** |
| **Session Fixation** | OWASP Top 10 A07 | `session_regenerate_id(true)` executed upon successful authentication | **PASS** |
| **Unrestricted File Upload** | OWASP Top 10 A08 | MIME inspection, size limit (2MB), `.htaccess` denying script execution | **PASS** |
| **Password Storage** | OWASP Top 10 A02 | BCRYPT hashing with cost 10 (`password_hash`, `password_verify`) | **PASS** |
