<?php
/**
 * WORKA PH — Registration Handler
 * Handles both worker and employer sign-ups.
 * POST params: role (worker|employer), full_name|company_name, email, phone, password, confirm_password, location
 */

session_start();
require_once 'includes/db.php';

// ── helpers ──────────────────────────────────────────────────────────────────

function redirect(string $url, string $error = ''): void {
    if ($error !== '') {
        $_SESSION['flash_error'] = $error;
    }
    header('Location: ' . $url);
    exit;
}

function signup_redirect_url(string $role): string {
    return in_array($role, ['worker', 'employer'], true)
        ? 'signup.php?role=' . urlencode($role)
        : 'signup.php';
}

function execute_registration_insert(mysqli_stmt $stmt, string $redirect_back): void {
    try {
        if ($stmt->execute()) {
            return;
        }
    } catch (mysqli_sql_exception $e) {
        if ((int) $e->getCode() === 1062) {
            $stmt->close();
            redirect($redirect_back, 'An account with that email already exists.');
        }

        error_log('Registration insert failed: ' . $e->getMessage());
        $stmt->close();
        redirect($redirect_back, 'Registration failed. Please try again.');
    }

    if ($stmt->errno === 1062) {
        $stmt->close();
        redirect($redirect_back, 'An account with that email already exists.');
    }

    error_log('Registration insert failed: ' . $stmt->error);
    $stmt->close();
    redirect($redirect_back, 'Registration failed. Please try again.');
}

// ── validate request ─────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

$role     = trim($_POST['role']     ?? '');
$email    = trim($_POST['email']    ?? '');
$password = $_POST['password']      ?? '';
$confirm  = $_POST['confirm_password'] ?? '';
$location = trim($_POST['location'] ?? 'Zamboanga City');
$barangay = trim($_POST['barangay'] ?? '');

if (!in_array($role, ['worker', 'employer'], true)) {
    redirect('signup.php', 'Invalid registration type.');
}

// All registration errors return to the unified signup page.
$redirect_back = signup_redirect_url($role);

// Basic validation
if (empty($email) || empty($password)) {
    redirect($redirect_back, 'Email and password are required.');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    redirect($redirect_back, 'Please enter a valid email address.');
}

if (strlen($password) < 8) {
    redirect($redirect_back, 'Password must be at least 8 characters.');
}

if ($password !== $confirm) {
    redirect($redirect_back, 'Passwords do not match.');
}

$password_hash = password_hash($password, PASSWORD_BCRYPT);
$db = get_db();

// ── employer registration ─────────────────────────────────────────────────────

if ($role === 'employer') {
    $company_name = trim($_POST['company_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    if (empty($company_name)) {
        redirect($redirect_back, 'Company name is required.');
    }

    if (empty($phone)) {
        redirect($redirect_back, 'Phone number is required.');
    }

    $stmt = $db->prepare(
        'INSERT INTO employers (company_name, email, phone, password_hash, location, barangay)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('ssssss', $company_name, $email, $phone, $password_hash, $location, $barangay);

    execute_registration_insert($stmt, $redirect_back);

    $employer_id = $db->insert_id;
    $stmt->close();

    $_SESSION['user_id']   = $employer_id;
    $_SESSION['user_role'] = 'employer';
    $_SESSION['user_name'] = $company_name;

    redirect('employer-dashboard.php');
}

// ── job seeker registration ───────────────────────────────────────────────────────

$full_name = trim($_POST['full_name'] ?? '');
$phone = trim($_POST['phone'] ?? '');

// skills[] comes in as an array of category checkboxes; fall back to plain text if sent that way
$raw_skills = $_POST['skills'] ?? '';
if (is_array($raw_skills)) {
    $skills = implode(', ', array_map('trim', $raw_skills));
} else {
    $skills = trim($raw_skills);
}

if (empty($full_name)) {
    redirect($redirect_back, 'Full name is required.');
}

if (empty($phone)) {
    redirect($redirect_back, 'Phone number is required.');
}

$stmt = $db->prepare(
    'INSERT INTO job_seekers (full_name, email, phone, password_hash, location, barangay, skills)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
);
$stmt->bind_param('sssssss', $full_name, $email, $phone, $password_hash, $location, $barangay, $skills);

execute_registration_insert($stmt, $redirect_back);

$worker_id = $db->insert_id;
$stmt->close();

$_SESSION['user_id']   = $worker_id;
$_SESSION['user_role'] = 'worker';
$_SESSION['user_name'] = $full_name;

redirect('worker-dashboard.php');
