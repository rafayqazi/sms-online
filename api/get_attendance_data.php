<?php
require_once '../includes/auth_session.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';

header('Content-Type: application/json');

$class = isset($_GET['class']) ? $_GET['class'] : '';
$date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

if (empty($class)) {
    echo json_encode([]);
    exit;
}

if (isEditor()) {
    $assigned = getAssignedClasses();
    if (!in_array($class, $assigned)) {
        echo json_encode([]);
        exit;
    }
}

$db = new Database();

// Get students for the class
$students = $db->filterStudents(['class' => $class, 'sort_by' => 'gr_no', 'order' => 'ASC']);

// Get existing attendance
$existingAttendance = $db->getAttendance($date, $class);

// Merge data
$response = [];
foreach ($students as $student) {
    $status = isset($existingAttendance[$student['id']]) ? $existingAttendance[$student['id']] : '';
    
    $response[] = [
        'id' => $student['id'],
        'gr_no' => $student['gr_no'],
        'student_name' => $student['student_name'],
        'father_name' => $student['father_name'],
        'b_form_no' => isset($student['b_form_no']) ? $student['b_form_no'] : '',
        'gender' => isset($student['gender']) ? $student['gender'] : '',
        'profile_image' => isset($student['profile_image']) ? $student['profile_image'] : '',
        'status' => $status
    ];
}

echo json_encode($response);
?>
