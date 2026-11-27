<?php
/**
 * WORKA PH — Job CRUD Handler
 * Handles: post, edit, delete (employer only)
 * POST params: action (post|edit|delete), + job fields
 * Data integrity: edits are logged to job_history before overwriting.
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
    redirect('login.php?role=employer', 'Please log in to manage jobs.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('employer-dashboard.php');
}

$employer_id = (int) $_SESSION['user_id'];
$action      = trim($_POST['action'] ?? '');
$db          = get_db();

// ── POST A NEW JOB ────────────────────────────────────────────────────────────

if ($action === 'post') {
    $title       = trim($_POST['title']       ?? '');
    $description = trim($_POST['description'] ?? '');
    $location    = trim($_POST['location']    ?? 'Zamboanga City');
    $barangay    = trim($_POST['barangay']    ?? '');
    $category_id = (int) ($_POST['category_id'] ?? 0);
    $pay_amount  = (float) ($_POST['pay_amount'] ?? 0);
    $positions_needed = (int) ($_POST['positions_needed'] ?? 1);
    $expires_raw = trim($_POST['expires_at'] ?? '');
    $expires_at  = ($expires_raw !== '' && strtotime($expires_raw)) ? $expires_raw : null;

    if (empty($title) || empty($description) || $category_id === 0) {
        redirect('employer-dashboard.php', 'Title, description, and category are required.');
    }

    if (empty($barangay)) {
        redirect('employer-dashboard.php', 'Please select the barangay where work will be performed.');
    }

    if ($pay_amount < 0) {
        redirect('employer-dashboard.php', 'Pay amount cannot be negative.');
    }

    if ($positions_needed < 1) {
        redirect('employer-dashboard.php', 'Number of positions must be at least 1.');
    }

    $stmt = $db->prepare(
        'INSERT INTO jobs (employer_id, category_id, title, description, location, barangay, pay_amount, positions_needed, expires_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('iissssdis', $employer_id, $category_id, $title, $description, $location, $barangay, $pay_amount, $positions_needed, $expires_at);

    if (!$stmt->execute()) {
        redirect('employer-dashboard.php', 'Failed to post job. Please try again.');
    }
    $stmt->close();

    redirect('employer-dashboard.php?tab=myjobs', 'Job posted successfully!', 'success');
}

// ── EDIT A JOB ────────────────────────────────────────────────────────────────

if ($action === 'edit') {
    $job_id      = (int) ($_POST['job_id']      ?? 0);
    $title       = trim($_POST['title']         ?? '');
    $description = trim($_POST['description']   ?? '');
    $location    = trim($_POST['location']      ?? 'Zamboanga City');
    $barangay    = trim($_POST['barangay']      ?? '');
    $category_id = (int) ($_POST['category_id'] ?? 0);
    $pay_amount  = (float) ($_POST['pay_amount'] ?? 0);
    $positions_needed = (int) ($_POST['positions_needed'] ?? 1);
    $expires_raw = trim($_POST['expires_at'] ?? '');
    $expires_at  = ($expires_raw !== '' && strtotime($expires_raw)) ? $expires_raw : null;

    if ($job_id === 0 || empty($title) || empty($description) || $category_id === 0) {
        redirect('employer-dashboard.php', 'Invalid edit request.');
    }

    if (empty($barangay)) {
        redirect('employer-dashboard.php', 'Please select the barangay where work will be performed.');
    }

    if ($pay_amount < 0) {
        redirect('employer-dashboard.php', 'Pay amount cannot be negative.');
    }

    if ($positions_needed < 1) {
        redirect('employer-dashboard.php', 'Number of positions must be at least 1.');
    }

    // ── Data integrity: snapshot the current version before overwriting ───────
    $db->begin_transaction();

    try {
        $hist = $db->prepare(
            'INSERT INTO job_history (job_id, employer_id, title, description, location, barangay, category_id, pay_amount, positions_needed, expires_at, status)
             SELECT id, employer_id, title, description, location, barangay, category_id, pay_amount, positions_needed, expires_at, status
             FROM jobs
             WHERE id = ? AND employer_id = ? AND status != "deleted"
             LIMIT 1'
        );
        $hist->bind_param('ii', $job_id, $employer_id);

        if (!$hist->execute()) {
            $hist->close();
            throw new RuntimeException('Failed to archive job history.');
        }

        $archived = $hist->affected_rows;
        $hist->close();

        if ($archived !== 1) {
            throw new RuntimeException('Job not found for archival.');
        }

        // ── Apply the update ──────────────────────────────────────────────────────
        $stmt = $db->prepare(
            'UPDATE jobs
             SET title = ?, description = ?, location = ?, barangay = ?, category_id = ?, pay_amount = ?, positions_needed = ?, expires_at = ?
             WHERE id = ? AND employer_id = ? AND status != "deleted"'
        );
        $stmt->bind_param('ssssidisii', $title, $description, $location, $barangay, $category_id, $pay_amount, $positions_needed, $expires_at, $job_id, $employer_id);

        if (!$stmt->execute() || $stmt->affected_rows === 0) {
            $stmt->close();
            throw new RuntimeException('Update failed or job not found.');
        }
        $stmt->close();

        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        redirect('employer-dashboard.php', 'Update failed or job not found.');
    }

    redirect('employer-dashboard.php?tab=myjobs', 'Job updated successfully!', 'success');
}

// ── DELETE (soft-delete) A JOB ────────────────────────────────────────────────

if ($action === 'delete') {
    $job_id = (int) ($_POST['job_id'] ?? 0);

    if ($job_id === 0) {
        redirect('employer-dashboard.php', 'Invalid delete request.');
    }

    // Soft-delete: set status to 'deleted' so history is preserved
    $stmt = $db->prepare(
        'UPDATE jobs SET status = "deleted"
         WHERE id = ? AND employer_id = ?'
    );
    $stmt->bind_param('ii', $job_id, $employer_id);

    if (!$stmt->execute() || $stmt->affected_rows === 0) {
        redirect('employer-dashboard.php', 'Delete failed or job not found.');
    }
    $stmt->close();

    redirect('employer-dashboard.php', 'Job removed.', 'success');
}

redirect('employer-dashboard.php', 'Unknown action.');
