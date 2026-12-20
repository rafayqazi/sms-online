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
$stored = MysqlCsvStorage::getAppConfig('mobile_api_tokens');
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

$db = new Database();
$action = $_GET['action'] ?? 'dashboard';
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
            'school' => $db->getSchoolSettings()
        ],
        'students' => $students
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
    mobileApiJson(200, ['success' => true, 'students' => $students]);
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
