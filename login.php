<?php
/**
 * WORKA PH — Unified Login Page
 * Users select their role (Job Seeker or Employer) and log in
 */
session_start();
$error = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_error']);

// Get role from URL parameter (optional)
$preselected_role = $_GET['role'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WORKA PH - Log In</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen flex flex-col items-center justify-start lg:justify-center px-3 sm:px-4 py-4 sm:py-6 select-none relative overflow-x-hidden overflow-y-auto">

    <div class="absolute inset-0 z-0">
        <div class="absolute inset-0 bg-[#0B192C]/80 z-10"></div> 
        <div class="w-full h-full bg-[url('includes/workers.jpg')] bg-cover bg-center blur-md scale-105"></div>
    </div>

    <div class="w-full max-w-[560px] bg-white rounded-2xl shadow-2xl border border-slate-100 p-5 sm:p-8 lg:p-10 relative z-10">
        
        <div class="flex justify-between items-center mb-5 sm:mb-7">
            <a href="index.php" class="inline-block transition transform hover:scale-105 duration-200">
                <img src="includes/WORKAPHLOGOALT.png" alt="WORKA PH Logo" class="h-16 sm:h-20 lg:h-24 w-auto object-contain">
            </a>
            <a href="signup.php" class="text-blue-700 hover:text-blue-800 transition font-bold text-base">Sign Up</a>
        </div>

        <div class="w-full border-b border-slate-200 pb-3 mb-4 sm:mb-5">
            <h2 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-wide uppercase">Log In</h2>
        </div>

        <?php if ($error): ?>
        <div class="bg-red-50 border border-red-200 text-red-600 text-sm px-4 py-2.5 rounded-lg mb-4 font-medium">
            <?= htmlspecialchars($error) ?>
            <?php if ($error === 'Account not found'): ?>
                <div class="mt-2 text-slate-700 text-sm">
                    No account found for this email. 
                    <a href="signup.php" class="text-blue-700 hover:underline font-bold">Create one now</a>.
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <form action="login_process.php" method="POST" class="space-y-4 sm:space-y-5">
            <!-- Role Selection -->
            <div>
                <label class="block text-sm sm:text-base font-bold text-slate-800 mb-2">I am a:</label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="relative cursor-pointer">
                        <input type="radio" name="role" value="worker" 
                               <?= $preselected_role === 'worker' ? 'checked' : '' ?>
                               class="peer sr-only" required>
                        <div class="border-2 border-slate-300 rounded-xl p-3 sm:p-4 text-center transition-all peer-checked:border-blue-600 peer-checked:bg-blue-50 peer-checked:shadow-md hover:border-blue-400">
                            <div class="text-2xl sm:text-3xl mb-1 sm:mb-2">👷</div>
                            <div class="font-bold text-slate-800 peer-checked:text-blue-700">Job Seeker</div>
                            <div class="text-xs text-slate-500 mt-1">Looking for work</div>
                        </div>
                    </label>
                    <label class="relative cursor-pointer">
                        <input type="radio" name="role" value="employer"
                               <?= $preselected_role === 'employer' ? 'checked' : '' ?>
                               class="peer sr-only" required>
                        <div class="border-2 border-slate-300 rounded-xl p-3 sm:p-4 text-center transition-all peer-checked:border-orange-600 peer-checked:bg-orange-50 peer-checked:shadow-md hover:border-orange-400">
                            <div class="text-2xl sm:text-3xl mb-1 sm:mb-2">🏢</div>
                            <div class="font-bold text-slate-800 peer-checked:text-orange-700">Employer</div>
                            <div class="text-xs text-slate-500 mt-1">Hiring workers</div>
                        </div>
                    </label>
                </div>
            </div>

            <div>
                <label for="email" class="block text-sm sm:text-base font-bold text-slate-800 mb-1.5">Email Address</label>
                <input type="email" id="email" name="email" required
                       class="w-full px-4 sm:px-5 py-3 sm:py-3.5 rounded-xl border border-slate-300 text-slate-900 text-base sm:text-lg placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-transparent transition duration-150"
                       placeholder="Email Address">
            </div>

            <div>
                <label for="password" class="block text-sm sm:text-base font-bold text-slate-800 mb-1.5">Password</label>
                <input type="password" id="password" name="password" required
                       class="w-full px-4 sm:px-5 py-3 sm:py-3.5 rounded-xl border border-slate-300 text-slate-900 text-base sm:text-lg placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-transparent transition duration-150"
                       placeholder="Password">
            </div>

            <div class="pt-2">
                <button type="submit"
                        class="w-full bg-[#0B192C] hover:bg-[#1E3E62] text-white font-extrabold py-3.5 sm:py-4 px-6 rounded-full transition duration-150 text-lg sm:text-xl tracking-wide shadow-lg border-none flex items-center justify-center">
                    Log in
                </button>
            </div>

            <div class="text-center pt-3 border-t border-slate-100 mt-4">
                <p class="text-slate-600 text-sm sm:text-base">
                    Don't have an account yet? 
                    <a href="signup.php" class="text-blue-700 hover:underline font-bold">Sign up</a>
                </p>
            </div>
        </form>
    </div>

</body>
</html>
