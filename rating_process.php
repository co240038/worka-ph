<?php
/**
 * WORKA PH — Rating Submission Handler
 * Employer rates a worker after accepting their application.
 * POST params: worker_id, job_id, stars (1-5), comment (optional)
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

$employer_id = (int) $_SESSION['user_id'];
$worker_id   = (int) ($_POST['worker_id'] ?? 0);
$job_id      = (int) ($_POST['job_id']    ?? 0);
$stars       = (int) ($_POST['stars']  ?? 0);
$review      = trim($_POST['review']   ?? '');
$db          = get_db();

// ── validate inputs ───────────────────────────────────────────────────────────
if ($worker_id === 0 || $job_id === 0) {
    redirect('employer-dashboard.php', 'Invalid rating request.');
}

if ($stars < 1 || $stars > 5) {
    redirect('employer-dashboard.php?tab=applicants&job=' . $job_id,
             'Please select a star rating between 1 and 5.');
}

// ── verify an accepted application exists for this employer/worker/job ────────
$stmt = $db->prepare(
    'SELECT a.id FROM applications a
     JOIN jobs j ON j.id = a.job_id
     WHERE a.worker_id = ? AND a.job_id = ? AND j.employer_id = ? AND a.status = "accepted"
     LIMIT 1'
);
$stmt->bind_param('iii', $worker_id, $job_id, $employer_id);
$stmt->execute();
$stmt->store_result();
$exists = $stmt->num_rows > 0;
$stmt->close();

if (!$exists) {
    redirect('employer-dashboard.php', 'You can only rate workers you have accepted.');
}

// ── insert rating (ignore duplicate — one rating per employer/worker/job) ─────
$stmt = $db->prepare(
    'INSERT IGNORE INTO ratings (employer_id, worker_id, job_id, stars, review)
     VALUES (?, ?, ?, ?, ?)'
);
$stmt->bind_param('iiiis', $employer_id, $worker_id, $job_id, $stars, $review);
$stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();

if ($affected === 0) {
    redirect('employer-dashboard.php?tab=applicants&job=' . $job_id,
             'You have already rated this worker for this job.', 'info');
}

redirect('employer-dashboard.php?tab=applicants&job=' . $job_id,
         'Rating submitted! Thank you for your feedback.', 'success');
