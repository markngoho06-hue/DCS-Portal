<?php
/** /student/ → dashboard (or login) */
require_once __DIR__ . '/../includes/auth.php';
redirect(current_role() === 'student' ? 'dashboard.php' : '../index.php');
