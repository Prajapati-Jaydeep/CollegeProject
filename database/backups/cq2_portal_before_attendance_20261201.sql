-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: 127.0.0.1    Database: cq2_portal
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `allowed_students`
--

DROP TABLE IF EXISTS `allowed_students`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `allowed_students` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `enrollment_no` varchar(40) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `email` varchar(254) NOT NULL,
  `course` varchar(120) NOT NULL,
  `semester` tinyint(3) unsigned NOT NULL CHECK (`semester` > 0),
  `is_registered` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `enrollment_no` (`enrollment_no`),
  UNIQUE KEY `email` (`email`),
  KEY `idx_roster_email` (`email`),
  KEY `idx_roster_enrollment` (`enrollment_no`)
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `allowed_students`
--

LOCK TABLES `allowed_students` WRITE;
/*!40000 ALTER TABLE `allowed_students` DISABLE KEYS */;
INSERT INTO `allowed_students` VALUES (1,'SU2024CS001','Aarav Prajapati','aarav.patel@shreyarth.edu','B.Tech Computer Science',5,1,'2026-11-26 14:28:38','2026-11-28 15:42:59'),(2,'SU2024CS002','Diya Sharma','diya.sharma@shreyarth.edu','B.Tech Computer Science',4,0,'2026-11-26 14:28:38','2026-11-26 14:28:38'),(3,'SU2024CS003','Ananya Shah','ananya.shah@shreyarth.edu','B.Tech Computer Science',3,0,'2026-11-26 14:28:38','2026-11-26 14:28:38'),(4,'SU2024CS004','Rohan Mehta','rohan.mehta@shreyarth.edu','BCA',2,0,'2026-11-26 14:28:38','2026-11-26 14:28:38'),(5,'SU2024CS005','Pooja Joshi','pooja.joshi@shreyarth.edu','B.Tech Computer Science',6,0,'2026-11-26 14:28:38','2026-11-26 14:28:38'),(6,'2402104107','Prajapati Jaydeep','pjaydeep2625@gmail.com','BCA-H',5,1,'2026-11-26 14:57:59','2026-11-28 15:43:49'),(7,'SU2024CS006','Kabir Verma','kabir.verma@shreyarth.edu','B.Tech Computer Science',4,0,'2026-11-26 18:12:43','2026-11-26 18:12:43'),(8,'SU2024CS007','Sneha Desai','sneha.desai@shreyarth.edu','BCA',2,0,'2026-11-26 18:12:43','2026-11-26 18:12:43'),(9,'SU2024CS008','Aryan Patel','aryan.patel@shreyarth.edu','B.Tech Computer Science',3,0,'2026-11-26 18:12:43','2026-11-26 18:12:43'),(10,'SU2024CS009','Meera Nair','meera.nair@shreyarth.edu','BCA H',4,0,'2026-11-26 18:12:43','2026-11-26 18:12:43'),(11,'SU2024CS010','Vikram Rathore','vikram.rathore@shreyarth.edu','B.Tech Computer Science',6,0,'2026-11-26 18:12:43','2026-11-26 18:12:43'),(12,'SU2024CS011','Isha Trivedi','isha.trivedi@shreyarth.edu','BCA',4,0,'2026-11-26 18:12:43','2026-11-26 18:12:43'),(13,'SU2024CS012','Devansh Modi','devansh.modi@shreyarth.edu','B.Tech Computer Science',2,0,'2026-11-26 18:12:43','2026-11-26 18:12:43'),(14,'SU2024CS013','Riya Kulkarni','riya.kulkarni@shreyarth.edu','BCA H',6,1,'2026-11-26 18:12:43','2026-11-26 18:14:27'),(15,'SU2024CS014','Nikhil Joshi','nikhil.joshi@shreyarth.edu','B.Tech Computer Science',4,0,'2026-11-26 18:12:43','2026-11-26 18:12:43'),(16,'SU2024CS015','Tanvi Bhatt','tanvi.bhatt@shreyarth.edu','BCA',3,0,'2026-11-26 18:12:43','2026-11-26 18:12:43');
/*!40000 ALTER TABLE `allowed_students` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `answers`
--

DROP TABLE IF EXISTS `answers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `answers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `question_id` bigint(20) unsigned NOT NULL,
  `author_id` bigint(20) unsigned NOT NULL,
  `body` text NOT NULL,
  `is_accepted` tinyint(1) NOT NULL DEFAULT 0,
  `is_hidden` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_answer_question` (`question_id`,`created_at`),
  KEY `idx_answer_author` (`author_id`),
  CONSTRAINT `fk_answer_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_answer_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `answers`
--

LOCK TABLES `answers` WRITE;
/*!40000 ALTER TABLE `answers` DISABLE KEYS */;
INSERT INTO `answers` VALUES (1,1,1,'Generally, modern MySQL query optimizers can rewrite certain correlated subqueries into joins. However, explicit JOINs are almost always preferred when you need columns from multiple tables. Use EXISTS when you only need to check for presence and want the optimizer to short-circuit upon finding the first match.',0,0,'2026-11-26 14:28:38','2026-11-26 14:28:38'),(2,8,2,'This All Are make For Our Project Checking.',0,0,'2026-11-26 18:05:34','2026-11-26 18:05:34');
/*!40000 ALTER TABLE `answers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bookmarks`
--

DROP TABLE IF EXISTS `bookmarks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bookmarks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `question_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_bookmark_user_question` (`user_id`,`question_id`),
  KEY `fk_bookmark_question` (`question_id`),
  CONSTRAINT `fk_bookmark_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bookmark_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bookmarks`
--

LOCK TABLES `bookmarks` WRITE;
/*!40000 ALTER TABLE `bookmarks` DISABLE KEYS */;
/*!40000 ALTER TABLE `bookmarks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `categories`
--

DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `categories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(110) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `icon` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  UNIQUE KEY `slug` (`slug`),
  KEY `idx_category_slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories`
--

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES (1,'Advanced Java','advanced-java','Object-oriented programming, multithreading, collections, Servlets, and JSP.','coffee','2026-11-26 14:28:38','2026-11-26 14:28:38'),(2,'PHP','php','Server-side web development, PDO, session handling, and backend architectures.','code','2026-11-26 14:28:38','2026-11-26 14:28:38'),(3,'Linux','linux','Kernel basics, shell scripting, command line utilities, permissions, and servers.','terminal','2026-11-26 14:28:38','2026-11-26 14:28:38'),(4,'Software Engineering','software-engineering','SDLC methodologies, Agile, UML modeling, design patterns, and testing.','layers','2026-11-26 14:28:38','2026-11-26 14:28:38'),(5,'Database Management','database-management','Relational database design, SQL optimization, normalization, and transactions.','database','2026-11-26 14:28:38','2026-11-26 14:28:38'),(6,'Computer Networks','computer-networks','OSI model, TCP/IP, routing protocols, socket programming, and network security.','network','2026-11-26 14:28:38','2026-11-26 14:28:38'),(7,'Python','python','Data structures, scripting, OOP, Flask/Django, and scientific computation.','cpu','2026-11-26 14:28:38','2026-11-26 14:28:38'),(8,'Web Development','web-development','HTML5 semantic markup, modern CSS layouts, JavaScript ES6+, and responsive UI.','globe','2026-11-26 14:28:38','2026-11-26 14:28:38'),(9,'Artificial Intelligence','artificial-intelligence','Search algorithms, heuristic analysis, machine learning basics, and neural nets.','zap','2026-11-26 14:28:38','2026-11-26 14:28:38');
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `comments`
--

DROP TABLE IF EXISTS `comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `comments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `answer_id` bigint(20) unsigned NOT NULL,
  `author_id` bigint(20) unsigned NOT NULL,
  `body` text NOT NULL,
  `is_hidden` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_comment_answer` (`answer_id`,`created_at`),
  KEY `fk_comment_author` (`author_id`),
  CONSTRAINT `fk_comment_answer` FOREIGN KEY (`answer_id`) REFERENCES `answers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_comment_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `comments`
--

LOCK TABLES `comments` WRITE;
/*!40000 ALTER TABLE `comments` DISABLE KEYS */;
/*!40000 ALTER TABLE `comments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `recipient_id` bigint(20) unsigned NOT NULL,
  `sender_id` bigint(20) unsigned DEFAULT NULL,
  `question_id` bigint(20) unsigned DEFAULT NULL,
  `type` varchar(50) NOT NULL DEFAULT 'interaction',
  `title` varchar(150) DEFAULT NULL,
  `related_url` varchar(255) DEFAULT NULL,
  `source_type` varchar(30) DEFAULT NULL,
  `source_id` bigint(20) unsigned DEFAULT NULL,
  `message` varchar(255) NOT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notification_recipient_source` (`recipient_id`,`source_type`,`source_id`),
  KEY `idx_notification_recipient` (`recipient_id`,`read_at`,`created_at`),
  KEY `fk_notification_sender` (`sender_id`),
  KEY `fk_notification_question` (`question_id`),
  KEY `idx_notification_recipient_created` (`recipient_id`,`created_at`),
  CONSTRAINT `fk_notification_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notification_recipient` FOREIGN KEY (`recipient_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notification_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
INSERT INTO `notifications` VALUES (1,1,2,8,'answer',NULL,NULL,NULL,NULL,'Aarav Prajapati answered your question: \"this a tyrial Question 2\"',NULL,'2026-11-26 18:05:34'),(2,3,NULL,NULL,'welcome',NULL,NULL,NULL,NULL,'Welcome to CQ², Riya Kulkarni! Feel free to explore questions and ask your own.',NULL,'2026-11-26 18:14:27'),(3,4,NULL,NULL,'welcome',NULL,NULL,NULL,NULL,'Welcome to CQ², Prajapati Jaydeep! Feel free to explore questions and ask your own.','2026-11-27 08:16:44','2026-11-27 08:01:13'),(13,4,1,NULL,'result_announcement','SEM 5 RESULT DECLEARD','student/results.php','result_announcement',13,'AJ RESULT AAYEGA.','2026-11-29 15:24:23','2026-11-29 15:23:33'),(14,4,1,NULL,'result_published','Result Published','student/result-detail.php?id=24','student_result',24,'End Semester Examination result published for BCA-H, Semester 5 (2025-26).','2026-11-29 16:10:48','2026-11-29 16:09:58');
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `questions`
--

DROP TABLE IF EXISTS `questions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `questions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `author_id` bigint(20) unsigned NOT NULL,
  `category_id` bigint(20) unsigned NOT NULL,
  `title` varchar(200) NOT NULL,
  `body` text NOT NULL,
  `tags` varchar(255) DEFAULT NULL,
  `views` int(10) unsigned NOT NULL DEFAULT 0,
  `status` enum('open','closed','hidden') NOT NULL DEFAULT 'open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_question_category` (`category_id`,`created_at`),
  KEY `idx_question_author` (`author_id`,`created_at`),
  KEY `idx_question_status` (`status`),
  FULLTEXT KEY `ft_question_search` (`title`,`body`),
  CONSTRAINT `fk_question_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_question_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `questions`
--

LOCK TABLES `questions` WRITE;
/*!40000 ALTER TABLE `questions` DISABLE KEYS */;
INSERT INTO `questions` VALUES (1,2,5,'When should I use an SQL JOIN instead of a correlated subquery?','In Database Management, I frequently encounter scenarios where both an INNER JOIN and an EXISTS/IN subquery achieve the same result. What are the performance implications and when is one preferred over the other in MySQL?','sql,database,optimization',22,'open','2026-11-26 14:28:38','2026-11-27 14:33:03'),(7,2,1,'this is a Trial Question','aarav.patel@saarav.patel@shreyarth.eduaarav.patel@shreyarth.edu','java',4,'open','2026-11-26 14:46:13','2026-11-27 14:32:54'),(8,1,9,'this a tyrial Question 2','admin@shreyarth.eduadmin@shreyarth.eduadmin@shreyarth.eduadmin@shreyarth.edu','example2',11,'open','2026-11-26 14:50:00','2026-11-26 18:07:11'),(9,4,2,'Hello kaise ho ap log?','Yeh mere 3rd Trial Question hai','trail php',2,'open','2026-11-27 14:35:47','2026-11-28 14:55:24');
/*!40000 ALTER TABLE `questions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reports`
--

DROP TABLE IF EXISTS `reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reporter_id` bigint(20) unsigned NOT NULL,
  `question_id` bigint(20) unsigned DEFAULT NULL,
  `answer_id` bigint(20) unsigned DEFAULT NULL,
  `comment_id` bigint(20) unsigned DEFAULT NULL,
  `reason` varchar(255) NOT NULL,
  `status` enum('pending','resolved','dismissed') NOT NULL DEFAULT 'pending',
  `admin_notes` text DEFAULT NULL,
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_report_status` (`status`,`created_at`),
  KEY `fk_report_reporter` (`reporter_id`),
  KEY `fk_report_question` (`question_id`),
  KEY `fk_report_answer` (`answer_id`),
  KEY `fk_report_comment` (`comment_id`),
  KEY `fk_report_reviewed_by` (`reviewed_by`),
  CONSTRAINT `fk_report_answer` FOREIGN KEY (`answer_id`) REFERENCES `answers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_report_comment` FOREIGN KEY (`comment_id`) REFERENCES `comments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_report_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_report_reporter` FOREIGN KEY (`reporter_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_report_reviewed_by` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reports`
--

LOCK TABLES `reports` WRITE;
/*!40000 ALTER TABLE `reports` DISABLE KEYS */;
/*!40000 ALTER TABLE `reports` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `result_announcement_targets`
--

DROP TABLE IF EXISTS `result_announcement_targets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `result_announcement_targets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `announcement_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned DEFAULT NULL,
  `course` varchar(120) DEFAULT NULL,
  `semester` tinyint(3) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_announcement_target_student` (`announcement_id`,`student_id`,`course`,`semester`),
  KEY `idx_announcement_target_course_semester` (`announcement_id`,`course`,`semester`),
  KEY `fk_announcement_target_student` (`student_id`),
  CONSTRAINT `fk_announcement_target_announcement` FOREIGN KEY (`announcement_id`) REFERENCES `result_announcements` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_announcement_target_student` FOREIGN KEY (`student_id`) REFERENCES `allowed_students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `result_announcement_targets`
--

LOCK TABLES `result_announcement_targets` WRITE;
/*!40000 ALTER TABLE `result_announcement_targets` DISABLE KEYS */;
INSERT INTO `result_announcement_targets` VALUES (2,10,NULL,'BCA-H',5,'2026-11-29 15:01:31'),(3,11,NULL,'BCA-H',5,'2026-11-29 15:03:10'),(5,13,NULL,'BCA-H',5,'2026-11-29 15:23:33');
/*!40000 ALTER TABLE `result_announcement_targets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `result_announcements`
--

DROP TABLE IF EXISTS `result_announcements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `result_announcements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(150) DEFAULT NULL,
  `announcement_type` varchar(40) NOT NULL DEFAULT 'IMPORTANT_NOTICE',
  `target_type` varchar(30) NOT NULL DEFAULT 'COURSE_SEMESTER',
  `course` varchar(120) DEFAULT NULL,
  `semester` tinyint(3) unsigned DEFAULT NULL,
  `academic_year` varchar(20) DEFAULT NULL,
  `examination_name` varchar(150) DEFAULT NULL,
  `expected_date` date DEFAULT NULL,
  `expected_time` time DEFAULT NULL,
  `announcement_message` text NOT NULL,
  `status` enum('DRAFT','PUBLISHED','UNPUBLISHED','RESOLVED') NOT NULL DEFAULT 'DRAFT',
  `visible` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_result_announcement_target` (`course`,`semester`,`academic_year`,`status`,`visible`),
  KEY `fk_result_announcement_creator` (`created_by`),
  KEY `fk_result_announcement_updater` (`updated_by`),
  KEY `idx_result_announcement_status` (`status`,`visible`,`course`,`semester`),
  CONSTRAINT `fk_result_announcement_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_result_announcement_updater` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `result_announcements`
--

LOCK TABLES `result_announcements` WRITE;
/*!40000 ALTER TABLE `result_announcements` DISABLE KEYS */;
INSERT INTO `result_announcements` VALUES (2,'University Announcement','IMPORTANT_NOTICE','ALL_STUDENTS',NULL,NULL,NULL,NULL,NULL,NULL,'trail baises','DRAFT',1,1,1,'2026-11-28 15:28:49','2026-11-29 14:48:16'),(3,'University Announcement','IMPORTANT_NOTICE','COURSE_SEMESTER','BCA-H',4,NULL,NULL,NULL,NULL,'trail message','UNPUBLISHED',1,1,1,'2026-11-28 15:37:25','2026-11-29 14:48:16'),(4,'University Announcement','IMPORTANT_NOTICE','COURSE_SEMESTER','BCA-H',5,'2026-27','2nd','2026-10-12',NULL,'trial message 23','DRAFT',1,1,1,'2026-11-28 15:45:34','2026-11-29 14:48:16'),(8,'University Announcement','IMPORTANT_NOTICE','COURSE_SEMESTER','BCA-H',5,'2026-27','1st',NULL,NULL,'trail 3.','RESOLVED',1,1,1,'2026-11-28 16:12:08','2026-11-29 14:48:16'),(10,'Sem 5','RESULT_DATE','SPECIFIC_COURSE','BCA-H',5,NULL,'1st','2026-11-29',NULL,'tiral Messsgae','UNPUBLISHED',0,1,1,'2026-11-29 15:01:31','2026-11-29 15:11:10'),(11,NULL,'RESULT_PUBLISHED','COURSE_SEMESTER','BCA-H',5,NULL,NULL,'2026-11-29','22:00:00','Tab Result aayega','PUBLISHED',0,1,1,'2026-11-29 15:03:10','2026-11-29 15:03:10'),(13,'SEM 5 RESULT DECLEARD','EXAMINATION_NOTICE','COURSE_SEMESTER','BCA-H',5,'2026-27','2nd','2026-11-29','21:10:00','AJ RESULT AAYEGA.','PUBLISHED',1,1,1,'2026-11-29 15:23:07','2026-11-29 15:23:33');
/*!40000 ALTER TABLE `result_announcements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `result_audit_logs`
--

DROP TABLE IF EXISTS `result_audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `result_audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `result_id` bigint(20) unsigned DEFAULT NULL,
  `admin_id` bigint(20) unsigned DEFAULT NULL,
  `action` varchar(80) NOT NULL,
  `old_value` longtext DEFAULT NULL,
  `new_value` longtext DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_result_audit_result` (`result_id`,`created_at`),
  KEY `fk_result_audit_admin` (`admin_id`),
  CONSTRAINT `fk_result_audit_admin` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_result_audit_result` FOREIGN KEY (`result_id`) REFERENCES `student_results` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `result_audit_logs`
--

LOCK TABLES `result_audit_logs` WRITE;
/*!40000 ALTER TABLE `result_audit_logs` DISABLE KEYS */;
INSERT INTO `result_audit_logs` VALUES (1,24,1,'CORRECT','{\"id\":24,\"student_id\":6,\"course\":\"BCA-H\",\"semester\":5,\"academic_year\":\"2025-26\",\"examination_name\":\"End Semester Examination\",\"examination_type\":\"Semester Examination\",\"attempt_number\":1,\"total_marks\":\"109.00\",\"maximum_marks\":\"150.00\",\"percentage\":\"72.67\",\"sgpa\":\"8.00\",\"cgpa\":\"8.14\",\"total_credits\":\"4.00\",\"credits_earned\":\"4.00\",\"backlog_subjects\":null,\"remarks\":null,\"result_status\":\"PASS\",\"publication_status\":\"DRAFT\",\"declaration_date\":null,\"published_at\":null,\"scheduled_publish_at\":null,\"created_by\":1,\"updated_by\":1,\"created_at\":\"2026-11-29 21:27:09\",\"updated_at\":\"2026-11-29 21:27:09\"}','{\"student_id\":6,\"course\":\"BCA-H\",\"semester\":5,\"academic_year\":\"2025-26\",\"examination_name\":\"End Semester Examination\",\"examination_type\":\"Semester Examination\",\"attempt_number\":1,\"total_marks\":109,\"maximum_marks\":150,\"percentage\":72.67,\"sgpa\":8,\"cgpa\":8.14,\"total_credits\":4,\"credits_earned\":4,\"backlog_subjects\":null,\"remarks\":null,\"result_status\":\"PASS\",\"publication_status\":\"PUBLISHED\",\"declaration_date\":null,\"published_at\":\"2026-11-29 21:39:58\",\"scheduled_publish_at\":null,\"updated_by\":1,\"id\":24}','Result corrected by administrator','2026-11-29 16:09:58');
/*!40000 ALTER TABLE `result_audit_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `result_subject_marks`
--

DROP TABLE IF EXISTS `result_subject_marks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `result_subject_marks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_result_id` bigint(20) unsigned NOT NULL,
  `subject_id` bigint(20) unsigned DEFAULT NULL,
  `subject_code` varchar(40) NOT NULL,
  `subject_name` varchar(150) NOT NULL,
  `internal_marks` decimal(8,2) DEFAULT NULL,
  `internal_max_marks` decimal(8,2) DEFAULT NULL,
  `external_marks` decimal(8,2) DEFAULT NULL,
  `external_max_marks` decimal(8,2) DEFAULT NULL,
  `practical_marks` decimal(8,2) DEFAULT NULL,
  `practical_max_marks` decimal(8,2) DEFAULT NULL,
  `viva_marks` decimal(8,2) DEFAULT NULL,
  `viva_max_marks` decimal(8,2) DEFAULT NULL,
  `total_marks` decimal(8,2) DEFAULT NULL,
  `maximum_marks` decimal(8,2) DEFAULT NULL,
  `credits` decimal(5,2) unsigned NOT NULL DEFAULT 0.00,
  `grade` varchar(10) DEFAULT NULL,
  `grade_points` decimal(5,2) unsigned DEFAULT NULL,
  `subject_status` enum('PASS','FAIL','ATKT','ABSENT','WITHHELD','RECHECKING') NOT NULL DEFAULT 'PASS',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_result_subject_marks_result` (`student_result_id`),
  KEY `fk_result_subject_marks_subject` (`subject_id`),
  CONSTRAINT `fk_result_subject_marks_result` FOREIGN KEY (`student_result_id`) REFERENCES `student_results` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_result_subject_marks_subject` FOREIGN KEY (`subject_id`) REFERENCES `result_subjects_catalog` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=27 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `result_subject_marks`
--

LOCK TABLES `result_subject_marks` WRITE;
/*!40000 ALTER TABLE `result_subject_marks` DISABLE KEYS */;
INSERT INTO `result_subject_marks` VALUES (10,9,NULL,'CS501','Artificial Intelligence',29.00,30.00,45.00,70.00,35.00,50.00,NULL,NULL,109.00,150.00,4.00,'A',8.00,'PASS','2026-11-29 15:57:09'),(11,10,NULL,'CS401','Design and Analysis of Algorithms',22.00,30.00,49.00,70.00,37.00,50.00,NULL,NULL,108.00,150.00,4.00,'A',8.00,'PASS','2026-11-29 15:57:09'),(12,11,NULL,'CS301','Database Management Systems',29.00,30.00,65.00,70.00,43.00,50.00,NULL,NULL,137.00,150.00,4.00,'O',10.00,'PASS','2026-11-29 15:57:09'),(13,12,NULL,'BCA201','Programming in C++',25.00,30.00,43.00,70.00,35.00,50.00,NULL,NULL,103.00,150.00,4.00,'B+',7.00,'PASS','2026-11-29 15:57:09'),(14,13,NULL,'CS601','Machine Learning',22.00,30.00,58.00,70.00,44.00,50.00,NULL,NULL,124.00,150.00,4.00,'A+',9.00,'PASS','2026-11-29 15:57:09'),(15,14,NULL,'CS401','Design and Analysis of Algorithms',22.00,30.00,64.00,70.00,45.00,50.00,NULL,NULL,131.00,150.00,4.00,'A+',9.00,'PASS','2026-11-29 15:57:09'),(16,15,NULL,'BCA201','Programming in C++',25.00,30.00,49.00,70.00,42.00,50.00,NULL,NULL,116.00,150.00,4.00,'A',8.00,'PASS','2026-11-29 15:57:09'),(17,16,NULL,'CS301','Database Management Systems',19.00,30.00,47.00,70.00,46.00,50.00,NULL,NULL,112.00,150.00,4.00,'A',8.00,'PASS','2026-11-29 15:57:09'),(18,17,NULL,'BCAH401','Advanced Java',23.00,30.00,46.00,70.00,38.00,50.00,NULL,NULL,107.00,150.00,4.00,'A',8.00,'PASS','2026-11-29 15:57:09'),(19,18,NULL,'CS601','Machine Learning',24.00,30.00,45.00,70.00,36.00,50.00,NULL,NULL,105.00,150.00,4.00,'A',8.00,'PASS','2026-11-29 15:57:09'),(20,19,NULL,'BCA401','Java Programming',24.00,30.00,53.00,70.00,44.00,50.00,NULL,NULL,121.00,150.00,4.00,'A+',9.00,'PASS','2026-11-29 15:57:09'),(21,20,NULL,'CS201','Data Structures',19.00,30.00,65.00,70.00,42.00,50.00,NULL,NULL,126.00,150.00,4.00,'A+',9.00,'PASS','2026-11-29 15:57:09'),(22,21,NULL,'BCAH601','Data Science with Python',25.00,30.00,44.00,70.00,43.00,50.00,NULL,NULL,112.00,150.00,4.00,'A',8.00,'PASS','2026-11-29 15:57:09'),(23,22,NULL,'CS401','Design and Analysis of Algorithms',29.00,30.00,61.00,70.00,48.00,50.00,NULL,NULL,138.00,150.00,4.00,'O',10.00,'PASS','2026-11-29 15:57:09'),(24,23,NULL,'BCA301','Python Programming',22.00,30.00,64.00,70.00,36.00,50.00,NULL,NULL,122.00,150.00,4.00,'A+',9.00,'PASS','2026-11-29 15:57:09'),(26,24,NULL,'BCAH501','PHP & MySQL Web Applications',22.00,30.00,51.00,70.00,36.00,50.00,NULL,NULL,109.00,150.00,4.00,'A',8.00,'PASS','2026-11-29 16:09:58');
/*!40000 ALTER TABLE `result_subject_marks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `result_subjects_catalog`
--

DROP TABLE IF EXISTS `result_subjects_catalog`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `result_subjects_catalog` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `subject_code` varchar(40) NOT NULL,
  `subject_name` varchar(150) NOT NULL,
  `course` varchar(120) NOT NULL,
  `semester` tinyint(3) unsigned NOT NULL,
  `credits` decimal(5,2) unsigned NOT NULL DEFAULT 0.00,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_result_subject_course_semester_code` (`course`,`semester`,`subject_code`),
  KEY `idx_result_subject_lookup` (`course`,`semester`,`active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `result_subjects_catalog`
--

LOCK TABLES `result_subjects_catalog` WRITE;
/*!40000 ALTER TABLE `result_subjects_catalog` DISABLE KEYS */;
/*!40000 ALTER TABLE `result_subjects_catalog` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_results`
--

DROP TABLE IF EXISTS `student_results`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `student_results` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `course` varchar(120) NOT NULL,
  `semester` tinyint(3) unsigned NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `examination_name` varchar(150) NOT NULL,
  `examination_type` varchar(80) NOT NULL DEFAULT 'Semester Examination',
  `attempt_number` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `total_marks` decimal(8,2) unsigned DEFAULT NULL,
  `maximum_marks` decimal(8,2) unsigned DEFAULT NULL,
  `percentage` decimal(6,2) unsigned DEFAULT NULL,
  `sgpa` decimal(5,2) unsigned DEFAULT NULL,
  `cgpa` decimal(5,2) unsigned DEFAULT NULL,
  `total_credits` decimal(6,2) unsigned DEFAULT NULL,
  `credits_earned` decimal(6,2) unsigned DEFAULT NULL,
  `backlog_subjects` varchar(255) DEFAULT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `result_status` enum('PASS','FAIL','ATKT','BACKLOG','PENDING','WITHHELD','RECHECKING') NOT NULL DEFAULT 'PENDING',
  `publication_status` enum('DRAFT','UNDER_REVIEW','READY_TO_PUBLISH','PUBLISHED','WITHHELD','RECHECKING') NOT NULL DEFAULT 'DRAFT',
  `declaration_date` date DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  `scheduled_publish_at` datetime DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_student_result_attempt` (`student_id`,`course`,`semester`,`academic_year`,`examination_name`,`attempt_number`),
  KEY `idx_result_student` (`student_id`,`semester`,`publication_status`),
  KEY `idx_result_filters` (`course`,`semester`,`academic_year`,`publication_status`),
  KEY `fk_student_result_creator` (`created_by`),
  KEY `fk_student_result_updater` (`updated_by`),
  CONSTRAINT `fk_student_result_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_student_result_student` FOREIGN KEY (`student_id`) REFERENCES `allowed_students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_student_result_updater` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_results`
--

LOCK TABLES `student_results` WRITE;
/*!40000 ALTER TABLE `student_results` DISABLE KEYS */;
INSERT INTO `student_results` VALUES (9,1,'B.Tech Computer Science',5,'2025-26','End Semester Examination','Semester Examination',1,109.00,150.00,72.67,8.00,8.10,4.00,4.00,NULL,NULL,'PASS','DRAFT',NULL,NULL,NULL,1,1,'2026-11-29 15:57:09','2026-11-29 15:57:09'),(10,2,'B.Tech Computer Science',4,'2025-26','End Semester Examination','Semester Examination',1,108.00,150.00,72.00,8.00,8.09,4.00,4.00,NULL,NULL,'PASS','DRAFT',NULL,NULL,NULL,1,1,'2026-11-29 15:57:09','2026-11-29 15:57:09'),(11,3,'B.Tech Computer Science',3,'2025-26','End Semester Examination','Semester Examination',1,137.00,150.00,91.33,10.00,9.83,4.00,4.00,NULL,NULL,'PASS','DRAFT',NULL,NULL,NULL,1,1,'2026-11-29 15:57:09','2026-11-29 15:57:09'),(12,4,'BCA',2,'2025-26','End Semester Examination','Semester Examination',1,103.00,150.00,68.67,7.00,6.84,4.00,4.00,NULL,NULL,'PASS','DRAFT',NULL,NULL,NULL,1,1,'2026-11-29 15:57:09','2026-11-29 15:57:09'),(13,5,'B.Tech Computer Science',6,'2025-26','End Semester Examination','Semester Examination',1,124.00,150.00,82.67,9.00,8.81,4.00,4.00,NULL,NULL,'PASS','DRAFT',NULL,NULL,NULL,1,1,'2026-11-29 15:57:09','2026-11-29 15:57:09'),(14,7,'B.Tech Computer Science',4,'2025-26','End Semester Examination','Semester Examination',1,131.00,150.00,87.33,9.00,9.08,4.00,4.00,NULL,NULL,'PASS','DRAFT',NULL,NULL,NULL,1,1,'2026-11-29 15:57:09','2026-11-29 15:57:09'),(15,8,'BCA',2,'2025-26','End Semester Examination','Semester Examination',1,116.00,150.00,77.33,8.00,8.04,4.00,4.00,NULL,NULL,'PASS','DRAFT',NULL,NULL,NULL,1,1,'2026-11-29 15:57:09','2026-11-29 15:57:09'),(16,9,'B.Tech Computer Science',3,'2025-26','End Semester Examination','Semester Examination',1,112.00,150.00,74.67,8.00,7.97,4.00,4.00,NULL,NULL,'PASS','DRAFT',NULL,NULL,NULL,1,1,'2026-11-29 15:57:09','2026-11-29 15:57:09'),(17,10,'BCA H',4,'2025-26','End Semester Examination','Semester Examination',1,107.00,150.00,71.33,8.00,8.18,4.00,4.00,NULL,NULL,'PASS','DRAFT',NULL,NULL,NULL,1,1,'2026-11-29 15:57:09','2026-11-29 15:57:09'),(18,11,'B.Tech Computer Science',6,'2025-26','End Semester Examination','Semester Examination',1,105.00,150.00,70.00,8.00,7.95,4.00,4.00,NULL,NULL,'PASS','DRAFT',NULL,NULL,NULL,1,1,'2026-11-29 15:57:09','2026-11-29 15:57:09'),(19,12,'BCA',4,'2025-26','End Semester Examination','Semester Examination',1,121.00,150.00,80.67,9.00,8.91,4.00,4.00,NULL,NULL,'PASS','DRAFT',NULL,NULL,NULL,1,1,'2026-11-29 15:57:09','2026-11-29 15:57:09'),(20,13,'B.Tech Computer Science',2,'2025-26','End Semester Examination','Semester Examination',1,126.00,150.00,84.00,9.00,9.01,4.00,4.00,NULL,NULL,'PASS','DRAFT',NULL,NULL,NULL,1,1,'2026-11-29 15:57:09','2026-11-29 15:57:09'),(21,14,'BCA H',6,'2025-26','End Semester Examination','Semester Examination',1,112.00,150.00,74.67,8.00,7.92,4.00,4.00,NULL,NULL,'PASS','DRAFT',NULL,NULL,NULL,1,1,'2026-11-29 15:57:09','2026-11-29 15:57:09'),(22,15,'B.Tech Computer Science',4,'2025-26','End Semester Examination','Semester Examination',1,138.00,150.00,92.00,10.00,9.94,4.00,4.00,NULL,NULL,'PASS','DRAFT',NULL,NULL,NULL,1,1,'2026-11-29 15:57:09','2026-11-29 15:57:09'),(23,16,'BCA',3,'2025-26','End Semester Examination','Semester Examination',1,122.00,150.00,81.33,9.00,8.82,4.00,4.00,NULL,NULL,'PASS','DRAFT',NULL,NULL,NULL,1,1,'2026-11-29 15:57:09','2026-11-29 15:57:09'),(24,6,'BCA-H',5,'2025-26','End Semester Examination','Semester Examination',1,109.00,150.00,72.67,8.00,8.14,4.00,4.00,NULL,NULL,'PASS','PUBLISHED',NULL,'2026-11-29 21:39:58',NULL,1,1,'2026-11-29 15:57:09','2026-11-29 16:09:58');
/*!40000 ALTER TABLE `student_results` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `allowed_student_id` bigint(20) unsigned DEFAULT NULL,
  `full_name` varchar(150) NOT NULL,
  `email` varchar(254) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('student','admin') NOT NULL DEFAULT 'student',
  `avatar` varchar(255) DEFAULT NULL,
  `phone` varchar(25) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `designation` varchar(100) DEFAULT NULL,
  `department` varchar(150) DEFAULT NULL,
  `expertise` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  KEY `idx_user_email` (`email`),
  KEY `idx_user_role` (`role`),
  KEY `fk_user_allowed_student` (`allowed_student_id`),
  CONSTRAINT `fk_user_allowed_student` FOREIGN KEY (`allowed_student_id`) REFERENCES `allowed_students` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,NULL,'Vipul Mail','admin@shreyarth.edu','$2y$10$i/iR1Dg03OJR.n5Yybc/k.yAi4ozJA1JOrOdyBnDRQ5d/rShSJ91u','admin','uploads/avatars/avatar_1_0ea0ec167c141122.jpg',NULL,'Head Administrator for CQ² Portal.','Prof.','School of Science','Java',1,'2026-11-26 14:28:38','2026-11-27 14:30:45'),(2,1,'Aarav Prajapati','aarav.patel@shreyarth.edu','$2y$10$a1NcuPDQClssLG8pYojOcOIOW6GtP4/WSTOu7jPmDTfAEoQVfswgi','student','uploads/avatars/avatar_2_4ce04518a96e8657.png',NULL,'B.Tech CS Student passionate about Systems & Web Development.',NULL,NULL,NULL,1,'2026-11-26 14:28:38','2026-11-26 17:54:17'),(3,14,'Riya Kulkarni','riya.kulkarni@shreyarth.edu','$2y$10$/4eb/WmGLsyEHaLDAMi9tuBri70cvkzcKrv5Kwx2cLmroh51yzMeK','student',NULL,'8200124864','mera bio mere pechan',NULL,NULL,NULL,1,'2026-11-26 18:14:27','2026-11-26 18:15:04'),(4,6,'Prajapati Jaydeep','pjaydeep2625@gmail.com','$2y$10$KhnWGKmygfAFJwHoeTn8q.N7hl451GxCBMULHlkMjpxRC6tjRRk6W','student',NULL,NULL,'Mujhe Project Banana Pasnd hai and Yeh mera 1st Project hai 😁',NULL,NULL,NULL,1,'2026-11-27 08:01:13','2026-11-27 08:30:41');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `votes`
--

DROP TABLE IF EXISTS `votes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `votes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `question_id` bigint(20) unsigned DEFAULT NULL,
  `answer_id` bigint(20) unsigned DEFAULT NULL,
  `value` tinyint(4) NOT NULL CHECK (`value` in (-1,1)),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_vote_user_question` (`user_id`,`question_id`),
  UNIQUE KEY `idx_vote_user_answer` (`user_id`,`answer_id`),
  KEY `fk_vote_question` (`question_id`),
  KEY `fk_vote_answer` (`answer_id`),
  CONSTRAINT `fk_vote_answer` FOREIGN KEY (`answer_id`) REFERENCES `answers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_vote_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_vote_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `votes`
--

LOCK TABLES `votes` WRITE;
/*!40000 ALTER TABLE `votes` DISABLE KEYS */;
INSERT INTO `votes` VALUES (3,2,1,NULL,1,'2026-11-26 14:45:20','2026-11-26 14:45:20'),(4,2,7,NULL,1,'2026-11-26 14:46:17','2026-11-26 14:46:17'),(6,1,7,NULL,1,'2026-11-26 14:50:22','2026-11-26 14:50:24'),(7,2,8,NULL,1,'2026-11-26 18:05:58','2026-11-26 18:05:58'),(8,2,NULL,2,1,'2026-11-26 18:06:00','2026-11-26 18:06:00'),(9,4,1,NULL,-1,'2026-11-27 14:33:10','2026-11-27 14:33:35');
/*!40000 ALTER TABLE `votes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping routines for database 'cq2_portal'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-01 19:41:29
