<?php
/**
 * WORKA PH — Job Seeker Dashboard
 * Tabs: Job Feed | My Applications | My Profile
 */

session_start();
require_once 'includes/db.php';

// ── auth guard ────────────────────────────────────────────────────────────────
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'worker') {
    header('Location: login.php?role=worker');
    exit;
}

$worker_id   = (int) $_SESSION['user_id'];
$worker_name = htmlspecialchars($_SESSION['user_name'] ?? 'Job Seeker');
$db          = get_db();
$tab         = $_GET['tab'] ?? 'feed';

// ── flash messages ────────────────────────────────────────────────────────────
$flash_success = $_SESSION['flash_success'] ?? '';
$flash_error   = $_SESSION['flash_error']   ?? '';
$flash_info    = $_SESSION['flash_info']    ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error'], $_SESSION['flash_info']);

// ── fetch worker profile (needed first for barangay-aware job query) ──────────
$stmt = $db->prepare(
    'SELECT full_name, email, phone, location, barangay, skills, about_me, avg_rating, total_ratings, created_at
     FROM job_seekers WHERE id = ? LIMIT 1'
);
$stmt->bind_param('i', $worker_id);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();
$stmt->close();

$worker_barangay = $profile['barangay'] ?? '';

// ── fetch categories for filter bar ──────────────────────────────────────────
$categories = $db->query('SELECT id, name FROM job_categories ORDER BY name')->fetch_all(MYSQLI_ASSOC);

// ── fetch active jobs with barangay-first ordering ────────────────────────────
$filter_cat      = (int) ($_GET['cat'] ?? 0);
$filter_barangay = trim($_GET['brgy'] ?? '');  // '' = all, 'mine' = same barangay only

// Build WHERE clause dynamically
$where_parts = ['j.status = "active"', 'j.id NOT IN (SELECT job_id FROM applications WHERE worker_id = ?)'];
$bind_types  = 'i';
$bind_vals   = [$worker_id];

if ($filter_cat > 0) {
    $where_parts[] = 'j.category_id = ?';
    $bind_types   .= 'i';
    $bind_vals[]   = $filter_cat;
}

if ($filter_barangay === 'mine' && $worker_barangay !== '') {
    $where_parts[] = 'j.barangay = ?';
    $bind_types   .= 's';
    $bind_vals[]   = $worker_barangay;
}

$where_sql = implode(' AND ', $where_parts);

// Barangay-first: same-barangay jobs float to top, then newest
if ($worker_barangay !== '' && $filter_barangay !== 'mine') {
    $order_sql   = 'ORDER BY (j.barangay = ?) DESC, j.created_at DESC';
    $full_types  = 's' . $bind_types;
    $full_vals   = array_merge([$worker_barangay], $bind_vals);
} else {
    $order_sql  = 'ORDER BY j.created_at DESC';
    $full_types = $bind_types;
    $full_vals  = $bind_vals;
}


$sql = "SELECT j.id, j.title, j.description, j.location, j.barangay, j.pay_amount,
               j.created_at, j.expires_at,
               c.name AS category,
               e.company_name,
               COALESCE(e_avg.avg_rating, 0) AS employer_rating
        FROM jobs j
        JOIN job_categories c ON c.id = j.category_id
        JOIN employers e ON e.id = j.employer_id
        LEFT JOIN (
            SELECT r.employer_id, AVG(r.stars) AS avg_rating
            FROM ratings r GROUP BY r.employer_id
        ) e_avg ON e_avg.employer_id = j.employer_id
        WHERE $where_sql
        $order_sql
        LIMIT 40";

$stmt = $db->prepare($sql);
if ($stmt === false) {
    error_log("SQL prepare error: " . $db->error);
    $jobs = [];
} else {
    $stmt->bind_param($full_types, ...$full_vals);
    if (!$stmt->execute()) {
        error_log("SQL execute error: " . $stmt->error);
        $jobs = [];
    } else {
        $jobs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
    $stmt->close();
}

// Count same-barangay jobs for the badge
$local_job_count = 0;
if ($worker_barangay !== '') {
    foreach ($jobs as $j) {
        if ($j['barangay'] === $worker_barangay) $local_job_count++;
    }
}

// ── fetch this worker's applications ─────────────────────────────────────────
$stmt = $db->prepare(
    'SELECT a.id, a.status, a.applied_at,
            j.title, j.location, j.pay_amount, j.status AS job_status,
            c.name AS category, e.company_name,
            CASE WHEN a.status = "accepted" THEN e.email ELSE NULL END AS employer_email,
            CASE WHEN a.status = "accepted" THEN e.phone ELSE NULL END AS employer_phone
     FROM applications a
     JOIN jobs j ON j.id = a.job_id
     JOIN job_categories c ON c.id = j.category_id
     JOIN employers e ON e.id = j.employer_id
     WHERE a.worker_id = ?
     ORDER BY a.applied_at DESC'
);
$stmt->bind_param('i', $worker_id);
$stmt->execute();
$my_applications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ── fetch this worker's received reviews ──────────────────────────────────────
$stmt = $db->prepare(
    'SELECT r.stars, r.review, r.created_at, e.company_name, j.title AS job_title
     FROM ratings r
     JOIN employers e ON e.id = r.employer_id
     JOIN jobs j ON j.id = r.job_id
     WHERE r.worker_id = ?
     ORDER BY r.created_at DESC'
);
$stmt->bind_param('i', $worker_id);
$stmt->execute();
$my_reviews = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ── application counts for quick stats ───────────────────────────────────────
$pending_count  = count(array_filter($my_applications, fn($a) => $a['status'] === 'pending'));
$accepted_count = count(array_filter($my_applications, fn($a) => $a['status'] === 'accepted'));

include 'includes/header.php';
?>

<!-- ── flash banners ──────────────────────────────────────────────────────── -->
<?php if ($flash_success): ?>
<div id="flash-success" class="bg-green-500 text-white text-sm text-center py-2 px-4 flex items-center justify-center gap-3">
    <span><?= htmlspecialchars($flash_success) ?></span>
    <button onclick="this.parentElement.remove()" class="font-bold">✕</button>
</div>
<?php endif; ?>
<?php if ($flash_error): ?>
<div id="flash-error" class="bg-red-500 text-white text-sm text-center py-2 px-4 flex items-center justify-center gap-3">
    <span><?= htmlspecialchars($flash_error) ?></span>
    <button onclick="this.parentElement.remove()" class="font-bold">✕</button>
</div>
<?php endif; ?>
<?php if ($flash_info): ?>
<div id="flash-info" class="bg-blue-500 text-white text-sm text-center py-2 px-4 flex items-center justify-center gap-3">
    <span><?= htmlspecialchars($flash_info) ?></span>
    <button onclick="this.parentElement.remove()" class="font-bold">✕</button>
</div>
<?php endif; ?>

<!-- ── layout ─────────────────────────────────────────────────────────────── -->
<div class="flex flex-grow flex-col md:flex-row bg-slate-100 text-slate-800">

    <!-- sidebar (blue theme) -->
    <aside class="w-full md:w-60 bg-white p-5 flex flex-col gap-2 border-r border-slate-200 shadow-sm">
        <!-- profile mini-card -->
        <div class="flex items-center gap-3 mb-4 pb-4 border-b border-slate-100">
            <div class="w-10 h-10 rounded-full bg-blue-600 text-white flex items-center justify-center font-bold text-base flex-shrink-0">
                <?= strtoupper(substr($profile['full_name'] ?? 'J', 0, 1)) ?>
            </div>
            <div class="min-w-0">
                <p class="font-bold text-slate-800 text-sm truncate"><?= htmlspecialchars($profile['full_name'] ?? '') ?></p>
                <p class="text-xs text-slate-400">Job Seeker</p>
            </div>
        </div>

        <a href="?tab=feed"
           class="<?= $tab === 'feed' ? 'bg-blue-600 text-white shadow-sm' : 'text-slate-600 hover:bg-blue-50 hover:text-blue-700' ?> font-semibold py-2.5 px-4 rounded-lg text-sm transition">
            🔍 Job Feed
        </a>
        <a href="?tab=applications"
           class="<?= $tab === 'applications' ? 'bg-blue-600 text-white shadow-sm' : 'text-slate-600 hover:bg-blue-50 hover:text-blue-700' ?> font-semibold py-2.5 px-4 rounded-lg text-sm transition flex justify-between items-center">
            <span>📋 My Applications</span>
            <?php if ($pending_count > 0): ?>
            <span class="bg-yellow-400 text-yellow-900 text-xs font-bold px-1.5 py-0.5 rounded-full"><?= $pending_count ?></span>
            <?php endif; ?>
        </a>
        <a href="?tab=profile"
           class="<?= $tab === 'profile' ? 'bg-blue-600 text-white shadow-sm' : 'text-slate-600 hover:bg-blue-50 hover:text-blue-700' ?> font-semibold py-2.5 px-4 rounded-lg text-sm transition">
            👤 My Profile
        </a>

        <!-- quick stats -->
        <div class="mt-auto pt-4 border-t border-slate-100 space-y-2">
            <div class="flex justify-between text-xs text-slate-500">
                <span>Applications</span>
                <span class="font-bold text-slate-700"><?= count($my_applications) ?></span>
            </div>
            <div class="flex justify-between text-xs text-slate-500">
                <span>Accepted</span>
                <span class="font-bold text-green-600"><?= $accepted_count ?></span>
            </div>
            <div class="flex justify-between text-xs text-slate-500">
                <span>Rating</span>
                <span class="font-bold text-amber-500">
                    <?= number_format($profile['avg_rating'] ?? 0, 1) ?> ⭐
                </span>
            </div>
        </div>
    </aside>

    <main class="flex-grow p-5 overflow-y-auto">

        <!-- ══════════════════════════════════════════════════════════════════
             TAB: JOB FEED
        ══════════════════════════════════════════════════════════════════ -->
        <?php if ($tab === 'feed'): ?>

        <div class="flex flex-col sm:flex-row sm:items-center justify-between mb-4 gap-3">
            <div>
                <h2 class="text-xl font-bold text-slate-800">Local Job Board</h2>
                <p class="text-sm text-slate-500">
                    <?= count($jobs) ?> available job<?= count($jobs) != 1 ? 's' : '' ?> in Zamboanga
                    <?php if ($worker_barangay && $local_job_count > 0): ?>
                    &mdash; <span class="text-blue-600 font-semibold">🎯 <?= $local_job_count ?> in your barangay (<?= htmlspecialchars($worker_barangay) ?>)</span>
                    <?php endif; ?>
                </p>
            </div>
        </div>

        <!-- barangay filter + category filter -->
        <?php if ($worker_barangay): ?>
        <div class="flex flex-wrap gap-2 mb-3">
            <a href="?tab=feed<?= $filter_cat ? '&cat='.$filter_cat : '' ?>"
               class="text-xs font-semibold px-3 py-1.5 rounded-full border transition flex items-center gap-1
                      <?= $filter_barangay === '' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-600 border-slate-200 hover:border-blue-400' ?>">
                🌐 All Barangays
            </a>
            <a href="?tab=feed&brgy=mine<?= $filter_cat ? '&cat='.$filter_cat : '' ?>"
               class="text-xs font-semibold px-3 py-1.5 rounded-full border transition flex items-center gap-1
                      <?= $filter_barangay === 'mine' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-600 border-slate-200 hover:border-blue-400' ?>">
                🎯 My Barangay (<?= htmlspecialchars($worker_barangay) ?>)
                <?php if ($local_job_count > 0): ?>
                <span class="<?= $filter_barangay === 'mine' ? 'bg-white text-blue-700' : 'bg-blue-600 text-white' ?> text-xs font-bold px-1.5 py-0.5 rounded-full ml-1">
                    <?= $local_job_count ?>
                </span>
                <?php endif; ?>
            </a>
        </div>
        <?php endif; ?>

        <!-- category filter -->
        <div class="flex flex-wrap gap-2 mb-5">
            <a href="?tab=feed<?= $filter_barangay ? '&brgy='.$filter_barangay : '' ?>"
               class="text-xs font-semibold px-3 py-1.5 rounded-full border transition
                      <?= $filter_cat === 0 ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-600 border-slate-200 hover:border-blue-400' ?>">
                All Categories
            </a>
            <?php foreach ($categories as $cat): ?>
            <a href="?tab=feed&cat=<?= (int) $cat['id'] ?><?= $filter_barangay ? '&brgy='.$filter_barangay : '' ?>"
               class="text-xs font-semibold px-3 py-1.5 rounded-full border transition
                      <?= $filter_cat === (int) $cat['id'] ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-600 border-slate-200 hover:border-blue-400' ?>">
                <?= htmlspecialchars($cat['name']) ?>
            </a>
            <?php endforeach; ?>
        </div>

        <?php if (empty($jobs)): ?>
        <div class="text-center py-16 text-slate-400">
            <p class="text-4xl mb-3">🔍</p>
            <p class="text-lg font-semibold">No jobs available right now.</p>
            <?php if ($filter_barangay === 'mine'): ?>
            <p class="text-sm">No jobs in <?= htmlspecialchars($worker_barangay) ?> yet.
               <a href="?tab=feed" class="text-blue-600 underline">View all barangays</a>
            </p>
            <?php else: ?>
            <p class="text-sm">Check back soon or try a different category.</p>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php foreach ($jobs as $job):
                $stars     = round($job['employer_rating']);
                $star_html = str_repeat('⭐', $stars) . str_repeat('☆', 5 - $stars);
                $is_local  = ($worker_barangay !== '' && $job['barangay'] === $worker_barangay);
                $is_expired = !empty($job['expires_at']) && strtotime($job['expires_at']) < time();
            ?>
            <div class="bg-white rounded-xl shadow-sm border <?= $is_local ? 'border-blue-300 ring-1 ring-blue-200' : 'border-slate-100' ?> overflow-hidden flex flex-col hover:shadow-md hover:-translate-y-1 transition-all duration-200">
                <!-- card header (blue) -->
                <div class="bg-gradient-to-r <?= $is_local ? 'from-blue-800 to-blue-600' : 'from-blue-700 to-blue-600' ?> text-white p-4">
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-xs font-bold bg-blue-500/60 px-2 py-0.5 rounded">
                            <?= htmlspecialchars($job['category']) ?>
                        </span>
                        <?php if ($is_local): ?>
                        <span class="text-xs font-bold bg-yellow-400 text-yellow-900 px-2 py-0.5 rounded-full flex items-center gap-1">
                            🎯 Your Barangay
                        </span>
                        <?php endif; ?>
                    </div>
                    <h3 class="font-bold text-base mt-2 leading-snug">
                        <?= htmlspecialchars($job['title']) ?>
                    </h3>
                </div>
                <!-- card body -->
                <div class="p-4 flex-grow">
                    <p class="text-sm text-slate-500 mb-1">
                        📍 <?= htmlspecialchars($job['location']) ?>
                        <?php if (!empty($job['barangay'])): ?>
                        <span class="text-xs font-semibold <?= $is_local ? 'text-blue-600' : 'text-slate-400' ?> ml-1">
                            · <?= htmlspecialchars($job['barangay']) ?>
                        </span>
                        <?php endif; ?>
                    </p>
                    <div class="flex items-center gap-1 mb-3 flex-wrap">
                        <span class="text-sm text-slate-500">🏢</span>
                        <span class="text-sm font-medium text-slate-700"><?= htmlspecialchars($job['company_name']) ?></span>
                        <span class="text-yellow-400 text-xs ml-1"><?= $star_html ?></span>
                        <span class="text-xs text-slate-400"><?= number_format($job['employer_rating'], 1) ?></span>
                    </div>
                    <p class="text-sm text-slate-600 line-clamp-3">
                        <?= htmlspecialchars($job['description']) ?>
                    </p>
                    <?php if (!empty($job['expires_at'])): ?>
                    <p class="text-xs mt-2 <?= $is_expired ? 'text-red-500 font-semibold' : 'text-slate-400' ?>">
                        <?= $is_expired ? '⚠️ Expired' : '⏳ Closes' ?> <?= date('M j, Y', strtotime($job['expires_at'])) ?>
                    </p>
                    <?php endif; ?>
                </div>
                <!-- card footer -->
                <div class="p-4 bg-slate-50 border-t border-slate-100 flex justify-between items-center">
                    <span class="font-bold text-green-600 text-lg">₱<?= number_format($job['pay_amount'], 2) ?></span>
                    <?php if ($is_expired): ?>
                    <span class="text-xs text-red-400 font-semibold">Expired</span>
                    <?php else: ?>
                    <form action="apply_process.php" method="POST">
                        <input type="hidden" name="job_id" value="<?= (int) $job['id'] ?>">
                        <button type="submit"
                                class="<?= $is_local ? 'bg-blue-700 hover:bg-blue-800' : 'bg-blue-600 hover:bg-blue-700' ?> text-white px-4 py-2 rounded-lg text-sm font-semibold transition">
                            Apply Now
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- ══════════════════════════════════════════════════════════════════
             TAB: MY APPLICATIONS
        ══════════════════════════════════════════════════════════════════ -->
        <?php elseif ($tab === 'applications'): ?>

        <h2 class="text-xl font-bold text-slate-800 mb-5">My Applications</h2>

        <?php if (empty($my_applications)): ?>
        <div class="text-center py-16 text-slate-400">
            <p class="text-4xl mb-3">📋</p>
            <p class="text-lg font-semibold">No applications yet.</p>
            <p class="text-sm">Browse the <a href="?tab=feed" class="text-blue-600 underline">Job Feed</a> and apply for a job.</p>
        </div>
        <?php else: ?>
        <div class="space-y-3">
            <?php foreach ($my_applications as $app):
                $status_classes = [
                    'pending'  => 'bg-yellow-100 text-yellow-700',
                    'accepted' => 'bg-green-100 text-green-700',
                    'rejected' => 'bg-red-100 text-red-700',
                ];
                $sc = $status_classes[$app['status']] ?? 'bg-slate-100 text-slate-600';
            ?>
            <div class="bg-white rounded-xl shadow-sm border border-slate-100 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex-grow">
                    <div class="flex items-center gap-2 mb-1 flex-wrap">
                        <span class="text-xs font-semibold bg-blue-100 text-blue-700 px-2 py-0.5 rounded">
                            <?= htmlspecialchars($app['category']) ?>
                        </span>
                        <span class="text-xs px-2 py-0.5 rounded-full font-semibold <?= $sc ?>">
                            <?= ucfirst($app['status']) ?>
                        </span>
                    </div>
                    <p class="font-bold text-slate-800"><?= htmlspecialchars($app['title']) ?></p>
                    <p class="text-sm text-slate-500">
                        <?= htmlspecialchars($app['company_name']) ?> &bull;
                        📍 <?= htmlspecialchars($app['location']) ?> &bull;
                        Applied <?= date('M j, Y', strtotime($app['applied_at'])) ?>
                    </p>
                    
                    <?php if ($app['status'] === 'accepted'): ?>
                        <!-- ✅ CONTACT REVEAL: Show employer contact info -->
                        <div class="bg-green-50 border border-green-200 rounded-lg p-3 mt-3">
                            <p class="font-bold text-green-800 text-sm mb-2">🎉 Congratulations! You're Hired!</p>
                            <p class="text-xs text-slate-600 mb-2">Contact the employer to coordinate work details:</p>
                            <div class="space-y-1">
                                <p class="text-sm text-slate-700">
                                    <span class="font-semibold">📧 Email:</span> 
                                    <a href="mailto:<?= htmlspecialchars($app['employer_email']) ?>" 
                                       class="text-blue-600 hover:underline">
                                        <?= htmlspecialchars($app['employer_email']) ?>
                                    </a>
                                </p>
                                <?php if (!empty($app['employer_phone'])): ?>
                                <p class="text-sm text-slate-700">
                                    <span class="font-semibold">📞 Phone:</span> 
                                    <a href="tel:<?= htmlspecialchars($app['employer_phone']) ?>" 
                                       class="text-blue-600 hover:underline">
                                        <?= htmlspecialchars($app['employer_phone']) ?>
                                    </a>
                                </p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php elseif ($app['status'] === 'rejected'): ?>
                        <p class="text-xs text-red-500 mt-2">
                            The employer has filled this position. Keep applying!
                        </p>
                        <p class="text-xs text-slate-400 italic mt-1">
                            🔒 Contact details remain hidden unless your application is accepted.
                        </p>
                    <?php else: ?>
                        <!-- Pending status: contact locked -->
                        <p class="text-xs text-slate-400 italic mt-2">
                            🔒 Contact details are hidden until your application is accepted.
                        </p>
                    <?php endif; ?>
                </div>
                <span class="text-green-600 font-bold text-lg flex-shrink-0">
                    ₱<?= number_format($app['pay_amount'], 2) ?>
                </span>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- ══════════════════════════════════════════════════════════════════
             TAB: MY PROFILE
        ══════════════════════════════════════════════════════════════════ -->
        <?php elseif ($tab === 'profile'): ?>

        <h2 class="text-xl font-bold text-slate-800 mb-5">My Profile</h2>

        <?php
        $profile_error   = '';
        $profile_success = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
            $new_location = trim($_POST['location'] ?? '');
            $new_barangay = trim($_POST['barangay']  ?? '');
            $new_skills   = trim($_POST['skills']   ?? '');
            $new_about    = trim($_POST['about_me']  ?? '');

            $upd = $db->prepare(
                'UPDATE job_seekers SET location = ?, barangay = ?, skills = ?, about_me = ? WHERE id = ?'
            );
            $upd->bind_param('ssssi', $new_location, $new_barangay, $new_skills, $new_about, $worker_id);
            if ($upd->execute()) {
                $profile['location'] = $new_location;
                $profile['barangay'] = $new_barangay;
                $profile['skills']   = $new_skills;
                $profile['about_me'] = $new_about;
                $worker_barangay     = $new_barangay;
                $profile_success = 'Profile updated successfully!';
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
            <div class="bg-white rounded-xl shadow-sm border border-slate-100 p-6 text-center flex flex-col items-center gap-3">
                <div class="w-20 h-20 rounded-full bg-gradient-to-br from-blue-600 to-blue-800 text-white flex items-center justify-center text-3xl font-bold shadow-md">
                    <?= strtoupper(substr($profile['full_name'], 0, 1)) ?>
                </div>
                <div>
                    <p class="font-bold text-slate-800 text-lg"><?= htmlspecialchars($profile['full_name']) ?></p>
                    <p class="text-xs font-semibold text-blue-600 uppercase tracking-wide">Job Seeker</p>
                    <p class="text-sm text-slate-500 mt-1">📍 <?= htmlspecialchars($profile['location']) ?></p>
                    <?php if (!empty($profile['barangay'])): ?>
                    <p class="text-sm text-blue-600 font-semibold">🎯 <?= htmlspecialchars($profile['barangay']) ?></p>
                    <?php endif; ?>
                    <p class="text-sm text-slate-400"><?= htmlspecialchars($profile['email']) ?></p>
                </div>
                <div class="flex items-center gap-1">
                    <?php
                    $stars = round($profile['avg_rating']);
                    echo str_repeat('⭐', $stars) . str_repeat('☆', 5 - $stars);
                    ?>
                    <span class="text-sm text-slate-500 ml-1">
                        <?= number_format($profile['avg_rating'], 1) ?> (<?= (int) $profile['total_ratings'] ?> reviews)
                    </span>
                </div>
                <p class="text-xs text-slate-400">Member since <?= date('F Y', strtotime($profile['created_at'])) ?></p>
            </div>

            <!-- edit form -->
            <div class="md:col-span-2 bg-white rounded-xl shadow-sm border border-slate-100 p-6">
                <h3 class="font-bold text-slate-800 mb-4">Edit Profile</h3>
                <form method="POST" action="?tab=profile" class="space-y-4" novalidate>
                    <input type="hidden" name="update_profile" value="1">

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">Location</label>
                        <input type="text" name="location" maxlength="120"
                               value="<?= htmlspecialchars($profile['location'] ?? '') ?>"
                               placeholder="e.g. Tetuan, Zamboanga City"
                               class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-400 text-slate-800">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">
                            Barangay <span class="text-blue-600">🎯</span>
                        </label>
                        <select name="barangay"
                                class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-400 text-slate-800">
                            <option value="">— Select Barangay —</option>
                            <?php
                            $barangay_list = ['Arena Blanco','Ayala','Baliwasan','Boalan','Bolong','Buenavista','Bunguiao','Busay','Cabaluay','Cabatangan','Cacao','Calabasa','Calarian','Camino Nuevo','Campo Islam','Canelar','Capisan','Cawit','Culianan','Curuan','Dita','Divisoria','Dulian','Guisao','Guiwan','La Paz','Labuan','Lamisahan','Landang Gua','Landang Laum','Lanzones','Lapakan','Latuan','Licomo','Limaong','Lumbangan','Lunzuran','Maasin','Malagutay','Mampang','Manalipa','Manicahan','Mariki','Mercedes','Muti','Pamucutan','Pangapuyan','Pasonanca','Patalon','Putik','Quiniput','Recodo','Rio Hondo','Salaan','San Jose Cawa-Cawa','San Jose Gusu','San Roque','Sangali','Santa Barbara','Santa Catalina','Santa Maria','Santo Niño','Sibulao','Sinubung','Sinunuc','Tagasilay','Taguiti','Talabaan','Talisayan','Talon-Talon','Taluksangay','Tetuan','Tictapul','Tigbalabag','Tigtabon','Tolosa','Tugbungan','Tulungatung','Tumaga','Tumalutab','Vitali','Zambowood','Zone I (Poblacion)','Zone II (Poblacion)','Zone III (Poblacion)','Zone IV (Poblacion)'];
                            foreach ($barangay_list as $b):
                                $sel = ($profile['barangay'] ?? '') === $b ? 'selected' : '';
                            ?>
                            <option value="<?= htmlspecialchars($b) ?>" <?= $sel ?>><?= htmlspecialchars($b) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="text-xs text-blue-600 mt-1">Your barangay is used to match you with nearby jobs.</p>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">
                            Skills &amp; Specializations
                            <span class="text-slate-400 font-normal">(comma-separated)</span>
                        </label>
                        <input type="text" name="skills" maxlength="255"
                               value="<?= htmlspecialchars($profile['skills'] ?? '') ?>"
                               placeholder="e.g. Carpentry, Cabinet Making, Furniture Repair"
                               class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-400 text-slate-800">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">About Me</label>
                        <textarea name="about_me" rows="4"
                                  placeholder="Describe your experience, certifications, and what makes you a great hire..."
                                  class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-400 text-slate-800"><?= htmlspecialchars($profile['about_me'] ?? '') ?></textarea>
                    </div>

                    <button type="submit"
                            class="bg-blue-600 hover:bg-blue-700 text-white font-semibold px-6 py-2 rounded-lg transition">
                        Save Profile
                    </button>
                </form>
            </div>
        </div>

        <!-- ── Reviews received ─────────────────────────────────────────── -->
        <div class="mt-5">
            <h3 class="font-bold text-slate-800 text-lg mb-4">
                Reviews Received
                <span class="text-sm font-normal text-slate-400 ml-1">(<?= count($my_reviews) ?>)</span>
            </h3>
            <?php if (empty($my_reviews)): ?>
            <div class="bg-white rounded-xl shadow-sm border border-slate-100 p-8 text-center text-slate-400">
                <p class="text-3xl mb-2">⭐</p>
                <p class="font-semibold">No reviews yet.</p>
                <p class="text-sm mt-1">Complete jobs and employers will rate you here.</p>
            </div>
            <?php else: ?>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php foreach ($my_reviews as $rev):
                    $rStars = round($rev['stars']);
                ?>
                <div class="review-card">
                    <div class="flex items-center justify-between mb-1">
                        <span class="review-stars">
                            <?= str_repeat('★', $rStars) ?><span style="color:#d1d5db"><?= str_repeat('★', 5 - $rStars) ?></span>
                        </span>
                        <span class="review-meta"><?= date('M j, Y', strtotime($rev['created_at'])) ?></span>
                    </div>
                    <p class="text-xs font-semibold text-slate-600 mb-1">
                        <?= htmlspecialchars($rev['company_name']) ?>
                        <span class="text-slate-400 font-normal">for</span>
                        <?= htmlspecialchars($rev['job_title']) ?>
                    </p>
                    <?php if (!empty($rev['review'])): ?>
                    <p class="review-text">"<?= htmlspecialchars($rev['review']) ?>"</p>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <?php endif; // end tab switch ?>

    </main>
</div>

<script>
setTimeout(() => {
    ['flash-success', 'flash-error', 'flash-info'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.remove();
    });
}, 4000);
</script>

<?php include 'includes/footer.php'; ?>
