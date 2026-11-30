<?php
/**
 * Download the Report of Grades as a real PDF file (A4, COR layout).
 * Generated with includes/pdf_writer.php – no external library needed.
 *
 *  Students : only their own enrollments (checked against the session).
 *  Admins   : any enrollment.
 *
 *  ?enrollment=ID   which term
 *  ?view=1          open in the browser instead of downloading
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/pdf_writer.php';
require_once __DIR__ . '/../includes/logo_data.php';

$role = current_role();
if ($role !== 'student' && $role !== 'admin') {
    redirect('../index.php');
}
if ($role === 'admin' && !empty($_SESSION['must_change_password'])) {
    redirect('../admin/change_password.php');
}

$sql = 'SELECT e.*, s.id_number, s.last_name, s.first_name, s.middle_name, s.sex, c.print_label
        FROM enrollments e
        JOIN students s ON s.id = e.student_id
        JOIN courses c  ON c.id = s.course_id
        WHERE e.id = ?';
$params = [(int)get('enrollment')];
if ($role === 'student') {
    $sql .= ' AND e.student_id = ?';     // ownership check
    $params[] = current_student_id();
}
$stmt = db()->prepare($sql);
$stmt->execute($params);
$en = $stmt->fetch();
if (!$en) {
    flash('error', 'That grade report was not found.');
    redirect($role === 'admin' ? '../admin/enrollment.php' : 'dashboard.php');
}

$rows  = enrollment_subjects((int)$en['id']);
$gpa   = compute_gpa($rows);
$units = total_units($rows);

/* ------------------------------------------------------------------
 * Layout (points; A4 = 595 x 842, 12 mm ≈ 34 pt margins)
 * ------------------------------------------------------------------ */
$L = 34;                         // left margin
$R = SimplePdf::W - 34;          // right edge
$C = SimplePdf::W / 2;           // centre line

$pdf = new SimplePdf('Report of Grades - ' . $en['id_number'] . ' - SY ' . $en['school_year'] . ' Term ' . $en['semester']);

/**
 * Logo as JPEG bytes: assets/img/logo.jpg if it is a valid JPEG,
 * otherwise the copy built into includes/logo_data.php (always works).
 */
function pdf_logo_bytes(): string
{
    $jpg = __DIR__ . '/../assets/img/logo.jpg';
    if (is_file($jpg) && is_readable($jpg)) {
        $bytes = (string)@file_get_contents($jpg);
        $info  = $bytes !== '' ? @getimagesizefromstring($bytes) : false;
        if ($info && $info[2] === IMAGETYPE_JPEG) {
            return $bytes;
        }
    }
    return nemsu_logo_jpeg();
}

// 1. Header
if (!$pdf->jpegData(pdf_logo_bytes(), $L, 30, 64, 64)) {
    $pdf->jpegData(nemsu_logo_jpeg(), $L, 30, 64, 64);   // last-resort fallback
}
$pdf->setFont('bold', 12);    $pdf->text($C, 46, 'NORTH EASTERN MINDANAO STATE UNIVERSITY', 'C');
$pdf->setFont('italic', 9.5); $pdf->text($C, 60, 'Cantilan Campus', 'C');
$pdf->text($C, 72, 'Cantilan, Surigao del Sur', 'C');
$pdf->setFont('bold', 10.5);  $pdf->text($C, 92, 'Report of Grades', 'C');
$pdf->setFont('regular', 9.5);
$pdf->text($C, 105, 'SY: ' . $en['school_year'] . ' Term : ' . (int)$en['semester'], 'C');

// 2. Student info
$infoX = [$L + 4, 150, 250, 390, 520];
$y = 132;
$pdf->setFont('regular', 9);
foreach (['IDNO', 'Last Name', 'First Name', 'Middle Name', 'Sex'] as $i => $h) $pdf->text($infoX[$i], $y, $h);
$y += 14;
$vals = [$en['id_number'], normalize_upper($en['last_name']), normalize_upper($en['first_name']), normalize_upper($en['middle_name']), $en['sex']];
foreach ($vals as $i => $v) $pdf->text($infoX[$i], $y, $v);
$y += 20;
$pdf->text($L + 4, $y, 'Course : ' . $en['print_label']);
$pdf->text(180, $y, 'Year Level : ' . (int)$en['year_level']);
$pdf->text(300, $y, 'GPA : ' . ($gpa === null ? '' : fmt_gpa($gpa)));

// 3. Grades table
//            Course No. Section  Title  Time  Days  Room  Grade(c) Units(c)
$col = ['code' => $L + 4, 'sec' => 100, 'title' => 144, 'time' => 356, 'days' => 416, 'room' => 450,
        'grade' => 500, 'units' => 548];
$titleWidth = $col['time'] - $col['title'] - 8;
$y += 26;
$pdf->text($col['code'], $y, 'Course No.');
$pdf->text($col['sec'], $y, 'Section');
$pdf->text($col['title'], $y, 'Descriptive Title');
$pdf->text($col['time'], $y, 'Time');
$pdf->text($col['days'], $y, 'Days');
$pdf->text($col['room'], $y, 'Room');
$pdf->text($col['grade'], $y, 'Grade', 'C');
$pdf->text($col['units'], $y, 'Units', 'C');
$y += 5;
$pdf->line($L, $y, $R, $y);
$y += 13;

foreach ($rows as $r) {
    $titleLines = $pdf->wrap($r['title'], $titleWidth);
    $pdf->text($col['code'], $y, $r['code']);
    $pdf->text($col['sec'], $y, $r['section']);
    foreach ($titleLines as $k => $tl) $pdf->text($col['title'], $y + $k * 11, $tl);
    $pdf->text($col['time'], $y, (string)($r['time_slot'] ?? ''));
    $pdf->text($col['days'], $y, (string)($r['days'] ?? ''));
    $pdf->text($col['room'], $y, (string)($r['room'] ?? ''));
    $pdf->text($col['grade'], $y, fmt_grade(effective_grade($r)), 'C');
    $pdf->text($col['units'], $y, number_format((float)$r['units'], 1), 'C');
    $y += 14 + (count($titleLines) - 1) * 11;
}
if (!$rows) {
    $pdf->text($C, $y, 'No subjects enrolled for this term.', 'C');
    $y += 14;
}
$y -= 6;
$pdf->line($L, $y, $R, $y);

// 4. Total units
$y += 16;
$pdf->text($R - 30, $y, 'Total Units : ' . fmt_units($units), 'R');

// 5. Footer: certified by + printed date
$y += 46;
$name  = setting('registrar_name', 'REGISTRAR NAME');
$title = setting('registrar_title', '');
$sig   = $name . ($title !== '' ? ', ' . $title : '');
$pdf->setFont('mono', 9.5);
$label = 'Certified by : ';
$pdf->text($L, $y, $label);
$sx = $L + $pdf->width($label);
$pdf->text($sx, $y, $sig);
$pdf->line($sx, $y + 2.5, $sx + $pdf->width($sig), $y + 2.5, 0.5);
$pdf->text($sx + 4, $y + 13, setting('registrar_position', 'Registrar III'));
$pdf->setFont('italic', 9);
$pdf->text($R, $y + 13, 'Printed: ' . date('n/j/Y g:i:s A'), 'R');

/* ------------------------------------------------------------------
 * Send
 * ------------------------------------------------------------------ */
$file = sprintf('Report-of-Grades_%s_SY%s_Term%d.pdf',
    preg_replace('/[^0-9A-Za-z-]/', '', $en['id_number']),
    preg_replace('/[^0-9-]/', '', $en['school_year']),
    (int)$en['semester']);
$bytes = $pdf->output();

header('Content-Type: application/pdf');
header('Content-Disposition: ' . (get('view') === '1' ? 'inline' : 'attachment') . '; filename="' . $file . '"');
header('Content-Length: ' . strlen($bytes));
header('Cache-Control: private, no-store');
echo $bytes;
exit;