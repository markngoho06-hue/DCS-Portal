<?php
/**
 * "Print Grades" card: student picks which term to print.
 * Needs $enrollments and $active from _student.php.
 */
?>
<section class="card reveal print-picker">
    <div class="card-head">
        <h2><i class="fa-solid fa-print"></i> Print Grades</h2>
    </div>
    <?php if (!$enrollments): ?>
        <p class="muted">No enrollment records yet.</p>
    <?php else: ?>
        <form action="print.php" method="get" target="_blank" class="inline-form">
            <label for="printTerm" class="sr-only">Semester to print</label>
            <select name="enrollment" id="printTerm" required>
                <?php foreach (array_reverse($enrollments) as $en):
                    $isActive = $en['school_year'] === $active['school_year'] && (int)$en['semester'] === $active['semester']; ?>
                    <option value="<?= (int)$en['id'] ?>" <?= $isActive ? 'selected' : '' ?>>
                        <?= e(term_label((int)$en['year_level'], (int)$en['semester'], $en['school_year'])) ?><?= $isActive ? ' (Current)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input type="hidden" name="auto" value="1">
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-print"></i> Print Report of Grades</button>
            <button type="submit" class="btn btn-outline" formaction="pdf.php" formtarget="_self"><i class="fa-solid fa-file-pdf"></i> Download PDF</button>
        </form>
    <?php endif; ?>
</section>