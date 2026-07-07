-- QuiXinq Database Schema and Seed Data
-- Compatible with MySQL 5.7+ / 8.0+ and MariaDB

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `quiz_logs`;
DROP TABLE IF EXISTS `quiz_answers`;
DROP TABLE IF EXISTS `quiz_attempts`;
DROP TABLE IF EXISTS `choices`;
DROP TABLE IF EXISTS `questions`;
DROP TABLE IF EXISTS `quizzes`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Users Table (Admin and Teachers)
CREATE TABLE `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(255) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'teacher') NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Quizzes Table
CREATE TABLE `quizzes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `teacher_id` INT NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `description` TEXT NULL,
  `join_code` VARCHAR(8) NOT NULL UNIQUE,
  `start_time` DATETIME NULL,
  `end_time` DATETIME NULL,
  `question_timer` INT NOT NULL DEFAULT 30, -- in seconds
  `violation_limit` INT NOT NULL DEFAULT 3,
  `max_students` INT NOT NULL DEFAULT 0, -- 0 means unlimited
  `allow_late_join` TINYINT(1) NOT NULL DEFAULT 1,
  `allow_resume` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Questions Table
CREATE TABLE `questions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `quiz_id` INT NOT NULL,
  `question_text` TEXT NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Choices Table
CREATE TABLE `choices` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `question_id` INT NOT NULL,
  `choice_text` TEXT NOT NULL,
  `is_correct` TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Quiz Attempts Table
CREATE TABLE `quiz_attempts` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `quiz_id` INT NOT NULL,
  `student_name` VARCHAR(255) NOT NULL,
  `section` VARCHAR(255) NOT NULL,
  `join_code` VARCHAR(8) NOT NULL,
  `fingerprint` VARCHAR(255) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `user_agent` TEXT NOT NULL,
  `score` INT NOT NULL DEFAULT 0,
  `violation_count` INT NOT NULL DEFAULT 0,
  `current_question_number` INT NOT NULL DEFAULT 1, -- 1-based progress index
  `status` ENUM('in_progress', 'submitted', 'flagged', 'expired') NOT NULL DEFAULT 'in_progress',
  `started_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `submitted_at` TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY `unique_quiz_student_section` (`quiz_id`, `student_name`, `section`),
  FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Quiz Answers Table (Preventing duplicates for (attempt_id, question_id))
CREATE TABLE `quiz_answers` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `attempt_id` INT NOT NULL,
  `question_id` INT NOT NULL,
  `choice_id` INT NULL, -- NULL indicates skipped / no answer
  `is_correct` TINYINT(1) NOT NULL DEFAULT 0,
  `answered_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `unique_attempt_question` (`attempt_id`, `question_id`),
  FOREIGN KEY (`attempt_id`) REFERENCES `quiz_attempts` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`choice_id`) REFERENCES `choices` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Quiz Logs Table (Auditing tab change, focus loss, shortcuts, etc.)
CREATE TABLE `quiz_logs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `attempt_id` INT NOT NULL,
  `question_id` INT NULL,
  `event_type` VARCHAR(50) NOT NULL,
  `details` TEXT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`attempt_id`) REFERENCES `quiz_attempts` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ==========================================
-- SEED DATA
-- ==========================================

-- Seed Users:
-- Admin: xinq@quixinq.local
-- Teacher: nikka.antoque@quixinq.com
INSERT INTO `users` (`id`, `name`, `email`, `password`, `role`) VALUES
(1, 'xinQ', 'xinq@quixinq.local', '$2y$12$s303crNIgsNwLR0UKw8cpOelaXcdZbGxJOPpNM9eSR6vA/tVHG0wq', 'admin'),
(2, 'Nikka Antoque', 'nikka.antoque@quixinq.com', '$2y$12$6yrW0tV0wAQ6ymoOI7vefety9xjcqpGb5mgkgqIF.Pesfpk6NnzKm', 'teacher');

-- Seed Quiz: Grade 7 Journalism
INSERT INTO `quizzes` (`id`, `teacher_id`, `title`, `description`, `join_code`, `start_time`, `end_time`, `question_timer`, `violation_limit`, `max_students`, `allow_late_join`, `allow_resume`, `is_active`) VALUES
(1, 2, 'Grade 7 Journalism - Quarter 1 - Week 1 Quiz', 'Introduction to Journalism: Origin, History, Definitions, Types, and School Publications.', '48291376', '2026-07-01 08:00:00', '2030-12-31 17:00:00', 30, 3, 50, 1, 1, 1);

-- Seed Questions and Choices
-- Question 1
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (1, 1, 'The word journal came from the Latin word diurnal, which means ________.');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(1, 'daily', 1),
(1, 'newspaper', 0),
(1, 'writing', 0),
(1, 'information', 0);

-- Question 2
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (2, 1, 'In ancient Rome, government bulletins posted in public places were called ________.');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(2, 'Roman Records', 0),
(2, 'Acta Diurnal', 1),
(2, 'Daily Bulletin', 0),
(2, 'Public Notices', 0);

-- Question 3
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (3, 1, 'According to Noah Webster, journalism is the occupation of writing for ________.');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(3, 'television stations', 0),
(3, 'radio programs', 0),
(3, 'newspapers and other periodicals', 1),
(3, 'libraries', 0);

-- Question 4
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (4, 1, 'Fraser F. Bond defined journalism as something through which news and comments ________.');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(4, 'are printed every day', 0),
(4, 'are written by students', 0),
(4, 'are sold to readers', 0),
(4, 'reach the public', 1);

-- Question 5
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (5, 1, 'Which event is considered news?');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(5, 'A man bites a dog.', 1),
(5, 'A dog bites a man.', 0),
(5, 'A family eats dinner.', 0),
(5, 'A student goes to school.', 0);

-- Question 6
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (6, 1, 'Which type of journalism delivers news through television and radio?');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(6, 'Print Journalism', 0),
(6, 'Broadcast Journalism', 1),
(6, 'Online Journalism', 0),
(6, 'Literary Journalism', 0);

-- Question 7
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (7, 1, 'Which type of journalism uses the internet to deliver news?');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(7, 'Print Journalism', 0),
(7, 'Broadcast Journalism', 0),
(7, 'Online Journalism', 1),
(7, 'Investigative Journalism', 0);

-- Question 8
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (8, 1, 'Which type of journalism publishes news through newspapers and magazines?');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(8, 'Broadcast Journalism', 0),
(8, 'Online Journalism', 0),
(8, 'Campus Journalism', 0),
(8, 'Print Journalism', 1);

-- Question 9
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (9, 1, 'Which is the English official school publication of NSNHS?');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(9, 'The Cottonfield', 1),
(9, 'Ang Bulak', 0),
(9, 'The Philippine Star', 0),
(9, 'Daily Tribune', 0);

-- Question 10
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (10, 1, 'Which is the Filipino official school publication of NSNHS?');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(10, 'The Cottonfield', 0),
(10, 'Ang Bulak', 1),
(10, 'Balita', 0),
(10, 'The Manila Bulletin', 0);

-- Seed Quiz 2: Grade 10 Journalism
INSERT INTO `quizzes` (`id`, `teacher_id`, `title`, `description`, `join_code`, `start_time`, `end_time`, `question_timer`, `violation_limit`, `max_students`, `allow_late_join`, `allow_resume`, `is_active`) VALUES
(2, 2, 'Grade 10 Journalism - Broadcast Journalism Principles', 'Quiz on core ethical principles of broadcast journalism: Truth, Balance, Trustworthiness, Righteousness, and Decorum.', '10101010', '2026-07-01 08:00:00', '2030-12-31 17:00:00', 30, 3, 50, 1, 1, 1);

-- Seed Questions and Choices for Quiz 2
-- Question 11
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (11, 2, 'What principle is being violated if a broadcaster accepts money to change their report on a controversial topic?');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(11, 'Truth', 0),
(11, 'Trustworthiness', 1),
(11, 'Balance', 0),
(11, 'Open-mindedness', 0);

-- Question 12
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (12, 2, 'Which principle emphasizes that a broadcaster should always correct any mistakes made during a report?');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(12, 'Accountability', 0),
(12, 'Obedience', 0),
(12, 'Truth', 1),
(12, 'Prudence', 0);

-- Question 13
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (13, 2, 'A broadcaster is reporting on a sensitive topic involving a whistleblower. What principle should they observe in order to protect the identity of the source?');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(13, 'Open-mindedness', 0),
(13, 'Righteousness', 0),
(13, 'Carefulness and Prudence', 1),
(13, 'Respect', 0);

-- Question 14
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (14, 2, 'Situation: During a live debate, the broadcaster allows both sides to speak and explains each point fairly without insulting anyone. What principle is being practiced?');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(14, 'Balance', 1),
(14, 'Dignity and Decorum', 0),
(14, 'Respect', 0),
(14, 'Authority of the Constitution', 0);

-- Question 15
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (15, 2, 'Which of the following reflects the principle of Dignity and Decorum?');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(15, 'Challenging guests with rude remarks', 0),
(15, 'Presenting biased information', 0),
(15, 'Displaying professionalism and humility inside and outside the station', 1),
(15, 'Refusing to follow the National Broadcast Code', 0);

-- Question 16
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (16, 2, 'Situation: A broadcaster researches carefully before airing a report to avoid spreading wrong information. What principle is shown here?');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(16, 'Righteousness', 0),
(16, 'Effective', 0),
(16, 'Obedient', 0),
(16, 'Responsible', 1);

-- Question 17
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (17, 2, 'What principle encourages broadcasters to support the freedom of the press and the audience’s right to receive information?');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(17, 'Respect', 0),
(17, 'Obedience', 0),
(17, 'Authority of the Constitution', 1),
(17, 'Trustworthiness', 0);

-- Question 18
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (18, 2, 'Situation: A broadcaster says, “This person is guilty” even before the court has made a decision. Which principle is being ignored?');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(18, 'Respect', 1),
(18, 'Open-mindedness', 0),
(18, 'Effectiveness', 0),
(18, 'Prudence', 0);

-- Question 19
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (19, 2, 'Which principle stresses that a broadcaster must always stand for what is right and expose what is wrong?');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(19, 'Open-mindedness', 0),
(19, 'Righteousness', 1),
(19, 'Dignity', 0),
(19, 'Obedience', 0);

-- Question 20
INSERT INTO `questions` (`id`, `quiz_id`, `question_text`) VALUES (20, 2, 'Situation: A broadcaster never alters or fakes images or reports, and always gives credit to other creators when using their work. What principle is being followed?');
INSERT INTO `choices` (`question_id`, `choice_text`, `is_correct`) VALUES
(20, 'Trustworthiness', 1),
(20, 'Obedience', 0),
(20, 'Truth', 0),
(20, 'Carefulness', 0);
