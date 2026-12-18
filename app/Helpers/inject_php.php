<?php

/**
 * Inject php native functions.
 * using FFI or Custom functions
 * @author Lutvi <lutvip19@gmail.com>
 */

if (!defined('BASEPATH')) {
    // Naik 2 tingkat dari /app/app/Core untuk mencapai /app (Root Proyek)
    define('BASEPATH', dirname(dirname(__DIR__)) . DIRECTORY_SEPARATOR);
}

// Opsional: Jika Anda juga mendefinisikan APPPATH (jalur ke folder app internal)
if (!defined('APPPATH')) {
    // Naik 1 tingkat dari /app/app/Core untuk mencapai /app/app
    define('APPPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR);
}

if (!defined("BASEPATH_FFI")) {
    define("BASEPATH_FFI", BASEPATH . DIRECTORY_SEPARATOR . "ffi" . DIRECTORY_SEPARATOR);
}

// echo BASEPATH_FFI;
// exit(0);

if (!function_exists('path_join')) {
    function path_join(...$parts)
    {
        // 1. Gabungkan semua argumen menggunakan DIRECTORY_SEPARATOR standar
        // 2. Gunakan regex untuk mengganti double slash (// atau \\) menjadi single slash
        $path = implode(DIRECTORY_SEPARATOR, $parts);
        return preg_replace('#[\\\\/]+#', DIRECTORY_SEPARATOR, $path);
    }

    // // Otomatis bersih, tidak peduli jika di dalam konstanta ada slash atau tidak
    // $modelFile = path_join(BASEPATH, 'app', 'Models', $modelName . 'Model.php');
    // $ffiFile   = path_join(BASEPATH, 'ffi', 'lib', 'sanitize.so');
}

/**
 * Memastikan lingkungan berjalan di Versi PHP yang sesuai
 */
if (!function_exists("ensure_minimum_php_version")) {
    function ensure_minimum_php_version(?string $version = "8.4.0")
    {
        if (is_null($version)) {
            return;
        }

        if (version_compare(PHP_VERSION, $version, "<")) {
            $message = "ERROR: PHP $version or higher is required. Current: " . PHP_VERSION;

            if (PHP_SAPI === "cli") {
                fwrite(STDERR, $message . PHP_EOL);
            } else {
                http_response_code(500);
                print($message);
            }
            exit(1);
        }
    }
}

/**
 * Setup Debugging hanya untuk Deprecated
 */
if (!function_exists("debug_deprecated_only")) {
    function debug_deprecated_only()
    {
        error_reporting(E_DEPRECATED | E_USER_DEPRECATED);
        ini_set("display_errors", 1);
        ini_set("display_startup_errors", 1);
    }
}

/**
 * Deteksi apakah script dijaankan dari CLI.
 */
if (!function_exists("is_cli")) {
    function is_cli(): bool
    {
        return PHP_SAPI === "cli" || defined("STDIN");
    }
}

/**
 * Membaca baris terakhir dari file log (Performa Tinggi)
 * Pengganti file_get_contents untuk file besar.
 */
if (!function_exists("tail_logs")) {
    function tail_logs(string $filepath, int $lines = 100): string
    {
        if (!file_exists($filepath)) {
            return "Log file not found.";
        }

        // Gunakan tail jika di Linux/Unix untuk kecepatan maksimal
        if (str_contains(PHP_OS, "WIN")) {
            // Fallback untuk Windows (Sederhana)
            $data = file($filepath);
            return implode("", array_slice($data, -$lines));
        }

        $escaped_path = escapeshellarg($filepath);
        return (string) shell_exec("tail -n $lines $escaped_path 2>&1");
    }
}

/**
 * Melakukan rotate log jika ukuran file melebihi batas
 * dan menghapus backup lama (Auto-Cleanup).
 * @param string $logFile Path file log utama
 * @param int $maxSizeBytes Batas ukuran file (default 5MB)
 * @param int $keepDays Jumlah hari file backup disimpan (default 7 hari)
 */
if (!function_exists("rotate_log_if_large")) {
    function rotate_log_if_large(string $logFile, int $maxSizeBytes = 5242880, int $keepDays = 7)
    {
        // 1. PROSES ROTASI (Jika file terlalu besar)
        if (file_exists($logFile) && filesize($logFile) > $maxSizeBytes) {
            $backupPath = $logFile . "." . date("Ymd_His") . ".bak";

            // Pindahkan file lama ke backup
            if (rename($logFile, $backupPath)) {
                touch($logFile);
                chmod($logFile, 0666);
            }
        }

        // 2. AUTO-CLEANUP (Hapus backup yang sudah tua)
        $logDir = dirname($logFile);
        $logFileName = basename($logFile);

        // Cari semua file yang berakhiran .bak yang terkait dengan log ini
        $backups = glob($logDir . "/" . $logFileName . ".*.bak");

        if ($backups) {
            $secondsInDay = 86400;
            $threshold = time() - $keepDays * $secondsInDay;

            foreach ($backups as $file) {
                // Jika waktu modifikasi file lebih lama dari ambang batas
                if (filemtime($file) < $threshold) {
                    unlink($file); // Hapus file
                }
            }
        }
    }
}

/**
 * Sanitasi JSON berdasarkan tipe data.
 * Mendukung string, integer, float, boolean, dan array secara rekursif.
 */
if (!function_exists("sanitizeJson")) {
    function sanitizeJson($dataJson)
    {
        // Ensure input is a string (if passed as an array/object)
        $input = is_string($dataJson) ? $dataJson : json_encode($dataJson);

        $ffi = \FFI::cdef(
            "
            char* SanitizeJSON(char* input);
            void free(void* ptr);
        ",
            path_join(BASEPATH_FFI, "lib", "sanitize.so"),
        );

        $cResult = $ffi->SanitizeJSON($input);

        if ($cResult === null) {
            return null;
        }

        // Convert the C pointer back to a PHP string
        $safeJson = \FFI::string($cResult);

        // Free the memory allocated by Go's C.CString
        $ffi->free($cResult);

        return $safeJson;
    }
}

/**
 * Format Request ID.
 * Mendukung enkripsi dengan custom key.
 */
if (!function_exists("formatReqId")) {
    function formatReqId($reqId = null, $encryption = false, $key = null)
    {
        // Default flag encrpytion_id dari config
        $encryption = boolval(config("app.encrpytion_id") ?: (is_null($key) ? $encryption : true));
        // dd($encryption);
        // dd($reqId);

        // Jika Request format menjadi integer
        if ($_REQUEST && isset($_REQUEST["id"])) {
            // Set request ID
            if (isset($_REQUEST["id"]) || $reqId) {
                $reqId = $reqId ?? $_POST["id"] ?? $_GET["id"] ?? $_REQUEST["id"];
                // dd($reqId);
            }

            // Pastikan ID bukan type integer agar bisa di decrypt
            if ($reqId && $encryption && !filter_var($reqId, FILTER_VALIDATE_INT)) {
                $reqId = decryptData($reqId, $key);
            }
            // dd($reqId);

            return (int) $reqId;
        } else {
            // Hanya proses type data integer
            if (!$reqId || !preg_match('/^-?\d+$/', (string) $reqId)) {
                return null;
            }

            // Pastikan type data ID adalah integer agar bisa di encrypt
            if ($encryption && filter_var($reqId, FILTER_VALIDATE_INT)) {
                $reqId = encryptData($reqId, $key);
            }

            return $reqId;
        }

        return null;
    }
}

/**
 * Refine the raw $_REQUEST data into native types
 */
if (!function_exists("refineRequest")) {
    function refineRequest(array $request, array $rules): array
    {
        $filters = [];

        foreach ($rules as $field => $ruleString) {
            if (!isset($request[$field])) {
                continue;
            }

            // Map Go-style rules back to PHP Filter constants
            $tags = explode(",", (string) $ruleString);

            if (in_array("numeric", $tags)) {
                // Handles both int and float
                if (str_contains((string) $request[$field], ".")) {
                    $filters[$field] = FILTER_VALIDATE_FLOAT;
                } else {
                    $filters[$field] = FILTER_VALIDATE_INT;
                }
            } elseif (in_array("email", $tags)) {
                $filters[$field] = FILTER_SANITIZE_EMAIL;
            } elseif (in_array("url", $tags)) {
                $filters[$field] = FILTER_SANITIZE_URL;
            } else {
                $filters[$field] = FILTER_DEFAULT;
            }
        }

        // filter_var_array returns the refined data or null/false on failure
        $refined = filter_var_array($request, $filters);

        // Manual cast for Booleans (since they often arrive as "true"/"false" strings)
        foreach ($request as $key => $value) {
            if ($value === "true") {
                $refined[$key] = true;
            }
            if ($value === "false") {
                $refined[$key] = false;
            }
        }

        return $refined;
    }
}

/**
 * Validasi Struct berdasarkan tipe data.
 * Mendukung Rules required, email, string, integer, float, boolean, dll.
 * https://pkg.go.dev/github.com/go-playground/validator#section-documentation
 */
if (!function_exists("validateStructData")) {
    function validateStructData($data, $rules)
    {
        static $ffi = null;
        if ($ffi === null) {
            $ffi = \FFI::cdef(
                "
                char* ValidateDynamic(char* input);
                void free(void* ptr);
            ",
                path_join(BASEPATH_FFI, 'lib', 'dynamic_validate.so'),
            );
        }

        // Wrap data and rules into one JSON object
        $payload = json_encode([
            "lang" => config('app.lang', 'en'), // en || id
            "data" => $data,
            "rules" => $rules,
        ]);

        $cResult = $ffi->ValidateDynamic($payload);
        $response = json_decode(\FFI::string($cResult), true);
        $ffi->free($cResult);

        return $response;
    }
}

/**
 * Get Struct roles
 */
if (!function_exists("parseStructToRules")) {
    function parseStructToRules(string $className): array
    {
        $reflection = new ReflectionClass($className);
        $rules = [];

        foreach ($reflection->getProperties() as $property) {
            // FIX: Use the fully qualified class name for the attribute
            $attributes = $property->getAttributes(\App\Core\Database\SchemaProperty::class);

            if (empty($attributes)) {
                continue;
            }

            $attr = $attributes[0]->newInstance();
            $goTags = [];

            // ... (rest of your logic is correct)
            if ($attr->required) {
                $goTags[] = "required";
            }
            if ($attr->omitempty) {
                $goTags[] = "omitempty";
            }
            if ($attr->email) {
                $goTags[] = "email";
            }
            if ($attr->numeric) {
                $goTags[] = "numeric";
            }
            if ($attr->boolean) {
                $goTags[] = "boolean";
            }
            if ($attr->gt !== null) {
                $goTags[] = "gt={$attr->gt}";
            }
            if ($attr->gte !== null) {
                $goTags[] = "gte={$attr->gte}";
            }
            if ($attr->lt !== null) {
                $goTags[] = "lt={$attr->lt}";
            }
            if ($attr->lte !== null) {
                $goTags[] = "lte={$attr->lte}";
            }
            if ($attr->min !== null) {
                $goTags[] = "min={$attr->min}";
            }
            if ($attr->max !== null) {
                $goTags[] = "max={$attr->max}";
            }
            if (!empty($attr->custom)) {
                $goTags[] = $attr->custom;
            }

            $rules[$property->getName()] = implode(",", $goTags);
        }

        return $rules;
    }
}

function getCastRules(string $structClass): array
{
    $reflection = new \ReflectionClass($structClass);
    $casts = [];

    foreach ($reflection->getProperties() as $property) {
        $attributes = $property->getAttributes(\App\Core\Database\SchemaProperty::class);
        if (empty($attributes)) {
            continue;
        }

        $attr = $attributes[0]->newInstance();
        $propName = $property->getName();

        // Tentukan tipe casting berdasarkan attribute
        if ($attr->numeric) {
            // Cek apakah ada desimal (misal via custom rule atau logic lain)
            $casts[$propName] = str_contains($attr->custom ?? "", "float") ? "float" : "int";
        } elseif ($attr->boolean) {
            $casts[$propName] = "bool";
        } else {
            $casts[$propName] = "string";
        }
    }
    return $casts;
}

/**
 * setHeaders function, to add header response
 *
 * @param array $headers
 * @return bool
 */
function setHeaders(array $headers = []): bool
{
    if (empty($headers)) {
        return false;
    }

    if (headers_sent()) {
        return false;
    }

    foreach ($headers as $key => $value) {

        // If the header is Set-Cookie and the value is an array (multiple cookies)
        if (strtolower($key) === 'set-cookie' && is_array($value)) {
            foreach ($value as $cookieString) {
                header("Set-Cookie: {$cookieString}", false); // false agar tidak menimpa
            }
            continue;
        }

        if (is_string($key) && !is_array($value)) {
            header("{$key}: {$value}");
            continue;
        }

        if (is_array($value)) {
            foreach ($value as $subKey => $subValue) {
                if (is_string($subKey)) {
                    header("{$subKey}: {$subValue}");
                } elseif (is_string($subValue)) {
                    header($subValue);
                }
            }
        } elseif (is_string($value)) {
            header($value);
        }
    }

    return true;
}

/**
 * Generates random keys for AES-256 encryption (32 bytes).
 * Output in Base64 format with prefix 'base64:'
 */
function generateAppKey($len = 32)
{
    // AES-256 requires a key that is 32 bytes (256 bits) long.
    $bytes = random_bytes($len);

    // Encode to base64 for safe text format
    return "base64:" . base64_encode($bytes);
}

function isHtmx()
{
    return isset($_SERVER["HTTP_HX_REQUEST"]) && $_SERVER["HTTP_HX_REQUEST"] === "true";
}

/**
 * Match encryption data
 *
 * @param  [string] $value
 * @param  [string] $encryptedData
 * @param  [string] $key
 *
 * @return mixed
 */
function matchEncryptedData($value, $encryptedData, $key = null)
{
    try {
        $encryption = new \App\Core\Support\EncryptDecrypt($key);
        return $encryption->match($value, $encryptedData);
    } catch (Throwable $ex) {
        if (config("app.debug")) {
            \write_log(
                [
                    "message" => $ex->getMessage(),
                    "file" => $ex->getFile(),
                    "line" => $ex->getLine(),
                    // 'trace' => $ex->getTraceAsString(),
                ],
                "InjectHelper.matchEncryptedData",
                "eeror",
                "error_ENCRYPTION.log",
            );
        }

        return false;
    }
}

/**
 * sort function to encypt data
 *
 * @param  [string] $value
 * @param  [string] $key
 *
 * @return string|null
 */
function encryptData($value, $key = null)
{
    if (is_null($value)) {
        return null;
    }

    try {
        $encryption = new \App\Core\Support\EncryptDecrypt($key);
        return $encryption->encrypt($value);
    } catch (Throwable $ex) {
        if (config("app.debug")) {
            \write_log(
                [
                    "message" => $ex->getMessage(),
                    "file" => $ex->getFile(),
                    "line" => $ex->getLine(),
                    // 'trace' => $ex->getTraceAsString(),
                ],
                "InjectHelper.encryptData",
                "error",
                "error_ENCRYPTION.log",
            );
        }

        return null;
    }
}

/**
 * sort function to decypt data
 *
 * @param  [string] $value
 * @param  [string] $key
 *
 * @return string|null
 */
function decryptData($value, $key = null)
{
    if (is_null($value)) {
        return null;
    }

    try {
        $encryption = new \App\Core\Support\EncryptDecrypt($key);
        return $encryption->decrypt($value);
    } catch (Throwable $ex) {
        if (config("app.debug")) {
            \write_log(
                [
                    "message" => $ex->getMessage(),
                    "file" => $ex->getFile(),
                    "line" => $ex->getLine(),
                    // 'trace' => $ex->getTraceAsString(),
                ],
                "InjectHelper.decryptData",
                "error",
                "error_ENCRYPTION.log",
            );
        }

        return null;
    }
}

/**
 * sort function to generate ulid
 *
 * @param  boolean $lowercased
 * @param  int  $timestamp
 *
 * @return string
 */
function generateUlid($lowercased = false, $timestamp = null): string
{
    $ulid = \App\Core\Support\UlidGenerator::generate();
    if ($lowercased) {
        return strtolower($ulid);
    }

    return $ulid;
}

/**
 * sort function to generate random string
 *
 * @param  integer $len
 * @param  boolean $base64
 *
 * @return string
 */
function generateRandomString($len = 64, $base64 = false, $special = true): string
{
    if ($base64) {
        return base64_encode(\App\Core\Support\Hash::randomString($len, $special));
    }

    return \App\Core\Support\Hash::randomString($len, $special);
}

/**
 * matchHashData function
 *
 * @param [string] $str
 * @param [string] $hash
 * @param string $key
 * @param string $mode
 * @return bool
 */
function matchHashData($str, $hash, $key = '', $mode = 'string')
{
    return \App\Core\Support\Hash::matchHash($str, $hash, $key, $mode);
}

/**
 * hashData function
 *
 * @param [string] $value
 * @param string $key
 * @param string $mode
 * @return string
 */
function hashData($value, $key = '', $mode = 'string')
{
    return \App\Core\Support\Hash::create($value, $key, $mode);
}

/**
 * isBcryptHash function
 * Bcrypt Single Hash Precision Detection (PHP 8.2+)
 *
 * @param string $value
 * @return boolean
 */
function isBcryptHash(string $value): bool
{
    // Standard bcrypt format (60 characters):
    // $[2aby]$[04-31]$[22-char salt][31-char hash]
    if (!preg_match('/^\$2[aby]\$(?:0[4-9]|[12][0-9]|3[01])\$[A-Za-z0-9.\/]{53}$/', $value)) {
        return false;
    }

    $info = password_get_info($value);

    return ($info['algoName'] ?? null) === 'bcrypt';
}

function sessionKeyFormat($userId, $sessionId = '*'): string
{
    return "session:" . ($userId ?? 'guest-'.\clientIP()) .":{$sessionId}";
}


/**
 * Converting the number of days into seconds.
 *
 * @param int|float $days Number of days
 * @return int Total seconds
 */
function days_to_seconds(int|float $days): int
{
    return (int) ($days * 86400); // 1 day = 86,400 seconds
}

function recursive_unset(&$array, $unwanted_key = "")
{
    // Check if the unwanted key exists at the current level and unset it
    if (array_key_exists($unwanted_key, $array)) {
        unset($array[$unwanted_key]);
    }

    // Iterate through the current array's values
    foreach ($array as &$value) {
        // If a value is an array, call the function recursively
        if (is_array($value)) {
            recursive_unset($value, $unwanted_key);
        }
    }
}

// Mendapatkan Header Origin
function get_request_origin()
{
    // 1. Cek Header Origin (Utama)
    if (isset($_SERVER["HTTP_ORIGIN"])) {
        return $_SERVER["HTTP_ORIGIN"];
    }

    // 2. Cek Header Referer (Fallback)
    if (isset($_SERVER["HTTP_REFERER"])) {
        $referer = $_SERVER["HTTP_REFERER"];
        $parts = parse_url((string) $referer);
        if (isset($parts["scheme"]) && isset($parts["host"])) {
            $port = isset($parts["port"]) ? ":" . $parts["port"] : "";
            return $parts["scheme"] . "://" . $parts["host"] . $port;
        }
    }

    // 3. Jika tidak ada, mungkin request langsung (CLI atau Browser tab baru)
    return null;
}

// Untuk menangani CORS (Cross-Origin Resource Sharing)
// Tentukan origin yang diizinkan (dari file .env)
function handle_cors()
{
    // 1. Ambil Origin. Jika tidak ada, coba Referer (tapi Origin lebih prioritas untuk CORS)
    // $currentOrigin = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'];
    $currentOrigin = get_request_origin();

    // Jika request dari domain yang sama (bukan cross-origin), browser sering tidak kirim Origin.
    // Kita tetap izinkan lanjut tanpa set header CORS khusus.
    if (!$currentOrigin) {
        return;
    }

    // 2. Ambil string dari .env, pecah jadi array, dan bersihkan spasi
    $envOrigins = env("ALLOWED_ORIGINS", "*");
    $allowedOrigins = $envOrigins !== "*" ? array_map(trim(...), explode(",", $envOrigins)) : ["*"];

    // if (isHtmx()) {
    //     dd($allowedOrigins);
    // }

    // 3. Bersihkan Host untuk pengecekan (hapus http:// dan :port)
    $cleanHost = parse_url((string) $currentOrigin, PHP_URL_HOST);

    // 4. LOGIKA VALIDASI
    $isAllowed = false;
    if (in_array("*", $allowedOrigins)) {
        $isAllowed = true;
    } else {
        // Cek apakah host (localhost) ada di daftar whitelist
        if (in_array($cleanHost, $allowedOrigins) || in_array($currentOrigin, $allowedOrigins)) {
            $isAllowed = true;
        }
    }

    if ($isAllowed) {
        // PENTING: Header harus berisi $currentOrigin LENGKAP (termasuk port)
        header("Access-Control-Allow-Origin: $currentOrigin");
        header("Access-Control-Allow-Credentials: true");
    }

    // 5. Header Pendukung (Tetap dikirim untuk preflight)
    header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
    header(
        "Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-API-KEY, hx-request, hx-target, hx-current-url, hx-trigger, hx-trigger-name",
    );

    // 6. Handle "Preflight" OPTIONS request
    // PENTING: Untuk Caddy, kita harus menghentikan script SEGERA pada OPTIONS
    if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
        if ($isAllowed) {
            // Browser butuh status 200 atau 204 untuk preflight
            http_response_code(204);
            header("Content-Length: 0");
            header("Content-Type: text/plain");
            die();
        } else {
            http_response_code(403);
            die();
        }
    }

    // dd($isAllowed);
    if (!$isAllowed) {
        if (is_json_request()) {
            json_response([], 403, "Forbidden", [
                "auth" => "CORS Policy: Origin not allowed",
            ]);
        } else {
            http_response_code(isHtmx() ? 200 : 403);
            include BASEPATH . "views/error/403.php";
        }
        die();
    }
}

/**
 * API Key Validation function
 * * @param string $headerName Header name to use (default: X-API-KEY)
 * @return bool
 */
function validateApiKey($headerName = "X-API-KEY")
{
    // Process only if API Request
    if (!is_json_request()) {
        return true;
    }

    // Get headers from server
    // PHP changes "X-API-KEY" to "HTTP_X_API_KEY" in $_SERVER
    $serverKey = "HTTP_" . str_replace("-", "_", strtoupper((string) $headerName));
    $apiKeyInput = $_SERVER[$serverKey] ?? null;
    // dd($apiKeyInput);

    if (!$apiKeyInput) {
        return false;
    }

    $secureKey = config("api.key");

    return hash_equals($secureKey, "base64:" . $apiKeyInput);
}

/**
 * Check Rate Limit with Redis & Fallback File
 *
 * @param string $identifier : client identity IP, Location, etc...
 * @param int $limit : hit limit
 * @param int $timeframeSeconds : time in seconds
 *
 * @return void
 */
function checkRateLimit(?string $identifier, ?int $limit, ?int $timeframeSeconds): bool
{
    $key = "rate_limit:" . md5($identifier);

    if (config("app.cache_driver") === "files") {
        return rateLimitFallbackFile($identifier, $limit, $timeframeSeconds);
    }

    try {
        $redis = new \Predis\Client([
            "host" => config("redis.cache.host"),
            "port" => config("redis.cache.port"),
            "database" => config("redis.cache.database"),
            "timeout" => 0.5, // Short timeouts so as not to hinder the user if Redis goes down
        ]);

        $redis->connect();

        $responses = $redis->transaction(function ($tx) use ($key, $timeframeSeconds) {
            $tx->incr($key);
            $tx->expire($key, $timeframeSeconds);
        });

        return $responses[0] <= $limit;
    } catch (\Predis\Connection\ConnectionException | \Exception) {
        return rateLimitFallbackFile($identifier, $limit, $timeframeSeconds);
    }
}

/**
 * rateLimitFallbackFile function
 *
 * @param  string $identifier : client identity IP, Location, etc...
 * @param  int $limit : limit hit
 * @param  int $timeframeSeconds : time in second
 *
 * @return void
 */
function rateLimitFallbackFile(?string $identifier, ?int $limit, ?int $timeframeSeconds): bool
{
    $dirPath = storage_path("framework/tmp/rate_limits");
    $filePath = $dirPath . "/" . md5($identifier) . ".txt";

    // Create directory if it doesn't exist
    if (!is_dir($dirPath)) {
        mkdir($dirPath, 0775, true);
    }

    $timestamps = [];
    if (file_exists($filePath)) {
        $content = file_get_contents($filePath);
        $timestamps = json_decode($content, true) ?: [];
    }

    $currentTime = time();
    $newTimestamps = [];
    $requestCount = 0;

    // Filter out old timestamps and count recent requests
    foreach ($timestamps as $timestamp) {
        if ($currentTime - $timestamp < $timeframeSeconds) {
            $newTimestamps[] = $timestamp;
            $requestCount++;
        }
    }

    if ($requestCount >= $limit) {
        return false; // Rate limit exceeded
    }

    // Add current request timestamp
    $newTimestamps[] = $currentTime;
    file_put_contents($filePath, json_encode($newTimestamps));

    return true; // Request allowed
}

function setRatelimiter(?string $identifier, int $perSeconds = 120, int $limit = 10): void
{
    $identifier = str_replace(" ", "_", $identifier);
    $identifier = $identifier . "-" . \get_device_fingerprint();
    if (false === checkRateLimit($identifier, $limit, $perSeconds)) {
        $after = $perSeconds / 60;
        $afteText = $after > 1 ? "{$after} minutes" : "{$after} minute";
        $errors = [
            "busy" => ["Please try again after {$afteText}."],
        ];

        json_response([], 429, "Too many requests", $errors);
    }
}

function cacheContent($method, $id, $content = null, $expiry = 3600)
{
    if ($method === 'set') {
        (new \App\Core\Support\Cache($expiry))->set($id, $content, $expiry);
    }

    if ($method === 'get') {
        return (new \App\Core\Support\Cache($expiry))->get($id);
    }

    return $content;
}

function delCache($id)
{
    (new \App\Core\Support\Cache())->flush($id);
}

/**
 * Safely unserialize data, fallback to raw string if failure.
 */
function safe_unserialize(mixed $data): mixed
{
    if (!is_string($data) || trim($data) === '') {
        return $data;
    }

    // Periksa apakah string merupakan format serialisasi PHP yang sah
    $decoded = @unserialize($data);
    if ($decoded !== false || $data === 'b:0;') {
        return $decoded;
    }

    // Kembalikan data asli jika bukan format serialisasi
    return $data;
}

function getAuthSession(?int $expTime = null): ?array
{
    $sessionName = config("session.sess_name");
    $isCookieExists = (\App\Core\Support\Cookie::has($sessionName) && str_starts_with(\App\Core\Support\Cookie::get($sessionName), "pmdapi-"));
    if($isCookieExists) {
        $userSession = null;
        $userSessionData = cacheContent('get', '*'. \App\Core\Support\Cookie::get($sessionName) .'*');
        if(!empty($userSessionData)) {
            foreach($userSessionData as $key => $userData) {
                if(str_starts_with($key, "session:")) {
                    $userSession = $userData;
                }
            }
        }
        
        return $userSession;
    }
    
    return null;
}

// --- Base64URL Encoding Functions ---
function base64url_encode($data)
{
    return str_replace(["+", "/", "="], ["-", "_", ""], base64_encode((string) $data));
}

// --- Base64URL Decoding Functions ---
function base64url_decode($data)
{
    $data = str_replace(["-", "_"], ["+", "/"], $data);
    $remainder = strlen($data) % 4;
    if ($remainder) {
        $data .= str_repeat("=", 4 - $remainder);
    }

    return base64_decode($data);
}

function isValidBase64(string $value, bool $allowWhitespace = false): bool
{
    if ($value === '') {
        return false;
    }

    $candidate = $allowWhitespace
        ? preg_replace('/\s+/', '', $value)
        : $value;

    if (!is_string($candidate) || $candidate === '') {
        return false;
    }

    // The standard Base64 length is always a multiple of 4
    if (strlen($candidate) % 4 !== 0) {
        return false;
    }

    $decoded = base64_decode($candidate, true);
    if ($decoded === false) {
        return false;
    }

    // Make sure no illegal characters are overlooked when decoding
    return base64_encode($decoded) === $candidate;
}

function checkSession()
{
    try {
        // dd($_SERVER['REMOTE_ADDR']);
        // dd(\App\Core\Support\Session::get("IPaddress"));

        // // Load Gate
        // if(isset($_SESSION['user_id']) && isset($_SESSION['current_team_id'])) {
        //     \App\Core\Auth\Gate::loadAbilities($_SESSION['user_id'], $_SESSION['current_team_id']);
        // }

        $ignoredLocal = ["::1"];
        if (
            \App\Core\Support\Session::get("IPaddress") !== $_SERVER["REMOTE_ADDR"] &&
            !in_array($_SERVER["REMOTE_ADDR"], $ignoredLocal)
        ) {
            throw new Exception("IP Address mismatch (possible session hijacking attempt).");
        }

        if (\App\Core\Support\Session::get("userAgent") !== ($_SERVER["HTTP_USER_AGENT"] ?? "Unknown")) {
            throw new Exception("User-Agent mismatch (possible session hijacking attempt).");
        }
        
        if(!\App\Core\Support\Session::has("user_id") || !\App\Core\Support\Session::has("uid")) {
            $uid = \App\Core\Support\Session::get('uid');
            $uidDisplay = is_scalar($uid) && (string) $uid !== '' ? (string) $uid : '-missing-';
            throw new Exception('Invalid or missing user session data (UID: ' . $uidDisplay . ').');
            // throw new Exception('Attempted to log in user that does not exist with UID: ' . $uid);
        }

        return true;
    } catch (Exception) {
        return false;
    }
}

/**
 * Prioritas Content Negotiation.
 * protobuf | json
 * @return string
 */
if (!function_exists("getBestFormat")) {
    function getBestFormat(): string
    {
        $accept = $_SERVER["HTTP_ACCEPT"] ?? "*/*";

        // 1. Pecah semua format yang diminta client
        $items = explode(",", (string) $accept);
        $choices = [];

        foreach ($items as $item) {
            // Pisahkan tipe media dengan parameter (seperti ;q=0.8)
            $parts = explode(";", trim($item));
            $mimeType = trim($parts[0]);
            $priority = 1.0; // Default prioritas tertinggi

            // Cari jika ada nilai q=...
            foreach ($parts as $part) {
                $part = trim($part);
                if (str_starts_with($part, "q=")) {
                    $priority = (float) substr($part, 2);
                }
            }

            $choices[] = [
                "type" => $mimeType,
                "q" => $priority,
            ];
        }

        // 2. Urutkan berdasarkan nilai q (descending)
        usort($choices, fn ($a, $b) => $b["q"] <=> $a["q"]);

        // 3. Iterasi hasil urutan untuk menentukan yang kita dukung
        foreach ($choices as $choice) {
            $type = $choice["type"];

            if ($type === "application/x-protobuf") {
                return "protobuf";
            }

            if ($type === "application/json" || $type === "*/*") {
                return "json";
            }
        }

        return "json"; // Default fallback
    }
}

/**
 * Mendapatkan versi singkat dari User Agent (Browser + OS + Version).
 * @param bool $is_hash Jika true, mengembalikan MD5 hash (32 char).
 * @return string
 */
if (!function_exists("get_short_ua")) {
    function get_short_ua(bool $is_hash = false): string
    {
        $ua = $_SERVER["HTTP_USER_AGENT"] ?? "Unknown";

        // 1. Identifikasi Platform/OS & Versi
        $os = "Unknown";
        if (preg_match("/Windows NT ([\d\.]+)/i", (string) $ua, $m)) {
            $os = "Win" . $m[1];
        } elseif (preg_match("/Android ([\d\.]+)/i", (string) $ua, $m)) {
            $os = "Android" . (int) $m[1];
        } elseif (preg_match("/iPhone OS ([\d_]+)/i", (string) $ua, $m)) {
            $os = "iOS" . (int) str_replace("_", "", $m[1]);
        } elseif (preg_match("/Mac OS X ([\d_]+)/i", (string) $ua, $m)) {
            $os = "MacOS" . (int) str_replace("_", "", $m[1]);
        } elseif (stripos((string) $ua, "linux") !== false) {
            $os = "Linux";
        }

        // 2. Identifikasi Browser & Versi Mayor
        $browser = "Unknown";
        if (preg_match("/(Edg|Edge)\/([\d\.]+)/i", (string) $ua, $m)) {
            $browser = "Edge" . (int) $m[2];
        } elseif (preg_match("/OPR\/([\d\.]+)/i", (string) $ua, $m)) {
            $browser = "Opera" . (int) $m[1];
        } elseif (preg_match("/Chrome\/([\d\.]+)/i", (string) $ua, $m)) {
            $browser = "Chrome" . (int) $m[1];
        } elseif (preg_match("/Firefox\/([\d\.]+)/i", (string) $ua, $m)) {
            $browser = "Firefox" . (int) $m[1];
        } elseif (preg_match("/Version\/([\d\.]+).*Safari/i", (string) $ua, $m)) {
            $browser = "Safari" . (int) $m[1];
        }

        $shortUa = $os . "_" . $browser;

        // Jika gagal deteksi, gunakan string asli yang dibersihkan sedikit
        if ($shortUa === "Unknown_Unknown") {
            $shortUa = substr((string) preg_replace("/[^a-zA-Z0-0]/", "", (string) $ua), 0, 20);
        }

        return $is_hash ? md5($shortUa) : $shortUa;
    }
}

/**
 * Memfilter payload berdasarkan tipe token untuk menjaga efisiensi dan keamanan.
 * Refresh token hanya butuh identitas dasar untuk regenerasi access token.
 */
function cleanSodiumPayload(array $payload, string $type): array
{
    if ($type === "access") {
        return $payload; // Access token tetap lengkap
    }

    // Daftar key yang diperbolehkan ada di Refresh Token
    $allowedForRefresh = ["uid", "jti", "type", "exp", "iat", "iss", "fingerprint"];

    return array_intersect_key($payload, array_flip($allowedForRefresh));
}

/**
 * Get stable device fingerprinting.
 * @param bool $is hash If true, returns MD5 hash (32 characters).
 * @return string
 */
function get_device_fingerprint(bool $is_hash = true, array|string|int|null $extra = ''): string
{
    // Combine Platform + UA + IP (Optional: add IP to make it tighter)
    $fingerprint = get_short_ua() . "_" . clientIP();
    if (! empty($extra) || ! is_null($extra) || (string) $extra !== '') {
        $extra =  is_array($extra) ? join("_", $extra) : $extra;
        $fingerprint = $fingerprint . "_" . $extra;
    }

    // Refine separator
    $normalized = preg_replace('/_{2,}/', '_', $fingerprint);

    return $is_hash ? hashData($normalized) : $normalized;
}

function bp_session_start()
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        ini_set('session.use_strict_mode', 1);
        @session_start();
    }

    if (isset($_SESSION['destroyed'])) {
        $ttl = (int)env('SESSION_REGENERATE', 300);

        if (!empty($_SESSION['destroyed']) && $_SESSION['destroyed'] < time() - $ttl) {
            $oldSessionId = session_id();

            $headers = bp_session_regenerate_id($oldSessionId);

            if (function_exists('setHeaders')) {
                setHeaders($headers);
            }
        }
    }
}

function bp_session_regenerate_id($oldSessionId = null)
{
    $oldSessionId = $oldSessionId ?: session_id();

    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }

    // 1. Retrieve current session data before commit/close
    $keepSession = $_SESSION;

    // 2. Create a new ID using secure PHP internal functions
    $new_session_id = session_create_id();

    // 3. Mark the old session as destroyed and provide new ID info to tolerate unstable connections
    $_SESSION['new_session_id'] = $new_session_id;
    $_SESSION['destroyed'] = time();

    // Save this destroyed marker to the old session ID first
    session_commit();

    // 4. Start a new session with the new ID that has been created
    ini_set('session.use_strict_mode', 0);
    session_id($new_session_id);
    ini_set('session.use_strict_mode', 1);

    @session_start();

    // Copy all data from the old session back to the new session ID
    $_SESSION = $keepSession;

    // Delete the destroyed marker in the new session to avoid endless loops.
    unset($_SESSION['destroyed'], $_SESSION['new_session_id']);

    // Write data to a new session and temporarily lock/close it
    session_commit();

    // 5. Clean data from old session IDs in storage (Files /Redis)
    $saveHandler = ini_get('session.save_handler');

    if ($saveHandler === 'files') {
        $sessionSavePath = session_save_path() ?: sys_get_temp_dir();
        $fileSessionOld = rtrim($sessionSavePath, '/\\') . '/sess_' . $oldSessionId;

        if (\file_exists($fileSessionOld)) {
            @unlink($fileSessionOld);
        }
    } elseif ($saveHandler === 'redis' && function_exists('delDataFromRedis')) {
        // Delete old session data from Redis
        delDataFromRedis($oldSessionId, 'PHPREDIS_SESSION', '0', true);
    }

    // 6. Set Up a New Secure Cookie Header (According to PHP/application default parameters)
    $sessionName = session_name();
    $cookie = session_get_cookie_params();
    $sessionExp = (int) config("session.lifetime", 120) * 60;

    // Start assembling the cookie string
    $cookieString = "{$sessionName}={$new_session_id}; Max-Age={$sessionExp}; Path={$cookie['path']};";

    // 1. DO NOT use Domain if shooting to localhost/127.0.0.1 so that the cookie is not rejected by the client
    if (!empty($cookie['domain']) && !in_array($cookie['domain'], ['localhost', '127.0.0.1'])) {
        $cookieString .= " Domain={$cookie['domain']};";
    }

    // 2. CRUCIAL: Only use Secure if the URL uses HTTPS!
    // If on localhost (http://localhost:8008), ensure 'Secure;' NOT IN.
    if (!empty($cookie['secure']) && env('APP_ENV') !== 'local') {
        $cookieString .= " Secure;";
    }

    $cookieString .= " HttpOnly; SameSite=Lax;";

    return ['Set-Cookie' => $cookieString];
}

/**
 * slug function
 *
 * @param  [string] $title
 * @param  string $separator
 * @param  string $language
 * @param  array  $dictionary
 *
 * @return void
 */
function slug($title, $separator = "-", $language = "en", $dictionary = ["@" => "at"])
{
    // Convert all dashes/underscores into separator
    $flip = $separator === "-" ? "_" : "-";

    $title = preg_replace("![" . preg_quote($flip) . "]+!u", $separator, (string) $title);

    // Replace dictionary words
    foreach ($dictionary as $key => $value) {
        $dictionary[$key] = $separator . $value . $separator;
    }

    $title = str_replace(array_keys($dictionary), array_values($dictionary), $title);

    // Remove all characters that are not the separator, letters, numbers, or whitespace
    $title = preg_replace("![^" . preg_quote($separator) . "\pL\pN\s]+!u", "", strtolower($title));

    // Replace all separator characters and whitespace by a single separator
    $title = preg_replace("![" . preg_quote($separator) . "\s]+!u", $separator, (string) $title);

    return trim((string) $title, $separator);
}

/**
 * Setup Redis Connection Helper
 *
 * @return \Predis\Client|null Returns a Predis object on success, or null/exception on failure
 * @throws \Exception
 */
function setupRedisConnection(array $config = [])
{
    $host     = (string) isset($config['host']) ? $config['host'] : config('redis.cache.host');
    $port     = (int)    isset($config['port']) ? $config['port'] : config('redis.cache.port');
    $username = (string) isset($config['username']) ? $config['username'] : config('redis.cache.username');
    $password = (string) isset($config['password']) ? $config['password'] : config('redis.cache.password');
    $database = (int)    isset($config['database']) ? $config['database'] : config('redis.cache.database');

    $parameters = [
        'host'     => $host,
        'port'     => $port,
        'database' => $database,
    ];

    if (!is_null($username) && $username !== '') {
        $parameters['username'] = (string) $username;
    }
    if (!is_null($password) && $password !== '') {
        $parameters['password'] = (string) $password;
    }

    try {
        $redis = new \Predis\Client($parameters);

        return $redis;
    } catch (\Throwable $e) {
        throw new \Exception("Could not connect to Redis server: " . $e->getMessage(), 0, $e);
    }
}

function getKeyTllFromRedis(string $key): int
{
    $redis = setupRedisConnection();

    if (!$redis->exists($key)) {
        return 0;
    }

    // The TTL command returns the remaining active seconds
    return (int) $redis->ttl($key);
}

function getDataFromRedis($id, $prefix = null)
{
    if (empty($id)) {
        return;
    }

    // Connect to Redis
    $redis = setupRedisConnection();

    $prefix ??= 'pmd_data';

    $data = $redis->get($prefix.':'.$id);

    if (! is_null($data) && isset($data[0])) {
        return unserialize(base64_decode($data[0]));
    }

    return [];
}

function delDataFromRedis($id, $prefix = null, $force = false, $db = null)
{
    if (empty($id)) {
        return;
    }

    // Connect to Redis
    $redis = setupRedisConnection();

    $prefix ??= "pmd_data";

    $data = $redis->get($prefix . ":" . $id);

    if ((!is_null($data) && isset($data[0])) || $force) {
        $redis->del($prefix . ":" . $id);
    }
}

function cleanTmpFiles($tmpDir, int $daysOld = 3, int $hoursOld = 0, int $minutesOld = 0)
{
    // Calculate total duration in seconds (supports combination of days, hours and minutes)
    $maxAgeSeconds = ($daysOld * 86400) + ($hoursOld * 3600) + ($minutesOld * 60);
    
    if ($maxAgeSeconds < 0) {
        echo "Error: Age threshold cannot be negative.\n";
        die;
    }

    $thresholdTimestamp = time() - (int) $maxAgeSeconds;

    // Check if the directory exists and is readable
    if (!is_dir($tmpDir) || !is_readable($tmpDir)) {
        $message = "Error: Temporary directory '$tmpDir' does not exist or is not readable.\n";
        throw new Exception($message);
    }

    // Open the directory
    if ($handle = opendir($tmpDir)) {
        $message = "";
        while (false !== ($file = readdir($handle))) {
            // Skip '.' and '..'
            if ($file != "." && $file != ".." && $file != ".gitignore") {
                $filePath = $tmpDir . "/" . $file;

                // clearstatcache so that filmtime() doesn't use the old file state cache in the worker/loop
                clearstatcache(true, $filePath);

                // Check if it's a file and get its modification time
                if (is_file($filePath) && file_exists($filePath)) {
                    $fileModTime = filemtime($filePath);

                    // If the file's modification time is older than the threshold, delete it
                    if ($fileModTime < $thresholdTimestamp) {
                        if (@unlink($filePath)) {
                            $message .= "Deleted old temporary file: $filePath\n";
                        } else {
                            $message .= "Failed to delete file: $filePath\n";
                        }
                    }
                }
            }
        }

        // Logging
        if (config("app.debug") && $message !== "") {
            write_log($message, "InjectHelper.cleanTmpFiles", "info", "cleanTmp_" . date("d-m-Y") . ".log");
        }

        closedir($handle);
    } else {
        $message = "Error: Could not open temporary directory '$tmpDir'.\n";
        throw new Exception($message);
    }
}

/**
 * Get client IP
 *
 * @return string
 */
function clientIP()
{
    // Get real visitor IP behind CDN such as Cloudflare
    if (!empty($_SERVER["HTTP_CF_CONNECTING_IP"])) {
        $_SERVER["REMOTE_ADDR"] = $_SERVER["HTTP_CF_CONNECTING_IP"];
        $_SERVER["HTTP_CLIENT_IP"] = $_SERVER["HTTP_CF_CONNECTING_IP"];
    }

    // Nginx/Caddy
    if (!empty($_SERVER["HTTP_X_REAL_IP"])) {
        $_SERVER["REMOTE_ADDR"] = $_SERVER["HTTP_X_REAL_IP"];
        $_SERVER["HTTP_CLIENT_IP"] = $_SERVER["HTTP_X_REAL_IP"];
    }

    $client = @$_SERVER["HTTP_CLIENT_IP"];
    $forward = @$_SERVER["HTTP_X_FORWARDED_FOR"];
    $remote = $_SERVER["REMOTE_ADDR"];

    if (filter_var($client, FILTER_VALIDATE_IP)) {
        $ip = $client;
    } elseif (filter_var($forward, FILTER_VALIDATE_IP)) {
        // X-Forwarded-For bisa berisi banyak IP (comma separated), ambil yang pertama
        $ips = explode(",", (string) $forward);
        $ip = trim($ips[0]);
    } else {
        $ip = $remote;
    }

    return $ip == "::1" ? "127.0.0.1" : $ip;
}

/**
 * Memvalidasi apakah string adalah IP Address yang valid.
 * @param string $ip
 * @param string $type (both, ipv4, ipv6)
 * @return bool
 */
function is_valid_ip($ip, $type = "both")
{
    $flag = FILTER_FLAG_NONE;

    if ($type === "ipv4") {
        $flag = FILTER_FLAG_IPV4;
    }
    if ($type === "ipv6") {
        $flag = FILTER_FLAG_IPV6;
    }

    return (bool) filter_var($ip, FILTER_VALIDATE_IP, $flag);
}

/**
 * Memeriksa IP terhadap daftar yang berisi IP tunggal maupun Range CIDR.
 * @param string $ip IP yang akan dicek
 * @param array $list Daftar IP/CIDR (misal: ['127.0.0.1', '10.0.0.0/8'])
 * @return bool
 */
function check_ip_access($ip, ?array $list = null)
{
    $list ??= config("api.whitelist_ips");

    if (empty($list)) {
        return;
    }

    $isAllowed = false;

    // Pengecekan IP
    foreach ($list as $allowed) {
        if (ip_in_range($ip, $allowed)) {
            $isAllowed = true;
            break; // Hentikan pencarian jika sudah cocok
        }
    }

    // dd($isAllowed);
    if (!$isAllowed) {
        if (is_json_request()) {
            json_response([], 403, "Forbidden", [
                "auth" => "Your IP address is not whitelisted.",
            ]);
        } else {
            http_response_code(isHtmx() ? 200 : 403);
            include BASEPATH . "views/error/403.php";
        }
        die();
    }
}

/**
 * Mengecek apakah sebuah IP berada dalam range CIDR (misal: 192.168.1.0/24)
 * @param string $ip
 * @param string $range
 * @return bool
 */
function ip_in_range($ip, $range)
{
    if (!str_contains($range, "/")) {
        return $ip === $range;
    }

    [$subnet, $bits] = explode("/", $range);

    $ip_long = ip2long($ip);
    $subnet_long = ip2long($subnet);
    $mask = -1 << (32 - $bits);
    $subnet_long &= $mask;

    return ($ip_long & $mask) === $subnet_long;

    // Contoh Penggunaan:
    // var_dump(ip_in_range('192.168.1.50', '192.168.1.0/24')); // true
}

/**
 * Mengecek apakah IP saat ini ada dalam daftar whitelist.
 * @param string $currentIp
 * @param array $whitelist
 * @return bool
 */
function is_ip_whitelisted($currentIp, array $whitelist)
{
    return in_array($currentIp, $whitelist, true);

    // Contoh Penggunaan:
    // $allowed = ['127.0.0.1', '192.168.1.1'];
    // if (!is_ip_whitelisted($_SERVER['REMOTE_ADDR'], $allowed)) die('Access Denied');
}

function getFilesRecursive(string $dir, bool $filesOnly = false)
{
    $results = [];
    $dir = realpath($dir);

    // Scan directory and check if it exists
    if (!is_dir($dir)) {
        return $results;
    }

    $items = scandir($dir);

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $path = $dir . DIRECTORY_SEPARATOR . $item;

        if (is_dir($path)) {
            // Recursively merge subfolder files
            $results = array_merge($results, getFilesRecursive($path, $filesOnly));
        } else {
            // Add file path to results
            $results[] = $filesOnly ? basename($path) : $path;
        }
    }

    return $results;
}

// Safely load PHP files only if they are in the permitted base directory.
function safelyIncludeFile(string $filePath, array $data = [])
{
    $realFile = realpath($filePath);
    $realBaseDir = dirname($realFile);
    if ($realFile === false || !is_file($realFile) || !is_readable($realFile)) {
        return;
    }

    // Only allow .php files
    if (strtolower(pathinfo($realFile, PATHINFO_EXTENSION)) !== 'php') {
        return;
    }

    // Make sure the file path is directly inside $realBaseDir
    $basePrefix = rtrim($realBaseDir, '/\\') . DIRECTORY_SEPARATOR;
    if (!str_starts_with($realFile, $basePrefix)) {
        return;
    }

    // Match with the list of scanned files from the validated base directory
    $allowedFiles = array_map(
        static fn(string $path): string => (string) realpath($path),
        getFilesRecursive($realBaseDir)
    );
    $allowedFiles = array_filter(
        $allowedFiles,
        static fn(string $path): bool => $path !== '' && str_starts_with($path, $basePrefix)
    );
    // dd($allowedFiles);

    if (!in_array($realFile, $allowedFiles, true)) {
        return;
    }

    if ($data !== []) {
        extract($data, EXTR_SKIP);
    }
    
    include $filePath;
}

/**
 * Retrieve Token Bearer from HTTP Header
 */
function getBearerToken(): ?string
{
    $authorizationHeader = null;

    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $authorizationHeader = $_SERVER['HTTP_AUTHORIZATION'];
    } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $authorizationHeader = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    } elseif (function_exists('getallheaders')) {
        $headers = getallheaders();
        $headers = array_change_key_case($headers, CASE_LOWER);
        $authorizationHeader = $headers['authorization'] ?? null;
    }

    if (empty($authorizationHeader)) {
        return null;
    }

    if (preg_match('/Bearer\s+(\S+)/i', $authorizationHeader, $matches)) {
        return $matches[1];
    }

    return null;
}

/**
 * Retrieve Token Bearer from Identity class
 */
function getIdentityToken(string $tokenType = 'access_token'): ?string
{
    $userData = \App\Core\Auth\Identity::get('authToken');
    $authorizationToken = null;
    // dd($userData);

    if (isset($userData[$tokenType]) && in_array($tokenType, ['access_token', 'refresh_token'])) {
        $authorizationToken = $userData[$tokenType];
    }

    return $authorizationToken;
}

function resolveRememberMe(array $sources = [], string $inputName = 'remember_me'): bool
{
    $candidates = [];

    foreach ($sources as $source) {
        if (is_array($source) && array_key_exists($inputName, $source)) {
            $candidates[] = $source[$inputName];
        }
    }

    if (array_key_exists($inputName, $_POST)) {
        $candidates[] = $_POST[$inputName];
    }

    $rawInput = file_get_contents('php://input');
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

    if (
        is_string($rawInput)
        && $rawInput !== ''
        && is_string($contentType)
        && str_contains(strtolower($contentType), 'application/json')
    ) {
        try {
            $decoded = json_decode($rawInput, true, 512, JSON_THROW_ON_ERROR);
            if (is_array($decoded) && array_key_exists($inputName, $decoded)) {
                $candidates[] = $decoded[$inputName];
            }
        } catch (\JsonException) {
            // Abaikan payload JSON yang tidak valid
        }
    }

    $truthyValues = [true, 1, '1', 'true', 'on', 'yes'];

    foreach ($candidates as $value) {
        if (is_bool($value)) {
            if ($value) {
                return true;
            }
            continue;
        }

        if (is_int($value)) {
            if ($value === 1) {
                return true;
            }
            continue;
        }

        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if (in_array($normalized, ['1', 'true', 'on', 'yes'], true)) {
                return true;
            }
        }
    }

    return false;
}

function unauthorized_response(?string $msg = 'access'): void
{
    if (is_json_request()) {
        $message = "Unauthorized";
        $errors = [
            "auth" => "Unauthorized: " . $msg,
        ];
        json_response([], 401, $message, $errors);
    } else {
        http_response_code(isHtmx() ? 200 : 401);
        include BASEPATH . "views/error/401.php";
        die();
    }
}

function forbidden_response(?string $permission = 'get'): void
{
    if (is_json_request()) {
        $message = "You don't have access[{$permission}]";
        $errors = [
            "auth" => "Forbidden to access: " . $permission,
        ];
        json_response([], 403, $message, $errors);
    } else {
        http_response_code(isHtmx() ? 200 : 403);
        include BASEPATH . "views/error/403.php";
        die();
    }
}

function invalid_method_response(bool $isJson = true, ?string $method = null): void
{
    $permissionStr = $method ?? $_SERVER["REQUEST_METHOD"] ?? 'view';
    if ($isJson || is_json_request()) {
        $message = "Method {$permissionStr} not allowed";
        $errors = [
            "auth" => "Invalid request method for this endpoint."
        ];
        json_response([], 405, $message, $errors);
    } else {
        http_response_code(isHtmx() ? 200 : 405);
        include BASEPATH . "views/error/406.php";
        die();
    }
}

function notfound_response(?string $page = null): void
{
    if (is_json_request()) {
        $message = "Page Not Found.";
        $errors = [
            "url" => $page ?? 'unknown',
        ];
        json_response([], 404, $message, $errors);
    } else {
        http_response_code(isHtmx() ? 200 : 404);
        include BASEPATH . "views/error/404.php";
        die();
    }
}
