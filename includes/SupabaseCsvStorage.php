<?php
class SupabaseCsvStorage {
    private static $config;
    private static $datasetCache = [];
    private static $datasetExistsCache = [];
    private static $appConfigCache = [];
    private static $datasetListCache = null;
    private static $appConfigListCache = null;

    private static function cachePath($kind, $key) {
        $directory = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'sms-online-supabase';
        if (!is_dir($directory)) {
            @mkdir($directory, 0700, true);
        }
        return $directory . DIRECTORY_SEPARATOR . $kind . '-' . hash('sha256', $key) . '.cache';
    }

    private static function readCache($kind, $key, $ttl = 300) {
        $path = self::cachePath($kind, $key);
        if (!is_file($path) || (time() - (int)@filemtime($path)) > $ttl) {
            return null;
        }
        $value = @file_get_contents($path);
        return $value === false ? null : $value;
    }

    private static function writeCache($kind, $key, $value) {
        @file_put_contents(self::cachePath($kind, $key), $value, LOCK_EX);
    }

    private static function deleteCache($kind, $key) {
        $path = self::cachePath($kind, $key);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public static function connection() {
        if (is_array(self::$config)) {
            return self::$config;
        }

        $configFile = __DIR__ . '/supabase_config.local.php';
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

        $url = rtrim(trim($setting('SUPABASE_URL')), '/');
        $key = trim($setting('SUPABASE_ANON_KEY'));
        if ($key === '') {
            $key = trim($setting('SUPABASE_PUBLISHABLE_KEY'));
        }
        if ($url === '' || $key === '') {
            throw new RuntimeException(
                'Configure SUPABASE_URL and SUPABASE_ANON_KEY in the PHP environment or includes/supabase_config.local.php.'
            );
        }
        if (!preg_match('#^https://[^\\s]+$#', $url)) {
            throw new RuntimeException('SUPABASE_URL must be a valid HTTPS URL.');
        }

        self::$config = ['url' => $url, 'key' => $key];
        return self::$config;
    }

    private static function request($method, $path, $body = null, $extraHeaders = []) {
        $config = self::connection();
        $headers = array_merge([
            'apikey: ' . $config['key'],
            'Authorization: Bearer ' . $config['key'],
            'Accept: application/json',
        ], $extraHeaders);

        $ch = curl_init($config['url'] . '/rest/v1/' . $path);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_ENCODING, '');
        curl_setopt($ch, CURLOPT_TCP_KEEPALIVE, 1);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        $response = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($response === false || $status < 200 || $status >= 300) {
            throw new RuntimeException('Supabase request failed (' . $status . '): ' . ($error ?: $response));
        }
        $decoded = json_decode($response, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function path($datasetName) {
        $datasetName = basename(str_replace('\\', '/', (string)$datasetName));
        if ($datasetName === '' || strpos($datasetName, '.') === 0 || !preg_match('/^[a-zA-Z0-9_.-]+$/', $datasetName)) {
            throw new InvalidArgumentException('Invalid data set name.');
        }
        self::connection();
        return 'supabasecsv://' . rawurlencode($datasetName);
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
        if (self::readCache('dataset', $datasetName) !== null) {
            self::$datasetExistsCache[$datasetName] = true;
            return true;
        }
        $rows = self::request(
            'GET',
            'sms_csv_datasets?select=dataset_name&dataset_name=eq.' . rawurlencode($datasetName)
        );
        self::$datasetExistsCache[$datasetName] = !empty($rows);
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
        $cached = self::readCache('config', $key);
        if ($cached !== null) {
            self::$appConfigCache[$key] = $cached === '' ? null : $cached;
            return self::$appConfigCache[$key];
        }
        $rows = self::request(
            'GET',
            'sms_app_config?select=config_value&config_key=eq.' . rawurlencode($key)
        );
        self::$appConfigCache[$key] = isset($rows[0]['config_value']) ? (string)$rows[0]['config_value'] : null;
        if (self::$appConfigCache[$key] !== null) {
            self::writeCache('config', $key, self::$appConfigCache[$key]);
        }
        return self::$appConfigCache[$key];
    }

    public static function listAppConfigs() {
        if (is_array(self::$appConfigListCache)) {
            return self::$appConfigListCache;
        }
        $rows = self::request('GET', 'sms_app_config?select=config_key,config_value&order=config_key.asc');
        $configs = [];
        foreach ($rows as $row) {
            $configs[(string)$row['config_key']] = (string)$row['config_value'];
        }
        self::$appConfigListCache = $configs;
        return self::$appConfigListCache;
    }

    public static function clearAppConfigs() {
        self::request('DELETE', 'sms_app_config');
        self::$appConfigCache = [];
        self::$appConfigListCache = [];
        return true;
    }

    public static function setAppConfig($key, $value) {
        self::request(
            'POST',
            'sms_app_config',
            ['config_key' => $key, 'config_value' => $value],
            ['Prefer: resolution=merge-duplicates']
        );
        self::$appConfigCache[$key] = $value;
        self::$appConfigListCache = null;
        self::writeCache('config', $key, $value);
        return true;
    }

    public static function listDatasets() {
        if (is_array(self::$datasetListCache)) {
            return self::$datasetListCache;
        }
        $rows = self::request('GET', 'sms_csv_datasets?select=dataset_name&order=dataset_name.asc');
        $datasets = [];
        foreach ($rows as $row) {
            $datasets[] = (string)$row['dataset_name'];
        }
        self::$datasetListCache = $datasets;
        return self::$datasetListCache;
    }

    public static function readDataset($datasetName) {
        if (array_key_exists($datasetName, self::$datasetCache)) {
            return self::$datasetCache[$datasetName];
        }
        $cached = self::readCache('dataset', $datasetName);
        if ($cached !== null) {
            self::$datasetCache[$datasetName] = $cached;
            self::$datasetExistsCache[$datasetName] = true;
            return $cached;
        }
        $rows = self::request(
            'GET',
            'sms_csv_datasets?select=contents&dataset_name=eq.' . rawurlencode($datasetName)
        );
        self::$datasetCache[$datasetName] = isset($rows[0]['contents']) ? (string)$rows[0]['contents'] : false;
        self::$datasetExistsCache[$datasetName] = isset($rows[0]['contents']);
        if (self::$datasetCache[$datasetName] !== false) {
            self::writeCache('dataset', $datasetName, self::$datasetCache[$datasetName]);
        }
        return self::$datasetCache[$datasetName];
    }

    public static function writeDataset($datasetName, $contents) {
        self::request(
            'POST',
            'sms_csv_datasets',
            ['dataset_name' => $datasetName, 'contents' => $contents],
            ['Prefer: resolution=merge-duplicates']
        );
        self::$datasetCache[$datasetName] = $contents;
        self::$datasetExistsCache[$datasetName] = true;
        self::$datasetListCache = null;
        self::writeCache('dataset', $datasetName, $contents);
        return true;
    }

    public static function deleteDataset($datasetName) {
        self::request(
            'DELETE',
            'sms_csv_datasets?dataset_name=eq.' . rawurlencode($datasetName)
        );
        self::$datasetCache[$datasetName] = false;
        self::$datasetExistsCache[$datasetName] = false;
        self::$datasetListCache = null;
        self::deleteCache('dataset', $datasetName);
        return true;
    }
}

class SupabaseCsvStream {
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
        $exists = SupabaseCsvStorage::readDataset($datasetName);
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
        if (!SupabaseCsvStorage::datasetExists($datasetName)) {
            return false;
        }
        return $this->statArray();
    }
    public function stream_flush() {
        if ($this->writable && $this->dirty) {
            SupabaseCsvStorage::writeDataset($this->datasetName, $this->contents);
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

if (!in_array('supabasecsv', stream_get_wrappers(), true)) {
    stream_wrapper_register('supabasecsv', SupabaseCsvStream::class);
}

