<?php
/**
 * Shared loader for student pages: verifies the session and loads the
 * logged-in student's profile + all of their enrollments.
 * The student id ALWAYS comes from the session, never from the URL.
 */
require_once __DIR__ . '/../includes/auth.php';

$studentId = require_student();

$stmt = db()->prepare(
    'SELECT s.*, c.code AS course_code, c.print_label, c.name AS course_name
     FROM students s JOIN courses c ON c.id = s.course_id
     WHERE s.id = ?'
);
$stmt->execute([$studentId]);
$student = $stmt->fetch();

if (!$student) {
    // Account was deleted while logged in
    logout_user();
    redirect('../index.php');
}

/** All enrollments of this student, oldest first. */
$stmt = db()->prepare(
    'SELECT * FROM enrollments WHERE student_id = ? ORDER BY school_year ASC, semester ASC'
);
$stmt->execute([$studentId]);
$enrollments = $stmt->fetchAll();

$active = active_term();
