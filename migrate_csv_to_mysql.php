<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/includes/MysqlCsvStorage.php';

$dataDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'data';
if (!is_dir($dataDirectory)) {
    fwrite(STDERR, "Legacy data directory not found: {$dataDirectory}\n");
    exit(1);
}

$files = glob($dataDirectory . DIRECTORY_SEPARATOR . '*.csv');
if ($files === false) {
    fwrite(STDERR, "Could not list CSV files in the legacy data directory.\n");
    exit(1);
}

if (empty($files) && !is_file($dataDirectory . DIRECTORY_SEPARATOR . 'settings.json')
    && !is_file($dataDirectory . DIRECTORY_SEPARATOR . 'subject_config.json')
    && !is_file($dataDirectory . DIRECTORY_SEPARATOR . 'subject_max_marks.json')) {
    fwrite(STDOUT, "No legacy CSV files found; nothing to migrate.\n");
    exit(0);
}

$migrated = 0;
foreach ($files as $file) {
    $contents = file_get_contents($file);
    if ($contents === false) {
        fwrite(STDERR, "Could not read {$file}; migration stopped.\n");
        exit(1);
    }

    $dataset = basename($file);
    if (file_put_contents(MysqlCsvStorage::path($dataset), $contents) === false) {
        fwrite(STDERR, "Could not migrate {$dataset}; migration stopped.\n");
        exit(1);
    }

    $migrated++;
    fwrite(STDOUT, "Migrated {$dataset}\n");
}

$legacySettings = $dataDirectory . DIRECTORY_SEPARATOR . 'settings.json';
if (!in_array('settings.csv', array_map('basename', $files), true) && is_file($legacySettings)) {
    $settingsContents = file_get_contents($legacySettings);
    $settings = $settingsContents === false ? null : json_decode($settingsContents, true);
    if (!is_array($settings)) {
        fwrite(STDERR, "Could not decode legacy settings.json; migration stopped.\n");
        exit(1);
    }

    $stream = fopen('php://temp', 'w+b');
    $headers = array_keys($settings);
    fputcsv($stream, $headers);
    fputcsv($stream, array_map(function ($key) use ($settings) {
        $value = $settings[$key];
        return is_scalar($value) || $value === null ? (string)($value ?? '') : json_encode($value);
    }, $headers));
    rewind($stream);
    $contents = stream_get_contents($stream);
    fclose($stream);
    if ($contents === false || file_put_contents(MysqlCsvStorage::path('settings.csv'), $contents) === false) {
        fwrite(STDERR, "Could not migrate settings.json; migration stopped.\n");
        exit(1);
    }
    $migrated++;
    fwrite(STDOUT, "Migrated settings.json to MySQL settings.csv data set\n");
}

$configMigrated = 0;
foreach (['subject_config', 'subject_max_marks'] as $configKey) {
    $legacyFile = $dataDirectory . DIRECTORY_SEPARATOR . $configKey . '.json';
    if (!is_file($legacyFile)) {
        continue;
    }
    $contents = file_get_contents($legacyFile);
    if ($contents === false || !is_array(json_decode($contents, true))) {
        fwrite(STDERR, "Could not read legacy {$configKey}.json; migration stopped.\n");
        exit(1);
    }
    if (!MysqlCsvStorage::setAppConfig($configKey, $contents)) {
        fwrite(STDERR, "Could not migrate {$configKey}.json; migration stopped.\n");
        exit(1);
    }
    $configMigrated++;
    fwrite(STDOUT, "Migrated {$configKey}.json to MySQL configuration\n");
}

fwrite(STDOUT, "Migration complete: {$migrated} CSV data sets and {$configMigrated} JSON configurations copied to MySQL. Original files were preserved.\n");
