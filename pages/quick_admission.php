<?php
require_once '../includes/auth_session.php';
require_once '../includes/db.php';

if (!canAccessPage('student_form.php')) {
    header("Location: students.php");
    exit;
}

$db = new Database();
$settings = $db->getSchoolSettings();
$classes = $db->getClassNames();
$error = '';
$form = [
    'student_name' => '',
    'father_name' => '',
    'current_class' => '',
    'gr_no' => '',
    'religion' => '',
    'gender' => '',
    'date_of_birth' => ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        die("CSRF token validation failed. Possible attack detected.");
    }

    foreach ($form as $field => $value) {
        $form[$field] = trim($_POST[$field] ?? '');
    }

    if ($form['student_name'] === '') {
        $error = 'Full Name is required.';
    } elseif ($form['father_name'] === '') {
        $error = "Father's Name is required.";
    } elseif (!in_array($form['current_class'], $classes, true)) {
        $error = 'Please select a valid Grade.';
    } elseif ($form['gr_no'] === '') {
        $error = 'G.R. No. is required.';
    } elseif ($db->isGrNoExists($form['gr_no'])) {
        $error = "G.R. No. '{$form['gr_no']}' is already assigned to another student.";
    } elseif (!in_array($form['religion'], ['Islam', 'Hinduism', 'Christianity', 'Other'], true)) {
        $error = 'Please select a valid Religion.';
    } elseif (!in_array($form['gender'], ['Male', 'Female'], true)) {
        $error = 'Please select a valid Gender.';
    } else {
        $dob = DateTime::createFromFormat('!Y-m-d', $form['date_of_birth']);
        $dobErrors = DateTime::getLastErrors();
        if (
            !$dob ||
            ($dobErrors !== false && ($dobErrors['warning_count'] > 0 || $dobErrors['error_count'] > 0)) ||
            $dob->format('Y-m-d') !== $form['date_of_birth'] ||
            $dob > new DateTime('today')
        ) {
            $error = 'Please enter a valid date of birth.';
        }
    }

    $profileImage = '';
    if ($error === '' && isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['profile_image'];
        $uploadErrors = [
            UPLOAD_ERR_INI_SIZE => 'The selected photo exceeds the PHP upload size limit.',
            UPLOAD_ERR_FORM_SIZE => 'The selected photo exceeds the upload size limit.',
            UPLOAD_ERR_PARTIAL => 'The photo upload was incomplete. Please try again.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server is missing its temporary upload folder.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not save the photo.',
            UPLOAD_ERR_EXTENSION => 'A server extension stopped the photo upload.'
        ];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $error = $uploadErrors[$file['error']] ?? 'The photo could not be uploaded.';
        } else {
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowedExtensions = ['jpg', 'jpeg', 'jfif', 'png', 'gif', 'webp', 'bmp', 'avif'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/avif'];
            $imageInfo = getimagesize($file['tmp_name']);

            if (
                $file['size'] > 2 * 1024 * 1024 ||
                !in_array($extension, $allowedExtensions, true) ||
                $imageInfo === false ||
                !in_array($imageInfo['mime'], $allowedMimeTypes, true)
            ) {
                $error = 'Please choose a valid image no larger than 2MB.';
            } else {
                $uploadDir = __DIR__ . '/../uploads/students';
                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
                    $error = 'Could not create the student photo folder. Check folder permissions.';
                } else {
                    $fileName = 'GR-' . preg_replace('/[^a-zA-Z0-9]/', '', $form['gr_no']) . '-profile-' . bin2hex(random_bytes(4)) . '.' . $extension;
                    if (!move_uploaded_file($file['tmp_name'], $uploadDir . DIRECTORY_SEPARATOR . $fileName)) {
                        $error = 'Could not save the student photo. Check folder permissions.';
                    } else {
                        $profileImage = '../uploads/students/' . $fileName;
                    }
                }
            }
        }
    }

    if ($error === '') {
        $db->addStudent([
            'gr_no' => $form['gr_no'],
            'student_name' => $form['student_name'],
            'father_name' => $form['father_name'],
            'gender' => $form['gender'],
            'date_of_birth' => $form['date_of_birth'],
            'admission_date' => date('Y-m-d'),
            'admission_class' => $form['current_class'],
            'current_class' => $form['current_class'],
            'religion' => $form['religion'],
            'school_name' => $settings['school_name'] ?? '',
            'profile_image' => $profileImage,
            'is_active' => 1
        ]);

        $_SESSION['flash_toast'] = [
            'type' => 'success',
            'message' => 'Quick admission completed successfully.'
        ];
        header('Location: quick_admission.php');
        exit;
    }
}

require_once '../includes/header.php';
?>

<div class="max-w-3xl mx-auto my-6 md:my-10 px-4">
    <div class="bg-white dark:bg-gray-900 shadow-lg rounded-2xl overflow-hidden">
        <div class="bg-gradient-to-r from-primary to-green-900 text-white p-5 md:p-6 flex flex-col sm:flex-row justify-between items-center gap-4">
            <div class="text-center sm:text-left">
                <h1 class="text-2xl font-bold flex items-center justify-center sm:justify-start gap-2">
                    <i class="fas fa-bolt"></i> Quick Admission
                </h1>
                <p class="text-green-100 text-sm mt-1">Enter the essential student details</p>
            </div>
            <a href="students.php" class="bg-white/20 border border-white/30 px-4 py-2 rounded-lg hover:bg-white/30 transition flex items-center gap-2 text-sm font-medium">
                <i class="fas fa-arrow-left"></i> Back to Students
            </a>
        </div>

        <form method="POST" enctype="multipart/form-data" class="p-5 md:p-8">
            <?php echo csrfInput(); ?>

            <?php if ($error !== ''): ?>
                <div role="alert" class="bg-red-50 border border-red-200 text-red-700 rounded-xl p-4 mb-6 flex items-start gap-3">
                    <i class="fas fa-exclamation-circle mt-0.5"></i>
                    <span><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            <?php endif; ?>

            <div class="flex flex-col items-center mb-8">
                <div class="relative group">
                    <div class="w-32 h-32 rounded-full border-4 border-white shadow-lg overflow-hidden bg-gray-100 dark:bg-gray-800 flex items-center justify-center">
                        <img id="profile_preview" src="../assets/default_avatar.png" alt="Student photo preview" class="w-full h-full object-cover">
                    </div>
                    <label for="profile_image" class="absolute bottom-0 right-0 bg-indigo-600 text-white p-2 rounded-full shadow-md cursor-pointer hover:bg-indigo-700 transition-colors" title="Upload Photo">
                        <i class="fas fa-camera" aria-hidden="true"></i>
                        <input type="file" id="profile_image" name="profile_image" accept="image/*" class="sr-only">
                    </label>
                </div>
                <p class="text-sm font-semibold text-gray-600 dark:text-gray-300 mt-2">Upload Student Photo</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                <div>
                    <label for="student_name" class="block text-sm font-semibold text-gray-700 dark:text-gray-200 mb-2">Full Name <span class="text-red-500">*</span></label>
                    <input id="student_name" name="student_name" type="text" required maxlength="150" value="<?php echo htmlspecialchars($form['student_name'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="Student full name" class="w-full px-4 py-3 border border-gray-300 dark:border-gray-700 rounded-xl bg-white dark:bg-gray-800 focus:ring-2 focus:ring-green-600 focus:border-green-600">
                </div>

                <div>
                    <label for="father_name" class="block text-sm font-semibold text-gray-700 dark:text-gray-200 mb-2">Father Name <span class="text-red-500">*</span></label>
                    <input id="father_name" name="father_name" type="text" required maxlength="150" value="<?php echo htmlspecialchars($form['father_name'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="Father name" class="w-full px-4 py-3 border border-gray-300 dark:border-gray-700 rounded-xl bg-white dark:bg-gray-800 focus:ring-2 focus:ring-green-600 focus:border-green-600">
                </div>

                <div>
                    <label for="current_class" class="block text-sm font-semibold text-gray-700 dark:text-gray-200 mb-2">Grade <span class="text-red-500">*</span></label>
                    <select id="current_class" name="current_class" required class="w-full px-4 py-3 border border-gray-300 dark:border-gray-700 rounded-xl bg-white dark:bg-gray-800 focus:ring-2 focus:ring-green-600 focus:border-green-600">
                        <option value="">Select Grade</option>
                        <?php foreach ($classes as $className): ?>
                            <option value="<?php echo htmlspecialchars($className, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $form['current_class'] === $className ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($className, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="gr_no" class="block text-sm font-semibold text-gray-700 dark:text-gray-200 mb-2">G.R. No. <span class="text-red-500">*</span></label>
                    <input id="gr_no" name="gr_no" type="text" required maxlength="50" value="<?php echo htmlspecialchars($form['gr_no'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="Enter registration number" class="w-full px-4 py-3 border border-gray-300 dark:border-gray-700 rounded-xl bg-white dark:bg-gray-800 focus:ring-2 focus:ring-green-600 focus:border-green-600">
                </div>

                <div>
                    <label for="religion" class="block text-sm font-semibold text-gray-700 dark:text-gray-200 mb-2">Religion <span class="text-red-500">*</span></label>
                    <select id="religion" name="religion" required class="w-full px-4 py-3 border border-gray-300 dark:border-gray-700 rounded-xl bg-white dark:bg-gray-800 focus:ring-2 focus:ring-green-600 focus:border-green-600">
                        <option value="">Select Religion</option>
                        <?php foreach (['Islam', 'Hinduism', 'Christianity', 'Other'] as $religion): ?>
                            <option value="<?php echo $religion; ?>" <?php echo $form['religion'] === $religion ? 'selected' : ''; ?>><?php echo $religion; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="gender" class="block text-sm font-semibold text-gray-700 dark:text-gray-200 mb-2">Gender <span class="text-red-500">*</span></label>
                    <select id="gender" name="gender" required class="w-full px-4 py-3 border border-gray-300 dark:border-gray-700 rounded-xl bg-white dark:bg-gray-800 focus:ring-2 focus:ring-green-600 focus:border-green-600">
                        <option value="">Select Gender</option>
                        <option value="Male" <?php echo $form['gender'] === 'Male' ? 'selected' : ''; ?>>Male</option>
                        <option value="Female" <?php echo $form['gender'] === 'Female' ? 'selected' : ''; ?>>Female</option>
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label for="date_of_birth" class="block text-sm font-semibold text-gray-700 dark:text-gray-200 mb-2">Student's Date of Birth <span class="text-red-500">*</span></label>
                    <input id="date_of_birth" name="date_of_birth" type="date" required max="<?php echo date('Y-m-d'); ?>" value="<?php echo htmlspecialchars($form['date_of_birth'], ENT_QUOTES, 'UTF-8'); ?>" class="w-full sm:max-w-sm px-4 py-3 border border-gray-300 dark:border-gray-700 rounded-xl bg-white dark:bg-gray-800 focus:ring-2 focus:ring-green-600 focus:border-green-600">
                </div>
            </div>

            <div class="mt-8 flex flex-col-reverse sm:flex-row gap-3">
                <a href="students.php" class="sm:w-1/3 text-center px-5 py-3 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700 font-semibold transition">Cancel</a>
                <button type="submit" class="sm:flex-1 px-5 py-3 rounded-xl bg-green-700 hover:bg-green-800 text-white font-bold shadow-md transition flex items-center justify-center gap-2">
                    <i class="fas fa-user-plus"></i> Submit Admission
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    let profilePreviewUrl = null;

    document.getElementById('profile_image').addEventListener('change', function () {
        if (!this.files || !this.files[0]) return;
        if (profilePreviewUrl) URL.revokeObjectURL(profilePreviewUrl);
        profilePreviewUrl = URL.createObjectURL(this.files[0]);
        document.getElementById('profile_preview').src = profilePreviewUrl;
    });
</script>

<?php require_once '../includes/footer.php'; ?>
