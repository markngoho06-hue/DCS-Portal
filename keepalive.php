<?php
/**
 * Keep-alive for the "Stay signed in" button. Any request through auth.php
 * refreshes the idle timer; this one just reports whether the user is still
 * signed in.  keepalive.php (student) or keepalive.php?as=admin (admin).
 */
require_once __DIR__ . '/includes/auth.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode(['signedIn' => current_role() !== null]);