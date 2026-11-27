<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WORKA PH — Zamboanga's Job Matching Platform</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="style.css">
</head>
<body class="min-h-screen flex flex-col font-sans">

<?php
$role = $_SESSION['user_role'] ?? '';
$name = htmlspecialchars($_SESSION['user_name'] ?? '');
// Employer theme uses orange; Job Seeker uses blue
$is_employer = ($role === 'employer');
$header_bg   = $is_employer ? 'bg-orange-600' : 'bg-blue-700';
$logo_link   = $is_employer ? 'employer-dashboard.php' : ($role === 'worker' ? 'worker-dashboard.php' : 'index.php');
?>

<header class="<?= $header_bg ?> shadow-md">
    <div class="max-w-full px-3 sm:px-5 lg:px-6 flex items-center justify-between gap-3 min-h-14 sm:min-h-16 lg:min-h-20 py-2">
        <a href="<?= $logo_link ?>" class="flex items-center h-9 sm:h-10 lg:h-14 transition-transform hover:scale-105 duration-200 flex-shrink-0">
            <img src="includes/WORKAPHLOGO.png" alt="WORKA PH Logo" class="h-full w-auto object-contain">
        </a>

        <nav class="flex items-center justify-end gap-2 sm:gap-3 lg:gap-5 text-xs sm:text-sm font-semibold flex-wrap">
            <?php if ($role === ''): ?>
                <!-- Public nav -->
                <a href="index.php" class="text-white/80 hover:text-white transition">Home</a>
                <a href="login.php?role=worker" class="text-white/80 hover:text-white transition">Job Seeker</a>
                <a href="login.php?role=employer" class="text-white/80 hover:text-white transition">Employer</a>
            <?php elseif ($role === 'worker'): ?>
                <!-- Job Seeker nav -->
                <span class="text-blue-200 text-xs hidden sm:inline">Welcome, <?= $name ?>!</span>
                <a href="worker-dashboard.php?tab=feed"    class="text-white/80 hover:text-white transition">Jobs</a>
                <a href="worker-dashboard.php?tab=profile" class="text-white/80 hover:text-white transition">Profile</a>
                <a href="logout.php" class="bg-white/20 hover:bg-white/30 text-white px-2.5 sm:px-3 py-1.5 rounded-lg transition">Log Out</a>
            <?php elseif ($role === 'employer'): ?>
                <!-- Employer nav -->
                <span class="text-orange-200 text-xs hidden sm:inline">Welcome, <?= $name ?>!</span>
                <a href="employer-dashboard.php?tab=overview" class="text-white/80 hover:text-white transition">Dashboard</a>
                <a href="employer-dashboard.php?tab=myjobs"   class="text-white/80 hover:text-white transition">My Jobs</a>
                <a href="logout.php" class="bg-white/20 hover:bg-white/30 text-white px-2.5 sm:px-3 py-1.5 rounded-lg transition">Log Out</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
