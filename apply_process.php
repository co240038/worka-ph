<?php
/**
 * WORKA PH — Job Application Handler
 * Worker clicks "Accept Job" → creates an application record.
 * POST params: job_id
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

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'worker') {
    redirect('login.php?role=worker', 'Please log in to apply for jobs.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('worker-dashboard.php');
}

$worker_id = (int) $_SESSION['user_id'];
$job_id    = (int) ($_POST['job_id'] ?? 0);

if ($job_id === 0) {
    redirect('worker-dashboard.php', 'Invalid job.');
}

$db = get_db();

// Verify the job is still active
$stmt = $db->prepare('SELECT id FROM jobs WHERE id = ? AND status = "active" LIMIT 1');
$stmt->bind_param('i', $job_id);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows === 0) {
    $stmt->close();
    redirect('worker-dashboard.php', 'This job is no longer available.');
}
$stmt->close();

// Insert application (IGNORE silently handles duplicate applications)
$stmt = $db->prepare(
    'INSERT IGNORE INTO applications (job_id, worker_id) VALUES (?, ?)'
);
$stmt->bind_param('ii', $job_id, $worker_id);
$stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();

if ($affected === 0) {
    redirect('worker-dashboard.php', 'You have already applied for this job.', 'info');
}

redirect('worker-dashboard.php', 'Application submitted! The employer will be in touch.', 'success');
