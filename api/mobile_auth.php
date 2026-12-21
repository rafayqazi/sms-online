<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, Content-Type');
header('Access-Control-Allow-Methods: POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

require_once __DIR__ . '/../includes/db.php';

function mobileJson($status, $payload) {
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

function mobileReadInput() {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        $json = json_decode(file_get_contents('php://input'), true);
        return is_array($json) ? $json : [];
    }
    return $_POST;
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

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$input = mobileReadInput();
$action = $input['action'] ?? 'login';

if ($method === 'POST' && $action === 'logout') {
    $authorization = mobileAuthorizationHeader();
    if (stripos($authorization, 'Bearer ') === 0) {
        $token = trim(substr($authorization, 7));
        $stored = SupabaseCsvStorage::getAppConfig('mobile_api_tokens');
        $tokens = $stored ? json_decode($stored, true) : [];
        $tokens = is_array($tokens) ? $tokens : [];
        $hash = hash('sha256', $token);
        $tokens = array_values(array_filter($tokens, function ($item) use ($hash) {
            return ($item['token_hash'] ?? '') !== $hash;
        }));
        SupabaseCsvStorage::setAppConfig('mobile_api_tokens', json_encode($tokens));
    }
    mobileJson(200, ['success' => true, 'message' => 'Logged out']);
}

if ($method !== 'POST') {
    mobileJson(405, ['success' => false, 'message' => 'Invalid request method']);
}

$username = trim((string)($input['username'] ?? ''));
$password = trim((string)($input['password'] ?? ''));
$roleHint = strtolower(trim((string)($input['role'] ?? '')));

if ($username === '' || $password === '') {
    mobileJson(400, ['success' => false, 'message' => 'Username/CNIC and password are required']);
}

$db = new Database();
$identity = null;

if ($roleHint !== 'parent' && $roleHint !== 'teacher') {
    if ($db->verifyAdmin($username, $password)) {
        $identity = [
            'role' => 'admin',
            'name' => $username,
            'username' => $username,
            'teacher_id' => null,
            'assigned_classes' => []
        ];
    }
}

if ($identity === null && $roleHint !== 'parent') {
    $userRole = $db->getUserRoleByUsername($username);
    if ($userRole && password_verify($password, $userRole['password_hash'])) {
        $teacher = $db->getTeacher($userRole['teacher_id']);
        $identity = [
            'role' => strtolower((string)$userRole['role']) === 'viewer' ? 'viewer' : 'teacher',
            'name' => $teacher['name'] ?? $username,
            'username' => $username,
            'teacher_id' => $userRole['teacher_id'],
            'assigned_classes' => is_array($userRole['assigned_classes']) ? $userRole['assigned_classes'] : []
        ];
    }
}

if ($identity === null && $roleHint !== 'admin') {
    $parent = $db->verifyParentLogin($username, $password);
    if ($parent) {
        $identity = [
            'role' => 'parent',
            'name' => $parent['father_name'],
            'cnic' => str_replace('-', '', $parent['father_cnic']),
            'username' => $username,
            'teacher_id' => null,
            'assigned_classes' => []
        ];
    }
}

if ($identity === null && $roleHint !== 'admin' && $roleHint !== 'parent') {
    $teacher = $db->verifyTeacherLogin($username, $password);
    if ($teacher) {
        $identity = [
            'role' => 'teacher',
            'name' => $teacher['name'],
            'username' => $username,
            'teacher_id' => $teacher['id'],
            'assigned_classes' => array_filter(array_map('trim', explode(',', $teacher['assigned_classes'] ?? '')))
        ];
    }
}

if ($identity === null) {
    mobileJson(401, ['success' => false, 'message' => 'Invalid credentials']);
}

$token = bin2hex(random_bytes(32));
$now = time();
$identity['expires_at'] = $now + (30 * 24 * 60 * 60);
$identity['token_hash'] = hash('sha256', $token);
$identity['created_at'] = $now;

$stored = SupabaseCsvStorage::getAppConfig('mobile_api_tokens');
$tokens = $stored ? json_decode($stored, true) : [];
$tokens = is_array($tokens) ? $tokens : [];
$tokens = array_values(array_filter($tokens, function ($item) use ($now) {
    return ($item['expires_at'] ?? 0) > $now;
}));
$tokens[] = $identity;
if (count($tokens) > 500) {
    $tokens = array_slice($tokens, -500);
}
SupabaseCsvStorage::setAppConfig('mobile_api_tokens', json_encode($tokens));

unset($identity['token_hash']);
mobileJson(200, [
    'success' => true,
    'token' => $token,
    'token_type' => 'Bearer',
    'expires_in' => 30 * 24 * 60 * 60,
    'user' => $identity
]);

