            </div> <!-- End Page Content Wrapper -->
            <footer class="mt-8 py-6 text-center text-sm text-gray-500 border-t border-gray-200">
                <p>Application created by <a href="<?php echo $base_path; ?>pages/developer_bio.php" class="font-semibold text-indigo-600 hover:text-indigo-800 transition-colors">Abdul Rafay Qazi</a> and all rights reserved 2025 &copy;</p>
                <div class="mt-2 flex justify-center gap-4">
                    <a href="mailto:abdulrafehqazi@gmail.com" class="text-indigo-500 hover:text-indigo-700 hover:underline flex items-center gap-1">
                        <i class="fas fa-envelope"></i> Contact Developer
                    </a>
                </div>
            </footer>

            <?php if (isset($_SESSION['user']) && !isParent()): ?>
                <?php
                $currentPage = basename($_SERVER['PHP_SELF']);
                $mobileNavCandidates = [
                    [
                        'label' => 'Dashboard',
                        'icon' => 'fa-house',
                        'url' => $base_path . $dashboardLink,
                        'pages' => ['index.php', 'teacher_dashboard.php']
                    ]
                ];
                if (canAccessPage('students.php')) {
                    $mobileNavCandidates[] = [
                        'label' => 'Students',
                        'icon' => 'fa-graduation-cap',
                        'url' => $base_path . 'pages/students.php',
                        'pages' => ['students.php', 'student_form.php', 'quick_admission.php', 'student_profile.php', 'promote_students.php', 'alumni.php']
                    ];
                }
                $attendancePage = $isTeacherMenu
                    ? 'teacher_attendance.php'
                    : (canAccessPage('attendance.php') ? 'attendance.php' : 'attendance_view.php');
                if (canAccessPage($attendancePage)) {
                    $mobileNavCandidates[] = [
                        'label' => 'Attendance',
                        'icon' => 'fa-qrcode',
                        'url' => $base_path . 'pages/' . $attendancePage,
                        'pages' => ['attendance.php', 'attendance_view.php', 'attendance_details.php', 'teacher_attendance.php', 'teacher_attendance_view.php']
                    ];
                }
                if (canAccessPage('fees.php')) {
                    $mobileNavCandidates[] = [
                        'label' => 'Fees',
                        'icon' => 'fa-money-bill-wave',
                        'url' => $base_path . 'pages/fees.php',
                        'pages' => ['fees.php', 'print_fee_collection_report.php', 'print_fee_history.php', 'print_alumni_fees_report.php']
                    ];
                }
                $mobileNavItems = $mobileNavCandidates;
                ?>
                <nav class="mobile-bottom-nav md:hidden" style="--mobile-nav-count: <?php echo count($mobileNavItems) + 1; ?>" aria-label="Quick navigation">
                    <?php foreach ($mobileNavItems as $mobileNavItem): ?>
                        <?php $isMobileNavActive = in_array($currentPage, $mobileNavItem['pages'], true); ?>
                        <a href="<?php echo htmlspecialchars($mobileNavItem['url']); ?>"
                           class="mobile-bottom-nav-item <?php echo $isMobileNavActive ? 'active' : ''; ?> <?php echo $mobileNavItem['label'] === 'Attendance' ? 'mobile-bottom-nav-item--primary' : ''; ?>"
                           <?php echo $isMobileNavActive ? 'aria-current="page"' : ''; ?>>
                            <i class="fas <?php echo htmlspecialchars($mobileNavItem['icon']); ?>" aria-hidden="true"></i>
                            <span><?php echo htmlspecialchars($mobileNavItem['label']); ?></span>
                        </a>
                    <?php endforeach; ?>
                    <button id="mobile-more-btn" class="mobile-bottom-nav-item" type="button" aria-label="Open menu" aria-controls="sidebar">
                        <i class="fas fa-ellipsis" aria-hidden="true"></i>
                        <span>More</span>
                    </button>
                </nav>
            <?php endif; ?>
        </main>
    </div>

    <!-- Chat Widget -->
    <button id="chat-widget-btn" type="button" aria-label="Open AI assistant" aria-controls="chat-widget-window" aria-expanded="false" class="fixed bottom-5 right-5 w-14 h-14 bg-gradient-to-br from-green-700 to-green-800 text-white rounded-full flex items-center justify-center cursor-pointer shadow-lg hover:scale-110 active:scale-95 transition-transform z-50 text-2xl">
        <i class="fas fa-robot"></i>
    </button>

    <div id="chat-widget-window" role="dialog" aria-label="AI assistant" aria-hidden="true" class="fixed bottom-24 right-5 w-[350px] h-[500px] bg-white rounded-xl shadow-2xl flex flex-col overflow-hidden transition-all duration-300">
        <div class="bg-green-700 text-white p-4 flex items-center justify-between">
            <h3 class="m-0 text-base font-semibold flex items-center">
                <i class="fas fa-robot mr-2"></i> 
                <?php 
                $ai_school_name = $headerSettings['school_name'] ?? 'School';
                // Optional: Shorten if too long (e.g. "Government Boys Primary School Ali Bux Jarwar" -> "Ali Bux Jarwar AI")
                // But for now, let's keep it direct as requested.
                echo htmlspecialchars($ai_school_name); 
                ?> AI
            </h3>
            <button id="chat-close" type="button" aria-label="Close AI assistant" class="w-8 h-8 flex items-center justify-center cursor-pointer opacity-80 hover:opacity-100"><i class="fas fa-times"></i></button>
        </div>
        <div id="chat-messages" class="flex-1 p-4 overflow-y-auto bg-gray-50 flex flex-col gap-3">
            <div class="max-w-[80%] p-3 rounded-xl text-sm leading-relaxed relative break-words self-start bg-white border border-gray-200 text-gray-800 rounded-bl-sm">
                Hello! I am the AI assistant for <strong><?php echo htmlspecialchars($ai_school_name); ?></strong>. I have access to all student, teacher, and attendance records. How can I help you today?
            </div>
            <div class="mt-2 mb-2">
                <p class="text-xs text-gray-400 mb-2 px-2">Suggested Questions:</p>
                <div class="flex flex-wrap gap-2 px-2">
                    <button class="bg-white border border-gray-200 rounded-full px-3 py-1.5 text-xs text-green-700 cursor-pointer hover:bg-green-700 hover:text-white hover:border-green-700 transition-colors" onclick="sendSuggestion(this)">Check today's attendance</button>
                    <button class="bg-white border border-gray-200 rounded-full px-3 py-1.5 text-xs text-green-700 cursor-pointer hover:bg-green-700 hover:text-white hover:border-green-700 transition-colors" onclick="sendSuggestion(this)">Total students count</button>
                    <button class="bg-white border border-gray-200 rounded-full px-3 py-1.5 text-xs text-green-700 cursor-pointer hover:bg-green-700 hover:text-white hover:border-green-700 transition-colors" onclick="sendSuggestion(this)">List absent students</button>
                    <button class="bg-white border border-gray-200 rounded-full px-3 py-1.5 text-xs text-green-700 cursor-pointer hover:bg-green-700 hover:text-white hover:border-green-700 transition-colors" onclick="sendSuggestion(this)">Recent admissions</button>
                    <button class="bg-white border border-gray-200 rounded-full px-3 py-1.5 text-xs text-green-700 cursor-pointer hover:bg-green-700 hover:text-white hover:border-green-700 transition-colors" onclick="sendSuggestion(this)">Teacher list</button>
                </div>
            </div>
        </div>
        <div class="p-4 border-t border-gray-200 bg-white flex gap-2">
            <input type="text" id="chat-input" placeholder="Ask about students, attendance..." class="flex-1 p-2 border border-gray-300 rounded-full focus:outline-none focus:border-green-700 text-sm">
            <button id="chat-send-btn" class="bg-green-700 text-white w-9 h-9 rounded-full flex items-center justify-center hover:bg-green-800 transition-colors">
                <i class="fas fa-paper-plane"></i>
            </button>
        </div>
    </div>

    <?php
    $chatJsFile = __DIR__ . '/../assets/js/chat.js';
    $chatJsVer = file_exists($chatJsFile) ? filemtime($chatJsFile) : '1';
    ?>
    <script src="<?php echo $base_path; ?>assets/js/chat.js?v=<?php echo $chatJsVer; ?>"></script>
    <?php if (isset($_SESSION['user']) && !isParent()): ?>
    <?php
    $preloaderJsFile = __DIR__ . '/../assets/js/preloader.js';
    $preloaderJsVer = file_exists($preloaderJsFile) ? filemtime($preloaderJsFile) : '1';
    ?>
    <script src="<?php echo $base_path; ?>assets/js/preloader.js?v=<?php echo $preloaderJsVer; ?>" defer></script>
    <?php endif; ?>
    <!-- Global Confirmation Modal -->
    <div id="confirmationModal" class="fixed inset-0 z-[200] hidden overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <!-- Background overlay -->
            <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true" onclick="closeConfirmationModal()"></div>

            <!-- Modal panel -->
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
            <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                    <div class="sm:flex sm:items-start">
                        <div class="mx-auto flex-shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-red-100 sm:mx-0 sm:h-10 sm:w-10">
                            <i class="fas fa-exclamation-triangle text-red-600"></i>
                        </div>
                        <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left">
                            <h3 class="text-lg leading-6 font-medium text-gray-900" id="confirmModalTitle">Confirm Action</h3>
                            <div class="mt-2">
                                <p class="text-sm text-gray-500" id="confirmModalMessage">Are you sure you want to proceed?</p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse gap-2">
                    <button type="button" id="confirmModalYesBtn" class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-red-600 text-base font-medium text-white hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 sm:ml-3 sm:w-auto sm:text-sm">
                        Confirm
                    </button>
                    <button type="button" class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm" onclick="closeConfirmationModal()">
                        Cancel
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Global Notification Modal -->
    <div id="globalModal" class="fixed inset-0 z-[200] hidden overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <!-- Background overlay -->
            <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true" onclick="closeModal()"></div>

            <!-- Modal panel -->
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
            <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                    <div class="sm:flex sm:items-start">
                        <div id="modalIconBg" class="mx-auto flex-shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-green-100 sm:mx-0 sm:h-10 sm:w-10">
                            <i id="modalIcon" class="fas fa-check text-green-600"></i>
                        </div>
                        <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left">
                            <h3 class="text-lg leading-6 font-medium text-gray-900" id="modalTitle">Success</h3>
                            <div class="mt-2">
                                <p class="text-sm text-gray-500" id="modalMessage">Operation completed successfully.</p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                    <button type="button" class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-indigo-600 text-base font-medium text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 sm:ml-3 sm:w-auto sm:text-sm" onclick="closeModal()">
                        OK
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function showToast(type, message) {
            let container = document.getElementById('app-toast-container');
            if (!container) {
                container = document.createElement('div');
                container.id = 'app-toast-container';
                container.className = 'fixed bottom-5 left-1/2 -translate-x-1/2 z-[300] flex w-[calc(100%-2rem)] max-w-md flex-col gap-3 pointer-events-none';
                container.setAttribute('aria-live', 'polite');
                container.setAttribute('aria-atomic', 'false');
                document.body.appendChild(container);
            }

            const styles = {
                success: { icon: 'fa-check-circle', classes: 'bg-green-600 border-green-700' },
                error: { icon: 'fa-times-circle', classes: 'bg-red-600 border-red-700' },
                warning: { icon: 'fa-exclamation-triangle', classes: 'bg-amber-500 border-amber-600' }
            };
            const style = styles[type] || styles.success;
            const toast = document.createElement('div');
            toast.className = `pointer-events-auto flex items-center gap-3 rounded-xl border px-4 py-3 text-sm font-semibold text-white shadow-xl opacity-0 translate-y-3 transition-all duration-300 ${style.classes}`;
            toast.setAttribute('role', type === 'error' ? 'alert' : 'status');

            const icon = document.createElement('i');
            icon.className = `fas ${style.icon} text-lg`;
            icon.setAttribute('aria-hidden', 'true');

            const text = document.createElement('span');
            text.className = 'min-w-0 flex-1';
            text.textContent = message;

            const close = document.createElement('button');
            close.type = 'button';
            close.className = 'ml-2 rounded p-1 text-white/80 hover:text-white focus:outline-none focus:ring-2 focus:ring-white';
            close.setAttribute('aria-label', 'Dismiss notification');
            close.innerHTML = '<i class="fas fa-times" aria-hidden="true"></i>';
            close.addEventListener('click', () => dismissToast(toast));

            toast.append(icon, text, close);
            container.appendChild(toast);
            requestAnimationFrame(() => {
                toast.classList.remove('opacity-0', 'translate-y-3');
            });
            window.setTimeout(() => dismissToast(toast), 5000);
        }

        function dismissToast(toast) {
            if (!toast || !toast.isConnected) return;
            toast.classList.add('opacity-0', 'translate-y-3');
            window.setTimeout(() => toast.remove(), 300);
        }

        function showModal(type, title, message) {
            showToast(type, title ? `${title}: ${message}` : message);
        }

        function closeModal() {
            const modal = document.getElementById('globalModal');
            if (modal) modal.classList.add('hidden');
        }

        <?php
        $flashToast = $_SESSION['flash_toast'] ?? null;
        unset($_SESSION['flash_toast']);
        ?>
        const initialFlashToast = <?php echo json_encode($flashToast, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        document.addEventListener('DOMContentLoaded', function() {
            if (initialFlashToast && initialFlashToast.message) {
                showToast(initialFlashToast.type || 'success', initialFlashToast.message);
            }

            document.querySelectorAll('[role="alert"]').forEach(function(alert) {
                if (alert.closest('[role="dialog"]')) return;
                const classes = alert.className.toString();
                const isError = /(?:bg|border|text)-(?:red|rose)-\d/.test(classes);
                const isSuccess = /(?:bg|border|text)-(?:green|emerald)-\d/.test(classes);
                if (!isError && !isSuccess) return;

                const message = alert.textContent.trim();
                if (!message) return;
                showToast(isError ? 'error' : 'success', message);
                alert.classList.add('hidden');
            });
        });

        let confirmCallback = null;

        function showConfirmationModal(title, message, onConfirm) {
            const modal = document.getElementById('confirmationModal');
            document.getElementById('confirmModalTitle').textContent = title;
            document.getElementById('confirmModalMessage').textContent = message;
            
            confirmCallback = onConfirm;
            
            modal.classList.remove('hidden');
        }

        function closeConfirmationModal() {
            document.getElementById('confirmationModal').classList.add('hidden');
            confirmCallback = null;
        }

        document.getElementById('confirmModalYesBtn').addEventListener('click', function() {
            if (confirmCallback) {
                confirmCallback();
            }
            closeConfirmationModal();
        });

        // Global Admission Modal
        function openAdmissionModal() {
            const modal = document.getElementById('admissionModal');
            if (modal) {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                document.body.style.overflow = 'hidden';
            }
        }

        function closeAdmissionModal() {
            const modal = document.getElementById('admissionModal');
            if (modal) {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
                document.body.style.overflow = '';
            }
        }

        // Close on outside click for admission modal
        window.addEventListener('click', function(event) {
            const modal = document.getElementById('admissionModal');
            if (event.target == modal) {
                closeAdmissionModal();
            }
        });
    </script>

    <!-- Admission Selection Modal -->
    <div id="admissionModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden items-center justify-center z-[100] p-4 text-left">
        <div class="bg-white dark:bg-gray-900 rounded-3xl shadow-2xl max-w-3xl w-full overflow-hidden animate-[scaleIn_0.3s_ease-out]">
            <div class="p-6 border-b border-gray-100 dark:border-gray-800 flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800 dark:text-gray-100 flex items-center gap-2">
                    <i class="fas fa-user-plus text-indigo-500"></i> Select Admission Type
                </h3>
                <button onclick="closeAdmissionModal()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 transition-colors">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-8 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                <!-- Quick Admission -->
                <a href="<?php echo $base_path; ?>pages/quick_admission.php" class="group flex flex-col items-center p-6 bg-slate-50 dark:bg-gray-800 rounded-2xl border-2 border-transparent hover:border-green-500 hover:bg-green-50 dark:hover:bg-green-900/20 transition-all">
                    <div class="w-16 h-16 bg-green-100 dark:bg-green-900/50 text-green-700 dark:text-green-400 rounded-full flex items-center justify-center text-3xl mb-4 group-hover:scale-110 transition-transform">
                        <i class="fas fa-bolt"></i>
                    </div>
                    <h4 class="font-bold text-gray-800 dark:text-gray-100 mb-1">Quick Admission</h4>
                    <p class="text-xs text-gray-500 dark:text-gray-400 text-center">Register a student with only the essential details.</p>
                </a>

                <!-- Single Admission -->
                <a href="<?php echo $base_path; ?>pages/student_form.php" class="group flex flex-col items-center p-6 bg-slate-50 dark:bg-gray-800 rounded-2xl border-2 border-transparent hover:border-indigo-500 hover:bg-indigo-50 dark:hover:bg-indigo-900/20 transition-all">
                    <div class="w-16 h-16 bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-400 rounded-full flex items-center justify-center text-3xl mb-4 group-hover:scale-110 transition-transform">
                        <i class="fas fa-user"></i>
                    </div>
                    <h4 class="font-bold text-gray-800 dark:text-gray-100 mb-1">Single Admission</h4>
                    <p class="text-xs text-gray-500 dark:text-gray-400 text-center">Add students one by one manually.</p>
                </a>

                <!-- Bulk Admission -->
                <a href="<?php echo $base_path; ?>pages/bulk_admission.php" class="group flex flex-col items-center p-6 bg-slate-50 dark:bg-gray-800 rounded-2xl border-2 border-transparent hover:border-emerald-500 hover:bg-emerald-50 dark:hover:bg-emerald-900/20 transition-all">
                    <div class="w-16 h-16 bg-emerald-100 dark:bg-emerald-900/50 text-emerald-600 dark:text-emerald-400 rounded-full flex items-center justify-center text-3xl mb-4 group-hover:scale-110 transition-transform">
                        <i class="fas fa-file-csv"></i>
                    </div>
                    <h4 class="font-bold text-gray-800 dark:text-gray-100 mb-1">Bulk Admission</h4>
                    <p class="text-xs text-gray-500 dark:text-gray-400 text-center">Import multiple students via CSV file.</p>
                </a>
            </div>
            <div class="p-4 bg-gray-50 dark:bg-gray-800/50 text-center">
                <button onclick="closeAdmissionModal()" class="text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 text-sm font-medium">Cancel</button>
            </div>
        </div>
    </div>

    <style>
        @keyframes scaleIn {
            from { transform: scale(0.95); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }
    </style>
</body>
</html>
