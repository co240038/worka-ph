<?php
/**
 * WORKA PH — Application Accept / Reject Handler
 * Employer only. POST params: action (accept|reject), application_id
 */

session_start();
require_once 'includes/db.php';

function redirect(string $url, string $msg = '', string $type = 'error'): void {
    if ($msg !== '') {
        $_SESSION['flash_' . $type] = $msg;
    }
    header('Location: ' . $url);
    exit;
}

// ── auth guard ────────────────────────────────────────────────────────────────
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'employer') {
    redirect('login.php?role=employer', 'Please log in.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('employer-dashboard.php');
}

$employer_id    = (int) $_SESSION['user_id'];
$action         = trim($_POST['action'] ?? '');
$application_id = (int) ($_POST['application_id'] ?? 0);
$db             = get_db();

if (!in_array($action, ['accept', 'reject', 'hire'], true) || $application_id === 0) {
    redirect('employer-dashboard.php', 'Invalid request.');
}

// Verify the application belongs to one of this employer's jobs
$stmt = $db->prepare(
    'SELECT a.id, a.status, a.job_id
     FROM applications a
     JOIN jobs j ON j.id = a.job_id
     WHERE a.id = ? AND j.employer_id = ?
     LIMIT 1'
);
$stmt->bind_param('ii', $application_id, $employer_id);
$stmt->execute();
$app = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$app) {
    redirect('employer-dashboard.php', 'Application not found.');
}

if ($app['status'] !== 'pending') {
    redirect('employer-dashboard.php?tab=applicants&job=' . $app['job_id'],
             'This application has already been ' . $app['status'] . '.', 'info');
}

// ── HIRE: Accept application and close the job ────────────────────────────────
if ($action === 'hire') {
    // Accept this application
    $stmt = $db->prepare('UPDATE applications SET status = "accepted" WHERE id = ?');
    $stmt->bind_param('i', $application_id);
    $stmt->execute();
    $stmt->close();

    // Reject all other applications for this job
    $stmt = $db->prepare(
        'UPDATE applications SET status = "rejected"
         WHERE job_id = ? AND id != ? AND status = "pending"'
    );
    $stmt->bind_param('ii', $app['job_id'], $application_id);
    $stmt->execute();
    $stmt->close();

    // Close the job (set status to 'closed')
    $stmt = $db->prepare('UPDATE jobs SET status = "closed" WHERE id = ?');
    $stmt->bind_param('i', $app['job_id']);
    $stmt->execute();
    $stmt->close();

    redirect('employer-dashboard.php?tab=applicants&job=' . $app['job_id'],
             'Worker hired! Job has been closed and other applicants have been notified.', 'success');
}

// ── ACCEPT or REJECT ──────────────────────────────────────────────────────────

$new_status = $action === 'accept' ? 'accepted' : 'rejected';

$stmt = $db->prepare('UPDATE applications SET status = ? WHERE id = ?');
$stmt->bind_param('si', $new_status, $application_id);
$stmt->execute();
$stmt->close();

$msg = $action === 'accept'
    ? 'Application accepted! The worker has been notified.'
    : 'Application rejected.';

redirect('employer-dashboard.php?tab=applicants&job=' . $app['job_id'], $msg, 'success');
