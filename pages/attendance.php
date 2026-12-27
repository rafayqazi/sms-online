<?php
require_once '../includes/auth_session.php';
require_once '../includes/db.php';
$db = new Database();

$date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
$class = isset($_GET['class']) ? $_GET['class'] : '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Verification
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        die("CSRF token validation failed.");
    }
    
    $date = $_POST['date'];
    $class = $_POST['class'];
    $attendanceData = isset($_POST['attendance']) ? $_POST['attendance'] : [];
    
    if (isEditor()) {
        $assigned = getAssignedClasses();
        if (!in_array($class, $assigned)) {
            die("Unauthorized to mark attendance for this class.");
        }
    }
    
    if ($db->saveAttendance($date, $class, $attendanceData)) {
        $message = "Attendance saved successfully!";
    } else {
        $message = "Error saving attendance.";
    }
}

$students = [];
$existingAttendance = [];

if ($class) {
    if (isEditor()) {
        $assigned = getAssignedClasses();
        if (!in_array($class, $assigned)) {
            die("Unauthorized to mark attendance for this class.");
        }
    }
    $students = $db->filterStudents(['class' => $class, 'sort_by' => 'gr_no', 'order' => 'ASC']);
    $existingAttendance = $db->getAttendance($date, $class);
}
?>

<?php include '../includes/header.php'; ?>

<div class="bg-gradient-to-r from-primary to-green-900 text-white p-4 sm:p-6 rounded-xl shadow-lg mb-4 sm:mb-6 flex flex-col md:flex-row justify-between items-center gap-3 sm:gap-4">
    <div class="text-center md:text-left">
        <h1 class="text-2xl md:text-3xl font-bold">Mark Attendance</h1>
        <p class="text-green-100 mt-1">Record daily student attendance</p>
    </div>
    <a href="attendance_view.php" class="w-full md:w-auto bg-white/20 backdrop-blur-sm text-white border border-white/30 px-4 py-2 rounded-md hover:bg-white/30 transition duration-300 flex items-center justify-center gap-2 font-medium">
        <i class="fas fa-list-alt"></i> View Reports
    </a>
</div>

<div class="bg-white shadow-lg rounded-xl p-3 sm:p-6">
    <?php if ($message): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                showModal('<?php echo strpos($message, 'Error') !== false ? 'error' : 'success'; ?>', 
                          '<?php echo strpos($message, 'Error') !== false ? 'Error' : 'Success'; ?>', 
                          '<?php echo addslashes($message); ?>');
            });
        </script>
    <?php endif; ?>

    <form id="attendanceForm" action="" method="POST">
        <?php echo csrfInput(); ?>
        <div class="attendance-filters grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4 mb-5 sm:mb-8 sm:max-w-2xl sm:mx-auto">
            <div class="flex flex-col gap-2 min-w-0">
                <label class="text-sm font-semibold text-gray-700">Date</label>
                <input type="date" name="date" id="dateInput" value="<?php echo $date; ?>" class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-primary focus:border-primary" required>
            </div>
            <div class="flex flex-col gap-2 min-w-0">
                <label class="text-sm font-semibold text-gray-700">Class</label>
                <select name="class" id="classSelect" class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-primary focus:border-primary" required>
                    <option value="">Select Class</option>
                    <?php
                    $classes = getAssignedClasses(); // Get classes based on user role
                    foreach ($classes as $c) {
                        $selected = ($class == $c) ? 'selected' : '';
                        echo "<option value=\"$c\" $selected>$c</option>";
                    }
                    ?>
                </select>
            </div>
        </div>

        <div id="studentsContainer" class="hidden">
            <!-- Bulk Attendance Controls -->
            <div id="attendanceBulkControls" class="mb-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 rounded-xl border border-gray-200 bg-gray-50 px-3 py-3">
                <label class="flex items-center gap-2 font-semibold text-gray-700 cursor-pointer">
                    <input type="checkbox" id="selectAllStudents" class="w-5 h-5 rounded border-gray-300 text-primary focus:ring-primary">
                    <span>Select All</span>
                </label>
                <div class="grid grid-cols-3 gap-2">
                    <button type="button" data-bulk-status="P" class="attendance-bulk-button inline-flex items-center justify-center gap-1.5 rounded-lg bg-green-100 px-3 py-2 text-sm font-bold text-green-700 hover:bg-green-200 transition">
                        <i class="fas fa-circle-check"></i><span>Present</span>
                    </button>
                    <button type="button" data-bulk-status="A" class="attendance-bulk-button inline-flex items-center justify-center gap-1.5 rounded-lg bg-red-100 px-3 py-2 text-sm font-bold text-red-700 hover:bg-red-200 transition">
                        <i class="fas fa-user-slash"></i><span>Absent</span>
                    </button>
                    <button type="button" data-bulk-status="L" class="attendance-bulk-button inline-flex items-center justify-center gap-1.5 rounded-lg bg-blue-100 px-3 py-2 text-sm font-bold text-blue-700 hover:bg-blue-200 transition">
                        <i class="fas fa-calendar-minus"></i><span>Leave</span>
                    </button>
                </div>
            </div>

            <!-- Desktop Headers -->
            <div class="hidden lg:grid lg:grid-cols-12 gap-4 bg-gray-50 border-b border-gray-200 px-6 py-3 text-xs uppercase tracking-wider text-gray-500 font-semibold rounded-t-lg">
                <div class="col-span-1"><input type="checkbox" class="desktop-select-all w-4 h-4 rounded border-gray-300 text-primary focus:ring-primary" aria-label="Select all students"></div>
                <div class="col-span-2">GR / Student</div>
                <div class="col-span-2">Father's Name</div>
                <div class="col-span-2">B-Form</div>
                <div class="col-span-1 text-center">Gender</div>
                <div class="col-span-4 text-center">Status</div>
            </div>

            <!-- Student List Container -->
            <div id="studentsList" class="space-y-3 lg:space-y-0 lg:bg-white lg:border-x lg:border-b lg:border-gray-200 lg:rounded-b-lg">
                <!-- Items will be populated by JS -->
            </div>

            <div class="mt-8 flex justify-end">
                <button type="submit" class="w-full lg:w-auto bg-gradient-to-r from-primary to-green-800 text-white font-bold py-3 px-8 rounded-xl shadow-lg hover:from-green-800 hover:to-green-900 transform hover:-translate-y-0.5 transition-all duration-300 flex items-center justify-center gap-3 text-lg">
                    <i class="fas fa-save"></i> Save Attendance Record
                </button>
            </div>
        </div>
        <div id="noStudentsMessage" class="hidden bg-yellow-50 border-l-4 border-yellow-400 p-4 mb-4">
            <div class="flex">
                <div class="flex-shrink-0">
                    <i class="fas fa-exclamation-triangle text-yellow-400"></i>
                </div>
                <div class="ml-3">
                    <p class="text-sm text-yellow-700">
                        No students found in this class.
                    </p>
                </div>
            </div>
        </div>
        <div id="loadingMessage" class="text-center text-gray-500 hidden py-4">
            <i class="fas fa-spinner fa-spin"></i> Loading students...
        </div>
    </form>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const classSelect = document.getElementById('classSelect');
            const dateInput = document.getElementById('dateInput');
            const studentsContainer = document.getElementById('studentsContainer');
            const studentsTableBody = document.getElementById('studentsTableBody');
            const noStudentsMessage = document.getElementById('noStudentsMessage');
            const loadingMessage = document.getElementById('loadingMessage');

            function escapeHtml(value) {
                return String(value ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            function syncSelectAll() {
                const rowCheckboxes = [...document.querySelectorAll('.student-row-checkbox')];
                const studentIds = [...new Set(rowCheckboxes.map(checkbox => checkbox.dataset.studentId))];
                const checkedCount = studentIds.filter(studentId => {
                    const checkbox = document.querySelector(`.student-row-checkbox[data-student-id="${studentId}"]:checked`);
                    return Boolean(checkbox);
                }).length;
                const selectAll = document.getElementById('selectAllStudents');
                const desktopSelectAll = document.querySelector('.desktop-select-all');

                if (selectAll) {
                    selectAll.checked = studentIds.length > 0 && checkedCount === studentIds.length;
                    selectAll.indeterminate = checkedCount > 0 && checkedCount < studentIds.length;
                }
                if (desktopSelectAll) {
                    desktopSelectAll.checked = studentIds.length > 0 && checkedCount === studentIds.length;
                    desktopSelectAll.indeterminate = checkedCount > 0 && checkedCount < studentIds.length;
                }
            }

            function setRowStatus(status) {
                const selectedCheckboxes = [...document.querySelectorAll('.student-row-checkbox:checked')];
                const targets = selectedCheckboxes.length
                    ? selectedCheckboxes
                    : [...document.querySelectorAll('.student-row-checkbox')];

                targets.forEach(checkbox => {
                    const radio = document.querySelector(`input[name="attendance[${checkbox.dataset.studentId}]"][value="${status}"]`);
                    if (radio) radio.checked = true;
                });
            }

            function loadStudents() {
                const className = classSelect.value;
                const date = dateInput.value;

                if (!className) {
                    studentsContainer.classList.add('hidden');
                    noStudentsMessage.classList.add('hidden');
                    return;
                }

                // Show loading
                loadingMessage.classList.remove('hidden');
                studentsContainer.classList.add('hidden');
                noStudentsMessage.classList.add('hidden');

                fetch(`../api/get_attendance_data.php?class=${encodeURIComponent(className)}&date=${encodeURIComponent(date)}`)
                    .then(response => response.json())
                    .then(data => {
                        loadingMessage.classList.add('hidden');
                        const studentsList = document.getElementById('studentsList');
                        studentsList.innerHTML = '';

                        if (data.length > 0) {
                            data.forEach(student => {
                                const row = document.createElement('div');
                                row.className = 'attendance-student-row bg-white p-3 sm:p-4 rounded-xl shadow-sm border border-gray-100 lg:shadow-none lg:border-0 lg:border-b lg:border-gray-100 lg:rounded-none lg:grid lg:grid-cols-12 lg:gap-4 lg:items-center hover:bg-gray-50 transition-colors';
                                
                                const isPresent = student.status === 'P' || student.status === '';
                                const isAbsent = student.status === 'A';
                                const isLeave = student.status === 'L';
                                const genderValue = String(student.gender || '').trim();
                                const genderLabel = /female/i.test(genderValue) ? 'Girl' : (/male/i.test(genderValue) ? 'Boy' : (genderValue || '—'));
                                const studentName = escapeHtml(student.student_name);
                                const fatherName = escapeHtml(student.father_name || '—');
                                const grNo = escapeHtml(student.gr_no || '—');
                                const bFormNo = escapeHtml(student.b_form_no || '—');
                                const initial = studentName.charAt(0).toUpperCase() || 'S';
                                let profileImage = '';
                                if (student.profile_image) {
                                    const rawImage = String(student.profile_image).replace(/\\/g, '/');
                                    profileImage = /^https?:\/\//i.test(rawImage)
                                        ? rawImage
                                        : (rawImage.startsWith('../') ? rawImage : `../${rawImage.replace(/^\.?\//, '')}`);
                                }
                                const photoHtml = profileImage
                                    ? `<img src="${escapeHtml(profileImage)}" alt="" class="w-11 h-11 shrink-0 rounded-full object-cover object-top border-2 border-white shadow-sm">`
                                    : `<div class="w-11 h-11 shrink-0 rounded-full bg-indigo-100 text-indigo-700 flex items-center justify-center font-bold text-lg">${initial}</div>`;
                                const desktopPhotoHtml = profileImage
                                    ? `<img src="${escapeHtml(profileImage)}" alt="" class="w-8 h-8 rounded-full object-cover object-top border border-white shadow-sm">`
                                    : `<div class="w-8 h-8 rounded-full bg-indigo-100 text-indigo-600 flex items-center justify-center font-bold text-xs">${initial}</div>`;

                                row.innerHTML = `
                                    <!-- Mobile: Header Info -->
                                    <div class="attendance-mobile-info flex items-center gap-3 min-w-0 lg:hidden">
                                        <input type="checkbox" class="student-row-checkbox w-5 h-5 shrink-0 rounded border-gray-300 text-primary focus:ring-primary" data-student-id="${escapeHtml(student.id)}" aria-label="Select ${studentName}">
                                        ${photoHtml}
                                        <div class="min-w-0">
                                            <div class="font-bold text-gray-900 capitalize leading-tight">${studentName}</div>
                                            <div class="text-xs text-gray-500 capitalize mt-1 truncate">S/O: ${fatherName}</div>
                                            <div class="mt-1 flex flex-wrap items-center gap-1 text-xs">
                                                <span class="font-semibold text-green-700">GR: ${grNo}</span>
                                                ${bFormNo !== '—' ? `<span class="text-gray-500">B-Form: ${bFormNo}</span>` : ''}
                                                <span class="rounded-full ${genderLabel === 'Girl' ? 'bg-pink-100 text-pink-700' : 'bg-blue-100 text-blue-700'} px-2 py-0.5 font-semibold">${escapeHtml(genderLabel)}</span>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Desktop Columns -->
                                    <div class="hidden lg:block col-span-1">
                                        <input type="checkbox" class="student-row-checkbox w-4 h-4 rounded border-gray-300 text-primary focus:ring-primary" data-student-id="${escapeHtml(student.id)}" aria-label="Select ${studentName}">
                                    </div>
                                    <div class="hidden lg:flex col-span-2 font-medium text-gray-900 capitalize items-center gap-2 min-w-0">
                                        ${desktopPhotoHtml}
                                        <div class="min-w-0">
                                            <div class="truncate">${studentName}</div>
                                            <div class="text-xs text-green-700 font-mono">${grNo}</div>
                                        </div>
                                    </div>
                                    <div class="hidden lg:block col-span-2 text-gray-600 capitalize text-sm truncate">${fatherName}</div>
                                    <div class="hidden lg:block col-span-2 text-gray-600 font-mono text-sm">${bFormNo}</div>
                                    <div class="hidden lg:flex col-span-1 justify-center">
                                        <span class="rounded-full ${genderLabel === 'Girl' ? 'bg-pink-100 text-pink-700' : 'bg-blue-100 text-blue-700'} px-2 py-1 text-xs font-bold">${escapeHtml(genderLabel)}</span>
                                    </div>

                                    <!-- Status Radios -->
                                    <div class="attendance-status-control col-span-4">
                                        <div class="attendance-status-options flex flex-col gap-1.5 lg:flex-row lg:justify-end lg:gap-2">
                                            <label class="attendance-status-option cursor-pointer w-full lg:w-auto">
                                                <input type="radio" name="attendance[${student.id}]" value="P" ${isPresent ? 'checked' : ''} class="peer hidden">
                                                <div class="attendance-status-pill text-center py-2 px-2 lg:px-3 rounded-lg text-xs sm:text-sm font-semibold transition-all duration-200
                                                    text-gray-500 bg-gray-100 hover:bg-white
                                                    peer-checked:bg-green-100 peer-checked:text-green-700 peer-checked:shadow-sm ring-1 ring-transparent peer-checked:ring-green-200">
                                                    <i class="fas fa-circle-check mr-1"></i>Present
                                                </div>
                                            </label>
                                            
                                            <label class="attendance-status-option cursor-pointer w-full lg:w-auto">
                                                <input type="radio" name="attendance[${student.id}]" value="A" ${isAbsent ? 'checked' : ''} class="peer hidden">
                                                <div class="attendance-status-pill text-center py-2 px-2 lg:px-3 rounded-lg text-xs sm:text-sm font-semibold transition-all duration-200
                                                    text-gray-500 bg-gray-100 hover:bg-white
                                                    peer-checked:bg-red-100 peer-checked:text-red-700 peer-checked:shadow-sm ring-1 ring-transparent peer-checked:ring-red-200">
                                                    <i class="fas fa-user-slash mr-1"></i>Absent
                                                </div>
                                            </label>
                                            
                                            <label class="attendance-status-option cursor-pointer w-full lg:w-auto">
                                                <input type="radio" name="attendance[${student.id}]" value="L" ${isLeave ? 'checked' : ''} class="peer hidden">
                                                <div class="attendance-status-pill text-center py-2 px-2 lg:px-3 rounded-lg text-xs sm:text-sm font-semibold transition-all duration-200
                                                    text-gray-500 bg-gray-100 hover:bg-white
                                                    peer-checked:bg-yellow-100 peer-checked:text-yellow-700 peer-checked:shadow-sm ring-1 ring-transparent peer-checked:ring-yellow-200">
                                                    <i class="fas fa-calendar-minus mr-1"></i>Leave
                                                </div>
                                            </label>
                                        </div>
                                    </div>
                                `;
                                studentsList.appendChild(row);
                            });
                            const rowCheckboxes = () => [...document.querySelectorAll('.student-row-checkbox')];
                            rowCheckboxes().forEach(checkbox => checkbox.addEventListener('change', syncSelectAll));

                            document.getElementById('selectAllStudents').addEventListener('change', function() {
                                rowCheckboxes().forEach(checkbox => { checkbox.checked = this.checked; });
                                syncSelectAll();
                            });
                            document.querySelector('.desktop-select-all').addEventListener('change', function() {
                                rowCheckboxes().forEach(checkbox => { checkbox.checked = this.checked; });
                                syncSelectAll();
                            });
                            document.querySelectorAll('.attendance-bulk-button').forEach(button => {
                                button.addEventListener('click', function() {
                                    setRowStatus(this.dataset.bulkStatus);
                                });
                            });
                            studentsContainer.classList.remove('hidden');
                        } else {
                            noStudentsMessage.classList.remove('hidden');
                            showModal('warning', 'No Students', 'No students found in this class.');
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        loadingMessage.classList.add('hidden');
                        showModal('error', 'Error', 'Failed to load students. Please try again.');
                    });
            }

            // Event Listeners
            classSelect.addEventListener('change', loadStudents);
            dateInput.addEventListener('change', loadStudents);

            // Initial Load if class is selected (or select first class if not)
            if (!classSelect.value && classSelect.options.length > 1) {
                 classSelect.selectedIndex = 1; // Select first available class
                 loadStudents();
            } else if (classSelect.value) {
                loadStudents();
            }
        });
    </script>
</div>

<style>
    @media (max-width: 1023px) {
        #studentsList {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        #studentsList .attendance-student-row {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 6.5rem;
            align-items: center;
            gap: 0.5rem;
            border: 1px solid #e5e7eb;
            border-radius: 1rem;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08);
        }

        #studentsList .attendance-mobile-info {
            grid-column: 1;
            grid-row: 1;
        }

        #studentsList .attendance-status-control {
            grid-column: 2;
            grid-row: 1;
            min-width: 0;
        }
    }

    @media (max-width: 380px) {
        #studentsList .attendance-student-row {
            grid-template-columns: minmax(0, 1fr) 5.75rem;
            gap: 0.35rem;
        }
    }
</style>

<?php include '../includes/footer.php'; ?>
