<?php
/**
 * Logout. Signs out ONLY the side it is called for:
 *   logout.php           -> student session
 *   logout.php?as=admin  -> admin session
 */
require_once __DIR__ . '/includes/auth.php';

$isAdmin = auth_area() === 'admin';
logout_user();

// Start a fresh session (same side) just to carry the "logged out" message
session_start();
session_regenerate_id(true);
flash('success', 'You have been logged out.');

redirect($isAdmin ? 'admin/login.php' : 'index.php');