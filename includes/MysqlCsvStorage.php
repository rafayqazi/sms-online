<?php
class MysqlCsvStorage {
    private static $pdo;
    private static $schemaInitialized = false;
    private static $datasetCache = [];
    private static $datasetExistsCache = [];
    private static $allDatasetsLoaded = false;
    private static $appConfigCache = [];
    private static $datasetListCache = null;
    private static $appConfigListCache = null;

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

        $host = trim($setting('SMS_DB_HOST'));
        $port = trim($setting('SMS_DB_PORT', '3306'));
        $database = trim($setting('SMS_DB_NAME'));
        $username = $setting('SMS_DB_USER');
        $password = $setting('SMS_DB_PASSWORD');

        if ($host === '' || $database === '' || $username === '') {
            throw new RuntimeException(
                'Configure SMS_DB_HOST, SMS_DB_NAME, and SMS_DB_USER in the PHP environment or includes/database_config.local.php.'
            );
        }
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $database)) {
            throw new RuntimeException('SMS_DB_NAME may contain only letters, numbers, and underscores.');
        }
        if (!ctype_digit($port) || (int)$port < 1 || (int)$port > 65535) {
            throw new RuntimeException('SMS_DB_PORT must be a valid TCP port.');
        }

        $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $database . ';charset=utf8mb4';
        $pdoOptions = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        try {
            self::$pdo = new PDO($dsn, $username, $password, $pdoOptions);
        } catch (PDOException $exception) {
            $mysqlErrorCode = isset($exception->errorInfo[1]) ? (int)$exception->errorInfo[1] : 0;
            if ($mysqlErrorCode === 1049) {
                try {
                    $serverDsn = 'mysql:host=' . $host . ';port=' . $port . ';charset=utf8mb4';
                    $serverPdo = new PDO($serverDsn, $username, $password, $pdoOptions);
                    $serverPdo->exec(
                        'CREATE DATABASE IF NOT EXISTS `' . $database . '`'
                        . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
                    );
                    self::$pdo = new PDO($dsn, $username, $password, $pdoOptions);
                } catch (PDOException $creationException) {
                    throw new RuntimeException(
                        'MySQL database "' . $database . '" does not exist and could not be created. '
                        . 'Create it in phpMyAdmin or grant CREATE DATABASE privilege to SMS_DB_USER. '
                        . 'MySQL error: ' . $creationException->getMessage(),
                        0,
                        $creationException
                    );
                }
            } else {
                throw new RuntimeException('MySQL connection failed: ' . $exception->getMessage(), 0, $exception);
            }
        }

        return self::$pdo;
    }

    public static function ensureSchema() {
        if (self::$schemaInitialized) {
            return;
        }
        $pdo = self::connection();
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS sms_data_sets (
                dataset_name VARCHAR(191) NOT NULL PRIMARY KEY,
                contents LONGTEXT NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS sms_app_config (
                config_key VARCHAR(191) NOT NULL PRIMARY KEY,
                config_value LONGTEXT NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        self::$schemaInitialized = true;
    }

    /**
     * Batch-loads all datasets in a single SQL query into per-request memory cache.
     * Turns 15-25 sequential SELECT round-trips per page load into just 1.
     */
    public static function preloadAllDatasets() {
        if (self::$allDatasetsLoaded) {
            return;
        }
        $pdo = self::connection();
        try {
            $rows = $pdo->query('SELECT dataset_name, contents FROM sms_data_sets')->fetchAll();
        } catch (PDOException $e) {
            $code = isset($e->errorInfo[1]) ? (int)$e->errorInfo[1] : 0;
            if ($code === 1146 || $e->getCode() === '42S02') {
                self::ensureSchema();
                $rows = $pdo->query('SELECT dataset_name, contents FROM sms_data_sets')->fetchAll();
            } else {
                throw $e;
            }
        }
        $names = [];
        foreach ($rows as $row) {
            $name = (string)$row['dataset_name'];
            self::$datasetCache[$name] = (string)$row['contents'];
            self::$datasetExistsCache[$name] = true;
            $names[] = $name;
        }
        sort($names, SORT_STRING);
        self::$datasetListCache = $names;
        self::$allDatasetsLoaded = true;
    }

    public static function path($datasetName) {
        $datasetName = basename(str_replace('\\', '/', (string)$datasetName));
        if ($datasetName === '' || strpos($datasetName, '.') === 0 || !preg_match('/^[a-zA-Z0-9_.-]+$/', $datasetName)) {
            throw new InvalidArgumentException('Invalid data set name.');
        }
        self::connection();
        return 'mysqlcsv://' . rawurlencode($datasetName);
    }

    public static function isInstalled() {
        $settings = self::readDataset('settings.csv');
        if ($settings !== false) {
            $stream = fopen('php://temp', 'w+b');
            fwrite($stream, $settings);
            rewind($stream);
            $headers = fgetcsv($stream);
            $values = fgetcsv($stream);
            fclose($stream);
            if (is_array($headers) && is_array($values)) {
                $values = array_slice(array_pad($values, count($headers), ''), 0, count($headers));
                $data = array_combine($headers, $values);
                if (is_array($data)
                    && !empty($data['admin_username'])
                    && !empty($data['admin_password_hash'])) {
                    return true;
                }
            }
        }
        return self::hasAdministratorRole();
    }

    public static function datasetExists($datasetName) {
        if (array_key_exists($datasetName, self::$datasetExistsCache)) {
            return self::$datasetExistsCache[$datasetName];
        }
        if (!self::$allDatasetsLoaded) {
            self::preloadAllDatasets();
        }
        if (!array_key_exists($datasetName, self::$datasetExistsCache)) {
            self::$datasetExistsCache[$datasetName] = false;
            self::$datasetCache[$datasetName] = false;
        }
        return self::$datasetExistsCache[$datasetName];
    }

    public static function datasetRowCount($datasetName) {
        $contents = self::readDataset($datasetName);
        if ($contents === false) {
            return 0;
        }
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $contents);
        rewind($stream);
        fgetcsv($stream);
        $count = 0;
        while (fgetcsv($stream) !== false) {
            $count++;
        }
        fclose($stream);
        return $count;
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
        if (array_key_exists($key, self::$appConfigCache)) {
            return self::$appConfigCache[$key];
        }
        $statement = self::connection()->prepare(
            'SELECT config_value FROM sms_app_config WHERE config_key = :config_key LIMIT 1'
        );
        $statement->execute(['config_key' => $key]);
        $value = $statement->fetchColumn();
        self::$appConfigCache[$key] = $value === false ? null : (string)$value;
        return self::$appConfigCache[$key];
    }

    public static function listAppConfigs() {
        if (is_array(self::$appConfigListCache)) {
            return self::$appConfigListCache;
        }
        $rows = self::connection()->query(
            'SELECT config_key, config_value FROM sms_app_config ORDER BY config_key ASC'
        )->fetchAll();
        $configs = [];
        foreach ($rows as $row) {
            $configs[(string)$row['config_key']] = (string)$row['config_value'];
        }
        self::$appConfigListCache = $configs;
        return self::$appConfigListCache;
    }

    public static function clearAppConfigs() {
        self::connection()->exec('DELETE FROM sms_app_config');
        self::$appConfigCache = [];
        self::$appConfigListCache = [];
        return true;
    }

    public static function setAppConfig($key, $value) {
        $statement = self::connection()->prepare(
            'INSERT INTO sms_app_config (config_key, config_value)
             VALUES (:config_key, :config_value)
             ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)'
        );
        $statement->execute(['config_key' => $key, 'config_value' => $value]);
        self::$appConfigCache[$key] = $value;
        self::$appConfigListCache = null;
        return true;
    }

    public static function listDatasets() {
        if (is_array(self::$datasetListCache)) {
            return self::$datasetListCache;
        }
        $rows = self::connection()->query(
            'SELECT dataset_name FROM sms_data_sets ORDER BY dataset_name ASC'
        )->fetchAll();
        self::$datasetListCache = array_map(function ($row) {
            return (string)$row['dataset_name'];
        }, $rows);
        return self::$datasetListCache;
    }

    public static function readDataset($datasetName) {
        if (array_key_exists($datasetName, self::$datasetCache)) {
            return self::$datasetCache[$datasetName];
        }
        if (!self::$allDatasetsLoaded) {
            self::preloadAllDatasets();
        }
        if (!array_key_exists($datasetName, self::$datasetCache)) {
            self::$datasetCache[$datasetName] = false;
            self::$datasetExistsCache[$datasetName] = false;
        }
        return self::$datasetCache[$datasetName];
    }

    public static function writeDataset($datasetName, $contents) {
        $sql = 'INSERT INTO sms_data_sets (dataset_name, contents)
                VALUES (:dataset_name, :contents)
                ON DUPLICATE KEY UPDATE contents = VALUES(contents)';
        try {
            $statement = self::connection()->prepare($sql);
            $statement->execute(['dataset_name' => $datasetName, 'contents' => $contents]);
        } catch (PDOException $e) {
            $code = isset($e->errorInfo[1]) ? (int)$e->errorInfo[1] : 0;
            if ($code === 1146 || $e->getCode() === '42S02') {
                self::ensureSchema();
                $statement = self::connection()->prepare($sql);
                $statement->execute(['dataset_name' => $datasetName, 'contents' => $contents]);
            } else {
                throw $e;
            }
        }
        self::$datasetCache[$datasetName] = $contents;
        self::$datasetExistsCache[$datasetName] = true;
        self::$datasetListCache = null;
        return true;
    }

    public static function deleteDataset($datasetName) {
        $statement = self::connection()->prepare(
            'DELETE FROM sms_data_sets WHERE dataset_name = :dataset_name'
        );
        $statement->execute(['dataset_name' => $datasetName]);
        self::$datasetCache[$datasetName] = false;
        self::$datasetExistsCache[$datasetName] = false;
        self::$datasetListCache = null;
        return true;
    }
}

class MysqlCsvStream {
    public $context;
    private $datasetName;
    private $contents = '';
    private $position = 0;
    private $writable = false;
    private $dirty = false;

    public function stream_open($path, $mode, $options, &$openedPath) {
        $datasetName = rawurldecode((string)parse_url($path, PHP_URL_HOST));
        if ($datasetName === '') {
            return false;
        }
        $this->datasetName = $datasetName;
        $this->writable = strpos($mode, 'w') !== false || strpos($mode, 'a') !== false || strpos($mode, 'x') !== false || strpos($mode, 'c') !== false || strpos($mode, '+') !== false;
        $exists = MysqlCsvStorage::readDataset($datasetName);
        if (strpos($mode, 'r') !== false && strpos($mode, '+') === false && $exists === false) {
            return false;
        }
        if (strpos($mode, 'x') !== false && $exists !== false) {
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

    public function stream_tell() { return $this->position; }
    public function stream_eof() { return $this->position >= strlen($this->contents); }
    public function stream_seek($offset, $whence = SEEK_SET) {
        if ($whence === SEEK_CUR) { $offset += $this->position; }
        elseif ($whence === SEEK_END) { $offset += strlen($this->contents); }
        if ($offset < 0) { return false; }
        $this->position = $offset;
        return true;
    }
    public function stream_stat() { return $this->statArray(); }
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
        if (!$this->writable || $newSize < 0) { return false; }
        $this->contents = substr($this->contents, 0, $newSize);
        if (strlen($this->contents) < $newSize) {
            $this->contents = str_pad($this->contents, $newSize, "\0");
        }
        $this->position = min($this->position, $newSize);
        $this->dirty = true;
        return true;
    }
    public function stream_lock($operation) { return true; }
    public function stream_close() { $this->stream_flush(); }
    public function stream_metadata($path, $option, $value) { return $option !== STREAM_META_TOUCH; }

    private function statArray($size = null) {
        if ($size === null) { $size = strlen($this->contents); }
        return [
            0 => 0, 1 => 0, 2 => 0100666, 3 => 1, 4 => 0, 5 => 0, 6 => 0,
            7 => $size, 8 => time(), 9 => time(), 10 => time(), 11 => -1, 12 => -1,
            'dev' => 0, 'ino' => 0, 'mode' => 0100666, 'nlink' => 1, 'uid' => 0,
            'gid' => 0, 'rdev' => 0, 'size' => $size, 'atime' => time(),
            'mtime' => time(), 'ctime' => time(), 'blksize' => -1, 'blocks' => -1,
        ];
    }
}

if (!in_array('mysqlcsv', stream_get_wrappers(), true)) {
    stream_wrapper_register('mysqlcsv', MysqlCsvStream::class);
}
