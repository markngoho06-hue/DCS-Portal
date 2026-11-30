<?php
/**
 * Printable Report of Grades (A4 portrait) – layout copied from the
 * registrar's COR / Report of Grades.
 *
 *  Students : may print ONLY their own enrollments (checked against session).
 *  Admins   : may print any student's enrollment (registrar use).
 *
 *  ?enrollment=ID   which term to print
 *  ?auto=1          open the browser print dialog automatically
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/logo_data.php';

$role = current_role();
if ($role !== 'student' && $role !== 'admin') {
    redirect('../index.php');
}
if ($role === 'admin' && !empty($_SESSION['must_change_password'])) {
    redirect('../admin/change_password.php');
}

$enrollmentId = (int)get('enrollment');

$sql = 'SELECT e.*, s.id_number, s.last_name, s.first_name, s.middle_name, s.sex,
               c.print_label
        FROM enrollments e
        JOIN students s ON s.id = e.student_id
        JOIN courses c  ON c.id = s.course_id
        WHERE e.id = ?';
$params = [$enrollmentId];
if ($role === 'student') {
    $sql .= ' AND e.student_id = ?';          // ownership check
    $params[] = current_student_id();
}
$stmt = db()->prepare($sql);
$stmt->execute($params);
$en = $stmt->fetch();

if (!$en) {
    http_response_code(404);
    flash('error', 'That grade report was not found.');
    redirect($role === 'admin' ? '../admin/enrollment.php' : 'dashboard.php');
}

$rows   = enrollment_subjects((int)$en['id']);
$gpa    = compute_gpa($rows);
$units  = total_units($rows);
$auto   = get('auto') === '1';

$registrarName     = setting('registrar_name', 'REGISTRAR NAME');
$registrarTitle    = setting('registrar_title', '');
$registrarPosition = setting('registrar_position', 'Registrar III');
$back = $role === 'admin' ? '../admin/enrollment.php?student=' . (int)$en['student_id'] : 'dashboard.php';
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report of Grades · <?= e($en['id_number']) ?> · SY <?= e($en['school_year']) ?> Term <?= (int)$en['semester'] ?></title>
    <link rel="stylesheet" href="../assets/css/print.css">
</head>
<body>

<div class="print-toolbar no-print">
    <a href="<?= e($back) ?>" class="tb-btn">&larr; Back</a>
    <span>Report of Grades preview (A4)</span>
    <span class="tb-group">
        <a href="pdf.php?enrollment=<?= (int)$en['id'] ?><?= e(as_param()) ?>" class="tb-btn" download>Download PDF</a>
        <button type="button" class="tb-btn tb-primary" onclick="window.print()">Print</button>
    </span>
</div>

<div class="sheet">
    <!-- 1. Header -->
    <header class="rog-header">
        <img src="../assets/img/logo.png" alt="NEMSU seal" class="rog-logo" id="rogLogo"
             onerror="this.onerror=null;this.src='<?= nemsu_logo_data_uri() ?>';">
        <div class="rog-head-text">
            <div class="rog-univ">NORTH EASTERN MINDANAO STATE UNIVERSITY</div>
            <div class="rog-italic">Cantilan Campus</div>
            <div class="rog-italic">Cantilan, Surigao del Sur</div>
            <div class="rog-title">Report of Grades</div>
            <div class="rog-sy">SY: <?= e($en['school_year']) ?> Term : <?= (int)$en['semester'] ?></div>
        </div>
    </header>

    <!-- 2. Student info -->
    <table class="rog-info">
        <thead>
        <tr>
            <th>IDNO</th>
            <th>Last Name</th>
            <th>First Name</th>
            <th>Middle Name</th>
            <th>Sex</th>
        </tr>
        </thead>
        <tbody>
        <tr>
            <td><?= e($en['id_number']) ?></td>
            <td><?= e(normalize_upper($en['last_name'])) ?></td>
            <td><?= e(normalize_upper($en['first_name'])) ?></td>
            <td><?= e(normalize_upper($en['middle_name'])) ?></td>
            <td><?= e($en['sex']) ?></td>
        </tr>
        </tbody>
    </table>
    <div class="rog-meta">
        <span>Course : <?= e($en['print_label']) ?></span>
        <span>Year Level : <?= (int)$en['year_level'] ?></span>
        <span>GPA : <?= e($gpa === null ? '' : fmt_gpa($gpa)) ?></span>
    </div>

    <!-- 3. Grades -->
    <table class="rog-grades">
        <thead>
        <tr>
            <th>Course No.</th>
            <th>Section</th>
            <th>Descriptive Title</th>
            <th>Time</th>
            <th>Days</th>
            <th>Room</th>
            <th class="c">Grade</th>
            <th class="c">Units</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td class="nowrap"><?= e($r['code']) ?></td>
                <td><?= e($r['section']) ?></td>
                <td><?= e($r['title']) ?></td>
                <td class="nowrap"><?= e($r['time_slot'] ?? '') ?></td>
                <td><?= e($r['days'] ?? '') ?></td>
                <td><?= e($r['room'] ?? '') ?></td>
                <td class="c"><?= e(fmt_grade(effective_grade($r))) ?></td>
                <td class="c"><?= e(number_format((float)$r['units'], 1)) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
            <tr><td colspan="8" class="c">No subjects enrolled for this term.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>

    <!-- 4. Totals -->
    <div class="rog-total">Total Units : <?= e(fmt_units($units)) ?></div>

    <!-- 5. Footer -->
    <footer class="rog-footer">
        <div class="rog-cert">
            <div>Certified by : <span class="rog-signatory"><?= e($registrarName) ?><?= $registrarTitle !== '' ? ', ' . e($registrarTitle) : '' ?></span></div>
            <div class="rog-position"><?= e($registrarPosition) ?></div>
        </div>
        <div class="rog-printed">Printed: <?= e(date('n/j/Y g:i:s A')) ?></div>
    </footer>
</div>

<?php if ($auto): ?>
<script>
    // Print only after the logo has finished loading, so it is on the printout / saved PDF
    window.addEventListener('load', function () {
        var img = document.getElementById('rogLogo');
        var go = function () { setTimeout(function () { window.print(); }, 300); };
        if (!img || (img.complete && img.naturalWidth > 0)) { go(); return; }
        img.addEventListener('load', go, { once: true });
        setTimeout(go, 2500); // never wait forever
    });
</script>
<?php endif; ?>
</body>
</html>