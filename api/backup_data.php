<?php
require_once __DIR__ . '/../includes/auth_session.php';
require_once __DIR__ . '/../includes/db.php';
$db = new Database();
if (!isAdmin() && !isSuperAdmin()) {
    ob_end_clean();
    header('Content-Type: application/json');
    die(json_encode(['error' => 'Unauthorized access']));
}

// Get school name
$settings = $db->getSchoolSettings();
$schoolName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $settings['school_name'] ?? 'School');
$zipFilename = $schoolName . '_Backup_' . date('Y-m-d_H-i-s') . '.zip';
$tempZip = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'sms_backup_' . uniqid('', true) . '.zip';

// Create ZIP
$zip = new ZipArchive();
if ($zip->open($tempZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
    header('Content-Type: application/json');
    die(json_encode(['error' => 'Cannot create ZIP file']));
}

function addDirectoryToZip($zip, $dirPath, $zipPath = '') {
    if (!is_dir($dirPath)) return 0;
    $count = 0;
    $items = scandir($dirPath);
    
    foreach ($items as $item) {
        if ($item == '.' || $item == '..') continue;
        
        $fullPath = $dirPath . DIRECTORY_SEPARATOR . $item;
        $zipItemPath = $zipPath ? $zipPath . '/' . $item : $item;
        
        if (is_dir($fullPath)) {
            $zip->addEmptyDir($zipItemPath);
            $count += addDirectoryToZip($zip, $fullPath, $zipItemPath);
        } else {
            if ($zip->addFile($fullPath, $zipItemPath)) {
                $count++;
            }
        }
    }
    
    return $count;
}

// Export Supabase data sets in CSV format for portability.
$zip->addEmptyDir('data');
$dataCount = 0;
foreach (SupabaseCsvStorage::listDatasets() as $dataset) {
    $contents = file_get_contents(SupabaseCsvStorage::path($dataset));
    if ($contents === false || !$zip->addFromString('data/' . $dataset, $contents)) {
        $zip->close();
        @unlink($tempZip);
        http_response_code(500);
        header('Content-Type: application/json');
        die(json_encode(['error' => 'Could not add Supabase data to backup.']));
    }
    $dataCount++;
}
foreach (SupabaseCsvStorage::listAppConfigs() as $key => $contents) {
    if (!$zip->addFromString('data/' . $key . '.json', $contents)) {
        $zip->close();
        @unlink($tempZip);
        http_response_code(500);
        header('Content-Type: application/json');
        die(json_encode(['error' => 'Could not add Supabase configuration to backup.']));
    }
}

// Add uploads folder
$uploadsDir = __DIR__ . '/../uploads';
$uploadsCount = 0;
if (is_dir($uploadsDir)) {
    $zip->addEmptyDir('uploads');
    $uploadsCount = addDirectoryToZip($zip, $uploadsDir, 'uploads');
}

$zip->close();

// Check if ZIP was created successfully
if (!file_exists($tempZip)) {
    header('Content-Type: application/json');
    die(json_encode(['error' => 'ZIP file was not created']));
}

$fileSize = filesize($tempZip);
if ($fileSize == 0) {
    unlink($tempZip);
    header('Content-Type: application/json');
    die(json_encode(['error' => 'ZIP is empty. Files added: data=' . $dataCount . ', uploads=' . $uploadsCount]));
}

// Clear any accidental output
ob_end_clean();

// Send the file
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $zipFilename . '"');
header('Content-Length: ' . $fileSize);
header('Cache-Control: no-cache, must-revalidate');
header('Pragma: no-cache');

readfile($tempZip);
unlink($tempZip);
exit;

