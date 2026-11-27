<?php
/**
 * WORKA PH — Employer Dashboard (Orange Theme)
 * Tabs: Overview | My Jobs | Find Workers | Profile
 * All data is live from MySQL via prepared statements.
 */

session_start();
require_once 'includes/db.php';

// ── auth guard ────────────────────────────────────────────────────────────────
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'employer') {
    header('Location: login.php?role=employer');
    exit;
}

$employer_id   = (int) $_SESSION['user_id'];
$employer_name = htmlspecialchars($_SESSION['user_name'] ?? 'Employer');
$db            = get_db();
$tab           = $_GET['tab'] ?? 'overview';
$view_job_id   = (int) ($_GET['job'] ?? 0);

// ── flash messages ────────────────────────────────────────────────────────────
$flash_success = $_SESSION['flash_success'] ?? '';
$flash_error   = $_SESSION['flash_error']   ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

// ── fetch stats (with accepted/rejected analytics) ───────────────────────────
$stmt = $db->prepare(
    'SELECT
        COUNT(CASE WHEN j.status = "active"   THEN 1 END) AS active_jobs,
        COUNT(CASE WHEN j.status != "deleted" THEN 1 END) AS total_jobs,
        COALESCE(SUM(CASE WHEN j.status != "deleted" THEN app_counts.cnt ELSE 0 END), 0) AS total_applications,
        COALESCE(SUM(CASE WHEN j.status != "deleted" THEN app_counts.accepted ELSE 0 END), 0) AS total_accepted,
        COALESCE(SUM(CASE WHEN j.status != "deleted" THEN app_counts.rejected ELSE 0 END), 0) AS total_rejected
     FROM jobs j
     LEFT JOIN (
         SELECT job_id,
                COUNT(*) AS cnt,
                SUM(status = "accepted") AS accepted,
                SUM(status = "rejected") AS rejected
         FROM applications GROUP BY job_id
     ) app_counts ON app_counts.job_id = j.id
     WHERE j.employer_id = ?'
);
$stmt->bind_param('i', $employer_id);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();
$stmt->close();

// ── total available job seekers ───────────────────────────────────────────────
$total_seekers = (int) $db->query('SELECT COUNT(*) FROM job_seekers')->fetch_row()[0];

// ── fetch employer profile (needed before barangay analytics) ─────────────────
$stmt = $db->prepare(
    'SELECT company_name, email, location, barangay, created_at FROM employers WHERE id = ? LIMIT 1'
);
$stmt->bind_param('i', $employer_id);
$stmt->execute();
$emp_profile = $stmt->get_result()->fetch_assoc();
$stmt->close();

$employer_barangay = $emp_profile['barangay'] ?? '';

// ── barangay analytics ────────────────────────────────────────────────────────
$local_seekers = 0;
$local_jobs_active = 0;
if ($employer_barangay !== '') {
    $stmt = $db->prepare('SELECT COUNT(*) FROM job_seekers WHERE barangay = ?');
    $stmt->bind_param('s', $employer_barangay);
    $stmt->execute();
    $local_seekers = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();

    $stmt = $db->prepare('SELECT COUNT(*) FROM jobs WHERE barangay = ? AND status = "active"');
    $stmt->bind_param('s', $employer_barangay);
    $stmt->execute();
    $local_jobs_active = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();
}

// ── fetch this employer's jobs (not deleted) with expiry ─────────────────────
$stmt = $db->prepare(
    'SELECT j.id, j.title, j.location, j.pay_amount, j.status, j.created_at,
            j.expires_at, COALESCE(j.positions_needed, 1) AS positions_needed,
            c.name AS category,
            COUNT(a.id) AS application_count
     FROM jobs j
     JOIN job_categories c ON c.id = j.category_id
     LEFT JOIN applications a ON a.job_id = j.id
     WHERE j.employer_id = ? AND j.status != "deleted"
     GROUP BY j.id
     ORDER BY j.created_at DESC'
);
$stmt->bind_param('i', $employer_id);
$stmt->execute();
$my_jobs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Provide default positions_needed for jobs that don't have it (backward compatibility)
foreach ($my_jobs as &$job) {
    if (!isset($job['positions_needed'])) {
        $job['positions_needed'] = 1;
    }
}

// ── fetch all job categories for the post-job form ────────────────────────────
$categories = $db->query('SELECT id, name FROM job_categories ORDER BY name')->fetch_all(MYSQLI_ASSOC);

// ── fetch workers (Find Workers tab) ─────────────────────────────────────────
$search_skill    = trim($_GET['skill']    ?? '');
$search_barangay = trim($_GET['brgy']     ?? '');  // '' = all, 'mine' = same barangay

$worker_where  = [];
$worker_types  = '';
$worker_vals   = [];

// Accept a single search input (UI uses ?skill=...): match against both worker name and skills.
if ($search_skill !== '') {
    $like = '%' . $search_skill . '%';
    // Use SQL wildcard search (case-insensitive collation depends on MySQL settings)
    $worker_where[] = '(full_name LIKE ? OR skills LIKE ?)';
    $worker_types  .= 'ss';
    $worker_vals[]  = $like;
    $worker_vals[]  = $like;
}



if ($search_barangay === 'mine' && $employer_barangay !== '') {
    $worker_where[] = 'barangay = ?';
    $worker_types  .= 's';
    $worker_vals[]  = $employer_barangay;
}

$worker_where_sql = $worker_where ? 'WHERE ' . implode(' AND ', $worker_where) : '';

// Barangay-first ordering when employer has a barangay set
if ($employer_barangay !== '' && $search_barangay !== 'mine') {
    $worker_order  = 'ORDER BY (barangay = ?) DESC, avg_rating DESC';
    $worker_types  = 's' . $worker_types;
    $worker_vals   = array_merge([$employer_barangay], $worker_vals);
} else {
    $worker_order = 'ORDER BY avg_rating DESC';
}

$worker_sql = "SELECT id, full_name, location, barangay, skills, about_me, avg_rating, total_ratings
               FROM job_seekers
               $worker_where_sql
               $worker_order
               LIMIT 40";

$stmt = $db->prepare($worker_sql);
if ($stmt === false) {
    error_log("Worker search SQL prepare error: " . $db->error);
    $workers = [];
} else {
    if (!empty($worker_types)) {
        $stmt->bind_param($worker_types, ...$worker_vals);
    }
    if (!$stmt->execute()) {
        error_log("Worker search SQL execute error: " . $stmt->error);
        $workers = [];
    } else {
        $workers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
    $stmt->close();
}

// Count local workers for badge
$local_worker_count_filtered = 0;
if ($employer_barangay !== '') {
    foreach ($workers as $w) {
        if ($w['barangay'] === $employer_barangay) $local_worker_count_filtered++;
    }
}

// ── fetch reviews for each worker (for the profile modal) ────────────────────
$worker_reviews = [];
if (!empty($workers)) {
    $worker_ids = implode(',', array_map(fn($w) => (int)$w['id'], $workers));
    $reviews_raw = $db->query(
        "SELECT r.worker_id, r.stars, r.review, r.created_at, e.company_name
         FROM ratings r
         JOIN employers e ON e.id = r.employer_id
         WHERE r.worker_id IN ($worker_ids)
         ORDER BY r.created_at DESC"
    )->fetch_all(MYSQLI_ASSOC);
    foreach ($reviews_raw as $rev) {
        $worker_reviews[$rev['worker_id']][] = $rev;
    }
}

// ── job to edit (pre-fill edit modal) ────────────────────────────────────────
$edit_job = null;
if (isset($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $stmt = $db->prepare(
        'SELECT j.*, c.name AS category_name
         FROM jobs j JOIN job_categories c ON c.id = j.category_id
         WHERE j.id = ? AND j.employer_id = ? AND j.status != "deleted"
         LIMIT 1'
    );
    $stmt->bind_param('ii', $edit_id, $employer_id);
    $stmt->execute();
    $edit_job = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($edit_job) {
        // Provide default value if positions_needed doesn't exist
        if (!isset($edit_job['positions_needed'])) {
            $edit_job['positions_needed'] = 1;
        }
        $tab = 'myjobs';
    }
}

// ── fetch applicants for a specific job (Applicants tab) ─────────────────────
$applicants     = [];
$applicants_job = null;

if ($tab === 'applicants' && $view_job_id > 0) {
    // Verify the job belongs to this employer
    $stmt = $db->prepare(
        'SELECT j.id, j.title, j.location, j.pay_amount, c.name AS category
         FROM jobs j
         JOIN job_categories c ON c.id = j.category_id
         WHERE j.id = ? AND j.employer_id = ? AND j.status != "deleted"
         LIMIT 1'
    );
    $stmt->bind_param('ii', $view_job_id, $employer_id);
    $stmt->execute();
    $applicants_job = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($applicants_job) {
        $stmt = $db->prepare(
            'SELECT a.id AS application_id, a.status AS app_status, a.applied_at,
                    w.id AS worker_id, w.full_name, w.location AS worker_location,
                    w.skills, w.avg_rating, w.total_ratings,
                    CASE WHEN a.status = "accepted" THEN w.email ELSE NULL END AS worker_email,
                    CASE WHEN a.status = "accepted" THEN w.phone ELSE NULL END AS worker_phone,
                    -- has this employer already rated this worker for this job?
                    (SELECT COUNT(*) FROM ratings r
                     WHERE r.employer_id = ? AND r.worker_id = w.id AND r.job_id = ?) AS already_rated
             FROM applications a
             JOIN job_seekers w ON w.id = a.worker_id
             WHERE a.job_id = ?
             ORDER BY
                 FIELD(a.status, "accepted", "pending", "rejected"),
                 a.applied_at ASC'
        );
        $stmt->bind_param('iii', $employer_id, $view_job_id, $view_job_id);
        $stmt->execute();
        $applicants = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
}

include 'includes/header.php';
?>

<!-- ── flash banners ──────────────────────────────────────────────────────── -->
<?php if ($flash_success): ?>
<div id="flash-success" class="bg-green-500 text-white text-sm text-center py-2 px-4 flex items-center justify-center gap-3">
    <span><?= htmlspecialchars($flash_success) ?></span>
    <button onclick="document.getElementById('flash-success').remove()" class="font-bold">✕</button>
</div>
<?php endif; ?>
<?php if ($flash_error): ?>
<div id="flash-error" class="bg-red-500 text-white text-sm text-center py-2 px-4 flex items-center justify-center gap-3">
    <span><?= htmlspecialchars($flash_error) ?></span>
    <button onclick="document.getElementById('flash-error').remove()" class="font-bold">✕</button>
</div>
<?php endif; ?>

<!-- ── layout ─────────────────────────────────────────────────────────────── -->
<div class="flex flex-grow flex-col md:flex-row bg-orange-50 text-slate-800">

    <!-- sidebar (orange theme) -->
    <aside class="w-full md:w-60 bg-white p-5 flex flex-col gap-2 border-r border-orange-100 shadow-sm">
        <!-- employer mini-card -->
        <div class="flex items-center gap-3 mb-4 pb-4 border-b border-slate-100">
            <div class="w-10 h-10 rounded-full bg-orange-500 text-white flex items-center justify-center font-bold text-base flex-shrink-0">
                <?= strtoupper(substr($employer_name, 0, 1)) ?>
            </div>
            <div class="min-w-0">
                <p class="font-bold text-slate-800 text-sm truncate"><?= $employer_name ?></p>
                <p class="text-xs text-slate-400">Employer</p>
            </div>
        </div>

        <a href="?tab=overview"
           class="<?= $tab === 'overview' ? 'bg-orange-500 text-white shadow-sm' : 'text-slate-600 hover:bg-orange-50 hover:text-orange-700' ?> font-semibold py-2.5 px-4 rounded-lg text-sm transition">
            📊 Dashboard
        </a>
        <a href="?tab=myjobs"
           class="<?= $tab === 'myjobs' ? 'bg-orange-500 text-white shadow-sm' : 'text-slate-600 hover:bg-orange-50 hover:text-orange-700' ?> font-semibold py-2.5 px-4 rounded-lg text-sm transition">
            💼 My Jobs
        </a>
        <a href="?tab=workers"
           class="<?= $tab === 'workers' ? 'bg-orange-500 text-white shadow-sm' : 'text-slate-600 hover:bg-orange-50 hover:text-orange-700' ?> font-semibold py-2.5 px-4 rounded-lg text-sm transition">
            👷 Find Job Seekers
        </a>
        <a href="?tab=profile"
           class="<?= $tab === 'profile' ? 'bg-orange-500 text-white shadow-sm' : 'text-slate-600 hover:bg-orange-50 hover:text-orange-700' ?> font-semibold py-2.5 px-4 rounded-lg text-sm transition">
            🏢 My Profile
        </a>
        <?php if ($tab === 'applicants' && $applicants_job): ?>
        <a href="?tab=applicants&job=<?= $view_job_id ?>"
           class="bg-orange-500 text-white font-semibold py-2.5 px-4 rounded-lg text-sm transition">
            ← Applicants
        </a>
        <?php endif; ?>

        <!-- quick stats -->
        <div class="mt-auto pt-4 border-t border-slate-100 space-y-2">
            <div class="flex justify-between text-xs text-slate-500">
                <span>Active Jobs</span>
                <span class="font-bold text-orange-600"><?= (int) $stats['active_jobs'] ?></span>
            </div>
            <div class="flex justify-between text-xs text-slate-500">
                <span>Applications</span>
                <span class="font-bold text-slate-700"><?= (int) $stats['total_applications'] ?></span>
            </div>
            <div class="flex justify-between text-xs text-slate-500">
                <span>Job Seekers</span>
                <span class="font-bold text-blue-600"><?= $total_seekers ?></span>
            </div>
        </div>
    </aside>

    <!-- main content -->
    <main class="flex-grow p-5 overflow-y-auto">

        <!-- ══════════════════════════════════════════════════════════════════
             TAB: OVERVIEW
        ══════════════════════════════════════════════════════════════════ -->
        <?php if ($tab === 'overview'): ?>

        <h2 class="text-xl font-bold text-slate-800 mb-1">Welcome, <?= $employer_name ?>!</h2>
        <p class="text-sm text-slate-500 mb-5 uppercase tracking-wider">Dashboard Overview</p>

        <!-- stats grid -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4 mb-6">
            <div class="bg-white rounded-xl shadow-sm border border-orange-100 p-4 text-center relative overflow-hidden">
                <div class="absolute top-0 left-0 right-0 h-1 bg-orange-400 rounded-t-xl"></div>
                <p class="text-slate-500 text-xs uppercase tracking-wide mb-1">Active Jobs</p>
                <p class="text-3xl font-extrabold text-orange-500"><?= (int) $stats['active_jobs'] ?></p>
            </div>
            <div class="bg-white rounded-xl shadow-sm border border-orange-100 p-4 text-center relative overflow-hidden">
                <div class="absolute top-0 left-0 right-0 h-1 bg-slate-300 rounded-t-xl"></div>
                <p class="text-slate-500 text-xs uppercase tracking-wide mb-1">Total Jobs</p>
                <p class="text-3xl font-extrabold text-slate-700"><?= (int) $stats['total_jobs'] ?></p>
            </div>
            <div class="bg-white rounded-xl shadow-sm border border-orange-100 p-4 text-center relative overflow-hidden">
                <div class="absolute top-0 left-0 right-0 h-1 bg-blue-400 rounded-t-xl"></div>
                <p class="text-slate-500 text-xs uppercase tracking-wide mb-1">Applications</p>
                <p class="text-3xl font-extrabold text-blue-600"><?= (int) $stats['total_applications'] ?></p>
            </div>
            <div class="bg-white rounded-xl shadow-sm border border-orange-100 p-4 text-center relative overflow-hidden">
                <div class="absolute top-0 left-0 right-0 h-1 bg-green-400 rounded-t-xl"></div>
                <p class="text-slate-500 text-xs uppercase tracking-wide mb-1">Accepted</p>
                <p class="text-3xl font-extrabold text-green-600"><?= (int) $stats['total_accepted'] ?></p>
            </div>
            <div class="bg-white rounded-xl shadow-sm border border-orange-100 p-4 text-center relative overflow-hidden">
                <div class="absolute top-0 left-0 right-0 h-1 bg-red-300 rounded-t-xl"></div>
                <p class="text-slate-500 text-xs uppercase tracking-wide mb-1">Rejected</p>
                <p class="text-3xl font-extrabold text-red-500"><?= (int) $stats['total_rejected'] ?></p>
            </div>
        </div>

        <!-- acceptance rate bar -->
        <?php
        $total_decided = (int)$stats['total_accepted'] + (int)$stats['total_rejected'];
        $accept_rate   = $total_decided > 0 ? round(($stats['total_accepted'] / $total_decided) * 100) : 0;
        ?>
        <div class="bg-white rounded-xl shadow-sm border border-orange-100 p-5 mb-5">
            <div class="flex justify-between items-center mb-2">
                <h3 class="font-bold text-slate-700 text-sm">Acceptance Rate</h3>
                <span class="text-sm font-bold text-green-600"><?= $accept_rate ?>%</span>
            </div>
            <div class="w-full bg-slate-100 rounded-full h-3">
                <div class="bg-green-500 h-3 rounded-full transition-all duration-500"
                     style="width:<?= $accept_rate ?>%"></div>
            </div>
            <p class="text-xs text-slate-400 mt-2">
                <?= (int)$stats['total_accepted'] ?> accepted &bull;
                <?= (int)$stats['total_rejected'] ?> rejected &bull;
                <?= max(0, (int)$stats['total_applications'] - $total_decided) ?> pending
            </p>
        </div>

        <!-- job seekers available -->
        <div class="bg-white rounded-xl shadow-sm border border-orange-100 p-5 mb-5 flex items-center gap-4">
            <div class="w-12 h-12 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center text-2xl flex-shrink-0">👷</div>
            <div>
                <p class="font-bold text-slate-800"><?= $total_seekers ?> Job Seekers Available</p>
                <p class="text-sm text-slate-500">Browse skilled workers in Zamboanga ready to be hired.</p>
            </div>
            <a href="?tab=workers" class="ml-auto bg-orange-500 hover:bg-orange-600 text-white text-sm font-semibold px-4 py-2 rounded-lg transition flex-shrink-0">
                Find Workers →
            </a>
        </div>

        <!-- barangay analytics (only shown if employer has a barangay set) -->
        <?php if ($employer_barangay): ?>
        <div class="bg-gradient-to-r from-orange-50 to-amber-50 border border-orange-200 rounded-xl p-5 mb-5">
            <div class="flex items-center gap-2 mb-4">
                <span class="text-xl">🎯</span>
                <h3 class="font-bold text-slate-800">Your Barangay: <?= htmlspecialchars($employer_barangay) ?></h3>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-4">
                <div class="bg-white rounded-lg p-4 text-center border border-orange-100">
                    <p class="text-2xl font-extrabold text-blue-600"><?= $local_seekers ?></p>
                    <p class="text-xs text-slate-500 mt-1">Job Seekers in<br><?= htmlspecialchars($employer_barangay) ?></p>
                </div>
                <div class="bg-white rounded-lg p-4 text-center border border-orange-100">
                    <p class="text-2xl font-extrabold text-orange-500"><?= $local_jobs_active ?></p>
                    <p class="text-xs text-slate-500 mt-1">Active Jobs in<br><?= htmlspecialchars($employer_barangay) ?></p>
                </div>
                <div class="bg-white rounded-lg p-4 text-center border border-orange-100 col-span-2 sm:col-span-1">
                    <p class="text-2xl font-extrabold text-green-600">
                        <?= $local_seekers > 0 ? round(($local_jobs_active / $local_seekers) * 100) . '%' : '—' ?>
                    </p>
                    <p class="text-xs text-slate-500 mt-1">Jobs-to-Seekers<br>Ratio</p>
                </div>
            </div>
            <div class="mt-4 flex gap-3">
                <a href="?tab=workers&brgy=mine"
                   class="bg-orange-500 hover:bg-orange-600 text-white text-sm font-semibold px-4 py-2 rounded-lg transition">
                    🎯 Find Local Workers →
                </a>
                <a href="?tab=myjobs"
                   class="bg-white hover:bg-orange-50 text-orange-700 border border-orange-300 text-sm font-semibold px-4 py-2 rounded-lg transition">
                    Post a Job Here
                </a>
            </div>
        </div>
        <?php else: ?>
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-5 flex items-start gap-3">
            <span class="text-xl">⚠️</span>
            <div>
                <p class="font-semibold text-amber-800">Set your barangay to unlock local matching!</p>
                <p class="text-sm text-amber-700 mt-1">Update your profile to see how many workers are available in your area.</p>
                <a href="?tab=profile" class="text-sm font-bold text-orange-600 hover:underline mt-1 inline-block">Update Profile →</a>
            </div>
        </div>
        <?php endif; ?>

        <!-- recent jobs preview -->
        <div class="bg-white rounded-xl shadow-sm border border-orange-100 p-5">
            <div class="flex justify-between items-center mb-4">
                <h3 class="font-bold text-slate-700">Recent Job Postings</h3>
                <a href="?tab=myjobs" class="text-orange-600 text-sm hover:underline">View All →</a>
            </div>
            <?php if (empty($my_jobs)): ?>
                <p class="text-slate-400 text-sm">No jobs posted yet. <a href="?tab=myjobs" class="text-orange-600 underline">Post your first job.</a></p>
            <?php else: ?>
                <ul class="divide-y divide-slate-100">
                    <?php foreach (array_slice($my_jobs, 0, 4) as $job): ?>
                    <li class="py-3 flex justify-between items-center gap-3">
                        <div class="min-w-0">
                            <p class="font-semibold text-slate-800 truncate"><?= htmlspecialchars($job['title']) ?></p>
                            <p class="text-xs text-slate-400">📍 <?= htmlspecialchars($job['location']) ?> &bull; <?= htmlspecialchars($job['category']) ?> &bull; 👥 <?= (int) $job['positions_needed'] ?> position<?= $job['positions_needed'] != 1 ? 's' : '' ?></p>
                        </div>
                        <div class="text-right flex-shrink-0">
                            <span class="text-green-600 font-bold text-sm">₱<?= number_format($job['pay_amount'], 2) ?></span>
                            <span class="ml-2 text-xs px-2 py-0.5 rounded-full <?= $job['status'] === 'active' ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-500' ?>">
                                <?= ucfirst($job['status']) ?>
                            </span>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             TAB: MY JOBS
        ══════════════════════════════════════════════════════════════════ -->
        <?php elseif ($tab === 'myjobs'): ?>

        <div class="flex justify-between items-center mb-5">
            <h2 class="text-xl font-bold text-slate-800">My Job Postings</h2>
            <button onclick="togglePostForm()"
                    class="bg-orange-500 hover:bg-orange-600 text-white text-sm font-semibold px-5 py-2 rounded-lg transition shadow-sm">
                + Post New Job
            </button>
        </div>

        <!-- ── Post / Edit Job Form ──────────────────────────────────────── -->
        <div id="job-form-panel" class="<?= $edit_job ? '' : 'hidden' ?> bg-white rounded-xl shadow-sm border border-orange-100 p-6 mb-5">
            <h3 class="text-lg font-bold mb-4 text-slate-800" id="form-title">
                <?= $edit_job ? 'Edit Job' : 'Post a New Job' ?>
            </h3>

            <form action="job_process.php" method="POST" id="job-form" novalidate class="space-y-4">
                <input type="hidden" name="action" id="form-action" value="<?= $edit_job ? 'edit' : 'post' ?>">
                <?php if ($edit_job): ?>
                <input type="hidden" name="job_id" value="<?= (int) $edit_job['id'] ?>">
                <?php else: ?>
                <input type="hidden" name="job_id" id="form-job-id" value="">
                <?php endif; ?>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">Job Title <span class="text-red-500">*</span></label>
                        <input type="text" name="title" id="field-title" required maxlength="160"
                               value="<?= $edit_job ? htmlspecialchars($edit_job['title']) : '' ?>"
                               placeholder="e.g. Kitchen Cabinet Installation"
                               class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-400">
                        <p class="text-red-500 text-xs mt-1 hidden" id="err-title">Job title is required.</p>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">Category <span class="text-red-500">*</span></label>
                        <select name="category_id" id="field-category" required
                                class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-400">
                            <option value="">— Select Category —</option>
                            <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>"
                                <?= ($edit_job && $edit_job['category_id'] == $cat['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cat['name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="text-red-500 text-xs mt-1 hidden" id="err-category">Please select a category.</p>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">Location</label>
                        <input type="text" name="location" id="field-location" maxlength="120"
                               value="<?= $edit_job ? htmlspecialchars($edit_job['location']) : 'Zamboanga City' ?>"
                               placeholder="e.g. Tetuan, Zamboanga City"
                               class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-400">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">
                            Barangay <span class="text-orange-600">🎯</span> <span class="text-red-500">*</span>
                        </label>
                        <?php
                        $barangay_list = ['Arena Blanco','Ayala','Baliwasan','Boalan','Bolong','Buenavista','Bunguiao','Busay','Cabaluay','Cabatangan','Cacao','Calabasa','Calarian','Camino Nuevo','Campo Islam','Canelar','Capisan','Cawit','Culianan','Curuan','Dita','Divisoria','Dulian','Guisao','Guiwan','La Paz','Labuan','Lamisahan','Landang Gua','Landang Laum','Lanzones','Lapakan','Latuan','Licomo','Limaong','Lumbangan','Lunzuran','Maasin','Malagutay','Mampang','Manalipa','Manicahan','Mariki','Mercedes','Muti','Pamucutan','Pangapuyan','Pasonanca','Patalon','Putik','Quiniput','Recodo','Rio Hondo','Salaan','San Jose Cawa-Cawa','San Jose Gusu','San Roque','Sangali','Santa Barbara','Santa Catalina','Santa Maria','Santo Niño','Sibulao','Sinubung','Sinunuc','Tagasilay','Taguiti','Talabaan','Talisayan','Talon-Talon','Taluksangay','Tetuan','Tictapul','Tigbalabag','Tigtabon','Tolosa','Tugbungan','Tulungatung','Tumaga','Tumalutab','Vitali','Zambowood','Zone I (Poblacion)','Zone II (Poblacion)','Zone III (Poblacion)','Zone IV (Poblacion)'];
                        $current_brgy = $edit_job['barangay'] ?? $employer_barangay;
                        ?>
                        <select name="barangay" id="field-barangay" required
                                class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-400">
                            <option value="">— Where will work be performed? —</option>
                            <?php foreach ($barangay_list as $b): ?>
                            <option value="<?= htmlspecialchars($b) ?>" <?= $current_brgy === $b ? 'selected' : '' ?>>
                                <?= htmlspecialchars($b) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="text-xs text-orange-600 mt-1">🎯 Workers in this barangay will see this job first.</p>
                        <p class="text-red-500 text-xs mt-1 hidden" id="err-barangay">Please select a barangay.</p>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">Pay Amount (₱) <span class="text-red-500">*</span></label>
                        <input type="number" name="pay_amount" id="field-pay" required min="0" step="0.01"
                               value="<?= $edit_job ? htmlspecialchars($edit_job['pay_amount']) : '' ?>"
                               placeholder="e.g. 1500"
                               class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-400">
                        <p class="text-red-500 text-xs mt-1 hidden" id="err-pay">Enter a valid pay amount.</p>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">Number of Positions <span class="text-red-500">*</span></label>
                        <input type="number" name="positions_needed" id="field-positions" required min="1" max="100"
                               value="<?= $edit_job ? htmlspecialchars($edit_job['positions_needed']) : '1' ?>"
                               placeholder="e.g. 2"
                               class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-400">
                        <p class="text-red-500 text-xs mt-1 hidden" id="err-positions">Enter a valid number of positions.</p>
                        <p class="text-xs text-slate-400 mt-1">How many job seekers do you want to hire?</p>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">
                            Expiry Date
                            <span class="text-slate-400 font-normal">(optional — when the job closes)</span>
                        </label>
                        <input type="date" name="expires_at" id="field-expires"
                               value="<?= $edit_job && !empty($edit_job['expires_at']) ? htmlspecialchars(substr($edit_job['expires_at'], 0, 10)) : '' ?>"
                               min="<?= date('Y-m-d') ?>"
                               class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-400">
                        <p class="text-xs text-slate-400 mt-1">Leave blank for no expiry.</p>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Job Description <span class="text-red-500">*</span></label>
                    <textarea name="description" id="field-desc" required rows="4"
                              placeholder="Describe the work needed, tools required, timeline, etc."
                              class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-400"><?= $edit_job ? htmlspecialchars($edit_job['description']) : '' ?></textarea>
                    <p class="text-red-500 text-xs mt-1 hidden" id="err-desc">Description is required.</p>
                </div>

                <div class="flex gap-3">
                    <button type="submit"
                            class="bg-orange-500 hover:bg-orange-600 text-white font-semibold px-6 py-2 rounded-lg transition">
                        <?= $edit_job ? 'Save Changes' : 'Post Job' ?>
                    </button>
                    <button type="button" onclick="cancelForm()"
                            class="bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold px-6 py-2 rounded-lg transition">
                        Cancel
                    </button>
                </div>
            </form>
        </div>

        <!-- ── Job List ──────────────────────────────────────────────────── -->
        <?php if (empty($my_jobs)): ?>
        <div class="bg-white rounded-xl shadow-sm border border-orange-100 p-8 text-center text-slate-400">
            <p class="text-lg mb-2">No jobs posted yet.</p>
            <p class="text-sm">Click <strong>+ Post New Job</strong> to get started.</p>
        </div>
        <?php else: ?>
        <div class="space-y-3">
            <?php foreach ($my_jobs as $job):
                $is_expired = !empty($job['expires_at']) && strtotime($job['expires_at']) < time();
                $expires_label = '';
                if (!empty($job['expires_at'])) {
                    $expires_label = $is_expired
                        ? '⚠️ Expired ' . date('M j, Y', strtotime($job['expires_at']))
                        : 'Expires ' . date('M j, Y', strtotime($job['expires_at']));
                }
            ?>
            <div class="bg-white rounded-xl shadow-sm border border-orange-100 overflow-hidden">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between p-4 gap-3">
                    <div class="flex-grow min-w-0">
                        <div class="flex items-center gap-2 mb-1 flex-wrap">
                            <span class="text-xs font-semibold bg-orange-100 text-orange-700 px-2 py-0.5 rounded">
                                <?= htmlspecialchars($job['category']) ?>
                            </span>
                            <span class="text-xs px-2 py-0.5 rounded-full font-semibold <?= $job['status'] === 'active' ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-500' ?>">
                                <?= ucfirst($job['status']) ?>
                            </span>
                            <?php if ($is_expired): ?>
                            <span class="text-xs px-2 py-0.5 rounded-full font-semibold bg-red-100 text-red-600">Expired</span>
                            <?php endif; ?>
                        </div>
                        <h3 class="font-bold text-slate-800"><?= htmlspecialchars($job['title']) ?></h3>
                        <p class="text-xs text-slate-500">
                            📍 <?= htmlspecialchars($job['location']) ?>
                            &bull; 👥 <?= (int) $job['positions_needed'] ?> position<?= $job['positions_needed'] != 1 ? 's' : '' ?>
                            &bull; <?= (int) $job['application_count'] ?> application(s)
                            &bull; Posted <?= date('M j, Y', strtotime($job['created_at'])) ?>
                            <?php if ($expires_label): ?>
                            &bull; <span class="<?= $is_expired ? 'text-red-500' : 'text-slate-400' ?>"><?= $expires_label ?></span>
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="flex items-center gap-2 flex-shrink-0 flex-wrap">
                        <span class="text-green-600 font-bold">₱<?= number_format($job['pay_amount'], 2) ?></span>
                        <a href="?tab=applicants&job=<?= (int) $job['id'] ?>"
                           class="bg-orange-100 hover:bg-orange-200 text-orange-700 text-xs font-semibold px-3 py-1.5 rounded-lg transition">
                            Applicants (<?= (int) $job['application_count'] ?>)
                        </a>
                        <a href="?tab=myjobs&edit=<?= (int) $job['id'] ?>"
                           class="bg-yellow-100 hover:bg-yellow-200 text-yellow-800 text-xs font-semibold px-3 py-1.5 rounded-lg transition">
                            Edit
                        </a>
                        <form action="job_process.php" method="POST"
                              onsubmit="return confirm('Remove this job posting?')">
                            <input type="hidden" name="action"  value="delete">
                            <input type="hidden" name="job_id"  value="<?= (int) $job['id'] ?>">
                            <button type="submit"
                                    class="bg-red-100 hover:bg-red-200 text-red-700 text-xs font-semibold px-3 py-1.5 rounded-lg transition">
                                Delete
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- ══════════════════════════════════════════════════════════════════
             TAB: APPLICANTS
        ══════════════════════════════════════════════════════════════════ -->
        <?php elseif ($tab === 'applicants'): ?>

        <?php if (!$applicants_job): ?>
        <div class="text-center py-16 text-gray-400">
            <p class="text-lg font-semibold">Job not found.</p>
            <a href="?tab=myjobs" class="text-blue-600 underline text-sm">← Back to My Jobs</a>
        </div>
        <?php else: ?>

        <!-- job summary header -->
        <div class="bg-white rounded-lg shadow border border-gray-100 p-5 mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <a href="?tab=myjobs" class="text-blue-600 text-sm hover:underline">← Back to My Jobs</a>
                <h2 class="text-2xl font-bold text-gray-800 mt-1"><?= htmlspecialchars($applicants_job['title']) ?></h2>
                <p class="text-sm text-gray-500">
                    <span class="text-xs font-semibold bg-blue-100 text-blue-700 px-2 py-0.5 rounded mr-1">
                        <?= htmlspecialchars($applicants_job['category']) ?>
                    </span>
                    📍 <?= htmlspecialchars($applicants_job['location']) ?>
                </p>
            </div>
            <span class="text-green-600 font-bold text-xl flex-shrink-0">
                ₱<?= number_format($applicants_job['pay_amount'], 2) ?>
            </span>
        </div>

        <?php if (empty($applicants)): ?>
        <div class="text-center py-16 text-slate-400">
            <p class="text-4xl mb-3">📭</p>
            <p class="text-lg font-semibold">No applications yet.</p>
            <p class="text-sm">Job Seekers who apply will appear here.</p>
        </div>
        <?php else: ?>
        <div class="space-y-4">
            <?php foreach ($applicants as $ap):
                $status_classes = [
                    'pending'  => 'bg-yellow-100 text-yellow-700',
                    'accepted' => 'bg-green-100 text-green-700',
                    'rejected' => 'bg-red-100 text-red-700',
                ];
                $sc    = $status_classes[$ap['app_status']] ?? 'bg-slate-100 text-slate-600';
                $stars = round($ap['avg_rating']);
                $star_html = str_repeat('⭐', $stars) . str_repeat('☆', 5 - $stars);
                $skills = array_filter(array_map('trim', explode(',', $ap['skills'] ?? '')));
            ?>
            <div class="bg-white rounded-xl shadow-sm border border-orange-100 p-4">
                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">

                    <!-- worker info -->
                    <div class="flex items-start gap-4 flex-grow">
                        <div class="w-12 h-12 rounded-full bg-blue-600 text-white flex items-center justify-center font-bold text-lg flex-shrink-0">
                            <?= strtoupper(substr($ap['full_name'], 0, 1)) ?>
                        </div>
                        <div class="flex-grow">
                            <div class="flex items-center gap-2 flex-wrap mb-1">
                                <p class="font-bold text-slate-800"><?= htmlspecialchars($ap['full_name']) ?></p>
                                <span class="text-xs font-semibold px-2 py-0.5 rounded-full <?= $sc ?>">
                                    <?= ucfirst($ap['app_status']) ?>
                                </span>
                            </div>
                            <p class="text-sm text-slate-500 mb-1">
                                📍 <?= htmlspecialchars($ap['worker_location']) ?> &bull;
                                Applied <?= date('M j, Y', strtotime($ap['applied_at'])) ?>
                            </p>
                            <div class="flex items-center gap-1 mb-2">
                                <span class="text-yellow-400 text-sm"><?= $star_html ?></span>
                                <span class="text-xs text-slate-500">
                                    <?= number_format($ap['avg_rating'], 1) ?> (<?= (int) $ap['total_ratings'] ?> reviews)
                                </span>
                            </div>
                            <?php if (!empty($skills)): ?>
                            <div class="flex flex-wrap gap-1 mb-2">
                                <?php foreach ($skills as $skill): ?>
                                <span class="text-xs bg-blue-50 text-blue-700 border border-blue-200 px-2 py-0.5 rounded-full">
                                    <?= htmlspecialchars($skill) ?>
                                </span>
                                <?php endforeach; ?>
                            </div>
                            <?php endif; ?>
                            
                            <!-- ✅ CONTACT REVEAL -->
                            <?php if ($ap['app_status'] === 'accepted'): ?>
                            <div class="bg-green-50 border border-green-200 rounded-lg p-3 mt-2">
                                <p class="font-bold text-green-800 text-xs mb-1.5">✅ Hired - Contact Info</p>
                                <div class="space-y-1">
                                    <p class="text-xs text-slate-700">
                                        <span class="font-semibold">📧 Email:</span><br>
                                        <a href="mailto:<?= htmlspecialchars($ap['worker_email']) ?>" 
                                           class="text-blue-600 hover:underline break-all">
                                            <?= htmlspecialchars($ap['worker_email']) ?>
                                        </a>
                                    </p>
                                    <?php if (!empty($ap['worker_phone'])): ?>
                                    <p class="text-xs text-slate-700">
                                        <span class="font-semibold">📞 Phone:</span><br>
                                        <a href="tel:<?= htmlspecialchars($ap['worker_phone']) ?>" 
                                           class="text-blue-600 hover:underline">
                                            <?= htmlspecialchars($ap['worker_phone']) ?>
                                        </a>
                                    </p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php elseif ($ap['app_status'] === 'pending'): ?>
                            <p class="text-xs text-slate-400 italic mt-2">
                                🔒 Accept this applicant to reveal contact details.
                            </p>
                            <?php elseif ($ap['app_status'] === 'rejected'): ?>
                            <p class="text-xs text-slate-400 italic mt-2">
                                🔒 Contact details are hidden because this applicant was not hired.
                            </p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- action buttons -->
                    <div class="flex flex-col gap-2 flex-shrink-0 min-w-[140px]">

                        <?php if ($ap['app_status'] === 'pending'): ?>
                        <form action="application_process.php" method="POST"
                              onsubmit="return confirm('Hire this worker and close the job?')">
                            <input type="hidden" name="action"         value="hire">
                            <input type="hidden" name="application_id" value="<?= (int) $ap['application_id'] ?>">
                            <button type="submit"
                                    class="w-full bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold px-4 py-2 rounded-lg transition">
                                🎯 Hire This Worker
                            </button>
                        </form>
                        <form action="application_process.php" method="POST"
                              onsubmit="return confirm('Reject this application?')">
                            <input type="hidden" name="action"         value="reject">
                            <input type="hidden" name="application_id" value="<?= (int) $ap['application_id'] ?>">
                            <button type="submit"
                                    class="w-full bg-red-100 hover:bg-red-200 text-red-700 text-sm font-semibold px-4 py-2 rounded-lg transition">
                                ✕ Reject
                            </button>
                        </form>

                        <?php elseif ($ap['app_status'] === 'accepted'): ?>

                        <?php if ($ap['already_rated']): ?>
                        <span class="text-xs text-center text-green-600 font-semibold bg-green-50 border border-green-200 px-3 py-2 rounded-lg">
                            ⭐ Rated
                        </span>
                        <?php else: ?>
                        <button onclick="toggleRateForm(<?= (int) $ap['worker_id'] ?>)"
                                class="w-full bg-yellow-400 hover:bg-yellow-500 text-yellow-900 text-sm font-semibold px-4 py-2 rounded-lg transition">
                            ⭐ Rate Worker
                        </button>
                        <?php endif; ?>

                        <?php else: ?>
                        <span class="text-xs text-center text-slate-400 italic">No actions available</span>
                        <?php endif; ?>

                    </div>
                </div>

                <!-- ── Inline Rating Form ──────────────────────────────────── -->
                <?php if ($ap['app_status'] === 'accepted' && !$ap['already_rated']): ?>
                <div id="rate-form-<?= (int) $ap['worker_id'] ?>" class="hidden mt-4 border-t border-slate-100 pt-4">
                    <form action="rating_process.php" method="POST" class="space-y-3"
                          onsubmit="return validateRating(<?= (int) $ap['worker_id'] ?>)">
                        <input type="hidden" name="worker_id" value="<?= (int) $ap['worker_id'] ?>">
                        <input type="hidden" name="job_id"    value="<?= (int) $view_job_id ?>">

                        <div>
                            <p class="text-sm font-semibold text-slate-700 mb-2">
                                Rate <?= htmlspecialchars($ap['full_name']) ?>
                            </p>
                            <div class="flex gap-2" id="stars-<?= (int) $ap['worker_id'] ?>">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                <label class="cursor-pointer">
                                    <input type="radio" name="stars" value="<?= $i ?>"
                                           class="sr-only"
                                           onchange="highlightStars(<?= (int) $ap['worker_id'] ?>, <?= $i ?>)">
                                    <span class="star-btn text-3xl text-slate-200 hover:text-yellow-400 transition select-none"
                                          data-value="<?= $i ?>"
                                          onclick="highlightStars(<?= (int) $ap['worker_id'] ?>, <?= $i ?>)">★</span>
                                </label>
                                <?php endfor; ?>
                            </div>
                            <p class="text-red-500 text-xs mt-1 hidden" id="err-stars-<?= (int) $ap['worker_id'] ?>">
                                Please select a star rating.
                            </p>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">
                                Review <span class="text-slate-400 font-normal">(optional)</span>
                            </label>
                            <textarea name="review" rows="2" maxlength="500"
                                      placeholder="How was the worker's performance?"
                                      class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-orange-400 text-slate-800"></textarea>
                        </div>

                        <div class="flex gap-2">
                            <button type="submit"
                                    class="bg-orange-500 hover:bg-orange-600 text-white text-sm font-semibold px-5 py-2 rounded-lg transition">
                                Submit Rating
                            </button>
                            <button type="button"
                                    onclick="toggleRateForm(<?= (int) $ap['worker_id'] ?>)"
                                    class="bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-semibold px-4 py-2 rounded-lg transition">
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>

            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; // empty applicants ?>
        <?php endif; // applicants_job check ?>

        <!-- ══════════════════════════════════════════════════════════════════
             TAB: FIND JOB SEEKERS
        ══════════════════════════════════════════════════════════════════ -->
        <?php elseif ($tab === 'workers'): ?>

        <div class="mb-5">
            <h2 class="text-xl font-bold text-slate-800">Find Job Seekers</h2>
            <p class="text-sm text-slate-500 mt-1">Browse skilled workers in Zamboanga. Click any card to view their full profile.</p>
        </div>

        <!-- barangay filter -->
        <?php if ($employer_barangay): ?>
        <div class="flex flex-wrap gap-2 mb-4">
            <a href="?tab=workers<?= $search_skill ? '&skill='.urlencode($search_skill) : '' ?>"
               class="text-xs font-semibold px-3 py-1.5 rounded-full border transition flex items-center gap-1
                      <?= $search_barangay === '' ? 'bg-orange-500 text-white border-orange-500' : 'bg-white text-slate-600 border-slate-200 hover:border-orange-400' ?>">
                🌐 All Barangays
            </a>
            <a href="?tab=workers&brgy=mine<?= $search_skill ? '&skill='.urlencode($search_skill) : '' ?>"
               class="text-xs font-semibold px-3 py-1.5 rounded-full border transition flex items-center gap-1
                      <?= $search_barangay === 'mine' ? 'bg-orange-500 text-white border-orange-500' : 'bg-white text-slate-600 border-slate-200 hover:border-orange-400' ?>">
                🎯 My Barangay (<?= htmlspecialchars($employer_barangay) ?>)
                <?php if ($local_seekers > 0): ?>
                <span class="<?= $search_barangay === 'mine' ? 'bg-white text-orange-700' : 'bg-orange-500 text-white' ?> text-xs font-bold px-1.5 py-0.5 rounded-full ml-1">
                    <?= $local_seekers ?>
                </span>
                <?php endif; ?>
            </a>
        </div>
        <?php endif; ?>

        <!-- search bar -->
        <form method="GET" class="flex gap-2 mb-6">
            <input type="hidden" name="tab" value="workers">
            <?php if ($search_barangay): ?>
            <input type="hidden" name="brgy" value="<?= htmlspecialchars($search_barangay) ?>">
            <?php endif; ?>
            <div class="relative flex-grow">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm">🔍</span>
                <input type="text" name="skill" value="<?= htmlspecialchars($search_skill) ?>"
                       placeholder="Search by skill — e.g. Plumbing, Carpentry"
                       class="w-full pl-9 pr-4 py-2.5 border border-slate-200 rounded-xl bg-white shadow-sm text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-orange-400 focus:border-transparent">
            </div>
            <button type="submit"
                    class="bg-orange-500 hover:bg-orange-600 text-white font-semibold px-5 py-2.5 rounded-xl text-sm transition shadow-sm">
                Search
            </button>
            <?php if ($search_skill || $search_barangay): ?>
            <a href="?tab=workers"
               class="bg-white hover:bg-slate-50 text-slate-600 font-semibold px-4 py-2.5 rounded-xl text-sm border border-slate-200 transition shadow-sm">
                Clear
            </a>
            <?php endif; ?>
        </form>

        <?php if (empty($workers)): ?>
        <div class="text-center py-20 text-slate-400">
            <p class="text-5xl mb-4">👷</p>
            <p class="text-lg font-semibold text-slate-500">No job seekers found<?= $search_skill ? ' for "' . htmlspecialchars($search_skill) . '"' : '' ?><?= $search_barangay === 'mine' ? ' in ' . htmlspecialchars($employer_barangay) : '' ?>.</p>
            <p class="text-sm mt-1">Try a different skill or <a href="?tab=workers" class="text-orange-600 underline">clear filters</a>.</p>
        </div>
        <?php else: ?>

        <?php if ($search_skill || $search_barangay === 'mine'): ?>
        <p class="text-sm text-slate-500 mb-4">
            Showing <strong class="text-slate-700"><?= count($workers) ?></strong> job seeker<?= count($workers) != 1 ? 's' : '' ?>
            <?= $search_skill ? ' matching "<strong class="text-orange-600">' . htmlspecialchars($search_skill) . '</strong>"' : '' ?>
            <?= $search_barangay === 'mine' ? ' in <strong class="text-orange-600">' . htmlspecialchars($employer_barangay) . '</strong>' : '' ?>
        </p>
        <?php endif; ?>

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
            <?php foreach ($workers as $w):
                $filled  = round($w['avg_rating']);
                $skills  = array_values(array_filter(array_map('trim', explode(',', $w['skills'] ?? ''))));
                $reviews = $worker_reviews[$w['id']] ?? [];
                $initials = strtoupper(substr($w['full_name'], 0, 1));
                $is_local = ($employer_barangay !== '' && ($w['barangay'] ?? '') === $employer_barangay);

                $gradients = [
                    'from-blue-500 to-blue-700',
                    'from-indigo-500 to-indigo-700',
                    'from-violet-500 to-violet-700',
                    'from-sky-500 to-sky-700',
                    'from-teal-500 to-teal-700',
                ];
                $grad = $gradients[$w['id'] % count($gradients)];

                $modal_data = htmlspecialchars(json_encode([
                    'id'            => $w['id'],
                    'full_name'     => $w['full_name'],
                    'location'      => $w['location'],
                    'barangay'      => $w['barangay'] ?? '',
                    'skills'        => $w['skills'] ?? '',
                    'about_me'      => $w['about_me'] ?? '',
                    'avg_rating'    => $w['avg_rating'],
                    'total_ratings' => $w['total_ratings'],
                    'reviews'       => $reviews,
                    'grad'          => $grad,
                ]), ENT_QUOTES, 'UTF-8');
            ?>
            <div onclick="openWorkerModal(this)"
                 data-worker="<?= $modal_data ?>"
                 class="group bg-white rounded-2xl border <?= $is_local ? 'border-orange-300 ring-1 ring-orange-200' : 'border-orange-100' ?> shadow-sm hover:shadow-lg hover:-translate-y-1 transition-all duration-200 cursor-pointer overflow-hidden flex flex-col">

                <div class="h-1.5 bg-gradient-to-r <?= $is_local ? 'from-orange-500 to-amber-400' : 'from-orange-400 to-orange-600' ?>"></div>

                <div class="p-5 flex flex-col gap-4 flex-grow">
                    <div class="flex items-center gap-3">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-br <?= $grad ?> text-white flex items-center justify-center font-bold text-lg flex-shrink-0 shadow-md">
                            <?= $initials ?>
                        </div>
                        <div class="min-w-0 flex-grow">
                            <div class="flex items-center gap-2 flex-wrap">
                                <p class="font-bold text-slate-900 truncate"><?= htmlspecialchars($w['full_name']) ?></p>
                                <?php if ($is_local): ?>
                                <span class="text-xs font-bold bg-orange-100 text-orange-700 px-2 py-0.5 rounded-full flex-shrink-0">🎯 Local</span>
                                <?php endif; ?>
                            </div>
                            <p class="text-xs text-slate-500 truncate">📍 <?= htmlspecialchars($w['location']) ?></p>
                            <?php if (!empty($w['barangay'])): ?>
                            <p class="text-xs <?= $is_local ? 'text-orange-600 font-semibold' : 'text-slate-400' ?>">
                                <?= htmlspecialchars($w['barangay']) ?>
                            </p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <div class="flex">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                            <span class="text-base <?= $i <= $filled ? 'text-amber-400' : 'text-slate-200' ?>">★</span>
                            <?php endfor; ?>
                        </div>
                        <span class="text-sm font-semibold text-slate-700"><?= number_format($w['avg_rating'], 1) ?></span>
                        <span class="text-xs text-slate-400">(<?= (int) $w['total_ratings'] ?> review<?= $w['total_ratings'] != 1 ? 's' : '' ?>)</span>
                    </div>

                    <?php if (!empty($skills)): ?>
                    <div class="flex flex-wrap gap-1.5">
                        <?php foreach (array_slice($skills, 0, 3) as $skill): ?>
                        <span class="inline-block text-xs font-medium bg-blue-50 text-blue-700 border border-blue-100 px-2.5 py-1 rounded-full">
                            <?= htmlspecialchars($skill) ?>
                        </span>
                        <?php endforeach; ?>
                        <?php if (count($skills) > 3): ?>
                        <span class="inline-block text-xs font-medium bg-slate-100 text-slate-500 px-2.5 py-1 rounded-full">
                            +<?= count($skills) - 3 ?> more
                        </span>
                        <?php endif; ?>
                    </div>
                    <?php else: ?>
                    <p class="text-xs text-slate-400 italic">No skills listed</p>
                    <?php endif; ?>
                </div>

                <div class="px-5 py-3 bg-slate-50 border-t border-slate-100 flex items-center justify-between">
                    <span class="text-xs text-slate-400">
                        <?= !empty($reviews) ? count($reviews) . ' review' . (count($reviews) != 1 ? 's' : '') : 'No reviews yet' ?>
                    </span>
                    <span class="text-xs font-semibold text-orange-600 group-hover:text-orange-700 flex items-center gap-1">
                        View profile <span class="group-hover:translate-x-0.5 transition-transform inline-block">→</span>
                    </span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- ── Worker Profile Modal ──────────────────────────────────────── -->
        <div id="worker-modal"
             class="fixed inset-0 z-50 flex items-center justify-center p-4 opacity-0 pointer-events-none transition-opacity duration-200"
             style="background: rgba(15,23,42,0.6); backdrop-filter: blur(4px);"
             onclick="closeWorkerModal(event)">
            <div id="modal-box"
                 class="bg-white rounded-2xl w-full max-w-lg max-h-[88vh] overflow-y-auto shadow-2xl relative"
                 style="transform: translateY(16px) scale(0.97); transition: transform 0.2s ease;">
                <button onclick="closeWorkerModalBtn()"
                        class="absolute top-4 right-4 w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center text-sm transition z-10">
                    ✕
                </button>
                <div id="modal-header" class="p-6 pb-0"></div>
                <div id="modal-body"   class="p-6 pt-4"></div>
            </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             TAB: MY PROFILE
        ══════════════════════════════════════════════════════════════════ -->
        <?php elseif ($tab === 'profile'): ?>

        <h2 class="text-xl font-bold text-slate-800 mb-5">My Company Profile</h2>

        <?php
        $profile_error   = '';
        $profile_success = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
            $new_location = trim($_POST['location'] ?? '');
            $new_barangay = trim($_POST['barangay']  ?? '');
            $upd = $db->prepare('UPDATE employers SET location = ?, barangay = ? WHERE id = ?');
            $upd->bind_param('ssi', $new_location, $new_barangay, $employer_id);
            if ($upd->execute()) {
                $emp_profile['location'] = $new_location;
                $emp_profile['barangay'] = $new_barangay;
                $employer_barangay       = $new_barangay;
                $profile_success = 'Profile updated!';
            } else {
                $profile_error = 'Update failed. Please try again.';
            }
            $upd->close();
        }
        ?>

        <?php if ($profile_success): ?>
        <div class="bg-green-100 text-green-700 text-sm px-4 py-2 rounded-lg mb-4"><?= htmlspecialchars($profile_success) ?></div>
        <?php endif; ?>
        <?php if ($profile_error): ?>
        <div class="bg-red-100 text-red-700 text-sm px-4 py-2 rounded-lg mb-4"><?= htmlspecialchars($profile_error) ?></div>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
            <!-- profile card -->
            <div class="bg-white rounded-xl shadow-sm border border-orange-100 p-6 text-center flex flex-col items-center gap-3">
                <div class="w-20 h-20 rounded-full bg-gradient-to-br from-orange-500 to-orange-700 text-white flex items-center justify-center text-3xl font-bold shadow-md">
                    <?= strtoupper(substr($emp_profile['company_name'] ?? 'E', 0, 1)) ?>
                </div>
                <div>
                    <p class="font-bold text-slate-800 text-lg"><?= htmlspecialchars($emp_profile['company_name'] ?? '') ?></p>
                    <p class="text-xs font-semibold text-orange-600 uppercase tracking-wide">Employer</p>
                    <p class="text-sm text-slate-500 mt-1">📍 <?= htmlspecialchars($emp_profile['location'] ?? '') ?></p>
                    <?php if (!empty($emp_profile['barangay'])): ?>
                    <p class="text-sm text-orange-600 font-semibold">🎯 <?= htmlspecialchars($emp_profile['barangay']) ?></p>
                    <?php endif; ?>
                    <p class="text-sm text-slate-400"><?= htmlspecialchars($emp_profile['email'] ?? '') ?></p>
                </div>
                <div class="w-full pt-3 border-t border-slate-100 space-y-1 text-xs text-slate-500">
                    <div class="flex justify-between">
                        <span>Active Jobs</span>
                        <span class="font-bold text-orange-600"><?= (int) $stats['active_jobs'] ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span>Total Applications</span>
                        <span class="font-bold text-slate-700"><?= (int) $stats['total_applications'] ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span>Accepted</span>
                        <span class="font-bold text-green-600"><?= (int) $stats['total_accepted'] ?></span>
                    </div>
                </div>
                <p class="text-xs text-slate-400">Member since <?= date('F Y', strtotime($emp_profile['created_at'] ?? 'now')) ?></p>
            </div>

            <!-- edit form -->
            <div class="md:col-span-2 bg-white rounded-xl shadow-sm border border-orange-100 p-6">
                <h3 class="font-bold text-slate-800 mb-4">Edit Profile</h3>
                <form method="POST" action="?tab=profile" class="space-y-4" novalidate>
                    <input type="hidden" name="update_profile" value="1">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">Company Name</label>
                        <input type="text" value="<?= htmlspecialchars($emp_profile['company_name'] ?? '') ?>" disabled
                               class="w-full px-4 py-2 border border-slate-200 rounded-lg bg-slate-50 text-slate-500 cursor-not-allowed">
                        <p class="text-xs text-slate-400 mt-1">Company name cannot be changed. Contact support if needed.</p>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">Location</label>
                        <input type="text" name="location" maxlength="120"
                               value="<?= htmlspecialchars($emp_profile['location'] ?? '') ?>"
                               placeholder="e.g. Zamboanga City"
                               class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-400 text-slate-800">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">
                            Barangay <span class="text-orange-600">🎯</span>
                        </label>
                        <?php
                        $brgy_list = ['Arena Blanco','Ayala','Baliwasan','Boalan','Bolong','Buenavista','Bunguiao','Busay','Cabaluay','Cabatangan','Cacao','Calabasa','Calarian','Camino Nuevo','Campo Islam','Canelar','Capisan','Cawit','Culianan','Curuan','Dita','Divisoria','Dulian','Guisao','Guiwan','La Paz','Labuan','Lamisahan','Landang Gua','Landang Laum','Lanzones','Lapakan','Latuan','Licomo','Limaong','Lumbangan','Lunzuran','Maasin','Malagutay','Mampang','Manalipa','Manicahan','Mariki','Mercedes','Muti','Pamucutan','Pangapuyan','Pasonanca','Patalon','Putik','Quiniput','Recodo','Rio Hondo','Salaan','San Jose Cawa-Cawa','San Jose Gusu','San Roque','Sangali','Santa Barbara','Santa Catalina','Santa Maria','Santo Niño','Sibulao','Sinubung','Sinunuc','Tagasilay','Taguiti','Talabaan','Talisayan','Talon-Talon','Taluksangay','Tetuan','Tictapul','Tigbalabag','Tigtabon','Tolosa','Tugbungan','Tulungatung','Tumaga','Tumalutab','Vitali','Zambowood','Zone I (Poblacion)','Zone II (Poblacion)','Zone III (Poblacion)','Zone IV (Poblacion)'];
                        ?>
                        <select name="barangay"
                                class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-400 text-slate-800">
                            <option value="">— Select Barangay —</option>
                            <?php foreach ($brgy_list as $b): ?>
                            <option value="<?= htmlspecialchars($b) ?>" <?= ($emp_profile['barangay'] ?? '') === $b ? 'selected' : '' ?>>
                                <?= htmlspecialchars($b) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="text-xs text-orange-600 mt-1">Used to show you local workers and analytics for your area.</p>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">Email</label>
                        <input type="text" value="<?= htmlspecialchars($emp_profile['email'] ?? '') ?>" disabled
                               class="w-full px-4 py-2 border border-slate-200 rounded-lg bg-slate-50 text-slate-500 cursor-not-allowed">
                    </div>
                    <button type="submit"
                            class="bg-orange-500 hover:bg-orange-600 text-white font-semibold px-6 py-2 rounded-lg transition">
                        Save Profile
                    </button>
                </form>
            </div>
        </div>

        <?php endif; // end tab switch ?>

    </main>
</div>

<!-- ── JavaScript ─────────────────────────────────────────────────────────── -->
<script>
function togglePostForm() {
    const panel = document.getElementById('job-form-panel');
    const title = document.getElementById('form-title');
    const action = document.getElementById('form-action');
    action.value = 'post';
    title.textContent = 'Post a New Job';
    const jobId = document.getElementById('form-job-id');
    if (jobId) jobId.value = '';
    document.getElementById('job-form').reset();
    clearErrors();
    panel.classList.toggle('hidden');
    if (!panel.classList.contains('hidden')) {
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

function cancelForm() {
    document.getElementById('job-form-panel').classList.add('hidden');
    clearErrors();
}

function clearErrors() {
    ['title', 'category', 'pay', 'positions', 'desc'].forEach(id => {
        const el = document.getElementById('err-' + id);
        if (el) el.classList.add('hidden');
    });
}

document.getElementById('job-form')?.addEventListener('submit', function (e) {
    let valid = true;
    clearErrors();
    const title = document.getElementById('field-title');
    if (!title.value.trim()) { document.getElementById('err-title').classList.remove('hidden'); valid = false; }
    const category = document.getElementById('field-category');
    if (!category.value) { document.getElementById('err-category').classList.remove('hidden'); valid = false; }
    const pay = document.getElementById('field-pay');
    if (!pay.value || parseFloat(pay.value) < 0) { document.getElementById('err-pay').classList.remove('hidden'); valid = false; }
    const positions = document.getElementById('field-positions');
    if (!positions.value || parseInt(positions.value) < 1) { document.getElementById('err-positions').classList.remove('hidden'); valid = false; }
    const desc = document.getElementById('field-desc');
    if (!desc.value.trim()) { document.getElementById('err-desc').classList.remove('hidden'); valid = false; }
    const barangay = document.getElementById('field-barangay');
    if (barangay && !barangay.value) { document.getElementById('err-barangay').classList.remove('hidden'); valid = false; }
    if (!valid) { e.preventDefault(); document.getElementById('job-form-panel').scrollIntoView({ behavior: 'smooth' }); }
});

setTimeout(() => {
    ['flash-success', 'flash-error'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.remove();
    });
}, 4000);

function toggleRateForm(workerId) {
    const form = document.getElementById('rate-form-' + workerId);
    if (form) form.classList.toggle('hidden');
}

function highlightStars(workerId, value) {
    const container = document.getElementById('stars-' + workerId);
    if (!container) return;
    container.querySelectorAll('.star-btn').forEach(btn => {
        btn.style.color = parseInt(btn.dataset.value) <= value ? '#FBBF24' : '#E2E8F0';
    });
    const radio = container.querySelector('input[value="' + value + '"]');
    if (radio) radio.checked = true;
    const err = document.getElementById('err-stars-' + workerId);
    if (err) err.classList.add('hidden');
}

function validateRating(workerId) {
    const container = document.getElementById('stars-' + workerId);
    if (!container) return true;
    const checked = container.querySelector('input[type="radio"]:checked');
    if (!checked) {
        const err = document.getElementById('err-stars-' + workerId);
        if (err) err.classList.remove('hidden');
        return false;
    }
    return true;
}

// ── Worker profile modal ──────────────────────────────────────────────────────
function openWorkerModal(el) {
    const data = JSON.parse(el.dataset.worker);
    const modal = document.getElementById('worker-modal');
    const box   = document.getElementById('modal-box');

    const filled = Math.round(data.avg_rating);
    let starsHtml = '';
    for (let i = 1; i <= 5; i++) {
        starsHtml += `<span style="color:${i <= filled ? '#f59e0b' : '#e5e7eb'};font-size:1.1rem">★</span>`;
    }

    const gradMap = {
        'from-blue-500 to-blue-700':    ['#3b82f6','#1d4ed8'],
        'from-indigo-500 to-indigo-700':['#6366f1','#4338ca'],
        'from-violet-500 to-violet-700':['#8b5cf6','#6d28d9'],
        'from-sky-500 to-sky-700':      ['#0ea5e9','#0369a1'],
        'from-teal-500 to-teal-700':    ['#14b8a6','#0f766e'],
    };
    const [c1, c2] = gradMap[data.grad] || ['#3b82f6','#1d4ed8'];

    const skills = data.skills
        ? data.skills.split(',').map(s => s.trim()).filter(Boolean)
            .map(s => `<span style="display:inline-block;padding:4px 12px;background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe;border-radius:999px;font-size:0.75rem;font-weight:600">${escHtml(s)}</span>`)
            .join('')
        : '<span style="color:#9ca3af;font-size:0.875rem">No skills listed</span>';

    const about = data.about_me
        ? `<p style="font-size:0.875rem;color:#475569;line-height:1.6">${escHtml(data.about_me)}</p>`
        : '<p style="color:#9ca3af;font-size:0.875rem">No bio provided.</p>';

    let reviewsHtml = '';
    if (data.reviews && data.reviews.length > 0) {
        reviewsHtml = data.reviews.map(r => {
            let rStars = '';
            for (let i = 1; i <= 5; i++) {
                rStars += `<span style="color:${i <= r.stars ? '#f59e0b' : '#e5e7eb'}">★</span>`;
            }
            const d = new Date(r.created_at).toLocaleDateString('en-PH', {year:'numeric',month:'short',day:'numeric'});
            const reviewText = r.review
                ? `<p style="font-size:0.85rem;color:#475569;font-style:italic;margin-top:6px;line-height:1.5">"${escHtml(r.review)}"</p>`
                : '';
            return `
            <div style="background:#f8fafc;border:1px solid #e8edf3;border-radius:10px;padding:14px 16px">
                <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:4px">
                    <span style="font-size:1rem">${rStars}</span>
                    <span style="font-size:0.75rem;color:#94a3b8">${escHtml(r.company_name)} &bull; ${d}</span>
                </div>
                ${reviewText}
            </div>`;
        }).join('');
    } else {
        reviewsHtml = '<p style="color:#9ca3af;font-size:0.875rem;text-align:center;padding:16px 0">No reviews yet.</p>';
    }

    document.getElementById('modal-header').innerHTML = `
        <div style="display:flex;align-items:flex-start;gap:16px">
            <div style="width:64px;height:64px;border-radius:50%;background:linear-gradient(135deg,${c1},${c2});
                        color:#fff;display:flex;align-items:center;justify-content:center;
                        font-weight:800;font-size:1.6rem;flex-shrink:0;box-shadow:0 4px 14px rgba(37,99,235,0.3)">
                ${escHtml(data.full_name.charAt(0).toUpperCase())}
            </div>
            <div style="flex-grow:1;min-width:0">
                <h3 style="font-size:1.25rem;font-weight:800;color:#0f172a;margin-bottom:2px">${escHtml(data.full_name)}</h3>
                <p style="font-size:0.85rem;color:#64748b">📍 ${escHtml(data.location)}</p>
                <div style="display:flex;align-items:center;gap:6px;margin-top:6px">
                    <span>${starsHtml}</span>
                    <span style="font-size:0.85rem;font-weight:700;color:#374151">${parseFloat(data.avg_rating).toFixed(1)}</span>
                    <span style="font-size:0.8rem;color:#94a3b8">&bull; ${data.total_ratings} review${data.total_ratings != 1 ? 's' : ''}</span>
                </div>
            </div>
        </div>`;

    document.getElementById('modal-body').innerHTML = `
        <hr style="border:none;border-top:1px solid #f1f5f9;margin:16px 0">
        <div style="margin-bottom:20px">
            <p style="font-size:0.7rem;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:0.08em;margin-bottom:8px">Skills</p>
            <div style="display:flex;flex-wrap:wrap;gap:6px">${skills}</div>
        </div>
        <div style="margin-bottom:20px">
            <p style="font-size:0.7rem;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:0.08em;margin-bottom:8px">About</p>
            ${about}
        </div>
        <div>
            <p style="font-size:0.7rem;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:0.08em;margin-bottom:10px">
                Reviews (${data.total_ratings})
            </p>
            <div style="display:flex;flex-direction:column;gap:10px">${reviewsHtml}</div>
        </div>`;

    modal.style.opacity = '1';
    modal.style.pointerEvents = 'all';
    box.style.transform = 'translateY(0) scale(1)';
    document.body.style.overflow = 'hidden';
}

function closeWorkerModal(e) {
    if (e.target === document.getElementById('worker-modal')) _closeModal();
}
function closeWorkerModalBtn() { _closeModal(); }
function _closeModal() {
    const modal = document.getElementById('worker-modal');
    const box   = document.getElementById('modal-box');
    if (!modal) return;
    modal.style.opacity = '0';
    modal.style.pointerEvents = 'none';
    box.style.transform = 'translateY(16px) scale(0.97)';
    document.body.style.overflow = '';
}

function escHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

document.addEventListener('keydown', e => { if (e.key === 'Escape') _closeModal(); });
</script>

<?php include 'includes/footer.php'; ?>
