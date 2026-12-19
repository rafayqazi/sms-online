<?php
class MysqlCsvStorage {
    private static $pdo;

    public static function connection() {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $configFile = __DIR__ . '/database_config.local.php';
        $config = is_file($configFile) ? require $configFile : [];
        if (!is_array($config)) {
            throw new RuntimeException('Database configuration must return an array.');
        }

        $setting = function ($name, $default = '') use ($config) {
            $environmentValue = getenv($name);
            if ($environmentValue !== false && $environmentValue !== '') {
                return $environmentValue;
            }
            return isset($config[$name]) && is_string($config[$name])
                ? $config[$name]
                : $default;
        };

        $database = trim($setting('SMS_DB_NAME'));
        $username = trim($setting('SMS_DB_USER'));
        if ($database === '' || $username === '') {
            throw new RuntimeException(
                'Configure SMS_DB_NAME and SMS_DB_USER in the PHP environment or includes/database_config.local.php.'
            );
        }

        $host = trim($setting('SMS_DB_HOST', '127.0.0.1'));
        $port = trim($setting('SMS_DB_PORT', '3306'));
        $password = $setting('SMS_DB_PASSWORD');

        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $database);
        self::$pdo = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        self::$pdo->exec(
            'CREATE TABLE IF NOT EXISTS sms_csv_datasets (' .
            'dataset_name VARCHAR(191) NOT NULL PRIMARY KEY,' .
            'table_name VARCHAR(64) NOT NULL UNIQUE,' .
            'headers_json LONGTEXT NOT NULL,' .
            'updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP' .
            ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        self::$pdo->exec(
            'CREATE TABLE IF NOT EXISTS sms_app_config (' .
            'config_key VARCHAR(191) NOT NULL PRIMARY KEY,' .
            'config_value LONGTEXT NOT NULL,' .
            'updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP' .
            ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        return self::$pdo;
    }

    public static function path($datasetName) {
        $datasetName = basename(str_replace('\\', '/', (string)$datasetName));
        if ($datasetName === '' || strpos($datasetName, '.') === 0 || !preg_match('/^[a-zA-Z0-9_.-]+$/', $datasetName)) {
            throw new InvalidArgumentException('Invalid MySQL data set name.');
        }
        self::connection();
        return 'mysqlcsv://' . rawurlencode($datasetName);
    }

    public static function isInstalled() {
        if (self::datasetRowCount('database.csv') > 0 || self::hasAdministratorRole()) {
            return true;
        }
        $settings = self::readDataset('settings.csv');
        if ($settings === false) {
            return false;
        }

        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $settings);
        rewind($stream);
        $headers = fgetcsv($stream);
        $values = fgetcsv($stream);
        fclose($stream);
        if (!is_array($headers) || !is_array($values)) {
            return false;
        }
        $values = array_slice(array_pad($values, count($headers), ''), 0, count($headers));
        $data = array_combine($headers, $values);
        return is_array($data)
            && !empty($data['admin_username'])
            && !empty($data['admin_password_hash']);
    }

    public static function datasetExists($datasetName) {
        $statement = self::connection()->prepare(
            'SELECT 1 FROM sms_csv_datasets WHERE dataset_name = :dataset LIMIT 1'
        );
        $statement->execute(['dataset' => $datasetName]);
        return (bool)$statement->fetchColumn();
    }

    public static function datasetRowCount($datasetName) {
        $metadata = self::connection()->prepare(
            'SELECT table_name FROM sms_csv_datasets WHERE dataset_name = :dataset'
        );
        $metadata->execute(['dataset' => $datasetName]);
        $tableName = $metadata->fetchColumn();
        if ($tableName === false) {
            return 0;
        }
        return (int)self::connection()->query(
            'SELECT COUNT(*) FROM ' . self::quoteIdentifier($tableName)
        )->fetchColumn();
    }

    private static function hasAdministratorRole() {
        $contents = self::readDataset('user_roles.csv');
        if ($contents === false) {
            return false;
        }

        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $contents);
        rewind($stream);
        $headers = fgetcsv($stream);
        $roleIndex = is_array($headers) ? array_search('role', $headers, true) : false;
        $hasAdmin = false;
        while (($row = fgetcsv($stream)) !== false) {
            if ($roleIndex !== false && in_array($row[$roleIndex] ?? '', ['Admin', 'Super Admin'], true)) {
                $hasAdmin = true;
                break;
            }
        }
        fclose($stream);
        return $hasAdmin;
    }

    public static function getAppConfig($key) {
        $statement = self::connection()->prepare(
            'SELECT config_value FROM sms_app_config WHERE config_key = :config_key'
        );
        $statement->execute(['config_key' => $key]);
        $value = $statement->fetchColumn();
        return $value === false ? null : $value;
    }

    public static function listAppConfigs() {
        $statement = self::connection()->query(
            'SELECT config_key, config_value FROM sms_app_config ORDER BY config_key'
        );
        return $statement->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public static function clearAppConfigs() {
        return self::connection()->exec('DELETE FROM sms_app_config') !== false;
    }

    public static function setAppConfig($key, $value) {
        $statement = self::connection()->prepare(
            'INSERT INTO sms_app_config (config_key, config_value) VALUES (:config_key, :config_value) ' .
            'ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)'
        );
        return $statement->execute(['config_key' => $key, 'config_value' => $value]);
    }

    public static function listDatasets() {
        $statement = self::connection()->query(
            'SELECT dataset_name FROM sms_csv_datasets ORDER BY dataset_name'
        );
        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    private static function tableName($datasetName) {
        return 'sms_data_' . substr(hash('sha256', $datasetName), 0, 40);
    }

    private static function quoteIdentifier($identifier) {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    public static function readDataset($datasetName) {
        $pdo = self::connection();
        $metadata = $pdo->prepare(
            'SELECT table_name, headers_json FROM sms_csv_datasets WHERE dataset_name = :dataset'
        );
        $metadata->execute(['dataset' => $datasetName]);
        $dataset = $metadata->fetch();
        if (!$dataset) {
            return false;
        }

        $headers = json_decode($dataset['headers_json'], true);
        if (!is_array($headers)) {
            throw new RuntimeException('Invalid MySQL data set metadata: ' . $datasetName);
        }

        $table = self::quoteIdentifier($dataset['table_name']);
        $fields = [];
        foreach (array_keys($headers) as $index) {
            $fields[] = self::quoteIdentifier('field_' . $index);
        }
        $select = $fields ? implode(', ', $fields) : '';
        $sql = 'SELECT ' . ($select ? $select . ', ' : '') . '`row_order` FROM ' . $table . ' ORDER BY `row_order`, `row_id`';
        $rows = $pdo->query($sql)->fetchAll();

        $stream = fopen('php://temp', 'w+b');
        fputcsv($stream, $headers);
        foreach ($rows as $record) {
            $values = [];
            foreach (array_keys($headers) as $index) {
                $values[] = $record['field_' . $index] ?? '';
            }
            fputcsv($stream, $values);
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);
        return $contents;
    }

    public static function writeDataset($datasetName, $contents) {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $contents);
        rewind($stream);
        $headers = fgetcsv($stream);
        if (!is_array($headers)) {
            $headers = [];
        }

        $rows = [];
        while (($row = fgetcsv($stream)) !== false) {
            $rows[] = array_slice(array_pad($row, count($headers), ''), 0, count($headers));
        }
        fclose($stream);

        $pdo = self::connection();
        $tableName = self::tableName($datasetName);
        $quotedTable = self::quoteIdentifier($tableName);
        $columns = [
            '`row_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
            '`row_order` INT UNSIGNED NOT NULL',
            'KEY `idx_row_order` (`row_order`)',
        ];
        foreach (array_keys($headers) as $index) {
            $columns[] = self::quoteIdentifier('field_' . $index) . ' LONGTEXT NULL';
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS ' . $quotedTable . ' (' .
            implode(', ', $columns) .
            ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $existingColumns = $pdo->query('SHOW COLUMNS FROM ' . $quotedTable)->fetchAll(PDO::FETCH_COLUMN);
        foreach (array_keys($headers) as $index) {
            $column = 'field_' . $index;
            if (!in_array($column, $existingColumns, true)) {
                $pdo->exec('ALTER TABLE ' . $quotedTable . ' ADD ' . self::quoteIdentifier($column) . ' LONGTEXT NULL');
            }
        }

        $pdo->beginTransaction();
        try {
            $metadata = $pdo->prepare(
                'INSERT INTO sms_csv_datasets (dataset_name, table_name, headers_json) ' .
                'VALUES (:dataset, :table_name, :headers) ' .
                'ON DUPLICATE KEY UPDATE table_name = VALUES(table_name), headers_json = VALUES(headers_json)'
            );
            $metadata->execute([
                'dataset' => $datasetName,
                'table_name' => $tableName,
                'headers' => json_encode(array_values($headers), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);

            $pdo->exec('DELETE FROM ' . $quotedTable);
            if ($headers) {
                $fieldNames = [];
                $placeholders = [];
                foreach (array_keys($headers) as $index) {
                    $fieldNames[] = self::quoteIdentifier('field_' . $index);
                    $placeholders[] = ':field_' . $index;
                }
                $sql = 'INSERT INTO ' . $quotedTable . ' (`row_order`, ' . implode(', ', $fieldNames) . ') ' .
                    'VALUES (:row_order, ' . implode(', ', $placeholders) . ')';
                $insert = $pdo->prepare($sql);
                foreach ($rows as $rowIndex => $row) {
                    $values = ['row_order' => $rowIndex];
                    foreach ($row as $index => $value) {
                        $values['field_' . $index] = $value;
                    }
                    $insert->execute($values);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function deleteDataset($datasetName) {
        $pdo = self::connection();
        $statement = $pdo->prepare(
            'SELECT table_name FROM sms_csv_datasets WHERE dataset_name = :dataset'
        );
        $statement->execute(['dataset' => $datasetName]);
        $tableName = $statement->fetchColumn();
        if ($tableName === false) {
            return true;
        }

        $pdo->exec('DROP TABLE ' . self::quoteIdentifier($tableName));
        $delete = $pdo->prepare('DELETE FROM sms_csv_datasets WHERE dataset_name = :dataset');
        return $delete->execute(['dataset' => $datasetName]);
    }
}

class MysqlCsvStream {
    public $context;
    private $datasetName;
    private $contents = '';
    private $position = 0;
    private $writable = false;
    private $dirty = false;
    private $lockName;
    private $lockHeld = false;

    public function stream_open($path, $mode, $options, &$openedPath) {
        $datasetName = rawurldecode((string)parse_url($path, PHP_URL_HOST));
        if ($datasetName === '') {
            return false;
        }

        $this->datasetName = $datasetName;
        $this->writable = strpos($mode, 'w') !== false || strpos($mode, 'a') !== false || strpos($mode, 'x') !== false || strpos($mode, 'c') !== false || strpos($mode, '+') !== false;
        if ($this->writable) {
            $this->lockName = 'sms_csv_' . substr(hash('sha256', $datasetName), 0, 48);
            $lock = MysqlCsvStorage::connection()->prepare('SELECT GET_LOCK(:lock_name, 10)');
            $lock->execute(['lock_name' => $this->lockName]);
            $this->lockHeld = (int)$lock->fetchColumn() === 1;
            if (!$this->lockHeld) {
                return false;
            }
        }

        $exists = MysqlCsvStorage::readDataset($datasetName);
        if (strpos($mode, 'r') !== false && strpos($mode, '+') === false && $exists === false) {
            $this->releaseLock();
            return false;
        }
        if (strpos($mode, 'x') !== false && $exists !== false) {
            $this->releaseLock();
            return false;
        }

        if ($this->writable) {
            if (strpos($mode, 'a') !== false || strpos($mode, 'c') !== false || strpos($mode, '+') !== false) {
                $this->contents = $exists === false ? '' : $exists;
                $this->position = strpos($mode, 'a') !== false ? strlen($this->contents) : 0;
            }
        } else {
            $this->contents = $exists;
        }

        $openedPath = $path;
        return true;
    }

    public function stream_read($count) {
        $read = substr($this->contents, $this->position, $count);
        $this->position += strlen($read);
        return $read;
    }

    public function stream_write($data) {
        if (!$this->writable) {
            return 0;
        }
        if ($this->position > strlen($this->contents)) {
            $this->contents = str_pad($this->contents, $this->position, "\0");
        }
        $this->contents = substr_replace($this->contents, $data, $this->position, strlen($data));
        $this->position += strlen($data);
        $this->dirty = true;
        return strlen($data);
    }

    public function stream_tell() {
        return $this->position;
    }

    public function stream_eof() {
        return $this->position >= strlen($this->contents);
    }

    public function stream_seek($offset, $whence = SEEK_SET) {
        if ($whence === SEEK_CUR) {
            $offset += $this->position;
        } elseif ($whence === SEEK_END) {
            $offset += strlen($this->contents);
        }
        if ($offset < 0) {
            return false;
        }
        $this->position = $offset;
        return true;
    }

    public function stream_stat() {
        return $this->statArray();
    }

    public function url_stat($path, $flags) {
        $datasetName = rawurldecode((string)parse_url($path, PHP_URL_HOST));
        if (!MysqlCsvStorage::datasetExists($datasetName)) {
            return false;
        }
        return $this->statArray();
    }

    public function stream_flush() {
        if ($this->writable && $this->dirty) {
            MysqlCsvStorage::writeDataset($this->datasetName, $this->contents);
            $this->dirty = false;
        }
        return true;
    }

    public function stream_truncate($newSize) {
        if (!$this->writable || $newSize < 0) {
            return false;
        }
        $this->contents = substr($this->contents, 0, $newSize);
        if (strlen($this->contents) < $newSize) {
            $this->contents = str_pad($this->contents, $newSize, "\0");
        }
        $this->position = min($this->position, $newSize);
        $this->dirty = true;
        return true;
    }

    public function stream_lock($operation) {
        return $this->lockHeld || !$this->writable;
    }

    public function stream_close() {
        try {
            $this->stream_flush();
        } finally {
            $this->releaseLock();
        }
    }

    public function stream_metadata($path, $option, $value) {
        return $option !== STREAM_META_TOUCH;
    }

    private function statArray($size = null) {
        if ($size === null) {
            $size = strlen($this->contents);
        }
        return [
            0 => 0, 1 => 0, 2 => 0100666, 3 => 1, 4 => 0, 5 => 0, 6 => 0,
            7 => $size, 8 => time(), 9 => time(), 10 => time(), 11 => -1, 12 => -1,
            'dev' => 0, 'ino' => 0, 'mode' => 0100666, 'nlink' => 1, 'uid' => 0,
            'gid' => 0, 'rdev' => 0, 'size' => $size, 'atime' => time(),
            'mtime' => time(), 'ctime' => time(), 'blksize' => -1, 'blocks' => -1,
        ];
    }

    private function releaseLock() {
        if (!$this->lockHeld) {
            return;
        }
        $statement = MysqlCsvStorage::connection()->prepare('SELECT RELEASE_LOCK(:lock_name)');
        $statement->execute(['lock_name' => $this->lockName]);
        $this->lockHeld = false;
    }
}

if (!in_array('mysqlcsv', stream_get_wrappers(), true)) {
    stream_wrapper_register('mysqlcsv', MysqlCsvStream::class);
}