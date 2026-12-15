<?php
session_start();
require_once __DIR__ . '/includes/db.php';
$settings = (new Database())->getSchoolSettings();
$school_name = $settings['school_name'] ?? 'School Management System';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Maintenance Mode - <?php echo $school_name; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background: #f8fafc;
        }
        .glass-card {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.4);
        }
        .animate-float {
            animation: float 6s ease-in-out infinite;
        }
        @keyframes float {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-20px); }
        }
        .gear-rotate {
            animation: rotate 10s linear infinite;
        }
        @keyframes rotate {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4">
    <div class="max-w-3xl w-full text-center">
        <!-- Maintenance Illustration -->
        <div class="relative mb-8 flex justify-center">
            <div class="w-48 h-48 bg-indigo-100 rounded-full flex items-center justify-center animate-float relative z-10 shadow-2xl">
                <i class="fas fa-tools text-7xl text-indigo-600"></i>
            </div>
            <div class="absolute -top-4 right-1/4 gear-rotate">
                <i class="fas fa-cog text-5xl text-indigo-300 opacity-50"></i>
            </div>
            <div class="absolute bottom-0 left-1/4 gear-rotate" style="animation-direction: reverse;">
                <i class="fas fa-cog text-3xl text-indigo-400 opacity-40"></i>
            </div>
        </div>

        <h1 class="text-4xl md:text-5xl font-extrabold text-gray-900 mb-4 tracking-tight">
            Under <span class="text-indigo-600">Maintenance</span>
        </h1>
        <p class="text-lg text-gray-600 mb-10 max-w-lg mx-auto leading-relaxed">
            We are currently updating <strong><?php echo $school_name; ?></strong> to bring you a better experience. We'll be back online shortly!
        </p>

        <!-- Developer Info Card -->
        <div class="glass-card rounded-3xl p-8 shadow-xl mb-8 transform transition hover:scale-[1.02]">
            <div class="flex flex-col md:flex-row items-center gap-6">
                <div class="relative shrink-0">
                    <div class="w-24 h-24 rounded-2xl bg-indigo-600 flex items-center justify-center overflow-hidden border-4 border-white shadow-lg">
                         <img src="assets/img/developer.jpg?v=<?php echo time(); ?>" alt="Abdul Rafay Qazi" class="w-full h-full object-cover" onerror="this.src='https://ui-avatars.com/api/?name=Abdul+Rafay+Qazi&background=4F46E5&color=fff'">
                    </div>
                </div>
                <div class="text-center md:text-left flex-1">
                    <h3 class="text-xl font-bold text-gray-900">Developed By Abdul Rafay Qazi</h3>
                    <p class="text-indigo-600 font-medium text-sm mb-3">AR Software Solutions</p>
                    <div class="flex flex-wrap justify-center md:justify-start gap-4">
                        <a href="https://wa.me/923000358189" class="flex items-center gap-2 text-gray-600 hover:text-green-600 transition-colors">
                            <i class="fab fa-whatsapp text-lg"></i>
                            <span class="text-xs font-semibold">+92 300 0358189</span>
                        </a>
                        <a href="mailto:abdulrafehqazi@gmail.com" class="flex items-center gap-2 text-gray-600 hover:text-indigo-600 transition-colors">
                            <i class="fas fa-envelope text-lg"></i>
                            <span class="text-xs font-semibold">Contact Support</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap justify-center gap-4">
            <button onclick="window.location.reload()" class="px-8 py-3 bg-indigo-600 text-white font-bold rounded-2xl hover:bg-indigo-700 transition-all shadow-lg shadow-indigo-200 flex items-center gap-2">
                <i class="fas fa-sync-alt"></i> Try Refreshing
            </button>
            <?php 
            // Only show login or update options if admin_check is requested or user is already admin
            $isAdmin = (isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'admin');
            
            if (!$isAdmin && isset($_GET['admin_check'])): ?>
                <a href="login.php" class="px-8 py-3 bg-white text-indigo-600 font-bold rounded-2xl border-2 border-indigo-50 hover:bg-indigo-50 transition-all">
                    Admin Login
                </a>
            <?php endif; ?>

        </div>

        <p class="mt-12 text-gray-400 text-sm">
            &copy; <?php echo date('Y'); ?> <?php echo $school_name; ?>. All rights reserved.
        </p>
    </div>
</body>
</html>
