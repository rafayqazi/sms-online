<?php
require_once '../includes/auth_session.php';
require_once '../includes/functions.php';
require_once '../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $class = isset($_GET['class']) ? $_GET['class'] : '';
    $date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

    if (empty($class)) {
        echo json_encode(['stats' => [], 'students' => []], JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if (isEditor()) {
        $assigned = getAssignedClasses();
        if (!in_array($class, $assigned)) {
            http_response_code(403);
            echo json_encode(['error' => 'You are not allowed to view this class.'], JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }
    }

    $db = new Database();

    $students = $db->filterStudents(['class' => $class, 'sort_by' => 'gr_no', 'order' => 'ASC']);
    $attendanceData = $db->getAttendance($date, $class);

    $stats = ['P' => 0, 'A' => 0, 'L' => 0, 'Unmarked' => 0, 'Total' => count($students)];
    $studentList = [];

    foreach ($students as $student) {
        $status = isset($attendanceData[$student['id']]) ? $attendanceData[$student['id']] : '';

        if ($status == 'P') $stats['P']++;
        elseif ($status == 'A') $stats['A']++;
        elseif ($status == 'L') $stats['L']++;
        else $stats['Unmarked']++;

        $studentList[] = [
            'gr_no' => $student['gr_no'],
            'student_name' => $student['student_name'],
            'father_name' => $student['father_name'],
            'status' => $status
        ];
    }

    echo json_encode([
        'stats' => $stats,
        'students' => $studentList
    ], JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $exception) {
    error_log('Attendance report API failed: ' . $exception);
    http_response_code(500);
    echo json_encode(['error' => 'Failed to load attendance report. Please try again.'], JSON_INVALID_UTF8_SUBSTITUTE);
}
?>
