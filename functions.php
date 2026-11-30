<?php
/**
 * Shared helper functions: output escaping, CSRF, flash messages,
 * validation, settings, and grade/GPA computation.
 */

// Fallback in case the host has mbstring disabled (InfinityFree has it on)
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $s): int
    {
        return preg_match_all('/./us', $s);
    }
}

/* ------------------------------------------------------------------
 * Output & navigation
 * ------------------------------------------------------------------ */

/** Escape any value for safe HTML output. */
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Redirect (relative URL) and stop. */
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Store a one-time message shown as a toast on the next page. */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** Get and clear queued flash messages. */
function get_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/** Is the current request a POST? */
function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Trimmed POST value. */
function post(string $key, string $default = ''): string
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : $default;
}

/** Trimmed GET value. */
function get(string $key, string $default = ''): string
{
    return isset($_GET[$key]) && is_string($_GET[$key]) ? trim($_GET[$key]) : $default;
}

/* ------------------------------------------------------------------
 * CSRF protection
 * ------------------------------------------------------------------ */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Hidden input to drop into every <form method="post">. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Abort the request when the CSRF token is missing or wrong. */
function verify_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        flash('error', 'Your session expired or the form was invalid. Please try again.');
        $back = $_SERVER['HTTP_REFERER'] ?? 'index.php';
        // Only follow same-host referers
        $host = parse_url($back, PHP_URL_HOST);
        if ($host !== null && $host !== ($_SERVER['HTTP_HOST'] ?? '')) {
            $back = 'index.php';
        }
        redirect($back);
    }
}

/* ------------------------------------------------------------------
 * Validation & normalisation
 * ------------------------------------------------------------------ */

/** ID Number must be YYYY-NNNNN, e.g. 2024-01364. */
function valid_id_number(string $id): bool
{
    return (bool)preg_match('/^\d{4}-\d{5}$/', $id);
}

/** Uppercase, trim, collapse inner spaces (multibyte safe, e.g. Ñ). */
function normalize_upper(string $s): string
{
    $s = preg_replace('/\s+/u', ' ', trim($s)) ?? trim($s);
    return function_exists('mb_strtoupper') ? mb_strtoupper($s, 'UTF-8') : strtoupper($s);
}

/**
 * Check a student's password against the stored hash: the default (last name,
 * capitals don't matter) or a password they set themselves (exact).
 */
function student_password_ok(string $typed, string $hash): bool
{
    return password_verify(student_password_from_last_name($typed), $hash) || password_verify($typed, $hash);
}

/** Student password = last name, normalised. */
function student_password_from_last_name(string $lastName): string
{
    return normalize_upper($lastName);
}

/**
 * Validate a grade string. Returns:
 *   null  -> blank (not yet graded)
 *   float -> valid grade 1.0 .. 5.0 with at most 1 decimal
 *   false -> invalid
 */
function parse_grade(string $raw)
{
    $raw = trim($raw);
    if ($raw === '') {
        return null;
    }
    if (!preg_match('/^\d(\.\d)?$/', $raw)) {
        return false;
    }
    $g = (float)$raw;
    if ($g < 1.0 || $g > 5.0) {
        return false;
    }
    return round($g, 1);
}

/** School year like 2025-2026 (second year = first + 1). */
function valid_school_year(string $sy): bool
{
    if (!preg_match('/^(\d{4})-(\d{4})$/', $sy, $m)) {
        return false;
    }
    return ((int)$m[2]) === ((int)$m[1]) + 1;
}

/** Section like INF2C (letters, digits, dash; max 15). */
function valid_section(string $s): bool
{
    return (bool)preg_match('/^[A-Z0-9-]{1,15}$/', $s);
}

/* ------------------------------------------------------------------
 * Labels
 * ------------------------------------------------------------------ */

function ordinal(int $n): string
{
    $suffix = [1 => 'st', 2 => 'nd', 3 => 'rd'][$n] ?? 'th';
    return $n . $suffix;
}

function semester_label(int $sem): string
{
    return $sem === 1 ? '1st Semester' : ($sem === 2 ? '2nd Semester' : 'Summer');
}

function year_label(int $year): string
{
    return ordinal($year) . ' Year';
}

/** e.g. "2nd Year – 1st Semester · SY 2025-2026" */
function term_label(int $year, int $sem, string $sy): string
{
    return year_label($year) . ' – ' . semester_label($sem) . ' · SY ' . $sy;
}

/* ------------------------------------------------------------------
 * Settings (key/value table)
 * ------------------------------------------------------------------ */

function setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (db()->query('SELECT setting_key, setting_value FROM settings') as $row) {
            $cache[$row['setting_key']] = (string)$row['setting_value'];
        }
    }
    return $cache[$key] ?? $default;
}

function save_setting(string $key, string $value): void
{
    $stmt = db()->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute([$key, $value]);
}

/** Currently active school year + semester. */
function active_term(): array
{
    return [
        'school_year' => setting('active_school_year', '2025-2026'),
        'semester'    => (int)setting('active_semester', '1'),
    ];
}

/* ------------------------------------------------------------------
 * Grades & GPA
 * ------------------------------------------------------------------ */

/** The grade that counts: completion grade if encoded, else the grade. */
function effective_grade(array $row): ?float
{
    if (isset($row['gcompl']) && $row['gcompl'] !== null && $row['gcompl'] !== '') {
        return (float)$row['gcompl'];
    }
    if (isset($row['grade']) && $row['grade'] !== null && $row['grade'] !== '') {
        return (float)$row['grade'];
    }
    return null;
}

/** Remarks column text. */
function grade_remarks(?float $g): string
{
    if ($g === null) {
        return 'No Grade Yet';
    }
    if ($g <= 3.0) {
        return 'Passed';
    }
    if ($g >= 5.0) {
        return 'Failed';
    }
    return 'Conditional'; // 3.1 – 4.9
}

/** CSS class for the remarks badge. */
function remarks_class(string $remarks): string
{
    return [
        'Passed'       => 'badge-pass',
        'Failed'       => 'badge-fail',
        'Conditional'  => 'badge-warn',
        'No Grade Yet' => 'badge-muted',
    ][$remarks] ?? 'badge-muted';
}

/** Format a grade as 1.8 / 5.0, or '' if blank. */
function fmt_grade($g): string
{
    if ($g === null || $g === '') {
        return '';
    }
    return number_format((float)$g, 1);
}

/**
 * GPA = sum of grades / number of graded subjects, rounded to 2 decimals.
 * Integer arithmetic (tenths) avoids floating-point rounding errors,
 * so 13.4 / 8 = 1.675 reliably rounds to 1.68.
 * Returns null when nothing is graded yet.
 */
function compute_gpa(array $rows): ?float
{
    $sumTenths = 0;
    $count = 0;
    foreach ($rows as $r) {
        $g = effective_grade($r);
        if ($g !== null) {
            $sumTenths += (int)round($g * 10);
            $count++;
        }
    }
    if ($count === 0) {
        return null;
    }
    // hundredths, rounded half-up: (sumTenths*10/count) + 0.5
    $hundredths = intdiv($sumTenths * 20 + $count, 2 * $count);
    return $hundredths / 100;
}

function fmt_gpa(?float $gpa): string
{
    return $gpa === null ? '—' : number_format($gpa, 2);
}

/** Sum of units of all subjects in the term. */
function total_units(array $rows): float
{
    $t = 0.0;
    foreach ($rows as $r) {
        $t += (float)$r['units'];
    }
    return $t;
}

/** Units without trailing .0 (3 instead of 3.0). */
function fmt_units($u): string
{
    $u = (float)$u;
    return floor($u) == $u ? (string)(int)$u : rtrim(rtrim(number_format($u, 1), '0'), '.');
}

/* ------------------------------------------------------------------
 * Data access helpers used by several pages
 * ------------------------------------------------------------------ */

/** All courses (id, code, name, label). */
function all_courses(): array
{
    return db()->query('SELECT * FROM courses ORDER BY id')->fetchAll();
}

/**
 * Subjects + grades + schedule for one enrollment.
 */
function enrollment_subjects(int $enrollmentId): array
{
    $sql = 'SELECT g.id AS grade_id, g.grade, g.gcompl, g.updated_at,
                   s.id AS subject_id, s.code, s.title, s.units,
                   cs.time_slot, cs.days, cs.room,
                   e.section
            FROM grades g
            JOIN enrollments e ON e.id = g.enrollment_id
            JOIN subjects s    ON s.id = g.subject_id
            LEFT JOIN class_schedules cs
                   ON cs.subject_id = s.id
                  AND cs.school_year = e.school_year
                  AND cs.semester = e.semester
                  AND cs.section = e.section
            WHERE g.enrollment_id = ?
            ORDER BY s.sort_order, s.code';
    $stmt = db()->prepare($sql);
    $stmt->execute([$enrollmentId]);
    $rows = $stmt->fetchAll();

    // Any subject without days/time? Generate the section's schedule once, then re-read.
    static $filled = [];
    $missing = array_filter($rows, fn($r) => trim((string)($r['time_slot'] ?? '')) === '' || trim((string)($r['days'] ?? '')) === '');
    if ($missing && empty($filled[$enrollmentId])) {
        $filled[$enrollmentId] = true;
        $en = db()->prepare('SELECT school_year, semester, section FROM enrollments WHERE id = ?');
        $en->execute([$enrollmentId]);
        if (($e = $en->fetch()) && ensure_class_schedule($e['school_year'], (int)$e['semester'], $e['section']) > 0) {
            $stmt->execute([$enrollmentId]);
            $rows = $stmt->fetchAll();
        }
    }
    return $rows;
}

/** Wrap each word in a span so a heading can rise word by word (animation). */
function anim_words(string $text): string
{
    $out = [];
    foreach (preg_split('/\s+/', trim($text)) as $i => $w) {
        $out[] = '<span class="ax-w" style="--w:' . $i . '">' . e($w) . '</span>';
    }
    return implode(' ', $out);
}

/** Light sweep + drifting particles for the animated navy bands. */
function band_decor(int $motes = 12): string
{
    $html = '<span class="ax-band-sweep" aria-hidden="true"></span><span class="ax-motes" aria-hidden="true">';
    for ($m = 0; $m < $motes; $m++) {
        $html .= '<i style="--x:' . mt_rand(4, 96) . '%;--d:' . mt_rand(7, 14) . 's;--delay:-' . mt_rand(0, 12) . 's;--s:' . mt_rand(2, 5) . 'px"></i>';
    }
    return $html . '</span>';
}

/** Two-letter initials for avatar placeholders. */
function initials(string $first, string $last): string
{
    $f = function_exists('mb_substr') ? mb_substr($first, 0, 1) : substr($first, 0, 1);
    $l = function_exists('mb_substr') ? mb_substr($last, 0, 1) : substr($last, 0, 1);
    return normalize_upper($f . $l);
}

/* ------------------------------------------------------------------
 * Sections: generated from course + year level, letters A–Z
 *   BSIT, 2nd year  ->  INF2A, INF2B, … INF2Z   (matches the COR's "INF2C")
 * ------------------------------------------------------------------ */

/** Section prefix per course code. Edit here to rename (e.g. 'INF-' for INF-1A). */
const SECTION_PREFIXES = ['BSIT' => 'INF', 'BSCPE' => 'CPE', 'BSCS' => 'CS'];

function section_prefix(string $courseCode): string
{
    $key = strtoupper(trim($courseCode));
    return SECTION_PREFIXES[$key] ?? (preg_replace('/^BS/', '', $key) ?: $key);
}

/** All valid sections for a course + year level: PREFIX + year + A..Z */
function section_list(string $courseCode, int $year): array
{
    $p = section_prefix($courseCode) . $year;
    return array_map(fn($l) => $p . $l, range('A', 'Z'));
}

function section_matches(string $courseCode, int $year, string $section): bool
{
    return in_array($section, section_list($courseCode, $year), true);
}

/** Course code (BSIT/BSCpE/BSCS) for a course id. */
function course_code_by_id(int $id): string
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (all_courses() as $c) $map[(int)$c['id']] = $c['code'];
    }
    return $map[$id] ?? '';
}

/**
 * <option>s for a section <select>. A stored section that does not follow the
 * pattern (older data) is kept as the first option so it is never lost.
 */
function section_options(string $courseCode, int $year, string $current = ''): string
{
    $list = section_list($courseCode, max(1, min(4, $year)));
    $html = '';
    if ($current !== '' && !in_array($current, $list, true)) {
        $html .= '<option value="' . e($current) . '" selected>' . e($current) . ' (current)</option>';
    }
    foreach ($list as $s) {
        $html .= '<option value="' . e($s) . '"' . ($s === $current ? ' selected' : '') . '>' . e($s) . '</option>';
    }
    return $html;
}

/* ------------------------------------------------------------------
 * Automatic class schedules (Time / Days) for a section and term.
 * Fills only subjects that have NO schedule yet; anything the registrar
 * already saved for a subject is never overwritten.
 * ------------------------------------------------------------------ */

/**
 * @param array $extraSubjects optional subject rows (id, code, title, units, sort_order)
 *                             to schedule even before anyone is enrolled
 * @return int number of schedules created/filled
 */
function ensure_class_schedule(string $sy, int $sem, string $section, array $extraSubjects = []): int
{
    if (!valid_school_year($sy) || !in_array($sem, [1, 2], true) || $section === '') return 0;
    $pdo = db();

    // Subjects taught to this section this term
    $stmt = $pdo->prepare(
        'SELECT DISTINCT sub.id, sub.code, sub.title, sub.units, sub.sort_order
         FROM grades g JOIN enrollments e ON e.id = g.enrollment_id JOIN subjects sub ON sub.id = g.subject_id
         WHERE e.school_year = ? AND e.semester = ? AND e.section = ?'
    );
    $stmt->execute([$sy, $sem, $section]);
    $subjects = [];
    foreach (array_merge($stmt->fetchAll(), $extraSubjects) as $s) $subjects[(int)$s['id']] = $s;
    if (!$subjects) return 0;
    uasort($subjects, fn($a, $b) => [(int)$a['sort_order'], $a['code']] <=> [(int)$b['sort_order'], $b['code']]);

    // Existing schedules for this section/term
    $stmt = $pdo->prepare('SELECT id, subject_id, time_slot, days FROM class_schedules WHERE school_year = ? AND semester = ? AND section = ?');
    $stmt->execute([$sy, $sem, $section]);
    $existing = [];
    $used = [];
    foreach ($stmt->fetchAll() as $row) {
        $existing[(int)$row['subject_id']] = $row;
        if (trim($row['time_slot']) !== '' && trim($row['days']) !== '') $used[$row['days'] . '|' . $row['time_slot']] = true;
    }

    // Slot pools
    $times = ['7:00-8:30', '8:30-10:00', '10:00-11:30', '1:00-2:30', '2:30-4:00', '4:00-5:30'];
    $lecture = [];
    foreach ($times as $t) { $lecture[] = ['MW', $t]; $lecture[] = ['TTH', $t]; }
    // Different sections start at different times (A, B, C … rotate the pool)
    $letter = strtoupper(substr($section, -1));
    $shift = ctype_alpha($letter) ? ((ord($letter) - 65) * 2) % count($lecture) : 0;
    $lecture = array_merge(array_slice($lecture, $shift), array_slice($lecture, 0, $shift));
    $friday   = [['FRI', '8:00-10:00'], ['FRI', '10:00-12:00'], ['FRI', '1:00-3:00'], ['FRI', '3:00-5:00']];
    $saturday = [['SAT', '8:00-11:00'], ['SAT', '1:00-4:00']];

    $take = function (array &$pool) use (&$used): ?array {
        while ($pool) {
            $slot = array_shift($pool);
            if (empty($used[$slot[0] . '|' . $slot[1]])) { $used[$slot[0] . '|' . $slot[1]] = true; return $slot; }
        }
        return null;
    };

    $ins = $pdo->prepare('INSERT INTO class_schedules (subject_id, school_year, semester, section, time_slot, days, room) VALUES (?,?,?,?,?,?,?)');
    $upd = $pdo->prepare('UPDATE class_schedules SET time_slot = ?, days = ? WHERE id = ?');
    $made = 0;
    foreach ($subjects as $sid => $s) {
        $ex = $existing[$sid] ?? null;
        if ($ex && trim($ex['time_slot']) !== '' && trim($ex['days']) !== '') continue;   // already set

        $code  = strtoupper($s['code']);
        $title = strtolower($s['title']);
        if (preg_match('/practicum|on-the-job|ojt/', $title)) {
            $slot = ['TBA', 'TBA'];
        } elseif (str_starts_with($code, 'NSTP')) {
            $slot = $take($saturday) ?? ['SAT', 'TBA'];
        } elseif (str_starts_with($code, 'PATHFIT') || (float)$s['units'] <= 2) {
            $slot = $take($friday) ?? $take($lecture) ?? ['TBA', 'TBA'];
        } else {
            $slot = $take($lecture) ?? $take($friday) ?? ['TBA', 'TBA'];
        }
        [$days, $time] = $slot;
        try {
            if ($ex) $upd->execute([$time, $days, $ex['id']]);
            else     $ins->execute([$sid, $sy, $sem, $section, $time, $days, '']);
            $made++;
        } catch (PDOException $e) {
            // another request created it at the same moment – ignore
        }
    }
    return $made;
}