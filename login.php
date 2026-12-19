<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';

// Set session cookie security parameters
session_set_cookie_params([
    'lifetime' => 86400,
    'path' => '/',
    'secure' => isset($_SERVER['HTTPS']),
    'httponly' => true,
    'samesite' => 'Lax'
]);

session_start();
$db = new Database();
$settings = $db->getSchoolSettings();

// Dynamic Logo Fetching Logic
$logoPath = (!empty($settings['school_logo']) && file_exists($settings['school_logo'])) 
            ? $settings['school_logo'] 
            : 'assets/branding/logo.png';

if (
    isset($_SESSION['user'])
    && is_string($_SESSION['user'])
    && (canAccessPage('index.php') || (($_SESSION['user_type'] ?? '') === 'teacher'))
) {
    header("Location: index.php");
    exit;
}

$error = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // CSRF Verification
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        die("CSRF token validation failed.");
    }

    $username = $_POST['username'];
    $password = $_POST['password'];

    // Check if it's admin login
    $db = new Database();
    if ($db->verifyAdmin($username, $password)) {
        $_SESSION['user'] = $username;
        $_SESSION['user_type'] = 'admin';
        $_SESSION['user_role'] = 'Admin';
        $_SESSION['username'] = $username;
        $_SESSION['teacher_id'] = null;
        $_SESSION['assigned_classes'] = [];
        
        // Get profile image from user role if exists
        $userRole = $db->getUserRoleByUsername($username);
        $_SESSION['profile_image'] = ($userRole && !empty($userRole['profile_image'])) ? $userRole['profile_image'] : '';
        
        $_SESSION['login_time'] = time(); // Set login timestamp
        $_SESSION['show_welcome_animation'] = true; // Trigger animation
        
        session_regenerate_id(true); // Prevent session fixation
        
        header("Location: index.php");
        exit;
    } else {
        // Check teacher login
        $db = new Database();
        $userRole = $db->getUserRoleByUsername($username);
        
        if ($userRole && password_verify($password, $userRole['password_hash'])) {
            // Get teacher details
            $teacher = $db->getTeacher($userRole['teacher_id']);
            
            $_SESSION['user'] = $username;
            $_SESSION['user_type'] = 'teacher';
            $_SESSION['user_role'] = $userRole['role']; // Admin or Editor
            $_SESSION['username'] = $username;
            $_SESSION['teacher_id'] = $userRole['teacher_id'];
            $_SESSION['teacher_name'] = $teacher ? $teacher['name'] : 'Teacher';
            $_SESSION['assigned_classes'] = $userRole['assigned_classes'] ? $userRole['assigned_classes'] : [];
            $_SESSION['profile_image'] = !empty($userRole['profile_image']) ? $userRole['profile_image'] : ($teacher ? $teacher['profile_image'] : '');
            $_SESSION['login_time'] = time(); // Set login timestamp
            $_SESSION['show_welcome_animation'] = true; // Trigger animation
            
            session_regenerate_id(true); // Prevent session fixation
            
            header("Location: index.php");
            exit;
        } else {
            $error = "Invalid Username or Password";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - School Management System</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Outfit', 'sans-serif'],
                    },
                    colors: {
                        primary: '#4f46e5',
                        'primary-hover': '#4338ca',
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-slate-50 min-h-screen font-sans antialiased text-slate-900">
    <div class="flex flex-col lg:flex-row min-h-screen w-full">
        
        <!-- Left Side: Animation (60%) -->
        <div class="hidden lg:flex lg:w-3/5 bg-slate-900 relative items-center justify-center overflow-hidden">
            <canvas id="canvas" class="z-10"></canvas>
            
            <!-- Branding Overlay -->
            <div class="absolute bottom-12 left-12 z-20 animate-fade">
                <div class="flex items-center gap-4">
                    <div class="p-3 bg-white/5 backdrop-blur-md rounded-2xl border border-white/10 shadow-2xl">
                        <img src="<?php echo $logoPath; ?>?v=<?php echo time(); ?>" alt="Logo" class="w-12 h-12 object-contain">
                    </div>
                    <div>
                        <h2 class="text-white text-xl font-black tracking-tight leading-none"><?php echo htmlspecialchars($settings['school_name']); ?></h2>
                        <p class="text-indigo-400 text-xs font-black uppercase tracking-[0.3em] mt-2 opacity-70">Management System</p>
                    </div>
                </div>
            </div>

            <!-- Floating Tech Dots BG -->
            <div class="absolute inset-0 z-0 pointer-events-none opacity-20">
                <div class="absolute top-1/4 left-1/4 w-96 h-96 bg-indigo-500/20 rounded-full blur-[120px]"></div>
                <div class="absolute bottom-1/4 right-1/4 w-96 h-96 bg-purple-500/20 rounded-full blur-[120px]"></div>
            </div>
        </div>

        <!-- Right Side: Login Form (40% or 100% on mobile) -->
        <div class="w-full lg:w-2/5 flex flex-col items-center justify-center bg-slate-50 p-6 md:p-10 relative min-h-screen lg:min-h-0">
            <div class="w-full max-w-md mx-auto animate-slideUp">
                
                <div class="mb-6 text-center flex flex-col items-center">
                    <div class="mb-5 flex flex-col items-center">
                        <div class="relative group p-3 mb-4">
                            <!-- Background card for logo -->
                            <div class="absolute inset-0 bg-white rounded-2xl shadow-lg border border-slate-100 transition-all duration-500 group-hover:shadow-indigo-100/50"></div>
                            <!-- Subtle Glow -->
                            <img src="<?php echo $logoPath; ?>?v=<?php echo time(); ?>" alt="Logo" class="w-24 h-24 md:w-28 md:h-28 object-contain relative z-10 transition-transform duration-500 group-hover:scale-105">
                        </div>
                        
                        <div class="space-y-0.5">
                            <p class="text-xs font-bold text-indigo-600 uppercase tracking-[0.2em] mb-1">Welcome to</p>
                            <h1 class="text-xl md:text-2xl font-black text-slate-900 tracking-tight leading-tight uppercase">
                                <?php echo htmlspecialchars($settings['school_name']); ?>
                                <span class="block text-indigo-600 text-sm mt-1 normal-case font-semibold tracking-normal">Management System</span>
                            </h1>
                        </div>
                        
                        <?php if (!empty($settings['address_tagline'])): ?>
                            <p class="text-xs font-medium text-slate-500 tracking-wide mt-3 px-4">
                                <?php echo htmlspecialchars($settings['address_tagline']); ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="w-12 h-1 bg-gradient-to-r from-indigo-500 to-purple-500 rounded-full mb-5"></div>

                    <!-- Login Mode Toggle -->
                    <div class="flex p-1 bg-slate-200/70 rounded-2xl mb-5 w-full max-w-[360px] mx-auto overflow-hidden border border-slate-200 shadow-sm relative z-20" role="group" aria-label="Choose login portal">
                        <button type="button" id="staffModeBtn" aria-pressed="true" onclick="setLoginMode('staff')" class="flex-1 py-3 rounded-xl text-xs font-bold uppercase tracking-wide transition-all duration-300 z-10 bg-white text-indigo-700 shadow-sm border border-indigo-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                            <i class="fas fa-user-shield mr-1"></i> Admin
                        </button>
                        <button type="button" id="teacherModeBtn" aria-pressed="false" onclick="setLoginMode('teacher')" class="flex-1 py-3 rounded-xl text-xs font-bold uppercase tracking-wide transition-all duration-300 z-10 text-slate-600 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                            <i class="fas fa-chalkboard-teacher mr-1"></i> Teacher
                        </button>
                        <button type="button" id="parentModeBtn" aria-pressed="false" onclick="setLoginMode('parent')" class="flex-1 py-3 rounded-xl text-xs font-bold uppercase tracking-wide transition-all duration-300 z-10 text-slate-600 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                            <i class="fas fa-user-friends mr-1"></i> Parent
                        </button>
                    </div>

                    <div class="text-xs font-bold text-indigo-600 uppercase tracking-wider mb-1 flex items-center gap-2" id="greetingArea">
                        <span class="w-2 h-2 bg-indigo-500 rounded-full animate-pulse"></span>
                        <span id="greetingText">
                            <?php 
                                $h = date('H');
                                if ($h < 12) echo 'Good Morning';
                                elseif ($h < 18) echo 'Good Afternoon';
                                else echo 'Good Evening';
                            ?>
                        </span>
                    </div>
                    <h2 class="text-2xl md:text-3xl font-black text-slate-900 tracking-tight mb-1" id="loginTitle">Secure Login</h2>
                    <p class="text-slate-600 font-medium text-sm" id="loginSubtitle">Authorized personnel only. Please verify your identity.</p>
                </div>

                <?php if ($error): ?>
                    <div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded-2xl mb-5 flex items-center gap-3 text-sm animate-shake" role="alert">
                        <i class="fas fa-exclamation-circle text-lg"></i>
                        <span class="font-semibold"><?php echo htmlspecialchars($error); ?></span>
                    </div>
                <?php endif; ?>

                <?php if (isset($_GET['update']) && $_GET['update'] === 'success'): ?>
                    <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 p-4 rounded-2xl mb-5 flex items-center gap-3 text-sm animate-fade" role="status">
                        <i class="fas fa-check-circle text-lg"></i>
                        <span class="font-semibold">Software updated successfully. Please sign in.</span>
                    </div>
                <?php endif; ?>

                <div id="loginAsyncError" class="hidden bg-red-50 border border-red-200 text-red-700 p-4 rounded-2xl mb-4 flex items-center gap-3 text-sm" role="alert" aria-live="assertive"></div>

                <form id="loginForm" action="" method="POST" autocomplete="on" class="space-y-5 rounded-3xl border border-slate-200 bg-white p-5 shadow-lg shadow-slate-200/60 sm:p-6">
                    <?php echo csrfInput(); ?>
                    <input type="hidden" name="login_mode" id="login_mode" value="staff">
                    
                    <div class="group">
                        <label id="usernameLabel" for="username" class="block text-xs font-bold text-slate-600 uppercase tracking-wide mb-2 pl-1 group-focus-within:text-indigo-700 transition-colors">Username</label>
                        <div class="relative">
                            <input type="text" name="username" id="username" required autocomplete="username" aria-label="Username or CNIC"
                                class="w-full px-5 py-4 bg-slate-50 border border-slate-200 focus:border-indigo-600 focus:bg-white rounded-xl text-slate-900 font-medium placeholder-slate-400 transition-all outline-none shadow-sm focus:ring-4 focus:ring-indigo-100 text-base"
                                placeholder="Username">
                            <i id="usernameIcon" class="fas fa-id-badge absolute right-5 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-indigo-600 transition-colors" aria-hidden="true"></i>
                        </div>
                    </div>

                    <div class="group">
                        <label id="passwordLabel" for="password" class="block text-xs font-bold text-slate-600 uppercase tracking-wide mb-2 pl-1 group-focus-within:text-indigo-700 transition-colors">Password</label>
                        <div class="relative">
                            <input type="password" name="password" id="password" required autocomplete="current-password"
                                class="w-full px-5 py-4 bg-slate-50 border border-slate-200 focus:border-indigo-600 focus:bg-white rounded-xl text-slate-900 font-medium placeholder-slate-400 transition-all outline-none shadow-sm focus:ring-4 focus:ring-indigo-100 text-base"
                                placeholder="Enter your password">
                            <button type="button" id="togglePassword" class="absolute right-5 top-1/2 -translate-y-1/2 text-slate-500 hover:text-indigo-700 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded" aria-label="Show password" aria-pressed="false">
                                <i class="fas fa-eye-slash"></i>
                            </button>
                        </div>
                    </div>


                    <button type="submit" id="loginBtn" class="group relative w-full bg-slate-900 overflow-hidden text-white font-bold py-4 rounded-xl shadow-lg shadow-slate-200/70 hover:shadow-indigo-500/30 active:scale-[0.98] transition-all mt-1 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200">
                        <!-- Liquid Gooey Component -->
                        <div class="absolute inset-0 liquid-goo-container pointer-events-none opacity-0 group-hover:opacity-100 transition-opacity duration-500">
                            <div class="blob blob-1"></div>
                            <div class="blob blob-2"></div>
                            <div class="blob blob-3"></div>
                        </div>
                        
                        <div class="absolute inset-0 bg-gradient-to-r from-indigo-600 to-purple-600 opacity-0 group-hover:opacity-20 transition-opacity duration-300"></div>
                        
                        <div id="btnContent" class="relative flex items-center justify-center gap-2">
                            <span class="uppercase tracking-[0.15em] drop-shadow-sm text-sm">Sign in</span>
                            <i class="fas fa-shield-alt text-[10px] animate-pulse"></i>
                        </div>
                        <div id="btnLoading" class="relative hidden items-center justify-center gap-2">
                            <span class="uppercase tracking-[0.15em] text-sm">Signing in...</span>
                            <i class="fas fa-circle-notch fa-spin text-xs"></i>
                        </div>

                        <svg class="absolute w-0 h-0 invisible">
                            <defs>
                                <filter id="goo">
                                    <feGaussianBlur in="SourceGraphic" stdDeviation="5" result="blur" />
                                    <feColorMatrix in="blur" mode="matrix" values="1 0 0 0 0  0 1 0 0 0  0 0 1 0 0  0 0 0 18 -7" result="goo" />
                                </filter>
                            </defs>
                        </svg>
                    </button>
                </form>

                <div class="mt-8 text-center text-[9px] uppercase tracking-widest">
                    <div class="font-black text-slate-900 mb-0.5">
                        &copy; <?php echo date('Y'); ?> System Secure Build &bull; v2.0
                    </div>
                    <div class="font-bold text-slate-400">
                        Developed by <a href="pages/developer_bio.php" class="text-indigo-400 hover:text-indigo-600 font-black hover:underline transition-all duration-300">Rafay Qazi</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Particle Animation Logic -->
    <script>
        const canvas = document.getElementById('canvas');
        const ctx = canvas.getContext('2d', { alpha: false });
        const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        let particles = [];
        let mouse = { x: null, y: null, radius: 150 };

        window.addEventListener('mousemove', (e) => {
            let rect = canvas.getBoundingClientRect();
            mouse.x = e.clientX - rect.left;
            mouse.y = e.clientY - rect.top;
        });

        class Particle {
            constructor(x, y) {
                this.x = Math.random() * canvas.width;
                this.y = Math.random() * canvas.height;
                this.destX = x;
                this.destY = y;
                this.vx = (Math.random() - 0.5) * 4;
                this.vy = (Math.random() - 0.5) * 4;
                this.accX = 0;
                this.accY = 0;
                this.friction = 0.92;
                this.size = Math.random() * 2 + 1;
                this.color = `rgba(99, 102, 241, ${Math.random() * 0.5 + 0.5})`;
            }

            draw() {
                ctx.fillStyle = this.color;
                ctx.beginPath();
                ctx.arc(this.x, this.y, this.size, 0, Math.PI * 2);
                ctx.fill();
            }

            update() {
                let dx = mouse.x - this.x;
                let dy = mouse.y - this.y;
                let distance = Math.sqrt(dx * dx + dy * dy);
                
                if (distance < mouse.radius) {
                    let force = (mouse.radius - distance) / mouse.radius;
                    let dirX = dx / distance;
                    let dirY = dy / distance;
                    this.accX -= dirX * force * 4;
                    this.accY -= dirY * force * 4;
                }

                this.accX += (this.destX - this.x) * 0.008;
                this.accY += (this.destY - this.y) * 0.008;

                this.vx += this.accX;
                this.vy += this.accY;
                this.vx *= this.friction;
                this.vy *= this.friction;

                this.x += this.vx;
                this.y += this.vy;

                this.accX = 0;
                this.accY = 0;
            }
        }

        function init() {
            canvas.width = canvas.parentElement.clientWidth;
            canvas.height = canvas.parentElement.clientHeight;
            particles = [];

            const centerX = canvas.width / 2;
            const centerY = canvas.height / 2 + 30; // Centered vertically
            const scale = canvas.width < 1024 ? 1 : 1.2; // Responsive scale
            const step = 8; // Larger step for better performance

            function addCenteredRect(cx, cy, w, h, s, color) {
                for (let i = cx - w/2; i < cx + w/2; i += s) {
                    for (let j = cy - h/2; j < cy + h/2; j += s) {
                        particles.push(new Particle(centerX + i * scale, centerY + j * scale, color));
                    }
                }
            }

            // Colors (Vibrant & Professional)
            const cBody = '#f59e0b';  // Amber
            const cRoof = '#ef4444';  // Red
            const cWin  = '#ffffff';  // White
            const cDoor = '#78350f';  // Deep Brown
            const cPole = '#94a3b8';  // Slate

            // 1. Wings (Side Buildings)
            addCenteredRect(-120, 50, 180, 180, step, cBody); 
            addCenteredRect(120, 50, 180, 180, step, cBody);  

            // 2. Central Block
            addCenteredRect(0, 30, 120, 220, step, '#fbbf24'); 

            // 3. Roofs (Detailed Points)
            // Left & Right Roofs
            for (let side = -1; side <= 1; side += 2) {
                if (side === 0) continue;
                for (let i = -100; i <= 100; i += 7) {
                    let roofBaseY = -40;
                    let peakY = -100;
                    let slope = (100 - Math.abs(i)) * 0.4;
                    for (let j = roofBaseY - slope; j < roofBaseY; j += 7) {
                        particles.push(new Particle(centerX + (side * 120 + i) * scale, centerY + j * scale, cRoof));
                    }
                }
            }
            // Central Peak
            for (let i = -70; i <= 70; i += 6) {
                let roofBaseY = -80;
                let slope = (70 - Math.abs(i)) * 1.5;
                for (let j = roofBaseY - slope; j < roofBaseY; j += 6) {
                    particles.push(new Particle(centerX + i * scale, centerY + j * scale, cRoof));
                }
            }

            // 4. Windows (The Grid)
            const winRows = [-10, 50, 110];
            const winCols = [-175, -115, -65, 65, 115, 175];
            winRows.forEach(ry => {
                winCols.forEach(cx => {
                    addCenteredRect(cx, ry, 30, 35, 4, cWin);
                });
            });

            // 5. Door & Clock
            addCenteredRect(0, 100, 60, 85, 4, cDoor); // Main Entrance
            // Clock Circle
            for (let a = 0; a < Math.PI * 2; a += 0.2) {
                for (let r = 0; r < 35; r += 5) {
                    particles.push(new Particle(centerX + Math.cos(a)*r*scale, centerY + (Math.sin(a)*r - 100)*scale, cWin));
                }
            }

            // 6. Flagpole & Flag
            addCenteredRect(0, -210, 6, 60, 5, cPole);
            for (let i = 0; i < 65; i += 6) {
                for (let j = -245; j < -215; j += 6) {
                    particles.push(new Particle(centerX + i * scale, centerY + (j + Math.sin(i*0.2)*5) * scale, cRoof));
                }
            }
        }

        function animate() {
            ctx.fillStyle = '#0f172a'; 
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            
            for (let i = 0; i < particles.length; i++) {
                particles[i].update();
                particles[i].draw();
            }
            requestAnimationFrame(animate);
        }

        window.addEventListener('resize', init);
        init();
        if (!prefersReducedMotion) {
            animate();
        }

        // Mode Handling
        const loginForm = document.getElementById('loginForm');
        const loginModeInput = document.getElementById('login_mode');
        const staffModeBtn = document.getElementById('staffModeBtn');
        const teacherModeBtn = document.getElementById('teacherModeBtn');
        const parentModeBtn = document.getElementById('parentModeBtn');
        
        const loginTitle = document.getElementById('loginTitle');
        const loginSubtitle = document.getElementById('loginSubtitle');
        const usernameLabel = document.getElementById('usernameLabel');
        const passwordLabel = document.getElementById('passwordLabel');
        const usernameInput = document.getElementById('username');
        const passwordInput = document.getElementById('password');
        const usernameIcon = document.getElementById('usernameIcon');
        const btnContent = document.getElementById('btnContent');
        const btnLoading = document.getElementById('btnLoading');
        const loginBtn = document.getElementById('loginBtn');
        const loginAsyncError = document.getElementById('loginAsyncError');

        function setLoginMode(mode) {
            loginModeInput.value = mode;
            loginAsyncError.textContent = '';
            loginAsyncError.classList.add('hidden');
            
            // Reset all buttons
            [staffModeBtn, teacherModeBtn, parentModeBtn].forEach(btn => {
                btn.setAttribute('aria-pressed', 'false');
                btn.className = 'flex-1 py-3 rounded-xl text-xs font-bold uppercase tracking-wide transition-all duration-300 z-10 text-slate-600 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500';
            });

            if (mode === 'parent') {
                parentModeBtn.setAttribute('aria-pressed', 'true');
                parentModeBtn.className = 'flex-1 py-3 rounded-xl text-xs font-bold uppercase tracking-wide transition-all duration-300 z-10 bg-white text-emerald-700 shadow-sm border border-emerald-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500';
                
                loginTitle.textContent = 'Parent Portal';
                loginSubtitle.textContent = 'Track your child\'s progress and activities.';
                usernameLabel.textContent = 'Parent CNIC Number';
                passwordLabel.textContent = 'Password / Child\'s Date of Birth';
                usernameInput.placeholder = 'XXXXX-XXXXXXX-X';
                passwordInput.placeholder = 'YYYY-MM-DD';
                usernameIcon.className = 'fas fa-id-card absolute right-5 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-emerald-600 transition-colors';
                
                btnContent.querySelector('span').textContent = 'Access Portal';
                btnContent.querySelector('i').className = 'fas fa-user-graduate text-xs animate-pulse';
                loginBtn.querySelector('.absolute').className = 'absolute inset-0 bg-gradient-to-r from-emerald-600 to-teal-600 opacity-0 group-hover:opacity-100 transition-opacity duration-300';
            } else if (mode === 'teacher') {
                teacherModeBtn.className = 'flex-1 py-2.5 rounded-xl text-[9px] font-black uppercase tracking-widest transition-all duration-300 z-10 bg-white text-violet-600 shadow-sm border border-violet-100';
                
                loginTitle.textContent = 'Teacher Portal';
                loginSubtitle.textContent = 'Manage classes and academic records.';
                usernameLabel.textContent = 'Teacher CNIC Number';
                passwordLabel.textContent = 'Your Date of Birth';
                usernameInput.placeholder = 'XXXXX-XXXXXXX-X';
                passwordInput.placeholder = 'YYYY-MM-DD';
                usernameIcon.className = 'fas fa-id-card absolute right-5 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-violet-600 transition-colors';
                
                btnContent.querySelector('span').textContent = 'Teacher Access';
                btnContent.querySelector('i').className = 'fas fa-chalkboard-teacher text-xs animate-pulse';
                loginBtn.querySelector('.absolute').className = 'absolute inset-0 bg-gradient-to-r from-violet-600 to-fuchsia-600 opacity-0 group-hover:opacity-100 transition-opacity duration-300';
            } else {
                staffModeBtn.setAttribute('aria-pressed', 'true');
                staffModeBtn.className = 'flex-1 py-3 rounded-xl text-xs font-bold uppercase tracking-wide transition-all duration-300 z-10 bg-white text-indigo-700 shadow-sm border border-indigo-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500';
                
                loginTitle.textContent = 'Secure Login';
                loginSubtitle.textContent = 'Authorized personnel only. Please sign in.';
                usernameLabel.textContent = 'Username';
                passwordLabel.textContent = 'Password';
                usernameInput.placeholder = 'Username';
                passwordInput.placeholder = 'Enter your password';
                usernameIcon.className = 'fas fa-id-badge absolute right-5 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-indigo-600 transition-colors';
                
                btnContent.querySelector('span').textContent = 'Sign in';
                btnContent.querySelector('i').className = 'fas fa-shield-alt text-xs animate-pulse';
                loginBtn.querySelector('.absolute').className = 'absolute inset-0 bg-gradient-to-r from-indigo-600 to-purple-600 opacity-0 group-hover:opacity-100 transition-opacity duration-300';
            }
        }

        // Keep global for onclick
        window.setLoginMode = setLoginMode;

        // Password Toggle
        const togglePassword = document.querySelector('#togglePassword');
        togglePassword.addEventListener('click', function() {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            this.querySelector('i').classList.toggle('fa-eye');
            this.querySelector('i').classList.toggle('fa-eye-slash');
            this.setAttribute('aria-pressed', type === 'text' ? 'true' : 'false');
            this.setAttribute('aria-label', type === 'text' ? 'Hide password' : 'Show password');
        });

        // Form Handling
        function resetLoginButton() {
            btnContent.classList.remove('hidden');
            btnLoading.classList.add('hidden');
            btnLoading.classList.remove('flex');
            loginBtn.disabled = false;
            loginBtn.classList.remove('opacity-80', 'cursor-not-allowed');
        }

        function showLoginError(message) {
            loginAsyncError.textContent = message;
            loginAsyncError.classList.remove('hidden');
            resetLoginButton();
            passwordInput.focus();
        }

        loginForm.addEventListener('submit', function(e) {
            const mode = loginModeInput.value;
            if (mode === 'parent' || mode === 'teacher') {
                e.preventDefault();
                loginAsyncError.textContent = '';
                loginAsyncError.classList.add('hidden');
                
                // Show loading state
                btnContent.classList.add('hidden');
                btnLoading.classList.remove('hidden');
                btnLoading.classList.add('flex');
                loginBtn.disabled = true;

                const formData = new FormData(loginForm);
                const apiUrl = mode === 'parent' ? 'api/parent_login.php' : 'api/teacher_login.php';
                
                fetch(apiUrl, {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json().then(data => ({ response, data })))
                .then(data => {
                    if (data.response.ok && data.data.success && data.data.redirect) {
                        window.location.assign(data.data.redirect);
                    } else {
                        showLoginError(data.data.message || 'Unable to sign in. Please check your details and try again.');
                    }
                })
                .catch(error => {
                    console.error('Login request failed:', error);
                    showLoginError('Unable to connect to the server. Please try again.');
                });
            } else {
                loginAsyncError.textContent = '';
                loginAsyncError.classList.add('hidden');
                // Staff mode: Normal submit but show loading
                btnContent.classList.add('hidden');
                btnLoading.classList.remove('hidden');
                btnLoading.classList.add('flex');
                loginBtn.disabled = true;
                loginBtn.classList.add('opacity-80', 'cursor-not-allowed');
            }
        });
    </script>
    
    <style>
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(40px) scale(0.95); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes fade {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            20%, 60% { transform: translateX(-4px); }
            40%, 80% { transform: translateX(4px); }
        }
        .animate-fade { animation: fade 1.5s ease-out; }
        .animate-slideUp { animation: slideUp 0.8s cubic-bezier(0.16, 1, 0.3, 1); }
        .animate-shake { animation: shake 0.4s ease-in-out; }
        
        /* Custom scrollbar for form side if needed */
        ::-webkit-scrollbar { width: 5px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }
        ::-webkit-scrollbar-thumb:hover { background: #cbd5e1; }

        /* Liquid Gooey Effect Styles */
        .liquid-goo-container {
            filter: url('#goo');
            background: #4f46e5;
        }
        .blob {
            position: absolute;
            background: #4f46e5;
            border-radius: 50%;
            filter: blur(1px); /* Slight blur to help merging */
            transition: all 0.5s ease;
            mix-blend-mode: screen;
        }
        .blob-1 {
            width: 60px; height: 60px;
            left: 10%; top: -10%;
            background: #6366f1;
            animation: blob-move-1 5s infinite alternate ease-in-out;
        }
        .blob-2 {
            width: 80px; height: 80px;
            right: 15%; top: 20%;
            background: #8b5cf6;
            animation: blob-move-2 7s infinite alternate ease-in-out;
        }
        .blob-3 {
            width: 50px; height: 50px;
            left: 40%; bottom: -10%;
            background: #4f46e5;
            animation: blob-move-3 6s infinite alternate ease-in-out;
        }

        @keyframes blob-move-1 {
            0% { transform: translate(0, 0) scale(1); }
            33% { transform: translate(20px, -30px) scale(1.1); }
            66% { transform: translate(-20px, 20px) scale(0.9); }
            100% { transform: translate(10px, -10px) scale(1.05); }
        }
        @keyframes blob-move-2 {
            0% { transform: translate(0, 0) scale(1.1); }
            50% { transform: translate(-30px, 40px) scale(0.9); }
            100% { transform: translate(20px, -20px) scale(1); }
        }
        @keyframes blob-move-3 {
            0% { transform: translate(0, 0) scale(0.9); }
            50% { transform: translate(40px, -20px) scale(1.2); }
            100% { transform: translate(-10px, 30px) scale(1); }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                scroll-behavior: auto !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
</body>
</html>
