<?php
require_once '../includes/db.php';
require_once '../includes/license.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = new Database();

    switch ($action) {
        case 'verify_superuser':
            $username = trim((string)($_POST['username'] ?? ''));
            $password = trim((string)($_POST['password'] ?? ''));
            $expectedUsername = getenv('SMS_INSTALLER_SUPERUSER_USERNAME');
            $expectedPassword = getenv('SMS_INSTALLER_SUPERUSER_PASSWORD');

            if ($expectedUsername === false || $expectedUsername === '' || $expectedPassword === false || $expectedPassword === '') {
                echo json_encode(['success' => false, 'message' => 'Installer superuser credentials are not configured on the server.']);
            } elseif (hash_equals($expectedUsername, $username) && hash_equals($expectedPassword, $password)) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Invalid installer superuser credentials.']);
            }
            break;

        case 'activate_license':
            $mac = $_POST['mac_address'] ?? '';
            if ($mac && License::activate($mac)) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to activate license.']);
            }
            break;

        case 'save_settings':
            $data = [
                'school_name' => $_POST['school_name'] ?? '',
                'address_tagline' => $_POST['address_tagline'] ?? '',
                'semis_code' => $_POST['semis_code'] ?? '',
                'headmaster_name' => $_POST['headmaster_name'] ?? ''
            ];

            // Handle Logo Upload
            if (isset($_FILES['school_logo']) && $_FILES['school_logo']['error'] === UPLOAD_ERR_OK) {
                $uploadDir = '../uploads/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                
                $fileInfo = pathinfo($_FILES['school_logo']['name']);
                $extension = strtolower($fileInfo['extension']);
                $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                
                if (in_array($extension, $allowed)) {
                    $fileName = 'school_logo_' . time() . '.' . $extension;
                    $targetPath = $uploadDir . $fileName;
                    
                    if (move_uploaded_file($_FILES['school_logo']['tmp_name'], $targetPath)) {
                        $data['school_logo'] = 'uploads/' . $fileName;
                    }
                }
            }
            
            if ($db->updateSchoolSettings($data)) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to save school settings.']);
            }
            break;

        case 'create_admin':
            $username = $_POST['username'] ?? '';
            $password = $_POST['password'] ?? '';
            
            $result = $db->createUserRole(0, 'Admin', $username, $password);
            if ($result['success']) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => $result['message']]);
            }
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action.']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'POST request expected.']);
}
