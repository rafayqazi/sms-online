<?php
require_once 'auth_session.php';
require_once 'functions.php';

// Personalized Greeting Logic
$hour = date('H');
$timeGreeting = ($hour < 12) ? 'Good Morning' : 'Good Evening';
$username = $_SESSION['username'] ?? 'User';
if (isset($_SESSION['teacher_name'])) {
    $username = $_SESSION['teacher_name'];
}

// Determine if we're in a subdirectory
$base_path = (strpos($_SERVER['PHP_SELF'], '/pages/') !== false) ? '../' : '';
$isTeacherMenu = isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'teacher';

// Searchable shortcuts mirror the pages available in the main navigation.
$featureSearchItems = [
    ['label' => 'Dashboard', 'keywords' => 'home overview', 'url' => $base_path . ($isTeacherMenu ? 'pages/teacher_dashboard.php' : 'index.php'), 'icon' => 'fa-home'],
    ['label' => 'Messages', 'keywords' => 'inbox notifications', 'url' => $base_path . 'pages/messages.php', 'icon' => 'fa-envelope'],
    ['label' => 'Student List', 'keywords' => 'students records search', 'url' => $base_path . 'pages/students.php', 'icon' => 'fa-user-graduate'],
    ['label' => 'Admission', 'keywords' => 'add new student enroll', 'url' => $base_path . 'pages/student_form.php', 'icon' => 'fa-user-plus'],
    ['label' => 'Promote Students', 'keywords' => 'promotion next class', 'url' => $base_path . 'pages/promote_students.php', 'icon' => 'fa-arrow-up'],
    ['label' => 'Alumni', 'keywords' => 'former graduates', 'url' => $base_path . 'pages/alumni.php', 'icon' => 'fa-user-check'],
    ['label' => 'Print Identity Card', 'keywords' => 'student id card print', 'url' => $base_path . 'pages/print_id_card.php', 'icon' => 'fa-id-badge'],
    ['label' => 'Print Slips', 'keywords' => 'exam examination result card', 'url' => $base_path . 'pages/print_slips.php', 'permission_page' => 'students.php', 'icon' => 'fa-print'],
    ['label' => 'Print Exam Slips', 'keywords' => 'exam admit card', 'url' => $base_path . 'pages/exam_slips.php', 'icon' => 'fa-id-card'],
    ['label' => 'Print All Results', 'keywords' => 'marksheets result cards', 'url' => $base_path . 'pages/print_all_results.php', 'icon' => 'fa-file-lines'],
    ['label' => 'Attendance', 'keywords' => 'mark daily presence', 'url' => $base_path . 'pages/attendance.php', 'icon' => 'fa-clipboard-check'],
    ['label' => 'Attendance Records', 'keywords' => 'attendance report history', 'url' => $base_path . 'pages/attendance_view.php', 'icon' => 'fa-clipboard-list'],
    ['label' => 'Fees & Payments', 'keywords' => 'fee collection dues', 'url' => $base_path . 'pages/fees.php', 'icon' => 'fa-file-invoice-dollar'],
    ['label' => 'Certificates', 'keywords' => 'student documents transfer', 'url' => $base_path . 'pages/certificates.php', 'icon' => 'fa-certificate'],
    ['label' => 'Manage Classes', 'keywords' => 'class sections', 'url' => $base_path . 'pages/manage_classes.php', 'icon' => 'fa-chalkboard'],
    ['label' => 'Add Teacher', 'keywords' => 'staff teacher form', 'url' => $base_path . 'pages/teacher_form.php', 'icon' => 'fa-chalkboard-user'],
    ['label' => 'Parents', 'keywords' => 'guardian list', 'url' => $base_path . 'pages/parents.php', 'icon' => 'fa-people-roof'],
    ['label' => 'Backup & Restore', 'keywords' => 'backup data restore', 'url' => $base_path . 'pages/backup_restore.php', 'icon' => 'fa-database'],
    ['label' => 'Settings', 'keywords' => 'school configuration users', 'url' => $base_path . 'pages/settings.php', 'icon' => 'fa-cog'],
    ['label' => 'Inventory', 'keywords' => 'stock supplies assets', 'url' => $base_path . 'pages/inventory.php', 'icon' => 'fa-boxes-stacked'],
    ['label' => 'Expenses', 'keywords' => 'accounts spending', 'url' => $base_path . 'pages/expenses.php', 'icon' => 'fa-receipt'],
    ['label' => 'Results', 'keywords' => 'exam marks grades', 'url' => $base_path . 'pages/results.php', 'icon' => 'fa-chart-column']
];

if (isset($_SESSION['teacher_id'])) {
    $featureSearchItems[] = [
        'label' => 'My Profile',
        'keywords' => 'teacher account',
        'url' => $base_path . 'pages/teacher_profile.php?id=' . rawurlencode((string)$_SESSION['teacher_id']),
        'icon' => 'fa-user'
    ];
}

if (isParent()) {
    $featureSearchItems = [[
        'label' => 'Parent Portal',
        'keywords' => 'children attendance results notices',
        'url' => $base_path . 'pages/parent_portal.php',
        'icon' => 'fa-people-roof'
    ]];
}

$featureSearchItems = array_values(array_filter($featureSearchItems, function ($item) {
    $page = basename(parse_url($item['url'], PHP_URL_PATH));
    return canAccessPage($item['permission_page'] ?? $page);
}));

// Message Count & Profile Image Logic
$db_for_messages = new Database();
$headerSettings = $db_for_messages->getSchoolSettings();
$currentUserId = isSuperAdmin() ? 'admin' : (isset($_SESSION['teacher_id']) ? $_SESSION['teacher_id'] : null);
$unreadCount = 0;
$userProfileImage = null;

if (isset($_SESSION['user'])) {
    // 1. Get Unread Count
    $unreadCount = $db_for_messages->getUnreadMessageCount($currentUserId ?: 'admin');

    // 2. Resolve Profile Image
    // Priority: Session > Teacher Record > Default
    if (!empty($_SESSION['profile_image'])) {
        $cleanedPath = ltrim(str_replace('../', '', $_SESSION['profile_image']), '/');
        $userProfileImage = $base_path . $cleanedPath;
    }
    
    // Fallback for teachers if session was not updated yet
    if (!$userProfileImage && $currentUserId && $currentUserId !== 'admin') {
        $teacherRecord = $db_for_messages->getTeacher($currentUserId);
        if ($teacherRecord && !empty($teacherRecord['profile_image'])) {
            $cleanedPath = ltrim(str_replace('../', '', $teacherRecord['profile_image']), '/');
            $userProfileImage = $base_path . $cleanedPath;
        }
    }
}
?>
<?php
// Security headers
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Permissions-Policy: geolocation=(), microphone=(), camera=()");
// Content-Security-Policy (relaxed for CDN resources)
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdn.tailwindcss.com https://cdnjs.cloudflare.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com https://cdn.tailwindcss.com; font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com; img-src 'self' data: blob:; connect-src 'self'; frame-ancestors 'self';");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-Content-Type-Options" content="nosniff">
    <title><?php echo htmlspecialchars($headerSettings['school_name']); ?> - School Management System</title>
    <link rel="icon" type="image/x-icon" href="<?php echo $base_path; ?>assets/branding/favicon.ico">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        const APP_BASE_PATH = '<?php echo $base_path; ?>';
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        primary: '#15803d', // Green-700
                        secondary: '#f59e0b', // Amber-500
                        accent: '#166534', // Green-800
                    },
                    keyframes: {
                        swing: {
                            '0%, 100%': { transform: 'rotate(0deg)' },
                            '20%': { transform: 'rotate(15deg)' },
                            '40%': { transform: 'rotate(-10deg)' },
                            '60%': { transform: 'rotate(5deg)' },
                            '80%': { transform: 'rotate(-5deg)' },
                        }
                    },
                    animation: {
                        swing: 'swing 1s ease-in-out infinite',
                    }
                }
            }
        }
    </script>
    <style>
        /* Global Dark Mode Overrides for CDN Tailwind */
        .dark body { background-color: #030712 !important; color: #f3f4f6 !important; }
        .dark .bg-white { background-color: #111827 !important; }
        .dark .bg-gray-50 { background-color: #030712 !important; }
        .dark .text-gray-800, .dark .text-gray-900 { color: #f3f4f6 !important; }
        .dark .text-gray-700 { color: #d1d5db !important; }
        .dark .text-gray-600 { color: #9ca3af !important; }
        .dark .border-gray-100, .dark .border-gray-200, .dark .border-gray-300 { border-color: #1f2937 !important; }
        
        /* Interactive element fixes */
        .dark .hover\:bg-gray-50:hover { background-color: #1f2937 !important; }
        .dark .hover\:bg-indigo-50:hover { background-color: #312e81 !important; }
        .dark .shadow-sm, .dark .shadow-md, .dark .shadow-lg { box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.5), 0 2px 4px -1px rgba(0, 0, 0, 0.3) !important; }
        
        /* Table and Input fixes */
        .dark table { background-color: #111827 !important; }
        .dark th { background-color: #1f2937 !important; color: #e5e7eb !important; border-color: #374151 !important; }
        .dark td { border-color: #1f2937 !important; }
        .dark select, .dark input { background-color: #1f2937 !important; color: #f3f4f6 !important; border-color: #374151 !important; }

        /* Custom Fancy Scrollbar Styling */
        ::-webkit-scrollbar {
            width: 10px;
            height: 10px;
        }
        
        ::-webkit-scrollbar-track {
            background: rgba(241, 245, 249, 0.5); 
            border-radius: 5px;
        }
        
        .dark ::-webkit-scrollbar-track {
            background: rgba(17, 24, 39, 0.5); 
        }
        
        ::-webkit-scrollbar-thumb {
            background: linear-gradient(180deg, #4f46e5 0%, #15803d 100%); 
            border-radius: 5px;
            border: 2px solid transparent;
            background-clip: content-box;
        }
        
        .dark ::-webkit-scrollbar-thumb {
            background: linear-gradient(180deg, #6366f1 0%, #22c55e 100%); 
            border: 2px solid transparent;
            background-clip: content-box;
        }
        
        ::-webkit-scrollbar-thumb:hover {
            background: linear-gradient(180deg, #4338ca 0%, #166534 100%); 
            border: 2px solid transparent;
            background-clip: content-box;
        }
        
        .dark ::-webkit-scrollbar-thumb:hover {
            background: linear-gradient(180deg, #4f46e5 0%, #15803d 100%); 
            border: 2px solid transparent;
            background-clip: content-box;
        }

        #chat-widget-btn,
        #chat-widget-window {
            z-index: 60;
        }

        #chat-widget-window {
            visibility: hidden;
            opacity: 0;
            pointer-events: none;
            transform: translateY(1.25rem);
        }

        #chat-widget-window.open {
            visibility: visible;
            opacity: 1;
            pointer-events: auto;
            transform: translateY(0);
        }

        @media (max-width: 1023px) {
            #chat-widget-btn,
            #chat-widget-window {
                z-index: 100 !important;
            }

            #chat-widget-btn {
                touch-action: manipulation;
                -webkit-tap-highlight-color: transparent;
            }

            #chat-widget-window {
                left: 50%;
                right: auto;
                width: min(22rem, calc(100vw - 1.5rem));
                max-height: calc(100dvh - 6.5rem);
                transform: translate(-50%, 1.25rem);
            }

            #chat-widget-window.open {
                transform: translate(-50%, 0);
            }
        }

        @media (max-width: 767px) {
            html, body {
                max-width: 100%;
                overflow-x: hidden;
            }

            .main-content .grid.grid-cols-1 {
                justify-items: stretch;
            }

            .main-content .grid.grid-cols-1 > div {
                width: 100%;
                max-width: 32rem;
                margin-left: auto;
                margin-right: auto;
            }

            .main-content .dashboard-card-grid {
                justify-items: stretch;
            }

            .main-content .dashboard-card-grid > * {
                width: 100%;
                max-width: none;
            }

            .main-content form[class*="flex-col"] {
                width: 100%;
                align-items: center;
            }

            .main-content form[class*="flex-col"] > div {
                width: 100%;
                max-width: 20rem;
            }

            .main-content form[class*="flex-col"] input,
            .main-content form[class*="flex-col"] select,
            .main-content form[class*="flex-col"] textarea {
                width: 100%;
                min-width: 0;
            }

            .app-container,
            .main-content {
                min-width: 0;
                width: 100%;
            }

            .main-content {
                padding-bottom: calc(5.5rem + env(safe-area-inset-bottom));
            }

            .main-content > header {
                min-height: 3.5rem;
                padding: 0.65rem 0.75rem;
                margin-bottom: 0.75rem;
                gap: 0.5rem;
            }

            .main-content > header > div {
                gap: 0.5rem;
                min-width: 0;
            }

            .main-content > header #feature-search {
                width: clamp(7rem, 36vw, 12rem);
            }

            .main-content > header #feature-search input {
                font-size: 0.75rem;
                padding-top: 0.55rem;
                padding-bottom: 0.55rem;
            }

            .main-content > header #dark-mode-toggle {
                width: 2.5rem;
                height: 2.5rem;
                padding: 0;
                flex-shrink: 0;
            }

            .main-content > header .fa-bell {
                font-size: 1.1rem;
            }

            .main-content > header #user-menu-btn {
                gap: 0.25rem;
            }

            .main-content > header #user-menu-btn > div:last-of-type {
                width: 2.25rem;
                height: 2.25rem;
            }

            .main-content > div:not(#sidebar-overlay) {
                min-width: 0;
            }

            .main-content img,
            .main-content video,
            .main-content canvas {
                max-width: 100%;
            }

            .main-content table {
                display: block;
                width: 100%;
                max-width: 100%;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }

            .main-content .overflow-x-auto {
                max-width: 100%;
                -webkit-overflow-scrolling: touch;
            }

            .main-content input,
            .main-content select,
            .main-content textarea {
                max-width: 100%;
                font-size: 16px;
            }

            #chat-widget-btn {
                bottom: calc(5.25rem + env(safe-area-inset-bottom));
                right: 1rem;
            }

            #chat-widget-window {
                width: calc(100vw - 1.5rem);
                max-width: 22rem;
                height: min(31.25rem, calc(100dvh - 7rem));
                left: 50%;
                right: auto;
                bottom: calc(5.75rem + env(safe-area-inset-bottom));
                transform: translate(-50%, 1.25rem);
            }

            #chat-widget-window.open {
                transform: translate(-50%, 0);
            }

            #app-toast-container {
                bottom: calc(5.25rem + env(safe-area-inset-bottom));
            }

            .mobile-bottom-nav {
                position: fixed;
                right: 0;
                bottom: 0;
                left: 0;
                z-index: 35;
                display: grid;
                grid-template-columns: repeat(var(--mobile-nav-count), minmax(0, 1fr));
                gap: 0.2rem;
                padding: 0.4rem 0.5rem calc(0.4rem + env(safe-area-inset-bottom));
                border-top: 1px solid #e5e7eb;
                background: rgba(255, 255, 255, 0.96);
                box-shadow: 0 -8px 24px rgba(15, 23, 42, 0.08);
                -webkit-backdrop-filter: blur(14px);
                backdrop-filter: blur(14px);
            }

            .mobile-bottom-nav-item {
                display: flex;
                min-width: 0;
                min-height: 3.5rem;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                gap: 0.25rem;
                border: 0;
                border-radius: 0.8rem;
                background: transparent;
                color: #475569;
                font: inherit;
                font-size: 0.68rem;
                font-weight: 600;
                line-height: 1;
                text-decoration: none;
                cursor: pointer;
                -webkit-tap-highlight-color: transparent;
            }

            .mobile-bottom-nav-item i {
                font-size: 1.15rem;
            }

            .mobile-bottom-nav-item--primary {
                overflow: visible;
            }

            .mobile-bottom-nav-item--primary i {
                display: flex;
                width: 3.25rem;
                height: 3.25rem;
                flex: 0 0 3.25rem;
                align-items: center;
                justify-content: center;
                margin-top: -1.6rem;
                margin-bottom: -0.55rem;
                border: 3px solid #fff;
                border-radius: 9999px;
                background: #006b40;
                box-shadow: 0 4px 10px rgba(0, 64, 40, 0.24);
                color: #fff;
                font-size: 1.15rem;
            }

            .mobile-bottom-nav-item.active {
                color: #047857;
                background: #e7f5f1;
                box-shadow: inset 0 0 0 1px #b7e3d8;
            }

            .mobile-bottom-nav-item--primary.active {
                background: transparent;
                box-shadow: none;
            }

            .dark .mobile-bottom-nav {
                border-color: #1f2937;
                background: rgba(17, 24, 39, 0.96);
            }

            .dark .mobile-bottom-nav-item {
                color: #cbd5e1;
            }

            .dark .mobile-bottom-nav-item.active {
                color: #6ee7b7;
                background: #064e3b;
                box-shadow: inset 0 0 0 1px #047857;
            }

            .dark .mobile-bottom-nav-item--primary i {
                border-color: #111827;
            }
        }

        @media (max-width: 360px) {
            .mobile-bottom-nav {
                gap: 0.1rem;
                padding-right: 0.25rem;
                padding-left: 0.25rem;
            }

            .mobile-bottom-nav-item {
                font-size: 0.62rem;
            }
        }
    </style>
    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        // Capture initial URL before history.pushState mutates window.location.href
        window.__SMS_INITIAL_BASE_URL__ = window.__SMS_INITIAL_BASE_URL__ || window.location.href;
        // Immediate theme check to prevent flashing
        if (localStorage.getItem('theme') === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
        // Instant Keep-Alive Embed Mode detection (prevents duplicate chrome flash)
        if (window.self !== window.top || window.location.search.indexOf('sms_embed=1') !== -1) {
            document.documentElement.classList.add('sms-embed-mode');
        }
    </script>
    <style>
        /* Seamless embedded view inside the Zero-Loading Keep-Alive Shell */
        html.sms-embed-mode #sidebar,
        html.sms-embed-mode #sidebar-overlay,
        html.sms-embed-mode .main-content > header,
        html.sms-embed-mode .mobile-bottom-nav,
        html.sms-embed-mode #chat-widget-btn,
        html.sms-embed-mode #chat-widget-window,
        html.sms-embed-mode footer,
        html.sms-embed-mode #welcome-overlay {
            display: none !important;
        }
        html.sms-embed-mode .main-content {
            margin-left: 0 !important;
            padding-bottom: 1rem !important;
            min-height: 100vh !important;
        }
        html.sms-embed-mode body {
            overflow-x: hidden;
        }
        @media (max-width: 767px) {
            html.sms-embed-mode .main-content {
                padding-bottom: calc(5.5rem + env(safe-area-inset-bottom)) !important;
            }
        }
    </style>
</head>
<body class="dark:bg-gray-950 transition-colors duration-300">
    <div class="app-container flex min-h-screen bg-gray-50 dark:bg-gray-950">
        <?php if (isset($_SESSION['user'])): ?>
        <aside class="sidebar group w-64 bg-white dark:bg-gray-900 border-r border-gray-200 dark:border-gray-800 flex flex-col fixed h-full overflow-y-auto transition-all duration-300 z-50 md:translate-x-0 -translate-x-full [&.collapsed]:w-16" id="sidebar">
            <div class="brand min-h-[5rem] p-4 group-[.collapsed]:justify-center group-[.collapsed]:cursor-pointer border-b border-gray-200 dark:border-gray-800 flex items-center gap-3 bg-gray-50/50 dark:bg-gray-900/50">
                <?php 
                $logoRelPath = (!empty($headerSettings['school_logo']) && file_exists($base_path . $headerSettings['school_logo']))
                               ? $headerSettings['school_logo']
                               : 'assets/branding/logo.png';
                $logoUrl = $base_path . $logoRelPath;
                $logoVer = file_exists($logoUrl) ? filemtime($logoUrl) : '1';
                ?>
                <img src="<?php echo $logoUrl; ?>?v=<?php echo $logoVer; ?>" alt="Logo" class="w-10 h-10 object-contain drop-shadow-sm transition-transform group-hover:scale-105 flex-shrink-0">
                <div class="flex flex-col group-[.collapsed]:hidden">
                    <span class="text-sm font-black text-gray-800 dark:text-gray-100 uppercase tracking-tight leading-tight" title="<?php echo htmlspecialchars($headerSettings['school_name']); ?>">
                        <?php echo htmlspecialchars($headerSettings['school_name']); ?>
                    </span>
                    <span class="text-[10px] font-bold text-gray-500 dark:text-gray-500 uppercase tracking-widest mt-0.5">Management Portal</span>
                </div>
                <button id="sidebar-toggle" class="ml-auto text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors hidden md:block group-[.collapsed]:hidden p-1 rounded-md hover:bg-gray-200/50 dark:hover:bg-gray-800" title="Collapse Menu">
                    <i class="fas fa-chevron-left text-sm"></i>
                </button>
            </div>
            
<!-- Login Status Indicator Removed (Moved to Top Bar) -->
            <nav class="p-4 flex flex-col gap-2 group-[.collapsed]:p-2 group-[.collapsed]:items-center overflow-y-auto max-h-[calc(100vh-5rem)] custom-scrollbar">
                <!-- Dashboard -->
                <?php
                $isTeacherMenu = isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'teacher';
                $dashboardLink = $isTeacherMenu ? 'pages/teacher_dashboard.php' : 'index.php';
                $isDashboardActive = in_array(basename($_SERVER['PHP_SELF']), ['index.php', 'teacher_dashboard.php']);
                ?>
                <a href="<?php echo $base_path . $dashboardLink; ?>" class="flex items-center gap-3 px-4 py-3 rounded-lg text-gray-600 dark:text-gray-400 font-medium hover:bg-indigo-50 dark:hover:bg-indigo-900/40 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors w-full group-[.collapsed]:px-2 group-[.collapsed]:justify-center <?php echo $isDashboardActive ? 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-400' : ''; ?>" title="Dashboard">
                    <i class="fas fa-home w-5 text-center"></i> <span class="group-[.collapsed]:hidden">Dashboard</span>
                </a>

                <!-- Class Management -->
                <?php if (!isViewer() && !isset($_SESSION['teacher_id'])): ?>
                <div class="flex flex-col w-full group-[.collapsed]:items-center">
                    <button class="nav-dropdown-toggle w-full flex items-center justify-between px-4 py-3 rounded-lg text-gray-600 dark:text-gray-400 font-medium hover:bg-indigo-50 dark:hover:bg-indigo-900/40 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors group-[.collapsed]:px-2 group-[.collapsed]:justify-center <?php echo in_array(basename($_SERVER['PHP_SELF']), ['manage_classes.php']) ? 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-400' : ''; ?>" title="Class Management">
                        <div class="flex items-center gap-3">
                            <i class="fas fa-chalkboard w-5 text-center"></i> <span class="group-[.collapsed]:hidden whitespace-nowrap">Class Management</span>
                        </div>
                        <i class="fas fa-chevron-down text-xs transition-transform duration-200 group-[.collapsed]:hidden"></i>
                    </button>
                    <div class="hidden flex-col pl-4 mt-1 space-y-1 w-full group-[.collapsed]:hidden <?php echo in_array(basename($_SERVER['PHP_SELF']), ['manage_classes.php']) ? '!flex' : ''; ?>">
                         <a href="<?php echo $base_path; ?>pages/manage_classes.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'manage_classes.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-layer-group w-4 text-center"></i> Manage Classes
                        </a>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Students Dropdown -->
                <?php if ((isAdmin() || isSuperAdmin()) && !isViewer()): ?>
                <div class="flex flex-col w-full group-[.collapsed]:items-center">
                    <button class="nav-dropdown-toggle w-full flex items-center justify-between px-4 py-3 rounded-lg text-gray-600 dark:text-gray-400 font-medium hover:bg-indigo-50 dark:hover:bg-indigo-900/40 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors group-[.collapsed]:px-2 group-[.collapsed]:justify-center <?php echo in_array(basename($_SERVER['PHP_SELF']), ['students.php', 'student_form.php', 'promote_students.php', 'alumni.php', 'print_id_card.php']) ? 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-400' : ''; ?>" title="Students">
                        <div class="flex items-center gap-3">
                            <i class="fas fa-user-graduate w-5 text-center"></i> <span class="group-[.collapsed]:hidden">Students</span>
                        </div>
                        <i class="fas fa-chevron-down text-xs transition-transform duration-200 group-[.collapsed]:hidden"></i>
                    </button>
                    <div class="hidden flex-col pl-4 mt-1 space-y-1 w-full group-[.collapsed]:hidden <?php echo in_array(basename($_SERVER['PHP_SELF']), ['students.php', 'student_form.php', 'promote_students.php', 'alumni.php', 'print_id_card.php']) ? '!flex' : ''; ?>">
                        <a href="<?php echo $base_path; ?>pages/students.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'students.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-list w-4 text-center"></i> Student List
                        </a>
                        <a href="javascript:void(0)" onclick="openAdmissionModal()" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'student_form.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-plus-circle w-4 text-center"></i> Admission
                        </a>
                        <a href="<?php echo $base_path; ?>pages/promote_students.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'promote_students.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-graduation-cap w-4 text-center"></i> Promote Students
                        </a>
                        <a href="<?php echo $base_path; ?>pages/alumni.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'alumni.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-user-check w-4 text-center"></i> Alumni
                        </a>
                        <a href="<?php echo $base_path; ?>pages/print_id_card.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'print_id_card.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                           <i class="fas fa-id-badge w-4 text-center"></i> Print Identity Card
                       </a>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Fees Section -->
                <?php if ((isAdmin() || isSuperAdmin()) && !isViewer()): ?>
                <a href="<?php echo $base_path; ?>pages/fees.php" class="flex items-center gap-3 px-4 py-3 rounded-lg text-gray-600 dark:text-gray-400 font-medium hover:bg-indigo-50 dark:hover:bg-indigo-900/40 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors w-full group-[.collapsed]:px-2 group-[.collapsed]:justify-center <?php echo basename($_SERVER['PHP_SELF']) == 'fees.php' ? 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-400' : ''; ?>" title="Fees">
                    <i class="fas fa-file-invoice-dollar w-5 text-center"></i> <span class="group-[.collapsed]:hidden">Fees & Payments</span>
                </a>
                <?php endif; ?>

                <!-- Certificates -->
                <?php if ((isAdmin() || isSuperAdmin()) && !isViewer()): ?>
                <a href="<?php echo $base_path; ?>pages/certificates.php" class="flex items-center gap-3 px-4 py-3 rounded-lg text-gray-600 dark:text-gray-400 font-medium hover:bg-indigo-50 dark:hover:bg-indigo-900/40 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors w-full group-[.collapsed]:px-2 group-[.collapsed]:justify-center <?php echo basename($_SERVER['PHP_SELF']) == 'certificates.php' ? 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-400' : ''; ?>" title="Certificates">
                    <i class="fas fa-certificate w-5 text-center"></i> <span class="group-[.collapsed]:hidden">Certificates</span>
                </a>
                <?php endif; ?>

                <!-- Teachers Dropdown (Admin Only) -->
                <?php if ((isAdmin() || isSuperAdmin()) && !isViewer()): ?>
                <div class="flex flex-col w-full group-[.collapsed]:items-center">
                    <button class="nav-dropdown-toggle w-full flex items-center justify-between px-4 py-3 rounded-lg text-gray-600 dark:text-gray-400 font-medium hover:bg-indigo-50 dark:hover:bg-indigo-900/40 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors group-[.collapsed]:px-2 group-[.collapsed]:justify-center <?php echo in_array(basename($_SERVER['PHP_SELF']), ['teacher_form.php', 'teacher_profile.php', 'teacher_attendance.php', 'teacher_attendance_view.php']) ? 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-400' : ''; ?>" title="Teachers">
                        <div class="flex items-center gap-3">
                            <i class="fas fa-chalkboard-teacher w-5 text-center"></i> <span class="group-[.collapsed]:hidden">Teachers</span>
                        </div>
                        <i class="fas fa-chevron-down text-xs transition-transform duration-200 group-[.collapsed]:hidden"></i>
                    </button>
                    <div class="hidden flex-col pl-4 mt-1 space-y-1 w-full group-[.collapsed]:hidden <?php echo in_array(basename($_SERVER['PHP_SELF']), ['teacher_form.php', 'teacher_profile.php', 'teacher_attendance.php', 'teacher_attendance_view.php']) ? '!flex' : ''; ?>">
                        <a href="<?php echo $base_path; ?>pages/teacher_profile.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'teacher_profile.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-list w-4 text-center"></i> Teacher List
                        </a>
                        <a href="<?php echo $base_path; ?>pages/teacher_attendance.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'teacher_attendance.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-calendar-check w-4 text-center"></i> Mark Attendance
                        </a>
                        <a href="<?php echo $base_path; ?>pages/teacher_attendance_view.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'teacher_attendance_view.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-clipboard-user w-4 text-center"></i> Attendance Reports
                        </a>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Parents Dropdown (Admin Only) -->
                <?php if ((isAdmin() || isSuperAdmin()) && !isViewer()): ?>
                <div class="flex flex-col w-full group-[.collapsed]:items-center">
                    <button class="nav-dropdown-toggle w-full flex items-center justify-between px-4 py-3 rounded-lg text-gray-600 dark:text-gray-400 font-medium hover:bg-indigo-50 dark:hover:bg-indigo-900/40 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors group-[.collapsed]:px-2 group-[.collapsed]:justify-center <?php echo in_array(basename($_SERVER['PHP_SELF']), ['parents.php']) ? 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-400' : ''; ?>" title="Parents">
                        <div class="flex items-center gap-3">
                            <i class="fas fa-users w-5 text-center"></i> <span class="group-[.collapsed]:hidden">Parents</span>
                        </div>
                        <i class="fas fa-chevron-down text-xs transition-transform duration-200 group-[.collapsed]:hidden"></i>
                    </button>
                    <div class="hidden flex-col pl-4 mt-1 space-y-1 w-full group-[.collapsed]:hidden <?php echo in_array(basename($_SERVER['PHP_SELF']), ['parents.php']) ? '!flex' : ''; ?>">
                        <a href="<?php echo $base_path; ?>pages/parents.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'parents.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-list w-4 text-center"></i> Parents List
                        </a>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Attendance Dropdown -->
                <div class="flex flex-col w-full group-[.collapsed]:items-center">
                    <button class="nav-dropdown-toggle w-full flex items-center justify-between px-4 py-3 rounded-lg text-gray-600 dark:text-gray-400 font-medium hover:bg-indigo-50 dark:hover:bg-indigo-900/40 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors group-[.collapsed]:px-2 group-[.collapsed]:justify-center <?php echo in_array(basename($_SERVER['PHP_SELF']), ['attendance.php', 'attendance_view.php']) ? 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-400' : ''; ?>" title="Attendance">
                        <div class="flex items-center gap-3">
                            <i class="fas fa-calendar-check w-5 text-center"></i> <span class="group-[.collapsed]:hidden">Attendance</span>
                        </div>
                        <i class="fas fa-chevron-down text-xs transition-transform duration-200 group-[.collapsed]:hidden"></i>
                    </button>
                    <div class="hidden flex-col pl-4 mt-1 space-y-1 w-full group-[.collapsed]:hidden <?php echo in_array(basename($_SERVER['PHP_SELF']), ['attendance.php', 'attendance_view.php']) ? '!flex' : ''; ?>">
                        <?php if (!isViewer()): ?>
                        <a href="<?php echo $base_path; ?>pages/attendance.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'attendance.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-user-check w-4 text-center"></i> Mark Attendance
                        </a>
                        <?php endif; ?>
                        <a href="<?php echo $base_path; ?>pages/attendance_view.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'attendance_view.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-list-alt w-4 text-center"></i> Attendance Reports
                        </a>
                    </div>
                </div>

                <!-- Examination Dropdown -->
                <div class="flex flex-col w-full group-[.collapsed]:items-center">
                    <button class="nav-dropdown-toggle w-full flex items-center justify-between px-4 py-3 rounded-lg text-gray-600 dark:text-gray-400 font-medium hover:bg-indigo-50 dark:hover:bg-indigo-900/40 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors group-[.collapsed]:px-2 group-[.collapsed]:justify-center <?php echo in_array(basename($_SERVER['PHP_SELF']), ['results.php', 'view_results.php', 'exam_slips.php', 'exam_attendance.php', 'award_list.php', 'print_award_list.php', 'marking_award_list.php', 'print_marking_award_list.php']) ? 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-400' : ''; ?>" title="Examination">
                        <div class="flex items-center gap-3">
                            <i class="fas fa-poll w-5 text-center shrink-0"></i> <span class="group-[.collapsed]:hidden whitespace-nowrap">Examination</span>
                        </div>
                        <i class="fas fa-chevron-down text-xs transition-transform duration-200 group-[.collapsed]:hidden shrink-0"></i>
                    </button>
                    <div class="hidden flex-col pl-3 mt-1 space-y-1 w-full group-[.collapsed]:hidden <?php echo in_array(basename($_SERVER['PHP_SELF']), ['results.php', 'view_results.php', 'exam_slips.php', 'exam_attendance.php', 'award_list.php', 'print_award_list.php', 'marking_award_list.php', 'print_marking_award_list.php']) ? '!flex' : ''; ?>">
                        <!-- Marks Sub-dropdown -->
                        <div class="flex flex-col w-full">
                            <button type="button" class="nav-dropdown-toggle w-full flex items-center justify-between px-2.5 py-2 rounded-lg text-xs md:text-[13px] text-gray-500 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors whitespace-nowrap <?php echo in_array(basename($_SERVER['PHP_SELF']), ['results.php', 'view_results.php']) ? 'text-indigo-600 bg-gray-50 dark:text-indigo-400 dark:bg-gray-800 font-semibold' : ''; ?>" title="Marks">
                                <div class="flex items-center gap-2 whitespace-nowrap">
                                    <i class="fas fa-file-signature w-4 text-center shrink-0"></i> <span class="whitespace-nowrap font-medium">Marks</span>
                                </div>
                                <i class="fas fa-chevron-down text-[10px] transition-transform duration-200 shrink-0 ml-1"></i>
                            </button>
                            <div class="hidden flex-col pl-3 mt-1 space-y-1 w-full <?php echo in_array(basename($_SERVER['PHP_SELF']), ['results.php', 'view_results.php']) ? '!flex' : ''; ?>">
                                <?php if (!isViewer()): ?>
                                <a href="<?php echo $base_path; ?>pages/results.php" class="flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs text-gray-500 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors whitespace-nowrap <?php echo basename($_SERVER['PHP_SELF']) == 'results.php' ? 'text-indigo-600 bg-gray-50 dark:text-indigo-400 dark:bg-gray-800 font-semibold' : ''; ?>">
                                    <i class="fas fa-edit w-3.5 text-center shrink-0"></i> <span class="whitespace-nowrap">Enter Marks</span>
                                </a>
                                <?php endif; ?>
                                <a href="<?php echo $base_path; ?>pages/view_results.php" class="flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs text-gray-500 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors whitespace-nowrap <?php echo basename($_SERVER['PHP_SELF']) == 'view_results.php' ? 'text-indigo-600 bg-gray-50 dark:text-indigo-400 dark:bg-gray-800 font-semibold' : ''; ?>">
                                    <i class="fas fa-eye w-3.5 text-center shrink-0"></i> <span class="whitespace-nowrap">View Marks</span>
                                </a>
                            </div>
                        </div>

                        <!-- Print Examination Stuff Sub-dropdown -->
                        <?php if (!isViewer() && !isset($_SESSION['teacher_id'])): ?>
                        <div class="flex flex-col w-full">
                            <button type="button" class="nav-dropdown-toggle w-full flex items-center justify-between px-2.5 py-2 rounded-lg text-xs md:text-[13px] text-gray-500 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors whitespace-nowrap <?php echo in_array(basename($_SERVER['PHP_SELF']), ['exam_slips.php', 'exam_attendance.php', 'award_list.php', 'print_award_list.php', 'marking_award_list.php', 'print_marking_award_list.php']) ? 'text-indigo-600 bg-gray-50 dark:text-indigo-400 dark:bg-gray-800 font-semibold' : ''; ?>" title="Print Examination Stuff">
                                <div class="flex items-center gap-2 whitespace-nowrap">
                                    <i class="fas fa-print w-4 text-center shrink-0"></i> <span class="whitespace-nowrap font-medium">Print Examination Stuff</span>
                                </div>
                                <i class="fas fa-chevron-down text-[10px] transition-transform duration-200 shrink-0 ml-1"></i>
                            </button>
                            <div class="hidden flex-col pl-3 mt-1 space-y-1 w-full <?php echo in_array(basename($_SERVER['PHP_SELF']), ['exam_slips.php', 'exam_attendance.php', 'award_list.php', 'print_award_list.php', 'marking_award_list.php', 'print_marking_award_list.php']) ? '!flex' : ''; ?>">
                                <a href="<?php echo $base_path; ?>pages/exam_slips.php" class="flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs text-gray-500 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors whitespace-nowrap <?php echo basename($_SERVER['PHP_SELF']) == 'exam_slips.php' ? 'text-indigo-600 bg-gray-50 dark:text-indigo-400 dark:bg-gray-800 font-semibold' : ''; ?>">
                                    <i class="fas fa-id-card w-3.5 text-center shrink-0"></i> <span class="whitespace-nowrap">Print Exam Slips</span>
                                </a>
                                <a href="<?php echo $base_path; ?>pages/exam_attendance.php" class="flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs text-gray-500 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors whitespace-nowrap <?php echo basename($_SERVER['PHP_SELF']) == 'exam_attendance.php' ? 'text-indigo-600 bg-gray-50 dark:text-indigo-400 dark:bg-gray-800 font-semibold' : ''; ?>">
                                    <i class="fas fa-clipboard-list w-3.5 text-center shrink-0"></i> <span class="whitespace-nowrap">Examination Attendance</span>
                                </a>
                                <a href="<?php echo $base_path; ?>pages/award_list.php" class="flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs text-gray-500 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors whitespace-nowrap <?php echo in_array(basename($_SERVER['PHP_SELF']), ['award_list.php', 'print_award_list.php']) ? 'text-indigo-600 bg-gray-50 dark:text-indigo-400 dark:bg-gray-800 font-semibold' : ''; ?>">
                                    <i class="fas fa-file-signature w-3.5 text-center shrink-0"></i> <span class="whitespace-nowrap">Award List</span>
                                </a>
                                <a href="<?php echo $base_path; ?>pages/marking_award_list.php" class="flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs text-gray-500 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors whitespace-nowrap <?php echo in_array(basename($_SERVER['PHP_SELF']), ['marking_award_list.php', 'print_marking_award_list.php']) ? 'text-indigo-600 bg-gray-50 dark:text-indigo-400 dark:bg-gray-800 font-semibold' : ''; ?>">
                                    <i class="fas fa-table-list w-3.5 text-center shrink-0"></i> <span class="whitespace-nowrap">Marking Award List</span>
                                </a>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Book Bank -->
                <?php if (!isset($_SESSION['teacher_id'])): ?>
                <a href="<?php echo $base_path; ?>pages/book_bank.php" class="flex items-center gap-3 px-4 py-3 rounded-lg text-gray-600 font-medium hover:bg-indigo-50 hover:text-indigo-600 transition-colors w-full group-[.collapsed]:px-2 group-[.collapsed]:justify-center <?php echo in_array(basename($_SERVER['PHP_SELF']), ['book_bank.php', 'book_bank_actions.php']) ? 'bg-indigo-50 text-indigo-600' : ''; ?>" title="Book Bank">
                    <i class="fas fa-book w-5 text-center"></i> <span class="group-[.collapsed]:hidden">Book Bank</span>
                </a>
                <?php endif; ?>

                <!-- Inventory Dropdown -->
                <?php if (!isset($_SESSION['teacher_id'])): ?>
                <div class="flex flex-col w-full group-[.collapsed]:items-center">
                    <button class="nav-dropdown-toggle w-full flex items-center justify-between px-4 py-3 rounded-lg text-gray-600 font-medium hover:bg-indigo-50 hover:text-indigo-600 transition-colors group-[.collapsed]:px-2 group-[.collapsed]:justify-center <?php echo in_array(basename($_SERVER['PHP_SELF']), ['inventory.php', 'inventory_form.php', 'categories.php', 'dead_stock.php']) ? 'bg-indigo-50 text-indigo-600' : ''; ?>" title="Inventory">
                        <div class="flex items-center gap-3">
                            <i class="fas fa-boxes w-5 text-center"></i> <span class="group-[.collapsed]:hidden">Inventory</span>
                        </div>
                        <i class="fas fa-chevron-down text-xs transition-transform duration-200 group-[.collapsed]:hidden"></i>
                    </button>
                    <div class="hidden flex-col pl-4 mt-1 space-y-1 w-full group-[.collapsed]:hidden <?php echo in_array(basename($_SERVER['PHP_SELF']), ['inventory.php', 'inventory_form.php', 'categories.php', 'dead_stock.php']) ? '!flex' : ''; ?>">
                        <a href="<?php echo $base_path; ?>pages/inventory.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'inventory.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-list w-4 text-center"></i> Dashboard
                        </a>
                        <?php if (!isViewer()): ?>
                        <a href="<?php echo $base_path; ?>pages/inventory_form.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'inventory_form.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-plus-circle w-4 text-center"></i> Add Item
                        </a>
                        <a href="<?php echo $base_path; ?>pages/categories.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'categories.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-tags w-4 text-center"></i> Categories
                        </a>
                        <a href="<?php echo $base_path; ?>pages/dead_stock.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'dead_stock.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-book-dead w-4 text-center"></i> Dead Stock
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Expense Dropdown -->
                <?php if (!isset($_SESSION['teacher_id'])): ?>
                <div class="flex flex-col w-full group-[.collapsed]:items-center">
                    <button class="nav-dropdown-toggle w-full flex items-center justify-between px-4 py-3 rounded-lg text-gray-600 font-medium hover:bg-indigo-50 hover:text-indigo-600 transition-colors group-[.collapsed]:px-2 group-[.collapsed]:justify-center <?php echo in_array(basename($_SERVER['PHP_SELF']), ['expenses.php', 'expense_form.php', 'expense_categories.php']) ? 'bg-indigo-50 text-indigo-600' : ''; ?>" title="Expenses">
                        <div class="flex items-center gap-3">
                            <i class="fas fa-money-bill-wave w-5 text-center"></i> <span class="group-[.collapsed]:hidden">Expenses</span>
                        </div>
                        <i class="fas fa-chevron-down text-xs transition-transform duration-200 group-[.collapsed]:hidden"></i>
                    </button>
                    <div class="hidden flex-col pl-4 mt-1 space-y-1 w-full group-[.collapsed]:hidden <?php echo in_array(basename($_SERVER['PHP_SELF']), ['expenses.php', 'expense_form.php', 'expense_categories.php']) ? '!flex' : ''; ?>">
                        <a href="<?php echo $base_path; ?>pages/expenses.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'expenses.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-list w-4 text-center"></i> All Expenses
                        </a>
                        <?php if (!isViewer()): ?>
                        <a href="<?php echo $base_path; ?>pages/expense_form.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'expense_form.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-plus-circle w-4 text-center"></i> Add Expense
                        </a>
                        <a href="<?php echo $base_path; ?>pages/expense_categories.php" class="flex items-center gap-3 px-4 py-2 rounded-lg text-sm text-gray-500 hover:text-indigo-600 hover:bg-gray-50 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'expense_categories.php' ? 'text-indigo-600 bg-gray-50' : ''; ?>">
                            <i class="fas fa-tags w-4 text-center"></i> Categories
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Messages -->
                <a href="<?php echo $base_path; ?>pages/messages.php" class="flex items-center gap-3 px-4 py-3 rounded-lg text-gray-600 font-medium hover:bg-indigo-50 hover:text-indigo-600 transition-colors w-full group-[.collapsed]:px-2 group-[.collapsed]:justify-center <?php echo basename($_SERVER['PHP_SELF']) == 'messages.php' ? 'bg-indigo-50 text-indigo-600' : ''; ?>" title="Messages">
                    <i class="fas fa-comments w-5 text-center"></i> <span class="group-[.collapsed]:hidden">Messages</span>
                    <?php if ($unreadCount > 0): ?>
                    <span class="ml-auto bg-red-500 text-white text-xs px-2 py-1 rounded-full group-[.collapsed]:absolute group-[.collapsed]:top-0 group-[.collapsed]:right-0"><?php echo $unreadCount; ?></span>
                    <?php endif; ?>
                </a>

                <!-- Assign User Role & Extras (Admin Only) -->
                <?php if ((isAdmin() || isSuperAdmin()) && !isViewer()): ?>

                
                <a href="<?php echo $base_path; ?>pages/backup_restore.php" class="flex items-center gap-3 px-4 py-3 rounded-lg text-gray-600 dark:text-gray-400 font-medium hover:bg-indigo-50 dark:hover:bg-indigo-900/40 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors w-full group-[.collapsed]:px-2 group-[.collapsed]:justify-center <?php echo in_array(basename($_SERVER['PHP_SELF']), ['backup_restore.php', 'reset_app.php']) ? 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-400' : ''; ?>" title="Backup and Restore">
                    <i class="fas fa-database w-5 text-center"></i> <span class="group-[.collapsed]:hidden">Backup and Restore</span>
                </a>

                <a href="<?php echo $base_path; ?>pages/settings.php" class="flex items-center gap-3 px-4 py-3 rounded-lg text-gray-600 dark:text-gray-400 font-medium hover:bg-indigo-50 dark:hover:bg-indigo-900/40 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors w-full group-[.collapsed]:px-2 group-[.collapsed]:justify-center <?php echo basename($_SERVER['PHP_SELF']) == 'settings.php' ? 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-400' : ''; ?>" title="Settings">
                    <i class="fas fa-cog w-5 text-center"></i> <span class="group-[.collapsed]:hidden">Settings</span>
                </a>
                <?php endif; ?>

                </a>
            </nav>
        </aside>
        <?php endif; ?>
        
        <!-- Mobile Overlay -->
        <div id="sidebar-overlay" class="fixed inset-0 bg-black bg-opacity-50 z-40 hidden md:hidden"></div>

        <main class="main-content flex-1 min-w-0 max-w-full overflow-x-hidden <?php echo isset($_SESSION['user']) ? 'md:ml-64' : 'md:ml-0'; ?> transition-all duration-300 dark:bg-gray-950">
            <!-- Top Navigation Bar -->
            <header class="bg-white dark:bg-gray-900 shadow-sm border-b border-gray-200 dark:border-gray-800 px-4 py-4 mb-6 md:px-8 md:mb-8 flex justify-between items-center sticky top-0 z-30">
                <div class="flex items-center gap-3 md:gap-4">
                    <?php if (isset($_SESSION['user'])): ?>
                    <button id="mobile-menu-btn" class="md:hidden text-gray-600 hover:text-indigo-600 transition-colors p-1">
                        <i class="fas fa-bars text-xl"></i>
                    </button>
                    <div id="feature-search" class="relative w-36 sm:w-56 md:w-64">
                        <label for="feature-search-input" class="sr-only">Search application features</label>
                        <div class="relative">
                            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none"></i>
                            <input id="feature-search-input" type="search" autocomplete="off" role="combobox"
                                aria-autocomplete="list" aria-expanded="false" aria-controls="feature-search-results"
                                placeholder="Search features..." class="w-full rounded-lg border border-gray-200 bg-gray-50 py-2 pl-9 pr-3 text-sm text-gray-700 placeholder-gray-400 outline-none transition focus:border-indigo-400 focus:bg-white focus:ring-2 focus:ring-indigo-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100 dark:focus:bg-gray-900">
                        </div>
                        <div id="feature-search-results" role="listbox" class="absolute left-0 right-0 top-full mt-2 hidden max-h-80 overflow-y-auto rounded-xl border border-gray-100 bg-white p-1 shadow-xl dark:border-gray-700 dark:bg-gray-800"></div>
                        <script type="application/json" id="feature-search-data"><?php echo json_encode($featureSearchItems, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?></script>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="flex items-center gap-4 md:gap-6">
                    <!-- Dark Mode Toggle -->
                    <button id="dark-mode-toggle" class="relative p-2 text-gray-500 hover:text-indigo-600 transition-colors bg-gray-100 dark:bg-gray-800 rounded-lg flex items-center justify-center border border-gray-200 dark:border-gray-700" title="Toggle Dark Mode">
                        <i id="theme-icon-moon" class="fas fa-moon text-lg block dark:hidden"></i>
                        <i id="theme-icon-sun" class="fas fa-sun text-lg hidden dark:block text-yellow-400"></i>
                    </button>

                    <?php if (isset($_SESSION['user'])): ?>
                    <!-- Notifications -->
                    <a href="<?php echo $base_path; ?>pages/messages.php" class="relative text-gray-500 hover:text-indigo-600 transition-colors group" title="Messages">
                        <i class="fas fa-bell text-xl group-hover:animate-swing"></i>
                        <?php if ($unreadCount > 0): ?>
                            <span class="absolute -top-1 -right-1 bg-red-500 text-white text-xs font-bold px-1.5 py-0.5 rounded-full border-2 border-white animate-pulse">
                                <?php echo $unreadCount; ?>
                            </span>
                        <?php endif; ?>
                    </a>
                    <?php endif; ?>


                    <?php if (isset($_SESSION['user'])): ?>
                    <!-- User Profile Dropdown -->
                    <div class="relative group">
                        <button id="user-menu-btn" class="flex items-center gap-2 md:gap-3 focus:outline-none">
                            <div class="text-right hidden md:block">
                                <div class="text-[10px] font-black text-indigo-500 dark:text-indigo-400 uppercase tracking-widest leading-none mb-1">
                                    <?php echo $timeGreeting; ?>, Welcome
                                </div>
                                <div class="text-sm font-black text-gray-800 dark:text-gray-100 leading-tight">
                                    <?php echo htmlspecialchars($username); ?>
                                </div>
                            </div>
                            <div class="w-8 h-8 md:w-10 md:h-10 bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-400 rounded-full flex items-center justify-center font-black border-2 border-white dark:border-gray-800 shadow-sm transition-all group-hover:scale-110 group-hover:border-indigo-200 overflow-hidden shrink-0">
                                <?php if (!empty($userProfileImage)): ?>
                                    <?php $profileImgVer = file_exists($userProfileImage) ? filemtime($userProfileImage) : '1'; ?>
                                    <img src="<?php echo htmlspecialchars($userProfileImage); ?>?v=<?php echo $profileImgVer; ?>" alt="Profile" class="w-full h-full object-cover">
                                <?php else: ?>
                                    <i class="fas fa-user text-lg md:text-xl"></i>
                                <?php endif; ?>
                            </div>
                            <i class="fas fa-chevron-down text-xs text-gray-400 group-hover:text-indigo-600 dark:group-hover:text-indigo-400 transition-colors hidden sm:block"></i>
                        </button>

                        <!-- Dropdown Menu -->
                        <div id="user-menu-dropdown" class="absolute right-0 mt-2 w-48 bg-white dark:bg-gray-800 rounded-lg shadow-lg border border-gray-100 dark:border-gray-700 py-1 hidden group-hover:block hover:block transition-all transform origin-top-right z-50">
                            <div class="px-4 py-3 border-b border-gray-50 dark:border-gray-700 md:hidden">
                                <div class="text-[10px] font-black text-indigo-500 uppercase tracking-widest leading-none mb-1"><?php echo $timeGreeting; ?>, Welcome</div>
                                <div class="text-sm font-black text-gray-800 dark:text-white"><?php echo htmlspecialchars($username); ?></div>
                                <div class="text-xs text-gray-500 dark:text-gray-400"><?php echo getUserRoleBadge(); ?></div>
                            </div>
                            
                            <?php if (isset($_SESSION['teacher_id'])): ?>
                                <a href="<?php echo $base_path; ?>pages/teacher_profile.php?id=<?php echo $_SESSION['teacher_id']; ?>" class="block px-4 py-2 text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600">
                                    <i class="fas fa-user mr-2 w-4"></i> My Profile
                                </a>
                            <?php endif; ?>
                            
                            <a href="<?php echo $base_path; ?>pages/messages.php" class="block px-4 py-2 text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600">
                                <i class="fas fa-envelope mr-2 w-4"></i> Messages
                                <?php if ($unreadCount > 0): ?>
                                    <span class="ml-auto text-xs bg-red-100 text-red-600 px-1.5 py-0.5 rounded-full"><?php echo $unreadCount; ?></span>
                                <?php endif; ?>
                            </a>
                            <a href="<?php echo $base_path; ?>pages/students.php" class="block px-4 py-2 text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600">
                                <i class="fas fa-user-graduate mr-2 w-4"></i> Student List
                            </a>
                            <a href="<?php echo $base_path; ?>pages/attendance.php" class="block px-4 py-2 text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600">
                                <i class="fas fa-clipboard-check mr-2 w-4"></i> Attendance
                            </a>
                            <a href="<?php echo $base_path; ?>pages/backup_restore.php" class="block px-4 py-2 text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600">
                                <i class="fas fa-database mr-2 w-4"></i> Backup &amp; Restore
                            </a>
                            
                            <a href="<?php echo $base_path; ?>pages/settings.php" class="block px-4 py-2 text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600">
                                <i class="fas fa-cog mr-2 w-4"></i> Settings
                            </a>
                            
                            <div class="border-t border-gray-100 my-1"></div>
                            
                            <a href="<?php echo $base_path; ?>logout.php" class="block px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                                <i class="fas fa-sign-out-alt mr-2 w-4"></i> Logout
                            </a>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="flex items-center gap-3">
                        <a href="<?php echo $base_path; ?>login.php" class="px-4 py-2 bg-indigo-600 text-white text-sm font-bold rounded-lg hover:bg-indigo-700 transition-colors">
                            <i class="fas fa-sign-in-alt mr-2"></i> Login
                        </a>
                    </div>
                    <?php endif; ?>
                </div>
            </header>
            
            <!-- Page Content Wrapper -->
            <div id="app-page-content" class="px-4 py-4 md:px-8 md:py-6">
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const featureSearchInput = document.getElementById('feature-search-input');
            const featureSearchResults = document.getElementById('feature-search-results');
            const featureSearchData = document.getElementById('feature-search-data');
            if (featureSearchInput && featureSearchResults && featureSearchData) {
                const features = JSON.parse(featureSearchData.textContent);
                let activeResultIndex = -1;

                function renderFeatureResults() {
                    const query = featureSearchInput.value.trim().toLocaleLowerCase();
                    const matches = features
                        .filter(feature => {
                            if (!query) return true;
                            const searchableText = `${feature.label} ${feature.keywords}`.toLocaleLowerCase();
                            return query.split(/\s+/).every(term => searchableText.includes(term));
                        })
                        .slice(0, 8);
                    featureSearchResults.replaceChildren();
                    activeResultIndex = -1;

                    if (matches.length === 0) {
                        const emptyMessage = document.createElement('div');
                        emptyMessage.className = 'px-3 py-3 text-sm text-gray-500 dark:text-gray-400';
                        emptyMessage.textContent = 'No matching features found.';
                        featureSearchResults.appendChild(emptyMessage);
                    } else {
                        matches.forEach((feature, index) => {
                            const link = document.createElement('a');
                            try {
                                const resolved = new URL(feature.url, window.__SMS_INITIAL_BASE_URL__ || window.location.href);
                                link.href = resolved.pathname + resolved.search + resolved.hash;
                            } catch (_) {
                                link.href = feature.url;
                            }
                            link.id = `feature-search-option-${index}`;
                            link.setAttribute('role', 'option');
                            link.setAttribute('aria-selected', 'false');
                            link.className = 'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-700 focus:bg-indigo-50 focus:outline-none dark:text-gray-200 dark:hover:bg-gray-700 dark:hover:text-indigo-300';

                            const icon = document.createElement('i');
                            icon.className = `fas ${feature.icon} w-4 text-center text-indigo-500`;
                            icon.setAttribute('aria-hidden', 'true');

                            const label = document.createElement('span');
                            label.textContent = feature.label;
                            link.append(icon, label);
                            link.addEventListener('mouseenter', () => setActiveResult(index));
                            featureSearchResults.appendChild(link);
                        });
                    }

                    featureSearchResults.classList.remove('hidden');
                    featureSearchInput.setAttribute('aria-expanded', 'true');
                }

                function setActiveResult(index) {
                    const options = featureSearchResults.querySelectorAll('[role="option"]');
                    options.forEach((option, optionIndex) => {
                        const isActive = optionIndex === index;
                        option.setAttribute('aria-selected', isActive ? 'true' : 'false');
                        option.classList.toggle('bg-indigo-50', isActive);
                        option.classList.toggle('dark:bg-gray-700', isActive);
                    });
                    activeResultIndex = index;
                    if (options[index]) {
                        featureSearchInput.setAttribute('aria-activedescendant', options[index].id);
                    } else {
                        featureSearchInput.removeAttribute('aria-activedescendant');
                    }
                }

                function closeFeatureResults() {
                    featureSearchResults.classList.add('hidden');
                    featureSearchInput.setAttribute('aria-expanded', 'false');
                    featureSearchInput.removeAttribute('aria-activedescendant');
                    activeResultIndex = -1;
                }

                featureSearchInput.addEventListener('focus', renderFeatureResults);
                featureSearchInput.addEventListener('input', renderFeatureResults);
                featureSearchInput.addEventListener('keydown', function(event) {
                    const options = featureSearchResults.querySelectorAll('[role="option"]');
                    if (event.key === 'ArrowDown' && !featureSearchResults.classList.contains('hidden')) {
                        event.preventDefault();
                        setActiveResult(Math.min(activeResultIndex + 1, options.length - 1));
                    } else if (event.key === 'ArrowUp' && !featureSearchResults.classList.contains('hidden')) {
                        event.preventDefault();
                        setActiveResult(Math.max(activeResultIndex - 1, 0));
                    } else if (event.key === 'Enter' && !featureSearchResults.classList.contains('hidden')) {
                        const destination = options[activeResultIndex >= 0 ? activeResultIndex : 0];
                        if (destination) {
                            event.preventDefault();
                            closeFeatureResults();
                            if (window.SMSPreloader && typeof window.SMSPreloader.navigate === 'function') {
                                window.SMSPreloader.navigate(destination.href);
                            } else {
                                window.location.href = destination.href;
                            }
                        }
                    } else if (event.key === 'Escape') {
                        closeFeatureResults();
                        featureSearchInput.blur();
                    }
                });

                document.addEventListener('click', function(event) {
                    if (!document.getElementById('feature-search').contains(event.target)) {
                        closeFeatureResults();
                    }
                });
            }

            // Sidebar Collapse Logic
            const sidebar = document.getElementById('sidebar');
            const mainContent = document.querySelector('.main-content');
            const toggleBtn = document.getElementById('sidebar-toggle');
            const brandSection = document.querySelector('.brand');
            
            // Load saved state from localStorage
            const isCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
            if (isCollapsed) {
                setSidebarState(true);
            }
            
            // Toggle button click (only for collapsing since it's hidden when collapsed)
            if (toggleBtn) {
                toggleBtn.addEventListener('click', function(e) {
                    e.stopPropagation(); // Prevent triggering brand click
                    const currentlyCollapsed = sidebar.classList.contains('collapsed');
                    setSidebarState(!currentlyCollapsed);
                });
            }

            // Brand section click to expand
            if (brandSection) {
                brandSection.addEventListener('click', function() {
                    if (sidebar.classList.contains('collapsed')) {
                        setSidebarState(false);
                    }
                });
            }
            
            function setSidebarState(collapsed) {
                if (collapsed) {
                    sidebar.classList.add('collapsed');
                    mainContent.classList.remove('md:ml-64');
                    mainContent.classList.add('md:ml-16');
                    localStorage.setItem('sidebarCollapsed', 'true');
                } else {
                    sidebar.classList.remove('collapsed');
                    mainContent.classList.remove('md:ml-16');
                    mainContent.classList.add('md:ml-64');
                    localStorage.setItem('sidebarCollapsed', 'false');
                }
            }
            
            // Dropdown Logic
            const toggles = document.querySelectorAll('.nav-dropdown-toggle');
            
            toggles.forEach(toggle => {
                toggle.addEventListener('click', function(e) {
                    e.stopPropagation();
                    // If sidebar is collapsed, expand it first
                    if (sidebar && sidebar.classList.contains('collapsed')) {
                        setSidebarState(false);
                    }

                    const submenu = this.nextElementSibling;
                    const chevron = this.querySelector('.fa-chevron-down');
                    
                    if (submenu) {
                        if (submenu.classList.contains('!flex')) {
                            submenu.classList.remove('!flex');
                            submenu.classList.add('hidden');
                            submenu.classList.remove('flex');
                        } else if (submenu.classList.contains('hidden')) {
                            submenu.classList.remove('hidden');
                            submenu.classList.add('flex');
                        } else {
                            submenu.classList.add('hidden');
                            submenu.classList.remove('flex');
                        }
                        
                        // Rotate chevron
                        if (chevron) {
                            const isOpen = submenu.classList.contains('flex') || submenu.classList.contains('!flex');
                            chevron.style.transform = isOpen ? 'rotate(180deg)' : 'rotate(0deg)';
                        }
                    }
                });
                
                // Set initial chevron state
                const submenu = toggle.nextElementSibling;
                if (submenu && (!submenu.classList.contains('hidden') || submenu.classList.contains('!flex'))) {
                    const chevron = toggle.querySelector('.fa-chevron-down');
                    if (chevron) chevron.style.transform = 'rotate(180deg)';
                }
            });

            // Mobile Sidebar Logic
            const overlay = document.getElementById('sidebar-overlay');
            const btn = document.getElementById('mobile-menu-btn');
            const mobileMoreBtn = document.getElementById('mobile-more-btn');

            if (btn) {
                btn.addEventListener('click', () => {
                    sidebar.classList.remove('-translate-x-full');
                    overlay.classList.remove('hidden');
                });
            }

            if (mobileMoreBtn && btn) {
                mobileMoreBtn.addEventListener('click', () => btn.click());
            }

            if (overlay) {
                overlay.addEventListener('click', () => {
                    sidebar.classList.add('-translate-x-full');
                    overlay.classList.add('hidden');
                });
            }
            
            // User Dropdown Click Logic
            const userMenuBtn = document.getElementById('user-menu-btn');
            const userMenuDropdown = document.getElementById('user-menu-dropdown');

            if (userMenuBtn && userMenuDropdown) {
                userMenuBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    userMenuDropdown.classList.toggle('hidden');
                });

                // Close on outside click
                document.addEventListener('click', function(e) {
                    if (!userMenuBtn.contains(e.target) && !userMenuDropdown.contains(e.target)) {
                        userMenuDropdown.classList.add('hidden');
                    }
                });
            }

            // Dark Mode Toggle Logic
            const darkModeToggle = document.getElementById('dark-mode-toggle');
            if (darkModeToggle) {
                darkModeToggle.addEventListener('click', () => {
                    const isDark = document.documentElement.classList.toggle('dark');
                    localStorage.setItem('theme', isDark ? 'dark' : 'light');
                });
            }
        });
    </script>
