<?php
// api/restore_data.php

// Ensure strict JSON output even if errors occur
error_reporting(0);
ini_set('display_errors', 0);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../includes/functions.php';
require_once '../includes/db.php';
require_once '../includes/install_check.php';

header('Content-Type: application/json');

try {
    $db = new Database();
    $isAuthorized = false;

    // 1. Check if logged in as Admin or Super Admin
    if (isAdmin() || isSuperAdmin()) {
        $isAuthorized = true;
    }

    // 2. Check if valid admin/superuser credentials were provided in POST
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    if (!empty($username) && !empty($password) && $db->verifyAdmin($username, $password)) {
        $isAuthorized = true;
    }

    // 3. Check if system is not yet installed (Restore from installer)
    if (!isInstalled()) {
        $isAuthorized = true;
    }

    if (!$isAuthorized) {
        throw new Exception('Unauthorized access');
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    if (!isset($_FILES['backup_file'])) {
        throw new Exception('No file was uploaded.');
    }

    if ($_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
        $errorMsg = 'Upload failed: ';
        switch ($_FILES['backup_file']['error']) {
            case UPLOAD_ERR_INI_SIZE:   $errorMsg .= 'File exceeds upload_max_filesize in php.ini'; break;
            case UPLOAD_ERR_FORM_SIZE:  $errorMsg .= 'File exceeds MAX_FILE_SIZE in HTML form'; break;
            case UPLOAD_ERR_PARTIAL:   $errorMsg .= 'File was only partially uploaded'; break;
            case UPLOAD_ERR_NO_FILE:    $errorMsg .= 'No file was uploaded'; break;
            case UPLOAD_ERR_NO_TMP_DIR: $errorMsg .= 'Missing a temporary folder'; break;
            case UPLOAD_ERR_CANT_WRITE: $errorMsg .= 'Failed to write file to disk'; break;
            case UPLOAD_ERR_EXTENSION:  $errorMsg .= 'A PHP extension stopped the file upload'; break;
            default:                   $errorMsg .= 'Unknown upload error'; break;
        }
        throw new Exception($errorMsg);
    }

    $zipPath = $_FILES['backup_file']['tmp_name'];
    $projectRoot = realpath(__DIR__ . '/../');
    if ($projectRoot === false) {
        throw new Exception('Could not resolve application directory.');
    }

    if (!class_exists('ZipArchive')) {
        throw new Exception('PHP ZipArchive extension is not enabled. Please enable it in php.ini.');
    }

    $zip = new ZipArchive();
    $openResult = $zip->open($zipPath);
    if ($openResult !== TRUE) {
        throw new Exception('Could not open ZIP file (error code: ' . $openResult . '). It might be corrupted.');
    }

    $uploadsDir = $projectRoot . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($uploadsDir) && !mkdir($uploadsDir, 0755, true) && !is_dir($uploadsDir)) {
        throw new Exception('Could not create uploads directory.');
    }

    $restoredDatasets = 0;
    for ($index = 0; $index < $zip->numFiles; $index++) {
        $entryName = $zip->getNameIndex($index);
        if ($entryName === false || substr($entryName, -1) === '/') {
            continue;
        }

        if (preg_match('#^data/([a-zA-Z0-9_.-]+\\.csv)$#', $entryName, $matches)) {
            $contents = $zip->getFromIndex($index);
            if ($contents === false || file_put_contents(SupabaseCsvStorage::path($matches[1]), $contents) === false) {
                throw new Exception('Could not restore database data set: ' . $matches[1]);
            }
            $restoredDatasets++;
            continue;
        }

        if (preg_match('#^data/(subject_config|subject_max_marks)\\.json$#', $entryName, $matches)) {
            $contents = $zip->getFromIndex($index);
            if ($contents === false || !is_array(json_decode($contents, true)) ||
                !SupabaseCsvStorage::setAppConfig($matches[1], $contents)) {
                throw new Exception('Could not restore Supabase configuration: ' . $matches[1]);
            }
            continue;
        }

        if (strpos($entryName, 'uploads/') !== 0) {
            continue;
        }

        $relativePath = substr($entryName, strlen('uploads/'));
        $segments = explode('/', str_replace('\\', '/', $relativePath));
        if (
            $relativePath === '' ||
            strpos($relativePath, "\0") !== false ||
            preg_match('/^[a-zA-Z]:/', $relativePath) ||
            in_array('', $segments, true) ||
            in_array('.', $segments, true) ||
            in_array('..', $segments, true)
        ) {
            throw new Exception('Backup contains an invalid uploads path.');
        }

        $targetPath = $uploadsDir . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $segments);
        $targetDirectory = dirname($targetPath);
        if (!is_dir($targetDirectory) && !mkdir($targetDirectory, 0755, true) && !is_dir($targetDirectory)) {
            throw new Exception('Could not create restored uploads directory.');
        }
        $resolvedDirectory = realpath($targetDirectory);
        if (
            $resolvedDirectory === false ||
            ($resolvedDirectory !== $uploadsDir && strpos($resolvedDirectory, $uploadsDir . DIRECTORY_SEPARATOR) !== 0) ||
            is_link($targetPath)
        ) {
            throw new Exception('Backup contains an unsafe uploads path.');
        }

        $contents = $zip->getFromIndex($index);
        if ($contents === false || file_put_contents($targetPath, $contents) === false) {
            throw new Exception('Could not restore uploaded file.');
        }
    }

    $zip->close();

    if ($restoredDatasets === 0) {
        throw new Exception('The uploaded backup contains no Supabase data sets.');
    }

    // Clean all output buffers
    while (ob_get_level() > 0) ob_end_clean();
    
    echo json_encode(['success' => true, 'message' => 'Database successfully restored! All data has been updated.']);
    
} catch (Exception $e) {
    // Clean all output buffers
    while (ob_get_level() > 0) ob_end_clean();
    
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>

