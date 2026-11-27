<?php
/**
 * WORKA PH — Unified Sign Up Page
 * Users select their role (Job Seeker or Employer) and create an account
 * Features barangay-level matching for hyper-local job connections
 */
session_start();
require_once 'includes/db.php';
$error = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_error']);

// Get role from URL parameter (optional)
$preselected_role = $_GET['role'] ?? '';

// Fetch job categories for Job Seeker skills
$db = get_db();
$categories = $db->query('SELECT id, name FROM job_categories ORDER BY id')->fetch_all(MYSQLI_ASSOC);

// Zamboanga City Barangays (major ones - add more as needed)
$barangays = [
    'Arena Blanco', 'Ayala', 'Baliwasan', 'Boalan', 'Bolong', 'Buenavista', 'Bunguiao',
    'Busay', 'Cabaluay', 'Cabatangan', 'Cacao', 'Calabasa', 'Calarian', 'Camino Nuevo',
    'Campo Islam', 'Canelar', 'Capisan', 'Cawit', 'Culianan', 'Curuan', 'Dita',
    'Divisoria', 'Dulian', 'Guisao', 'Guiwan', 'La Paz', 'Labuan', 'Lamisahan',
    'Landang Gua', 'Landang Laum', 'Lanzones', 'Lapakan', 'Latuan', 'Licomo',
    'Limaong', 'Lumbangan', 'Lunzuran', 'Maasin', 'Malagutay', 'Mampang', 'Manalipa',
    'Manicahan', 'Mariki', 'Mercedes', 'Muti', 'Pamucutan', 'Pangapuyan', 'Pasonanca',
    'Patalon', 'Putik', 'Quiniput', 'Recodo', 'Rio Hondo', 'Salaan', 'San Jose Cawa-Cawa',
    'San Jose Gusu', 'San Roque', 'Sangali', 'Santa Barbara', 'Santa Catalina', 'Santa Maria',
    'Santo Niño', 'Sibulao', 'Sinubung', 'Sinunuc', 'Tagasilay', 'Taguiti', 'Talabaan',
    'Talisayan', 'Talon-Talon', 'Taluksangay', 'Tetuan', 'Tictapul', 'Tigbalabag',
    'Tigtabon', 'Tolosa', 'Tugbungan', 'Tulungatung', 'Tumaga', 'Tumalutab', 'Vitali',
    'Zambowood', 'Zone I (Poblacion)', 'Zone II (Poblacion)', 'Zone III (Poblacion)', 'Zone IV (Poblacion)'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WORKA PH - Sign Up</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen flex flex-col items-center justify-start px-3 sm:px-4 py-4 sm:py-6 select-none relative bg-[#0B192C] overflow-x-hidden">

    <div class="fixed inset-0 z-0">
        <div class="absolute inset-0 bg-[#0B192C]/80 z-10"></div>
        <div class="w-full h-full bg-[url('includes/workers.jpg')] bg-cover bg-center blur-md scale-105"></div>
    </div>

    <div class="w-full max-w-[700px] bg-white rounded-2xl shadow-2xl border border-slate-100 p-5 sm:p-8 lg:p-9 my-auto relative z-10">

        <div class="flex justify-between items-center mb-4 sm:mb-5">
            <a href="index.php" class="inline-block transition transform hover:scale-105 duration-200">
                <img src="includes/WORKAPHLOGOALT.png" alt="WORKA PH Logo" class="h-12 sm:h-16 w-auto object-contain">
            </a>
            <a href="login.php" class="text-blue-700 hover:text-blue-800 transition font-bold text-sm">Log In</a>
        </div>

        <div class="w-full border-b border-slate-200 pb-3 mb-4">
            <h2 class="text-xl font-extrabold text-slate-900 tracking-wide uppercase">Sign Up</h2>
        </div>

        <?php if ($error): ?>
        <div class="bg-red-50 border border-red-200 text-red-600 text-sm px-4 py-2.5 rounded-lg mb-5 font-medium">
            <?= htmlspecialchars($error) ?>
        </div>
        <?php endif; ?>

        <form action="register_process.php" method="POST" id="signup-form" novalidate class="space-y-3.5">
            
            <!-- Role Selection -->
            <div>
                <label class="block text-sm font-bold text-slate-800 mb-2">I am a:</label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="relative cursor-pointer">
                        <input type="radio" name="role" value="worker" 
                               <?= $preselected_role === 'worker' ? 'checked' : '' ?>
                               class="peer sr-only" required id="role-worker">
                        <div class="border-2 border-slate-300 rounded-xl p-3 sm:p-4 text-center transition-all peer-checked:border-blue-600 peer-checked:bg-blue-50 peer-checked:shadow-md hover:border-blue-400">
                            <div class="text-2xl mb-1">👷</div>
                            <div class="font-bold text-sm text-slate-800">Job Seeker</div>
                            <div class="text-xs text-slate-500 mt-0.5">Looking for work</div>
                        </div>
                    </label>
                    <label class="relative cursor-pointer">
                        <input type="radio" name="role" value="employer"
                               <?= $preselected_role === 'employer' ? 'checked' : '' ?>
                               class="peer sr-only" required id="role-employer">
                        <div class="border-2 border-slate-300 rounded-xl p-3 sm:p-4 text-center transition-all peer-checked:border-orange-600 peer-checked:bg-orange-50 peer-checked:shadow-md hover:border-orange-400">
                            <div class="text-2xl mb-1">🏢</div>
                            <div class="font-bold text-sm text-slate-800">Employer</div>
                            <div class="text-xs text-slate-500 mt-0.5">Hiring workers</div>
                        </div>
                    </label>
                </div>
                <p class="text-red-500 text-xs mt-1 hidden font-medium" id="err-role">Please select your role.</p>
            </div>

            <!-- Dynamic Fields Container -->
            <div id="dynamic-fields"></div>

            <div class="pt-1">
                <button type="submit"
                        class="w-full bg-[#0B192C] hover:bg-[#1E3E62] text-white font-extrabold py-3.5 px-6 rounded-full transition duration-150 text-lg tracking-wide shadow-lg border-none flex items-center justify-center">
                    Create Account
                </button>
            </div>

            <div class="text-center pt-3 border-t border-slate-100 mt-3">
                <p class="text-slate-600 text-sm">
                    Already have an account?
                    <a href="login.php" class="text-blue-700 hover:underline font-bold">Log in</a>
                </p>
            </div>
        </form>
    </div>

    <script>
    // Barangay list from PHP
    const barangays = <?= json_encode($barangays) ?>;
    const categories = <?= json_encode($categories) ?>;

    // Generate barangay options
    function getBarangayOptions() {
        return barangays.map(b => `<option value="${b}">${b}</option>`).join('');
    }

    // Job Seeker Fields
    const workerFields = `
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-bold text-slate-800 mb-1">Full Name</label>
                <input type="text" name="full_name" required maxlength="120"
                       class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-slate-900 text-base placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-transparent transition duration-150"
                       placeholder="e.g. Juan Dela Cruz">
                <p class="text-red-500 text-xs mt-1 hidden font-medium" id="err-name">Full name is required.</p>
            </div>

            <div>
                <label class="block text-sm font-bold text-slate-800 mb-1">Email Address</label>
                <input type="email" name="email" required
                       class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-slate-900 text-base placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-transparent transition duration-150"
                       placeholder="you@example.com">
                <p class="text-red-500 text-xs mt-1 hidden font-medium" id="err-email">Enter a valid email address.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-bold text-slate-800 mb-1">Phone Number</label>
                <input type="tel" name="phone" required maxlength="20"
                       class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-slate-900 text-base placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-transparent transition duration-150"
                       placeholder="e.g. 09123456789">
                <p class="text-red-500 text-xs mt-1 hidden font-medium" id="err-phone">Phone number is required.</p>
            </div>

            <div>
                <label class="block text-sm font-bold text-slate-800 mb-1">Location</label>
                <input type="text" name="location" maxlength="120" value="Zamboanga City"
                       class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-slate-900 text-base focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-transparent transition duration-150">
            </div>

        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-bold text-slate-800 mb-1">
                    Barangay <span class="text-blue-600">★</span>
                </label>
                <select name="barangay" required
                        class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-slate-900 text-base focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-transparent transition duration-150">
                    <option value="">Select your barangay</option>
                    ${getBarangayOptions()}
                </select>
                <p class="text-xs text-blue-600 mt-1">🎯 Get matched with jobs in your area!</p>
                <p class="text-red-500 text-xs mt-1 hidden font-medium" id="err-barangay">Please select your barangay.</p>
            </div>
        </div>

        <div>
            <label class="block text-sm font-bold text-slate-800 mb-2">
                Job Categories
                <span class="text-slate-500 font-normal">(select all that apply)</span>
            </label>
            <div class="grid grid-cols-2 gap-2 max-h-36 sm:max-h-40 overflow-y-auto p-2 border border-slate-200 rounded-lg">
                ${categories.map(cat => `
                    <label class="flex items-center gap-2 cursor-pointer bg-slate-50 hover:bg-blue-50 border border-slate-200 hover:border-blue-400 rounded-lg px-3 py-2 transition duration-150 has-[:checked]:bg-blue-50 has-[:checked]:border-blue-500">
                        <input type="checkbox" name="skills[]" value="${cat.name}"
                               class="w-4 h-4 accent-blue-600 flex-shrink-0">
                        <span class="text-sm text-slate-800">${cat.name}</span>
                    </label>
                `).join('')}
            </div>
            <p class="text-red-500 text-xs mt-1 hidden font-medium" id="err-skills">Please select at least one category.</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-bold text-slate-800 mb-1">Password</label>
                <input type="password" name="password" id="password" required minlength="8"
                       class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-slate-900 text-base placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-transparent transition duration-150"
                       placeholder="At least 8 characters">
                <p class="text-red-500 text-xs mt-1 hidden font-medium" id="err-pass">At least 8 characters required.</p>
            </div>

            <div>
                <label class="block text-sm font-bold text-slate-800 mb-1">Confirm Password</label>
                <input type="password" name="confirm_password" id="confirm_password" required
                       class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-slate-900 text-base placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-transparent transition duration-150"
                       placeholder="Confirm your password">
                <p class="text-red-500 text-xs mt-1 hidden font-medium" id="err-confirm">Passwords do not match.</p>
            </div>
        </div>
    `;

    // Employer Fields
    const employerFields = `
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-bold text-slate-800 mb-1">Company Name</label>
                <input type="text" name="company_name" required maxlength="120"
                       class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-slate-900 text-base placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-transparent transition duration-150"
                       placeholder="e.g. Santos Construction">
                <p class="text-red-500 text-xs mt-1 hidden font-medium" id="err-company">Company name is required.</p>
            </div>

            <div>
                <label class="block text-sm font-bold text-slate-800 mb-1">Email Address</label>
                <input type="email" name="email" required
                       class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-slate-900 text-base placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-transparent transition duration-150"
                       placeholder="Email Address">
                <p class="text-red-500 text-xs mt-1 hidden font-medium" id="err-email">Enter a valid email address.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-bold text-slate-800 mb-1">Phone Number</label>
                <input type="tel" name="phone" required maxlength="20"
                       class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-slate-900 text-base placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-transparent transition duration-150"
                       placeholder="e.g. 09123456789">
                <p class="text-red-500 text-xs mt-1 hidden font-medium" id="err-phone">Phone number is required.</p>
            </div>

            <div>
                <label class="block text-sm font-bold text-slate-800 mb-1">Location</label>
                <input type="text" name="location" maxlength="120" value="Zamboanga City"
                       class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-slate-900 text-base focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-transparent transition duration-150">
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-bold text-slate-800 mb-1">
                    Barangay <span class="text-orange-600">★</span>
                </label>
                <select name="barangay" required
                        class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-slate-900 text-base focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-transparent transition duration-150">
                    <option value="">Select your barangay</option>
                    ${getBarangayOptions()}
                </select>
                <p class="text-xs text-orange-600 mt-1">🎯 Find workers in your area!</p>
                <p class="text-red-500 text-xs mt-1 hidden font-medium" id="err-barangay">Please select your barangay.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-bold text-slate-800 mb-1">Password</label>
                <input type="password" name="password" id="password" required minlength="8"
                       class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-slate-900 text-base placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-transparent transition duration-150"
                       placeholder="At least 8 characters">
                <p class="text-red-500 text-xs mt-1 hidden font-medium" id="err-pass">At least 8 characters required.</p>
            </div>

            <div>
                <label class="block text-sm font-bold text-slate-800 mb-1">Confirm Password</label>
                <input type="password" name="confirm_password" id="confirm_password" required
                       class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-slate-900 text-base placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-transparent transition duration-150"
                       placeholder="Confirm your password">
                <p class="text-red-500 text-xs mt-1 hidden font-medium" id="err-confirm">Passwords do not match.</p>
            </div>
        </div>
    `;

    // Update fields based on role selection
    function updateFields() {
        const role = document.querySelector('input[name="role"]:checked')?.value;
        const container = document.getElementById('dynamic-fields');
        
        if (role === 'worker') {
            container.innerHTML = workerFields;
        } else if (role === 'employer') {
            container.innerHTML = employerFields;
        } else {
            container.innerHTML = '';
        }
    }

    // Listen for role changes
    document.querySelectorAll('input[name="role"]').forEach(radio => {
        radio.addEventListener('change', updateFields);
    });

    // Initialize on page load
    updateFields();

    // Form validation
    document.getElementById('signup-form').addEventListener('submit', function (e) {
        let valid = true;
        const role = document.querySelector('input[name="role"]:checked')?.value;

        // Role validation
        const errRole = document.getElementById('err-role');
        if (!role) {
            errRole.classList.remove('hidden');
            valid = false;
        } else {
            errRole.classList.add('hidden');
        }

        if (!role) {
            e.preventDefault();
            return;
        }

        // Common validations
        const email = this.querySelector('[name="email"]');
        const errEmail = document.getElementById('err-email');
        const emailRe = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!emailRe.test(email?.value.trim() || '')) {
            errEmail?.classList.remove('hidden');
            valid = false;
        } else {
            errEmail?.classList.add('hidden');
        }

        // Phone validation
        const phone = this.querySelector('[name="phone"]');
        const errPhone = document.getElementById('err-phone');
        if (!phone?.value.trim()) {
            errPhone?.classList.remove('hidden');
            valid = false;
        } else {
            errPhone?.classList.add('hidden');
        }
        if (!emailRe.test(email?.value.trim() || '')) {
            errEmail?.classList.remove('hidden');
            valid = false;
        } else {
            errEmail?.classList.add('hidden');
        }

        // Barangay validation
        const barangay = this.querySelector('[name="barangay"]');
        const errBarangay = document.getElementById('err-barangay');
        if (!barangay?.value) {
            errBarangay?.classList.remove('hidden');
            valid = false;
        } else {
            errBarangay?.classList.add('hidden');
        }

        // Password validation
        const pass = document.getElementById('password');
        const errPass = document.getElementById('err-pass');
        if (pass && pass.value.length < 8) {
            errPass?.classList.remove('hidden');
            valid = false;
        } else {
            errPass?.classList.add('hidden');
        }

        const confirm = document.getElementById('confirm_password');
        const errConfirm = document.getElementById('err-confirm');
        if (confirm && confirm.value !== pass?.value) {
            errConfirm?.classList.remove('hidden');
            valid = false;
        } else {
            errConfirm?.classList.add('hidden');
        }

        // Role-specific validations
        if (role === 'worker') {
            const name = this.querySelector('[name="full_name"]');
            const errName = document.getElementById('err-name');
            if (!name?.value.trim()) {
                errName?.classList.remove('hidden');
                valid = false;
            } else {
                errName?.classList.add('hidden');
            }

            const checkedCats = this.querySelectorAll('[name="skills[]"]:checked');
            const errSkills = document.getElementById('err-skills');
            if (checkedCats.length === 0) {
                errSkills?.classList.remove('hidden');
                valid = false;
            } else {
                errSkills?.classList.add('hidden');
            }
        } else if (role === 'employer') {
            const company = this.querySelector('[name="company_name"]');
            const errCompany = document.getElementById('err-company');
            if (!company?.value.trim()) {
                errCompany?.classList.remove('hidden');
                valid = false;
            } else {
                errCompany?.classList.add('hidden');
            }
        }

        if (!valid) e.preventDefault();
    });
    </script>

</body>
</html>
