-- =====================================================================
-- DCS Student Grade Portal - database.sql
-- North Eastern Mindanao State University - Cantilan Campus
-- ---------------------------------------------------------------------
-- Import this file through phpMyAdmin INTO AN EXISTING DATABASE
-- (e.g. if0_12345678_gradeportal on InfinityFree, or `gradeportal`
-- on XAMPP). It intentionally has NO CREATE DATABASE / USE statements.
-- Requires MySQL 8.0.16+ or MariaDB 10.2+ (CHECK constraints).
-- Default admin:  admin / admin123  (forced change on first login)
-- Sample student: 2024-01364 / NGOHO
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS grade_logs;
DROP TABLE IF EXISTS grades;
DROP TABLE IF EXISTS enrollments;
DROP TABLE IF EXISTS class_schedules;
DROP TABLE IF EXISTS students;
DROP TABLE IF EXISTS subjects;
DROP TABLE IF EXISTS courses;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS admins;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- Administrators (registrar staff)
-- ---------------------------------------------------------------------
CREATE TABLE admins (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username             VARCHAR(50)  NOT NULL,
  password_hash        VARCHAR(255) NOT NULL,
  full_name            VARCHAR(120) NOT NULL,
  must_change_password TINYINT(1)   NOT NULL DEFAULT 1,
  last_login_at        DATETIME     NULL,
  created_at           TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admin_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Degree programs
-- ---------------------------------------------------------------------
CREATE TABLE courses (
  id          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(10)  NOT NULL,          -- BSIT / BSCpE / BSCS
  print_label VARCHAR(20)  NOT NULL,          -- label on Report of Grades (BSInfoTech)
  name        VARCHAR(120) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_course_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Prospectus: subjects per course / year level / semester
-- ---------------------------------------------------------------------
CREATE TABLE subjects (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  course_id   TINYINT UNSIGNED NOT NULL,
  year_level  TINYINT UNSIGNED NOT NULL,
  semester    TINYINT UNSIGNED NOT NULL,
  code        VARCHAR(20)  NOT NULL,
  title       VARCHAR(150) NOT NULL,
  units       DECIMAL(3,1) NOT NULL DEFAULT 3.0,
  sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_subject_course_code (course_id, code),
  KEY idx_subject_term (course_id, year_level, semester),
  CONSTRAINT fk_subject_course FOREIGN KEY (course_id) REFERENCES courses (id) ON UPDATE CASCADE,
  CONSTRAINT chk_subject_year CHECK (year_level BETWEEN 1 AND 4),
  CONSTRAINT chk_subject_sem  CHECK (semester IN (1, 2)),
  CONSTRAINT chk_subject_units CHECK (units > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Key/value settings (active term, registrar info)
-- ---------------------------------------------------------------------
CREATE TABLE settings (
  setting_key   VARCHAR(50)  NOT NULL,
  setting_value VARCHAR(255) NOT NULL,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Students (password = hashed UPPERCASE last name)
-- ---------------------------------------------------------------------
CREATE TABLE students (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_number     CHAR(10)     NOT NULL,        -- YYYY-NNNNN
  last_name     VARCHAR(60)  NOT NULL,
  first_name    VARCHAR(80)  NOT NULL,
  middle_name   VARCHAR(60)  NOT NULL DEFAULT '',
  sex           ENUM('M','F') NOT NULL,
  course_id     TINYINT UNSIGNED NOT NULL,
  year_level    TINYINT UNSIGNED NOT NULL,
  section       VARCHAR(15)  NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_student_idno (id_number),
  KEY idx_student_filter (course_id, year_level, section),
  KEY idx_student_name (last_name, first_name),
  CONSTRAINT fk_student_course FOREIGN KEY (course_id) REFERENCES courses (id) ON UPDATE CASCADE,
  CONSTRAINT chk_student_year CHECK (year_level BETWEEN 1 AND 4)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Time / Days / Room per subject, term and section (for the printout)
-- ---------------------------------------------------------------------
CREATE TABLE class_schedules (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  subject_id  INT UNSIGNED NOT NULL,
  school_year CHAR(9)      NOT NULL,          -- 2025-2026
  semester    TINYINT UNSIGNED NOT NULL,
  section     VARCHAR(15)  NOT NULL,
  time_slot   VARCHAR(30)  NOT NULL DEFAULT '',
  days        VARCHAR(15)  NOT NULL DEFAULT '',
  room        VARCHAR(30)  NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  UNIQUE KEY uq_schedule (subject_id, school_year, semester, section),
  CONSTRAINT fk_schedule_subject FOREIGN KEY (subject_id) REFERENCES subjects (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- A student's enrollment in one school year + semester
-- ---------------------------------------------------------------------
CREATE TABLE enrollments (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id  INT UNSIGNED NOT NULL,
  school_year CHAR(9)      NOT NULL,
  semester    TINYINT UNSIGNED NOT NULL,
  year_level  TINYINT UNSIGNED NOT NULL,
  section     VARCHAR(15)  NOT NULL,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_enrollment (student_id, school_year, semester),
  KEY idx_enrollment_term (school_year, semester, section),
  CONSTRAINT fk_enrollment_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
  CONSTRAINT chk_enrollment_sem  CHECK (semester IN (1, 2)),
  CONSTRAINT chk_enrollment_year CHECK (year_level BETWEEN 1 AND 4)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- One row per subject in an enrollment. NULL grade = not yet graded.
-- ---------------------------------------------------------------------
CREATE TABLE grades (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  enrollment_id INT UNSIGNED NOT NULL,
  subject_id    INT UNSIGNED NOT NULL,
  grade         DECIMAL(2,1) NULL,
  gcompl        DECIMAL(2,1) NULL,             -- completion grade
  updated_by    INT UNSIGNED NULL,
  updated_at    TIMESTAMP    NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_grade (enrollment_id, subject_id),
  KEY idx_grade_subject (subject_id),
  CONSTRAINT fk_grade_enrollment FOREIGN KEY (enrollment_id) REFERENCES enrollments (id) ON DELETE CASCADE,
  CONSTRAINT fk_grade_subject    FOREIGN KEY (subject_id) REFERENCES subjects (id) ON UPDATE CASCADE,
  CONSTRAINT fk_grade_admin      FOREIGN KEY (updated_by) REFERENCES admins (id) ON DELETE SET NULL,
  CONSTRAINT chk_grade_range  CHECK (grade  IS NULL OR (grade  >= 1.0 AND grade  <= 5.0)),
  CONSTRAINT chk_gcompl_range CHECK (gcompl IS NULL OR (gcompl >= 1.0 AND gcompl <= 5.0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Audit trail of every grade change
-- ---------------------------------------------------------------------
CREATE TABLE grade_logs (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  grade_id    INT UNSIGNED NULL,
  student_id  INT UNSIGNED NULL,
  subject_id  INT UNSIGNED NULL,
  field       ENUM('grade','gcompl') NOT NULL DEFAULT 'grade',
  old_value   DECIMAL(2,1) NULL,
  new_value   DECIMAL(2,1) NULL,
  admin_id    INT UNSIGNED NULL,
  admin_name  VARCHAR(120) NOT NULL DEFAULT '',
  changed_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_log_student (student_id),
  KEY idx_log_time (changed_at),
  CONSTRAINT fk_log_grade FOREIGN KEY (grade_id) REFERENCES grades (id) ON DELETE SET NULL,
  CONSTRAINT fk_log_admin FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Failed login attempts (lockout after 5 tries for 5 minutes)
-- attempted_at = UNIX timestamp (avoids server timezone issues)
-- ---------------------------------------------------------------------
CREATE TABLE login_attempts (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_type    ENUM('student','admin') NOT NULL,
  identifier   VARCHAR(50)  NOT NULL,
  ip_address   VARCHAR(45)  NOT NULL,
  attempted_at INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  KEY idx_attempt_lookup (user_type, identifier, attempted_at),
  KEY idx_attempt_ip (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- SEED DATA
-- =====================================================================

-- Default admin: admin / admin123 (must change on first login)
INSERT INTO admins (id, username, password_hash, full_name, must_change_password) VALUES
(1, 'admin', '$2y$10$P8R8CWpvcIEMp.Sfr8wrVu9thXJ2y6gJ84mqMSm8CdIz8kJtyhmBC', 'System Administrator', 1);

INSERT INTO courses (id, code, print_label, name) VALUES
(1, 'BSIT',  'BSInfoTech', 'Bachelor of Science in Information Technology'),
(2, 'BSCpE', 'BSCpE',      'Bachelor of Science in Computer Engineering'),
(3, 'BSCS',  'BSCS',       'Bachelor of Science in Computer Science');

INSERT INTO settings (setting_key, setting_value) VALUES
('active_school_year', '2025-2026'),
('active_semester', '1'),
('registrar_name', 'REGISTRAR NAME'),
('registrar_title', 'MST-SS'),
('registrar_position', 'Registrar III');

-- Prospectus: BS INFORMATION TECHNOLOGY
INSERT INTO subjects (id, course_id, year_level, semester, code, title, units, sort_order) VALUES
(1, 1, 1, 1, 'GE-US', 'Understanding the Self', 3.0, 1),
(2, 1, 1, 1, 'GE-MMW', 'Mathematics in the Modern World', 3.0, 2),
(3, 1, 1, 1, 'GE-PC', 'Purposive Communication', 3.0, 3),
(4, 1, 1, 1, 'GE-RPH', 'Readings in Philippine History', 3.0, 4),
(5, 1, 1, 1, 'IT 111', 'Introduction to Computing', 3.0, 5),
(6, 1, 1, 1, 'IT 112', 'Computer Programming 1', 3.0, 6),
(7, 1, 1, 1, 'PATHFIT 1', 'Movement Competency Training', 2.0, 7),
(8, 1, 1, 1, 'NSTP 1', 'National Service Training Program 1', 3.0, 8),
(9, 1, 1, 2, 'GE-STS', 'Science, Technology and Society', 3.0, 1),
(10, 1, 1, 2, 'GE-TCW', 'The Contemporary World', 3.0, 2),
(11, 1, 1, 2, 'IT 121', 'Computer Programming 2', 3.0, 3),
(12, 1, 1, 2, 'IT 122', 'Discrete Mathematics', 3.0, 4),
(13, 1, 1, 2, 'IT 123', 'Introduction to Human Computer Interaction', 3.0, 5),
(14, 1, 1, 2, 'IT 124', 'Web Systems and Technologies 1', 3.0, 6),
(15, 1, 1, 2, 'PATHFIT 2', 'Exercise-based Fitness Activities', 2.0, 7),
(16, 1, 1, 2, 'NSTP 2', 'National Service Training Program 2', 3.0, 8),
(17, 1, 2, 1, 'ENTREP 1', 'The Entrepreneurial Mind', 3.0, 1),
(18, 1, 2, 1, 'GE-AA', 'Art Appreciation', 3.0, 2),
(19, 1, 2, 1, 'IT 211', 'Data Structures and Algorithm', 3.0, 3),
(20, 1, 2, 1, 'IT 212', 'Object Oriented Programming', 3.0, 4),
(21, 1, 2, 1, 'IT 213', 'Platform Technologies (Elective 1)', 3.0, 5),
(22, 1, 2, 1, 'IT 214', 'Hardware, Software and Peripherals', 3.0, 6),
(23, 1, 2, 1, 'IT 215', 'Internet of Things (IoT)', 3.0, 7),
(24, 1, 2, 1, 'PATHFIT 3', 'Choices Dance, Sports, Martial Arts, Group Exercise, Outdoor', 2.0, 8),
(25, 1, 2, 2, 'GE-ETHICS', 'Ethics', 3.0, 1),
(26, 1, 2, 2, 'IT 221', 'Information Management', 3.0, 2),
(27, 1, 2, 2, 'IT 222', 'Networking 1', 3.0, 3),
(28, 1, 2, 2, 'IT 223', 'Quantitative Methods (incl. Modeling and Simulation)', 3.0, 4),
(29, 1, 2, 2, 'IT 224', 'Integrative Programming and Technologies 1', 3.0, 5),
(30, 1, 2, 2, 'IT 225', 'Web Systems and Technologies 2', 3.0, 6),
(31, 1, 2, 2, 'IT 226', 'Mobile Application Development (Elective 2)', 3.0, 7),
(32, 1, 2, 2, 'PATHFIT 4', 'Choices: Dance, Sports, Martial Arts, Group Exercise, Outdoor and Adventure Activities', 2.0, 8),
(33, 1, 3, 1, 'GE-RIZAL', 'Life and Works of Rizal', 3.0, 1),
(34, 1, 3, 1, 'IT 311', 'Advanced Database Systems', 3.0, 2),
(35, 1, 3, 1, 'IT 312', 'Networking 2', 3.0, 3),
(36, 1, 3, 1, 'IT 313', 'System Integration and Architecture 1', 3.0, 4),
(37, 1, 3, 1, 'IT 314', 'Application Development and Emerging Technologies', 3.0, 5),
(38, 1, 3, 1, 'IT 315', 'Information Assurance and Security 1', 3.0, 6),
(39, 1, 3, 1, 'IT 316', 'Game Development (Elective 3)', 3.0, 7),
(40, 1, 3, 2, 'IT 321', 'Information Assurance and Security 2', 3.0, 1),
(41, 1, 3, 2, 'IT 322', 'System Integration and Architecture 2', 3.0, 2),
(42, 1, 3, 2, 'IT 323', 'Social and Professional Issues', 3.0, 3),
(43, 1, 3, 2, 'IT 324', 'Capstone Project and Research 1', 3.0, 4),
(44, 1, 3, 2, 'IT 325', 'Cloud Computing (Elective 4)', 3.0, 5),
(45, 1, 3, 2, 'IT 326', 'Technopreneurship', 3.0, 6),
(46, 1, 3, 2, 'IT 327', 'Event-Driven Programming', 3.0, 7),
(47, 1, 4, 1, 'IT 411', 'Capstone Project and Research 2', 3.0, 1),
(48, 1, 4, 1, 'IT 412', 'Systems Administration and Maintenance', 3.0, 2),
(49, 1, 4, 1, 'IT 413', 'Data Analytics (Professional Elective)', 3.0, 3),
(50, 1, 4, 1, 'IT 414', 'Seminars and Field Trips', 3.0, 4),
(51, 1, 4, 2, 'IT 421', 'Practicum / On-the-Job Training (486 hours)', 6.0, 1);

-- Prospectus: BS COMPUTER ENGINEERING
INSERT INTO subjects (id, course_id, year_level, semester, code, title, units, sort_order) VALUES
(52, 2, 1, 1, 'GE-US', 'Understanding the Self', 3.0, 1),
(53, 2, 1, 1, 'GE-MMW', 'Mathematics in the Modern World', 3.0, 2),
(54, 2, 1, 1, 'GE-PC', 'Purposive Communication', 3.0, 3),
(55, 2, 1, 1, 'CPE 111', 'Calculus 1 (Differential Calculus)', 3.0, 4),
(56, 2, 1, 1, 'CPE 112', 'Chemistry for Engineers', 4.0, 5),
(57, 2, 1, 1, 'CPE 113', 'Computer Engineering as a Discipline', 1.0, 6),
(58, 2, 1, 1, 'CPE 114', 'Programming Logic and Design', 2.0, 7),
(59, 2, 1, 1, 'PATHFIT 1', 'Movement Competency Training', 2.0, 8),
(60, 2, 1, 1, 'NSTP 1', 'National Service Training Program 1', 3.0, 9),
(61, 2, 1, 2, 'GE-RPH', 'Readings in Philippine History', 3.0, 1),
(62, 2, 1, 2, 'GE-STS', 'Science, Technology and Society', 3.0, 2),
(63, 2, 1, 2, 'CPE 121', 'Calculus 2 (Integral Calculus)', 3.0, 3),
(64, 2, 1, 2, 'CPE 122', 'Physics for Engineers', 4.0, 4),
(65, 2, 1, 2, 'CPE 123', 'Object Oriented Programming', 2.0, 5),
(66, 2, 1, 2, 'CPE 124', 'Discrete Mathematics', 3.0, 6),
(67, 2, 1, 2, 'PATHFIT 2', 'Exercise-based Fitness Activities', 2.0, 7),
(68, 2, 1, 2, 'NSTP 2', 'National Service Training Program 2', 3.0, 8),
(69, 2, 2, 1, 'GE-TCW', 'The Contemporary World', 3.0, 1),
(70, 2, 2, 1, 'GE-AA', 'Art Appreciation', 3.0, 2),
(71, 2, 2, 1, 'CPE 211', 'Differential Equations', 3.0, 3),
(72, 2, 2, 1, 'CPE 212', 'Engineering Data Analysis', 3.0, 4),
(73, 2, 2, 1, 'CPE 213', 'Fundamentals of Electrical Circuits', 4.0, 5),
(74, 2, 2, 1, 'CPE 214', 'Data Structures and Algorithms', 2.0, 6),
(75, 2, 2, 1, 'CPE 215', 'Computer-Aided Drafting', 1.0, 7),
(76, 2, 2, 1, 'PATHFIT 3', 'Choices Dance, Sports, Martial Arts, Group Exercise, Outdoor', 2.0, 8),
(77, 2, 2, 2, 'GE-ETHICS', 'Ethics', 3.0, 1),
(78, 2, 2, 2, 'CPE 221', 'Numerical Methods', 3.0, 2),
(79, 2, 2, 2, 'CPE 222', 'Fundamentals of Electronic Circuits', 4.0, 3),
(80, 2, 2, 2, 'CPE 223', 'Engineering Economics', 3.0, 4),
(81, 2, 2, 2, 'CPE 224', 'Software Design', 4.0, 5),
(82, 2, 2, 2, 'CPE 225', 'Technopreneurship', 3.0, 6),
(83, 2, 2, 2, 'PATHFIT 4', 'Choices: Dance, Sports, Martial Arts, Group Exercise, Outdoor and Adventure Activities', 2.0, 7),
(84, 2, 3, 1, 'GE-RIZAL', 'Life and Works of Rizal', 3.0, 1),
(85, 2, 3, 1, 'CPE 311', 'Logic Circuits and Design', 4.0, 2),
(86, 2, 3, 1, 'CPE 312', 'Data and Digital Communications', 3.0, 3),
(87, 2, 3, 1, 'CPE 313', 'Feedback and Control Systems', 3.0, 4),
(88, 2, 3, 1, 'CPE 314', 'Operating Systems', 3.0, 5),
(89, 2, 3, 1, 'CPE 315', 'Fundamentals of Mixed Signals and Sensors', 3.0, 6),
(90, 2, 3, 1, 'CPE 316', 'Computer Engineering Drafting and Design', 1.0, 7),
(91, 2, 3, 2, 'CPE 321', 'Microprocessors', 4.0, 1),
(92, 2, 3, 2, 'CPE 322', 'Computer Networks and Security', 4.0, 2),
(93, 2, 3, 2, 'CPE 323', 'Basic Occupational Health and Safety', 3.0, 3),
(94, 2, 3, 2, 'CPE 324', 'Methods of Research', 2.0, 4),
(95, 2, 3, 2, 'CPE 325', 'Embedded Systems', 4.0, 5),
(96, 2, 3, 2, 'CPE 326', 'CpE Elective 1', 3.0, 6),
(97, 2, 3, 2, 'CPE 327', 'Environmental Science and Engineering', 3.0, 7),
(98, 2, 4, 1, 'CPE 411', 'Computer Architecture and Organization', 4.0, 1),
(99, 2, 4, 1, 'CPE 412', 'CpE Design Project 1', 1.0, 2),
(100, 2, 4, 1, 'CPE 413', 'Digital Signal Processing', 4.0, 3),
(101, 2, 4, 1, 'CPE 414', 'CpE Laws and Professional Practice', 2.0, 4),
(102, 2, 4, 1, 'CPE 415', 'CpE Elective 2', 3.0, 5),
(103, 2, 4, 1, 'CPE 416', 'Seminars and Fieldtrips', 1.0, 6),
(104, 2, 4, 2, 'CPE 421', 'CpE Design Project 2', 2.0, 1),
(105, 2, 4, 2, 'CPE 422', 'Emerging Technologies in CpE', 3.0, 2),
(106, 2, 4, 2, 'CPE 423', 'CpE Elective 3', 3.0, 3),
(107, 2, 4, 2, 'CPE 424', 'On-the-Job Training (240 hours)', 3.0, 4);

-- Prospectus: BS COMPUTER SCIENCE
INSERT INTO subjects (id, course_id, year_level, semester, code, title, units, sort_order) VALUES
(108, 3, 1, 1, 'GE-US', 'Understanding the Self', 3.0, 1),
(109, 3, 1, 1, 'GE-MMW', 'Mathematics in the Modern World', 3.0, 2),
(110, 3, 1, 1, 'GE-PC', 'Purposive Communication', 3.0, 3),
(111, 3, 1, 1, 'GE-RPH', 'Readings in Philippine History', 3.0, 4),
(112, 3, 1, 1, 'CS 111', 'Introduction to Computing', 3.0, 5),
(113, 3, 1, 1, 'CS 112', 'Computer Programming 1', 3.0, 6),
(114, 3, 1, 1, 'PATHFIT 1', 'Movement Competency Training', 2.0, 7),
(115, 3, 1, 1, 'NSTP 1', 'National Service Training Program 1', 3.0, 8),
(116, 3, 1, 2, 'GE-STS', 'Science, Technology and Society', 3.0, 1),
(117, 3, 1, 2, 'GE-TCW', 'The Contemporary World', 3.0, 2),
(118, 3, 1, 2, 'CS 121', 'Computer Programming 2', 3.0, 3),
(119, 3, 1, 2, 'CS 122', 'Discrete Structures 1', 3.0, 4),
(120, 3, 1, 2, 'CS 123', 'Digital Logic Design', 3.0, 5),
(121, 3, 1, 2, 'CS 124', 'Web Development', 3.0, 6),
(122, 3, 1, 2, 'PATHFIT 2', 'Exercise-based Fitness Activities', 2.0, 7),
(123, 3, 1, 2, 'NSTP 2', 'National Service Training Program 2', 3.0, 8),
(124, 3, 2, 1, 'GE-AA', 'Art Appreciation', 3.0, 1),
(125, 3, 2, 1, 'ENTREP 1', 'The Entrepreneurial Mind', 3.0, 2),
(126, 3, 2, 1, 'CS 211', 'Data Structures and Algorithms', 3.0, 3),
(127, 3, 2, 1, 'CS 212', 'Object-Oriented Programming', 3.0, 4),
(128, 3, 2, 1, 'CS 213', 'Discrete Structures 2', 3.0, 5),
(129, 3, 2, 1, 'CS 214', 'Differential and Integral Calculus', 3.0, 6),
(130, 3, 2, 1, 'CS 215', 'Information Management', 3.0, 7),
(131, 3, 2, 1, 'PATHFIT 3', 'Choices Dance, Sports, Martial Arts, Group Exercise, Outdoor', 2.0, 8),
(132, 3, 2, 2, 'GE-ETHICS', 'Ethics', 3.0, 1),
(133, 3, 2, 2, 'CS 221', 'Design and Analysis of Algorithms', 3.0, 2),
(134, 3, 2, 2, 'CS 222', 'Computer Organization and Architecture', 3.0, 3),
(135, 3, 2, 2, 'CS 223', 'Human Computer Interaction', 3.0, 4),
(136, 3, 2, 2, 'CS 224', 'Applications Development and Emerging Technologies', 3.0, 5),
(137, 3, 2, 2, 'CS 225', 'Linear Algebra', 3.0, 6),
(138, 3, 2, 2, 'PATHFIT 4', 'Choices: Dance, Sports, Martial Arts, Group Exercise, Outdoor and Adventure Activities', 2.0, 7),
(139, 3, 3, 1, 'GE-RIZAL', 'Life and Works of Rizal', 3.0, 1),
(140, 3, 3, 1, 'CS 311', 'Automata Theory and Formal Languages', 3.0, 2),
(141, 3, 3, 1, 'CS 312', 'Operating Systems', 3.0, 3),
(142, 3, 3, 1, 'CS 313', 'Networks and Communications', 3.0, 4),
(143, 3, 3, 1, 'CS 314', 'Software Engineering 1', 3.0, 5),
(144, 3, 3, 1, 'CS 315', 'Programming Languages', 3.0, 6),
(145, 3, 3, 1, 'CS 316', 'Intelligent Systems (CS Elective 1)', 3.0, 7),
(146, 3, 3, 2, 'CS 321', 'Software Engineering 2', 3.0, 1),
(147, 3, 3, 2, 'CS 322', 'Information Assurance and Security', 3.0, 2),
(148, 3, 3, 2, 'CS 323', 'Social Issues and Professional Practice', 3.0, 3),
(149, 3, 3, 2, 'CS 324', 'Modeling and Simulation', 3.0, 4),
(150, 3, 3, 2, 'CS 325', 'Machine Learning (CS Elective 2)', 3.0, 5),
(151, 3, 3, 2, 'CS 326', 'Methods of Research', 3.0, 6),
(152, 3, 4, 1, 'CS 411', 'CS Thesis 1', 3.0, 1),
(153, 3, 4, 1, 'CS 412', 'Parallel and Distributed Computing', 3.0, 2),
(154, 3, 4, 1, 'CS 413', 'Graphics and Visual Computing (CS Elective 3)', 3.0, 3),
(155, 3, 4, 1, 'CS 414', 'Data Mining (Free Elective)', 3.0, 4),
(156, 3, 4, 1, 'CS 415', 'Technopreneurship', 3.0, 5),
(157, 3, 4, 2, 'CS 421', 'CS Thesis 2', 3.0, 1),
(158, 3, 4, 2, 'CS 422', 'Practicum (240 hours)', 3.0, 2),
(159, 3, 4, 2, 'CS 423', 'Natural Language Processing (CS Elective 4)', 3.0, 3);

-- Sample student matching the COR (password: NGOHO)
INSERT INTO students (id, id_number, last_name, first_name, middle_name, sex, course_id, year_level, section, password_hash) VALUES
(1, '2024-01364', 'NGOHO', 'MARK JOSEPH', 'HINAYON', 'M', 1, 2, 'INF2C', '$2y$10$zB8RJAKZDGU9OaX4zbe4wurQVE6h.vlSr8tu6bIeK/BcHbOc6SXcO');

INSERT INTO enrollments (id, student_id, school_year, semester, year_level, section) VALUES
(1, 1, '2024-2025', 1, 1, 'INF1C'),
(2, 1, '2024-2025', 2, 1, 'INF1C'),
(3, 1, '2025-2026', 1, 2, 'INF2C');

-- Grades: 1st Year (SY 2024-2025, both semesters) and 2nd Year 1st Sem (SY 2025-2026)
INSERT INTO grades (id, enrollment_id, subject_id, grade, gcompl, updated_by, updated_at) VALUES
(1, 1, 1, 1.6, NULL, 1, '2025-01-20 09:00:00'),
(2, 1, 2, 2.0, NULL, 1, '2025-01-20 09:00:00'),
(3, 1, 3, 1.7, NULL, 1, '2025-01-20 09:00:00'),
(4, 1, 4, 1.8, NULL, 1, '2025-01-20 09:00:00'),
(5, 1, 5, 1.4, NULL, 1, '2025-01-20 09:00:00'),
(6, 1, 6, 1.5, NULL, 1, '2025-01-20 09:00:00'),
(7, 1, 7, 1.3, NULL, 1, '2025-01-20 09:00:00'),
(8, 1, 8, 1.5, NULL, 1, '2025-01-20 09:00:00'),
(9, 2, 9, 1.7, NULL, 1, '2025-06-10 09:00:00'),
(10, 2, 10, 1.9, NULL, 1, '2025-06-10 09:00:00'),
(11, 2, 11, 1.6, NULL, 1, '2025-06-10 09:00:00'),
(12, 2, 12, 2.1, NULL, 1, '2025-06-10 09:00:00'),
(13, 2, 13, 1.5, NULL, 1, '2025-06-10 09:00:00'),
(14, 2, 14, 1.3, NULL, 1, '2025-06-10 09:00:00'),
(15, 2, 15, 1.4, NULL, 1, '2025-06-10 09:00:00'),
(16, 2, 16, 1.4, NULL, 1, '2025-06-10 09:00:00'),
(17, 3, 17, 1.8, NULL, 1, '2026-01-15 09:00:00'),
(18, 3, 18, 1.7, NULL, 1, '2026-01-15 09:00:00'),
(19, 3, 19, 1.4, NULL, 1, '2026-01-15 09:00:00'),
(20, 3, 20, 1.3, NULL, 1, '2026-01-15 09:00:00'),
(21, 3, 21, 1.8, NULL, 1, '2026-01-15 09:00:00'),
(22, 3, 22, 2.2, NULL, 1, '2026-01-15 09:00:00'),
(23, 3, 23, 1.7, NULL, 1, '2026-01-15 09:00:00'),
(24, 3, 24, 1.5, NULL, 1, '2026-01-15 09:00:00');

-- Class schedules (Time / Days / Room) used by the printed Report of Grades
INSERT INTO class_schedules (subject_id, school_year, semester, section, time_slot, days, room) VALUES
(1, '2024-2025', 1, 'INF1C', '7:00-8:30', 'MW', ''),
(2, '2024-2025', 1, 'INF1C', '8:30-10:00', 'MW', ''),
(3, '2024-2025', 1, 'INF1C', '10:00-11:30', 'TTH', ''),
(4, '2024-2025', 1, 'INF1C', '1:00-2:30', 'TTH', ''),
(5, '2024-2025', 1, 'INF1C', '1:00-2:30', 'MW', ''),
(6, '2024-2025', 1, 'INF1C', '2:30-4:00', 'MW', ''),
(7, '2024-2025', 1, 'INF1C', '8:00-10:00', 'FRI', ''),
(8, '2024-2025', 1, 'INF1C', '8:00-11:00', 'SAT', ''),
(9, '2024-2025', 2, 'INF1C', '7:00-8:30', 'TTH', ''),
(10, '2024-2025', 2, 'INF1C', '8:30-10:00', 'TTH', ''),
(11, '2024-2025', 2, 'INF1C', '10:00-11:30', 'MW', ''),
(12, '2024-2025', 2, 'INF1C', '1:00-2:30', 'MW', ''),
(13, '2024-2025', 2, 'INF1C', '2:30-4:00', 'TTH', ''),
(14, '2024-2025', 2, 'INF1C', '7:00-8:30', 'MW', ''),
(15, '2024-2025', 2, 'INF1C', '8:00-10:00', 'FRI', ''),
(16, '2024-2025', 2, 'INF1C', '8:00-11:00', 'SAT', ''),
(17, '2025-2026', 1, 'INF2C', '4:00-5:00', 'MW', ''),
(18, '2025-2026', 1, 'INF2C', '7:00-8:30', 'TTH', ''),
(19, '2025-2026', 1, 'INF2C', '10:00-11:30', 'MW', ''),
(20, '2025-2026', 1, 'INF2C', '8:30-10:00', 'TTH', ''),
(21, '2025-2026', 1, 'INF2C', '7:00-8:30', 'MW', ''),
(22, '2025-2026', 1, 'INF2C', '1:00-2:30', 'MW', ''),
(23, '2025-2026', 1, 'INF2C', '2:30-4:00', 'TTH', ''),
(24, '2025-2026', 1, 'INF2C', '10:00-12:00', 'FRI', '');

-- End of file
