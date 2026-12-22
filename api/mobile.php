<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, Content-Type');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

if (($_GET['action'] ?? '') === 'health') {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'api' => 'connected',
        'service' => 'sms-mobile-api',
        'timestamp' => time()
    ]);
    exit;
}

require_once __DIR__ . '/../includes/db.php';

function mobileApiJson($status, $payload) {
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

function mobileAuthorizationHeader() {
    if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        return $_SERVER['HTTP_AUTHORIZATION'];
    }
    if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        return $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp($name, 'Authorization') === 0) {
                return $value;
            }
        }
    }
    return '';
}

$authorization = mobileAuthorizationHeader();
if (stripos($authorization, 'Bearer ') !== 0) {
    mobileApiJson(401, ['success' => false, 'message' => 'Bearer token is required']);
}

$token = trim(substr($authorization, 7));
$stored = SupabaseCsvStorage::getAppConfig('mobile_api_tokens');
$tokens = $stored ? json_decode($stored, true) : [];
$tokens = is_array($tokens) ? $tokens : [];
$tokenHash = hash('sha256', $token);
$identity = null;

foreach ($tokens as $item) {
    if (($item['token_hash'] ?? '') === $tokenHash && ($item['expires_at'] ?? 0) > time()) {
        $identity = $item;
        break;
    }
}

if (!$identity) {
    mobileApiJson(401, ['success' => false, 'message' => 'Invalid or expired token']);
}

function mobileApiReadInput() {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        $json = json_decode(file_get_contents('php://input'), true);
        return is_array($json) ? $json : [];
    }
    return $_POST;
}

function mobileApiCleanStudentInput($input, $isUpdate = false) {
    $allowed = [
        'gr_no', 'student_name', 'father_name', 'gender', 'date_of_birth',
        'admission_date', 'admission_class', 'current_class', 'b_form_no',
        'father_cnic', 'father_contact', 'district', 'taluka', 'school_name',
        'semis_code', 'is_active', 'previous_school', 'profile_image',
        'student_status', 'is_repeater', 'graduation_year', 'last_class',
        'caste', 'religion', 'place_of_birth', 'student_group'
    ];
    $clean = [];
    foreach ($allowed as $field) {
        if (array_key_exists($field, $input)) {
            $value = trim((string)$input[$field]);
            if ($field === 'date_of_birth' && $value === '' && $isUpdate) {
                continue;
            }
            $clean[$field] = $value;
        }
    }
    return $clean;
}

$db = new Database();
$action = $_GET['action'] ?? ($_POST['action'] ?? 'dashboard');
$role = $identity['role'];

function mobileStudentVisible($db, $identity, $student) {
    $role = $identity['role'];
    if ($role === 'admin' || $role === 'viewer') {
        return true;
    }
    if ($role === 'parent') {
        $children = $db->getParentChildrenByCnic($identity['cnic']);
        foreach ($children as $child) {
            if ((string)$child['id'] === (string)$student['id']) {
                return true;
            }
        }
        return false;
    }
    if ($role === 'teacher') {
        $classes = is_array($identity['assigned_classes']) ? $identity['assigned_classes'] : [];
        if (empty($classes)) {
            return true;
        }
        return in_array(trim((string)($student['current_class'] ?? '')), $classes, true);
    }
    return false;
}

if ($action === 'dashboard') {
    if ($role === 'parent') {
        $students = $db->getParentChildrenByCnic($identity['cnic']);
    } elseif ($role === 'teacher') {
        $classes = is_array($identity['assigned_classes']) ? $identity['assigned_classes'] : [];
        $students = $db->readData();
        if (!empty($classes)) {
            $students = array_values(array_filter($students, function ($student) use ($classes) {
                return in_array(trim((string)($student['current_class'] ?? '')), $classes, true);
            }));
        }
    } else {
        $students = $db->readData();
    }

    $students = array_values(array_filter($students, function ($student) {
        return ($student['student_status'] ?? '') !== 'Alumni';
    }));

    mobileApiJson(200, [
        'success' => true,
        'user' => [
            'role' => $role,
            'name' => $identity['name'],
            'assigned_classes' => $identity['assigned_classes'] ?? []
        ],
        'summary' => [
            'student_count' => count($students),
            'class_count' => count($db->getClasses()),
            'school' => $db->getSchoolSettings()
        ],
        'classes' => $db->getClasses(),
        'students' => $students
    ]);
}

if ($action === 'classes') {
    mobileApiJson(200, [
        'success' => true,
        'classes' => $db->getClasses()
    ]);
}

if ($action === 'students') {
    if ($role === 'parent') {
        $students = $db->getParentChildrenByCnic($identity['cnic']);
    } else {
        $students = $db->readData();
        $classes = is_array($identity['assigned_classes']) ? $identity['assigned_classes'] : [];
        if ($role === 'teacher' && !empty($classes)) {
            $students = array_values(array_filter($students, function ($student) use ($classes) {
                return in_array(trim((string)($student['current_class'] ?? '')), $classes, true);
            }));
        }
    }
    mobileApiJson(200, [
        'success' => true,
        'classes' => $db->getClasses(),
        'school' => $db->getSchoolSettings(),
        'students' => $students
    ]);
}

if ($action === 'add_student' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($role !== 'admin') {
        mobileApiJson(403, ['success' => false, 'message' => 'Only admin can add students']);
    }
    $input = mobileApiReadInput();
    $data = mobileApiCleanStudentInput($input, false);
    if (($data['student_name'] ?? '') === '') {
        mobileApiJson(400, ['success' => false, 'message' => 'student_name is required']);
    }
    if (($data['gr_no'] ?? '') !== '') {
        foreach ($db->readData() as $existing) {
            if (strcasecmp(trim((string)($existing['gr_no'] ?? '')), $data['gr_no']) === 0) {
                mobileApiJson(409, ['success' => false, 'message' => 'GR number already exists']);
            }
        }
    }
    if (!isset($data['student_status']) || $data['student_status'] === '') {
        $data['student_status'] = 'Active';
    }
    if (!isset($data['is_active']) || $data['is_active'] === '') {
        $data['is_active'] = '1';
    }
    $newId = $db->addStudent($data);
    mobileApiJson(201, [
        'success' => true,
        'message' => 'Student added successfully',
        'student' => $db->getStudent($newId)
    ]);
}

if ($action === 'update_student' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($role !== 'admin') {
        mobileApiJson(403, ['success' => false, 'message' => 'Only admin can update students']);
    }
    $input = mobileApiReadInput();
    $id = trim((string)($input['id'] ?? ''));
    $grNo = trim((string)($input['gr_no'] ?? ''));
    $target = null;
    foreach ($db->readData() as $candidate) {
        if ($id !== '' && (string)$candidate['id'] === $id) {
            $target = $candidate;
            break;
        }
        if ($id === '' && $grNo !== '' && strcasecmp(trim((string)($candidate['gr_no'] ?? '')), $grNo) === 0) {
            $target = $candidate;
            break;
        }
    }
    if (!$target) {
        mobileApiJson(404, ['success' => false, 'message' => 'Student not found']);
    }
    $data = mobileApiCleanStudentInput($input, true);
    $updated = $db->updateStudent($target['id'], $data);
    if (!$updated) {
        mobileApiJson(500, ['success' => false, 'message' => 'Could not update student']);
    }
    mobileApiJson(200, [
        'success' => true,
        'message' => 'Student updated successfully',
        'student' => $db->getStudent($target['id'])
    ]);
}

if ($action === 'delete_student' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($role !== 'admin') {
        mobileApiJson(403, ['success' => false, 'message' => 'Only admin can delete students']);
    }
    $input = mobileApiReadInput();
    $id = trim((string)($input['id'] ?? ''));
    $grNo = trim((string)($input['gr_no'] ?? ''));
    $target = null;
    foreach ($db->readData() as $candidate) {
        if ($id !== '' && (string)$candidate['id'] === $id) {
            $target = $candidate;
            break;
        }
        if ($id === '' && $grNo !== '' && strcasecmp(trim((string)($candidate['gr_no'] ?? '')), $grNo) === 0) {
            $target = $candidate;
            break;
        }
    }
    if (!$target) {
        mobileApiJson(404, ['success' => false, 'message' => 'Student not found']);
    }
    $db->deleteStudent($target['id']);
    mobileApiJson(200, [
        'success' => true,
        'message' => 'Student deleted successfully'
    ]);
}

$studentId = (string)($_GET['student_id'] ?? '');
$student = null;
foreach ($db->readData() as $candidate) {
    if ((string)$candidate['id'] === $studentId) {
        $student = $candidate;
        break;
    }
}

if ($studentId !== '' && (!$student || !mobileStudentVisible($db, $identity, $student))) {
    mobileApiJson(403, ['success' => false, 'message' => 'Unauthorized student access']);
}

if ($action === 'student') {
    if ($studentId === '' || !$student) {
        mobileApiJson(404, ['success' => false, 'message' => 'Student not found']);
    }
    mobileApiJson(200, ['success' => true, 'student' => $student]);
}

if ($action === 'attendance') {
    if (!$student) {
        mobileApiJson(400, ['success' => false, 'message' => 'student_id is required']);
    }
    mobileApiJson(200, [
        'success' => true,
        'student' => ['id' => $student['id'], 'name' => $student['student_name']],
        'attendance' => $db->getStudentAttendanceHistory($student['id'])
    ]);
}

if ($action === 'results') {
    if (!$student) {
        mobileApiJson(400, ['success' => false, 'message' => 'student_id is required']);
    }
    mobileApiJson(200, [
        'success' => true,
        'student' => ['id' => $student['id'], 'name' => $student['student_name']],
        'results' => $db->getStudentResults($student['id'])
    ]);
}

if ($action === 'fees') {
    if (!$student) {
        mobileApiJson(400, ['success' => false, 'message' => 'student_id is required']);
    }
    mobileApiJson(200, [
        'success' => true,
        'student' => ['id' => $student['id'], 'name' => $student['student_name'], 'gr_no' => $student['gr_no']],
        'fees' => $db->getStudentFeeHistory($student['gr_no'])
    ]);
}

mobileApiJson(404, ['success' => false, 'message' => 'Unknown action']);

