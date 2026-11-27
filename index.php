<?php
/**
 * WORKA PH — Public Homepage
 * Zamboanga's Job Matching Platform
 */
require_once 'includes/db.php';

// Fetch latest active jobs for public preview
$db = get_db();
$preview_jobs = $db->query(
    'SELECT j.id, j.title, j.description, j.location, j.pay_amount, j.expires_at, j.created_at,
            c.name AS category, e.company_name
     FROM jobs j
     JOIN job_categories c ON c.id = j.category_id
     JOIN employers e ON e.id = j.employer_id
     WHERE j.status = "active"
     ORDER BY j.created_at DESC
     LIMIT 6'
)->fetch_all(MYSQLI_ASSOC);

$categories = $db->query('SELECT id, name FROM job_categories ORDER BY name')->fetch_all(MYSQLI_ASSOC);
$total_jobs = (int) $db->query('SELECT COUNT(*) FROM jobs WHERE status = "active"')->fetch_row()[0];
$total_workers = (int) $db->query('SELECT COUNT(*) FROM job_seekers')->fetch_row()[0];
$total_employers = (int) $db->query('SELECT COUNT(*) FROM employers')->fetch_row()[0];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WORKA PH — Zamboanga's Job Matching Platform</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="style.css">
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col font-sans">

<!-- ── HEADER ──────────────────────────────────────────────────────────────── -->
<header class="sticky top-0 z-50 bg-white border-b border-slate-200 shadow-sm h-16 sm:h-20 lg:h-24">
    <!-- Container using forced flexbox to pin items to opposite edges -->
    <div class="max-w-7xl mx-auto px-3 sm:px-5 lg:px-6 flex items-center justify-between h-full gap-3">
        
        <!-- LEFT: Logo -->
        <a href="index.php" class="flex items-center min-w-0">
            <img src="includes/WORKAPHLOGO.png" alt="WORKA PH" class="h-10 sm:h-12 lg:h-14 w-auto object-contain">
        </a>

        <!-- RIGHT: Navigation Buttons -->
        <nav class="flex items-center justify-end gap-2 sm:gap-3 flex-shrink-0">
            <a href="login.php"
               class="font-bold text-blue-700 bg-white border border-blue-200 hover:bg-slate-50 px-4 sm:px-6 py-2 sm:py-2.5 rounded-xl transition uppercase tracking-wide text-xs sm:text-sm">
                Log In
            </a>
            <a href="signup.php"
               class="font-bold text-white bg-orange-500 hover:bg-orange-600 px-4 sm:px-6 py-2 sm:py-2.5 rounded-xl transition shadow-md uppercase tracking-wide text-xs sm:text-sm">
                Sign Up
            </a>
        </nav>
    </div>
</header>

<!-- ── HERO ────────────────────────────────────────────────────────────────── -->
<section class="relative overflow-hidden bg-gradient-to-br from-blue-900 via-blue-800 to-blue-700 text-white">
    <!-- Subtle Background Overlay -->
    <div class="absolute inset-0 opacity-20"
         style="background-image:url('includes/workers.jpg');background-size:cover;background-position:center;filter:blur(1px);"></div>
    
    <div class="relative max-w-7xl mx-auto px-4 sm:px-6 py-12 sm:py-16 lg:py-20 xl:py-24 grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-12 items-center">
        <div>
            <span class="inline-block text-xs font-bold tracking-widest uppercase text-orange-300 mb-4 sm:mb-5 bg-blue-950/50 px-4 py-1.5 rounded-full">
                Zamboanga's Local Job Matching Hub
            </span>
            <h1 class="text-4xl sm:text-5xl lg:text-6xl xl:text-7xl font-black leading-tight mb-5 sm:mb-7">
                <span class="text-white drop-shadow-lg">Find work.</span><br><span class="text-orange-400">Hire fast.</span>
            </h1>
            <p class="text-blue-50 text-base sm:text-lg lg:text-xl mb-8 sm:mb-10 max-w-lg leading-relaxed opacity-90">
                Direct job opportunities for skilled workers in your Barangay. No agency fees, no middlemen — just real work in Zamboanga City.
            </p>
            <div class="flex flex-col sm:flex-row gap-3 sm:gap-4 mb-10 sm:mb-12">
                <a href="signup.php?role=worker"
                   class="bg-white text-blue-900 font-bold py-3 sm:py-3.5 px-7 sm:px-9 rounded-2xl hover:bg-blue-50 transition shadow-2xl text-center text-base sm:text-lg">
                    I'm a Job Seeker
                </a>
                <a href="signup.php?role=employer"
                   class="bg-orange-500 hover:bg-orange-600 text-white font-bold py-3 sm:py-3.5 px-7 sm:px-9 rounded-2xl transition shadow-2xl text-center text-base sm:text-lg">
                    I'm an Employer
                </a>
            </div>

            <!-- Stats -->
            <div class="flex flex-wrap gap-7 sm:gap-10 pt-7 sm:pt-9 border-t border-white/20">
                <div>
                    <p class="text-4xl font-black text-white"><?= $total_jobs ?></p>
                    <p class="text-blue-300 text-xs font-bold uppercase tracking-widest">Active Jobs</p>
                </div>
                <div>
                    <p class="text-4xl font-black text-white"><?= $total_workers ?></p>
                    <p class="text-blue-300 text-xs font-bold uppercase tracking-widest">Job Seekers</p>
                </div>
            </div>
        </div>

        <!-- RIGHT: Larger Phone Mockup -->
        <div class="hidden lg:flex justify-end items-center">
            <div style="width: 100%; max-width: 480px;"> 
                <img src="includes/A.png" alt="App Mockup"
                     class="w-full h-auto drop-shadow-[0_45px_70px_rgba(0,0,0,0.6)] transition-transform duration-700 hover:scale-105">
            </div>
        </div>
    </div>
</section>

<!-- ── HOW IT WORKS ─────────────────────────────────────────────────────────── -->
<section class="bg-white py-14 sm:py-16 lg:py-20 border-b border-slate-100">
    <div class="max-w-5xl mx-auto px-4 text-center">
        <h2 class="text-3xl sm:text-4xl font-black text-slate-900 mb-4">How WORKA PH Works</h2>
        <p class="text-slate-500 text-lg sm:text-xl mb-10 sm:mb-12">Simple, fast, and built for Zamboangueños.</p>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-8 sm:gap-10 lg:gap-14">
            <div class="flex flex-col items-center">
                <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-2xl sm:rounded-3xl bg-blue-50 text-blue-600 flex items-center justify-center text-2xl sm:text-3xl font-black mb-5 sm:mb-7 shadow-sm">1</div>
                <h3 class="font-bold text-2xl mb-4">Browse Jobs</h3>
                <p class="text-slate-500">Scroll through local job listings right here — no account needed to look.</p>
            </div>
            <div class="flex flex-col items-center">
                <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-2xl sm:rounded-3xl bg-orange-50 text-orange-600 flex items-center justify-center text-2xl sm:text-3xl font-black mb-5 sm:mb-7 shadow-sm">2</div>
                <h3 class="font-bold text-2xl mb-4">Sign Up Free</h3>
                <p class="text-slate-500">Create your Job Seeker or Employer account in under a minute.</p>
            </div>
            <div class="flex flex-col items-center">
                <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-2xl sm:rounded-3xl bg-green-50 text-green-700 flex items-center justify-center text-2xl sm:text-3xl font-black mb-5 sm:mb-7 shadow-sm">3</div>
                <h3 class="font-bold text-2xl mb-4">Get Hired</h3>
                <p class="text-slate-500">Apply directly — employers review your profile and connect with you.</p>
            </div>
        </div>
    </div>
</section>

<!-- ── LATEST JOBS ──────────────────────────────────────────────────────────── -->
<section class="py-14 sm:py-16 lg:py-20 bg-slate-50">
    <div class="max-w-7xl mx-auto px-4 sm:px-6">
        <div class="flex flex-col md:flex-row md:items-end justify-between mb-8 sm:mb-10 gap-3">
            <div>
                <h2 class="text-3xl font-black text-slate-900">Latest Job Openings</h2>
                <p class="text-slate-500 mt-2 text-lg">Browse Jobs, Sign up free and get hired.</p>
            </div>
            <a href="login.php" class="text-blue-600 font-bold hover:underline text-lg">Browse all openings →</a>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5 lg:gap-7">
            <?php foreach ($preview_jobs as $job): ?>
            <div class="bg-white rounded-2xl lg:rounded-[28px] border border-slate-200 shadow-sm overflow-hidden flex flex-col hover:shadow-xl transition-all duration-300">
                <div class="bg-blue-800 text-white p-5 sm:p-6">
                    <span class="text-[10px] font-black bg-white/20 px-3 py-1 rounded uppercase tracking-widest"><?= htmlspecialchars($job['category']) ?></span>
                    <h3 class="font-bold text-xl mt-3"><?= htmlspecialchars($job['title']) ?></h3>
                </div>
                <div class="p-5 sm:p-6 flex-grow">
                    <p class="text-slate-500 mb-2 font-semibold text-sm uppercase">📍 <?= htmlspecialchars($job['location']) ?></p>
                    <p class="text-slate-900 mb-6 font-bold">🏢 <?= htmlspecialchars($job['company_name']) ?></p>
                    <p class="text-slate-600 line-clamp-3 leading-relaxed"><?= htmlspecialchars($job['description']) ?></p>
                    
                    <?php if (!empty($job['expires_at'])): ?>
                        <?php 
                        $is_expired = strtotime($job['expires_at']) < time();
                        $badge_class = $is_expired 
                            ? 'bg-red-100 text-red-700 border-red-200' 
                            : 'bg-amber-100 text-amber-700 border-amber-200';
                        $badge_text = $is_expired 
                            ? '⚠️ Expired' 
                            : '⏳ Closes on ' . date('M j, Y', strtotime($job['expires_at']));
                        ?>
                        <div class="mt-4 inline-block px-3 py-1.5 rounded-full text-xs font-bold border <?= $badge_class ?>">
                            <?= $badge_text ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="p-5 sm:p-6 bg-slate-50 border-t border-slate-100 flex justify-between items-center gap-3">
                    <span class="font-black text-green-600 text-2xl">₱<?= number_format($job['pay_amount'], 0) ?></span>
                    <a href="login.php" class="bg-blue-600 text-white font-bold px-4 sm:px-5 py-2.5 sm:py-3 rounded-xl sm:rounded-2xl">Apply Now</a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ── BROWSE BY CATEGORY ───────────────────────────────────────────────────── -->
<section class="bg-white py-14 sm:py-16 border-t border-slate-100">
    <div class="max-w-5xl mx-auto px-4 text-center">
        <h2 class="text-2xl font-black text-slate-900 mb-10 uppercase tracking-widest">Browse by Category</h2>
        <div class="flex flex-wrap justify-center gap-4">
            <?php foreach ($categories as $cat): ?>
            <a href="login.php" class="bg-slate-50 border border-slate-200 text-slate-700 font-bold px-5 sm:px-7 py-3 rounded-full hover:bg-blue-600 hover:text-white transition-all uppercase text-xs">
                <?= htmlspecialchars($cat['name']) ?>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ── CTA SPLIT ────────────────────────────────────────────────────────────── -->
<section class="py-14 sm:py-16 lg:py-20 bg-slate-50">
    <div class="max-w-5xl mx-auto px-4 grid grid-cols-1 md:grid-cols-2 gap-8">
        <!-- Job Seeker CTA -->
        <div class="bg-gradient-to-br from-blue-700 to-blue-800 p-6 sm:p-8 lg:p-10 rounded-2xl lg:rounded-3xl text-white shadow-lg hover:shadow-xl transition-shadow duration-300">
            <h3 class="text-3xl sm:text-4xl font-black mb-3 leading-tight">Looking for Work?</h3>
            <p class="text-blue-100 text-base mb-8 leading-relaxed opacity-95">Join Zamboanga's fastest growing network of skilled workers. Get hired directly without middlemen.</p>
            <div class="flex flex-col sm:flex-row gap-3">
                <a href="signup.php?role=worker" class="bg-white text-blue-700 font-bold px-6 py-3 rounded-xl shadow-md hover:shadow-lg hover:scale-105 transition-all duration-200 text-center">Sign Up Free</a>
                <a href="login.php" class="border-2 border-white/40 hover:border-white/60 text-white font-bold px-6 py-3 rounded-xl transition-all duration-200 text-center">Log In</a>
            </div>
        </div>
        <!-- Employer CTA -->
        <div class="bg-gradient-to-br from-orange-500 to-orange-600 p-6 sm:p-8 lg:p-10 rounded-2xl lg:rounded-3xl text-white shadow-lg hover:shadow-xl transition-shadow duration-300">
            <h3 class="text-3xl sm:text-4xl font-black mb-3 leading-tight">Need to Hire?</h3>
            <p class="text-orange-50 text-base mb-8 leading-relaxed opacity-95">Find local talent and hire quickly without agency fees. Post jobs and connect with skilled workers today.</p>
            <div class="flex flex-col sm:flex-row gap-3">
                <a href="signup.php?role=employer" class="bg-white text-orange-600 font-bold px-6 py-3 rounded-xl shadow-md hover:shadow-lg hover:scale-105 transition-all duration-200 text-center">Post a Job</a>
                <a href="login.php" class="border-2 border-white/40 hover:border-white/60 text-white font-bold px-6 py-3 rounded-xl transition-all duration-200 text-center">Log In</a>
            </div>
        </div>
    </div>
</section>

<footer class="bg-slate-900 text-slate-500 text-center py-12">
    <p class="text-xs font-bold uppercase tracking-widest">&copy; 2026 WORKA PH — Zamboanga City</p>
</footer>

</body>
</html>
