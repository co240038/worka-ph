<?php
/**
 * WORKA PH — Unified Login Handler
 * POST params: role (worker|employer|auto), email, password
 *
 * When role = "auto" (or unknown), the handler checks both tables
 * and logs the user in as whichever role matches the email.
 * This supports the unified login page (login.php).
 */

session_start();
require_once 'includes/db.php';

function redirect(string $url, string $error = ''): void {
    if ($error !== '') {
        $_SESSION['flash_error'] = $error;
    }
    header('Location: ' . $url);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('login.php');
}

$role     = trim($_POST['role']     ?? 'auto');
$email    = trim($_POST['email']    ?? '');
$password = $_POST['password']      ?? '';

// Determine where to send the user back on failure
$redirect_back = match($role) {
    'employer' => 'login.php?role=employer',
    'worker'   => 'login.php?role=worker',
    default    => 'login.php',
};

if (empty($email) || empty($password)) {
    redirect($redirect_back, 'Email and password are required.');
}

$db = get_db();

// ── Try employer first if role is employer or auto ────────────────────────────
if ($role === 'employer' || $role === 'auto') {
    $stmt = $db->prepare('SELECT id, company_name, password_hash FROM employers WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $stmt->bind_result($id, $name, $hash);
    $found = $stmt->fetch();
    $stmt->close();

    if ($found && password_verify($password, $hash)) {
        $_SESSION['user_id']   = $id;
        $_SESSION['user_role'] = 'employer';
        $_SESSION['user_name'] = $name;
        redirect('employer-dashboard.php');
    }

    // If role was explicitly employer and we got here, credentials are wrong
    if ($role === 'employer') {
        redirect($redirect_back, 'Invalid email or password.');
    }
}

// ── Try worker (role = worker or auto fallthrough) ────────────────────────────
if ($role === 'worker' || $role === 'auto') {
    $stmt = $db->prepare('SELECT id, full_name, password_hash FROM job_seekers WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $stmt->bind_result($id, $name, $hash);
    $found = $stmt->fetch();
    $stmt->close();

    if ($found && password_verify($password, $hash)) {
        $_SESSION['user_id']   = $id;
        $_SESSION['user_role'] = 'worker';
        $_SESSION['user_name'] = $name;
        redirect('worker-dashboard.php');
    }
}

// ── Nothing matched ───────────────────────────────────────────────────────────
redirect($redirect_back, 'Account not found');
