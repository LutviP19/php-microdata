<?php

/**
 *  @author LutviP19 <lutvip19@gmail.com>
 */

// if (!defined("BASEPATH")) {
//     define("BASEPATH", __DIR__ . "/../..");
// }

if (!defined('BASEPATH')) {
    // Naik 2 tingkat dari /app/app/Core untuk mencapai /app (Root Proyek)
    define('BASEPATH', dirname(dirname(__DIR__)) . DIRECTORY_SEPARATOR);
}

/**
 * dump the data and kill the page.
 *
 * @param array $data
 * @return string
 */
function dd($data = [], $json = false)
{
    // Debug output JSON
    if ($json) {
        die(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }

    // Debug output TEXT/HTML
    echo "<pre>", var_dump($data), "</pre>";
    die();
}

/**
 * Convert specialchars to html entities.
 *
 * @param string $str
 * @return string
 */
function e($str, $doubleEncode = true)
{
    if (is_array($str)) {
        return json_encode($str);
    }

    return htmlentities($str, ENT_QUOTES, "UTF-8");
    // return htmlspecialchars($str ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', $doubleEncode);
}


if (!function_exists('normalize_path')) {
    /**
     * Menormalisasi path agar kompatibel dengan Docker, Linux, dan Windows
     *
     * @param string $path Path mentah yang ingin diperbaiki
     * @return string Path yang sudah dinormalisasi sesuai OS
     */
    function normalize_path(string $path): string
    {
        // 1. Ubah semua backslash (\) dan forward slash (/) menjadi separator bawaan OS saat ini
        $normalized = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);

        // 2. Bersihkan separator ganda yang tidak sengaja terbentuk (misal: /// atau \\)
        $double_separator = DIRECTORY_SEPARATOR . DIRECTORY_SEPARATOR;
        while (strpos($normalized, $double_separator) !== false) {
            $normalized = str_replace($double_separator, DIRECTORY_SEPARATOR, $normalized);
        }

        return $normalized;
    }
}

if (!function_exists('storage_path')) {
    /**
     * Helper khusus untuk mendapatkan path ke folder storage beserta auto-create folder
     *
     * @param string $sub_path Sub-folder atau nama file di dalam storage
     * @return string Path absolut yang aman
     */
    function storage_path(string $sub_path = ''): string
    {
        // Gabungkan BASEPATH dengan folder storage dan sub-path-nya
        $full_path = rtrim(BASEPATH, '/\\') . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . $sub_path;
        $normalized_path = normalize_path($full_path);

        // Ambil path direktorinya saja (tanpa nama file di ujung) untuk dicek/dibuat
        $directory = is_dir($normalized_path) ? $normalized_path : dirname($normalized_path);

        // Jika folder tujuan belum ada di Ubuntu/Docker, buat otomatis dengan permission yang benar
        if (!is_dir($directory)) {
            // 0775 memberikan hak akses tulis (write) bagi PHP/Web Server di Linux
            mkdir($directory, 0775, true);
        }

        return $normalized_path;
    }
}

/**
 * default database path for sqlite
 *
 * @param  string $db_name
 *
 * @return string
 */
function database_path($db_name): string
{
    return storage_path('database' . DIRECTORY_SEPARATOR . $db_name);
}

/**
 * default log path
 *
 * @param  string $log_name
 *
 * @return string
 */
function logs_path($log_name): string
{
    return storage_path('logs' . DIRECTORY_SEPARATOR . $log_name);
}

/**
 * default viewa path
 *
 * @param  string $viewFile
 *
 * @return string
 */
function views_path($viewFile): string
{
    $view_path = rtrim(BASEPATH, '/\\') . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . $viewFile;
    return  $view_path;
}

/**
 * Membersihkan dan menormalkan path URI relatif (tanpa leading slash).
 */
function sanitizeUri(string $uri): string
{
    // Buang karakter kontrol / newline / spasi di tepi
    $clean = trim(preg_replace('/[\x00-\x1F\x7F]+/', '', $uri) ?? '');
    if ($clean === '') {
        return '';
    }

    // Hapus leading slash berlebih agar konsisten saat digabung
    $clean = ltrim($clean, '/');

    // Sanitasi URL dasar
    $sanitized = filter_var($clean, FILTER_SANITIZE_URL);
    if (!is_string($sanitized)) {
        return '';
    }

    return ltrim($sanitized, '/');
}

/**
 * Membentuk URL lengkap jika app.url valid, atau path absolut (/...) jika app.url kosong.
 */
function url(string $uri = ''): string
{
    $cleanUri = sanitizeUri($uri);
    $baseUrl = trim((string) (config('app.url') ?? ''));
    $baseUrl = rtrim($baseUrl, '/');

    // Jika app.url belum diset, kembalikan path absolut berawalan '/' agar valid di browser & HTMX
    if ($baseUrl === '') {
        return '/' . $cleanUri;
    }

    // Pastikan baseUrl memiliki scheme & host yang valid
    $parts = parse_url($baseUrl);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return '/' . $cleanUri;
    }

    if ($cleanUri === '') {
        return $baseUrl . '/';
    }

    return $baseUrl . '/' . $cleanUri;
}

/**
 * Mengambil dan menormalkan URL tujuan dengan fallback aman jika kosong.
 */
function routeUrl(string $uri, string $fallback = '/'): string
{
    $normalized = trim((string) url($uri));
    if ($normalized !== '') {
        return $normalized;
    }

    $cleanFallback = trim($fallback);
    if ($cleanFallback === '') {
        return '/';
    }

    return str_starts_with($cleanFallback, '/') || preg_match('#^https?://#i', $cleanFallback) === 1
        ? $cleanFallback
        : '/' . ltrim($cleanFallback, '/');
}

/**
 * Mengembalikan URL yang sudah di-escape aman untuk atribut HTML (seperti hx-post, href, action).
 */
function attrUrl(string $uri, string $fallback = '/'): string
{
    return htmlspecialchars(routeUrl($uri, $fallback), ENT_QUOTES, 'UTF-8');
}

/**
 * Helper untuk memanggil file di folder public/assets
 */
if (!function_exists("asset")) {
    function asset($path)
    {
        $baseUrl = rtrim(config("app.url"), "/");
        return $baseUrl . "/assets/" . ltrim((string) $path, "/");
    }
}

/**
 * Memuat variabel dari file .env ke dalam lingkungan PHP
 */
if (!function_exists("load_env")) {
    function load_env($path = null)
    {
        if ($path === null) {
            $path = BASEPATH . ".env";
        }

        if (!file_exists($path)) {
            return false;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            // Abaikan baris yang dimulai dengan komentar #
            if (str_starts_with(trim($line), "#")) {
                continue;
            }

            // Pecah berdasarkan tanda sama dengan (=)
            [$name, $value] = explode("=", $line, 2);
            $name = trim($name);
            $value = trim($value);

            // Bersihkan kutipan jika ada (misal: "SECRET_KEY" atau 'SECRET_KEY')
            $value = trim($value, '"\'');

            $value = trim($value, " \t\n\r\0\x0B\"'");

            // --- LOGIKA SUBSTITUSI VARIABEL ---
            // Mencari pola ${VAR_NAME}
            preg_match_all('/\${([^}]+)}/', $value, $matches);

            if (!empty($matches[1])) {
                foreach ($matches[1] as $embeddedVar) {
                    // Ambil nilai dari $_ENV atau getenv yang sudah diproses sebelumnya
                    $replacement = $_ENV[$embeddedVar] ?? (getenv($embeddedVar) ?? "");
                    $value = str_replace('${' . $embeddedVar . "}", $replacement, $value);
                }
            }
            // ----------------------------------

            // Masukkan ke dalam environment PHP
            if (!array_key_exists($name, $_SERVER) && !array_key_exists($name, $_ENV)) {
                putenv(sprintf("%s=%s", $name, $value));
                $_ENV[$name] = $value;
                $_SERVER[$name] = $value;
            }
        }
        return true;
    }
}

/**
 * Mengonversi variabel environment pilihan ke format JSON untuk Frontend.
 */
if (!function_exists("env_to_json")) {
    function env_to_json(array $keys)
    {
        $output = [];
        foreach ($keys as $key) {
            $output[$key] = env($key);
        }
        return json_encode($output);
    }
}

/**
 * get config
 *
 * @param  [string] $key
 *
 * @return string
 */
function config($key, $default = null)
{
    return \App\Core\Support\Config::get($key, $default);
}

/**
 * Mengambil nilai dari environment dengan dukungan nilai default
 */
if (!function_exists("env")) {
    function env($key, $default = null)
    {
        $value = getenv($key);
        if ($value === false) {
            return $default;
        }
        // Konversi tipe data string ke boolean jika perlu
        return match (strtolower($value)) {
            "true" => true,
            "false" => false,
            "null" => null,
            default => $value,
        };
    }
}

/**
 * Cek apakah request JSON.
 */
if (!function_exists("is_json_request")) {
    function is_json_request()
    {
        // 1. Cek dari $_SERVER (Standard)
        if (
            isset($_SERVER["CONTENT_TYPE"]) &&
            stripos((string) $_SERVER["CONTENT_TYPE"], "application/json") !== false
        ) {
            return true;
        }

        // 2. Cek dari HTTP_CONTENT_TYPE (Fallback beberapa konfigurasi FastCGI/Worker)
        if (
            isset($_SERVER["HTTP_CONTENT_TYPE"]) &&
            stripos((string) $_SERVER["HTTP_CONTENT_TYPE"], "application/json") !== false
        ) {
            return true;
        }

        // 3. Cek langsung ke Header (Paling Akurat di Worker Mode)
        if (function_exists("getallheaders")) {
            $headers = getallheaders();
            // Normalisasi key menjadi lowercase karena header bisa bervariasi (Content-Type vs content-type)
            foreach ($headers as $name => $value) {
                if (
                    strtolower((string) $name) === "content-type" &&
                    stripos((string) $value, "application/json") !== false
                ) {
                    return true;
                }
            }
        }

        return false;
    }
}

/**
 * Sanitasi input berdasarkan tipe data.
 * Mendukung string, integer, float, boolean, dan array secara rekursif.
 */
if (!function_exists("sanitize")) {
    function sanitize($data)
    {
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $data[$key] = sanitize($value);
            }
        } else {
            if (is_string($data)) {
                // Hapus whitespace di awal/akhir
                $data = trim($data);
                // Hilangkan tag HTML untuk mencegah XSS
                $data = strip_tags($data);
                // Ubah karakter khusus menjadi entitas HTML
                $data = htmlspecialchars($data, ENT_QUOTES, "UTF-8");
            } elseif (is_numeric($data)) {
                // Jika numeric, pastikan tidak ada karakter aneh
                $data = filter_var($data, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
            }
        }
        return $data;
    }
}

/**
 * Mendeteksi payload JSON dan merubahnya menjadi array di $_REQUEST
 * Berguna untuk integrasi API atau library frontend yang mengirim JSON.
 */
if (!function_exists("handle_json_request")) {
    function handle_json_request()
    {
        // Cek apakah Content-Type adalah application/json
        if (is_json_request()) {
            // Ambil data mentah dari body
            $rawInput = file_get_contents("php://input");

            // Cek jika body kosong (sering terjadi di benchmark GET)
            if (empty($rawInput)) {
                return false;
            }

            // Sanitize Json
            $dataJson = sanitizeJson($rawInput);
            $decoded = json_decode((string) $dataJson, true);
            // dd($decoded);
            if (isset($decoded["error"])) {
                return false;
            }

            // Jika JSON valid, gabungkan ke dalam $_REQUEST
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                // Opsional: Gabungkan juga ke $_POST jika Anda lebih suka menggunakannya
                // Gunakan array_replace untuk efisiensi di Worker Mode
                $_REQUEST = array_replace($_REQUEST, $decoded);
                $_GET = array_replace($_POST, $decoded);
                $_POST = array_replace($_POST, $decoded);

                return true;
            }
        }

        return false;
    }
}

/**
 * Detects JSON payload and converts it to an array in $_REQUEST
 * Useful for API integration or frontend libraries that send JSON.
 */
if (!function_exists("handle_response_error")) {
    function handle_response_error($data, $dataModel, array $headers = [])
    {
        if (isset($dataModel["errors"])) {
            // Parse Errors
            $errors = $dataModel["errors"];
            $status = $errors["status"] ?? 417;
            $message = $errors["message"] ?? "Your expectations not match to server capabilities.";

            // clean data
            unset($dataModel);
            unset($data);
            unset($errors["status"]);
            unset($errors["message"]);

            $data["status"] = $status;
            $data["message"] = $message;
            $data["errors"] = $errors;
        }

        // Send HTTP Response Header if the header has not been sent previously
        if (!headers_sent() && !empty($headers)) {
            // dd($headers);
            setHeaders($headers);
        }

        return $data;
    }
}

/**
 * Mengirimkan respons JSON yang standar dan menghentikan eksekusi script.
 */
if (!function_exists("json_response")) {
    function json_response($data, $status = 200, $message = "", mixed $errors = null)
    {
        header("Content-Type: application/json");
        http_response_code($status);

        // Format output JSON
        if ($message !== "") {
            $data = [
                "statusCode" => $status,
                "message" => $message,
                "data" => $data,
            ];
        } else {
            $data = [
                "statusCode" => $status,
                "data" => $data,
            ];
        }
        // Keluarkan errors jika ada
        if (!empty($errors)) {
            unset($data["data"]);
            $data["errors"] = $errors;
        }
        // Unset data jika status >= 300
        if ($status >= 300) {
            unset($data["data"]);
        }

        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        die();
    }
}

/**
 * Mengirimkan respons JSON standar (Support Streaming & Legacy Error Handler)
 */
if (!function_exists("json_response_stream")) {
    function json_response_stream($status = 200, $message = "", $data = [], $pagination = [], $extraData = [])
    {
        // PAKSA PHP melakukan kompresi di level output buffer
        // Ini lebih stabil daripada ob_gzhandler untuk streaming
        if (!connection_aborted()) {
            ini_set("zlib.output_compression", "On");
        }

        header("Content-Type: application/json");
        header("X-Content-Type-Options: nosniff");
        http_response_code($status);

        // Aktifkan streaming
        set_time_limit(0);
        if (ob_get_level()) {
            ob_end_clean();
        }

        // 1. Root JSON
        echo "{";
        echo '"statusCode":' . $status . ",";
        echo '"message":"' . addslashes((string) $message) . '",';

        // 2. Buka object "data"
        if (!empty($pagination)) {
            echo '"data":{';
        }

        // 3. Masukkan Extra Data (request, table, title, dll)
        if (!empty($extraData)) {
            foreach ($extraData as $key => $value) {
                echo '"' . $key . '":' . json_encode($value, JSON_UNESCAPED_SLASHES) . ",";
            }
        }

        // 4. Buka "pagination_data"
        if (!empty($pagination)) {
            echo '"pagination_data":{';
        } else {
            echo '"chunk_data":{';
        }

        echo '"data":[';

        // 5. Stream data utama (Generator)
        $first = true;
        $counter = 0;
        foreach ($data as $item) {
            if (!$first) {
                echo ",";
            }
            echo json_encode($item, JSON_UNESCAPED_SLASHES);
            $first = false;

            // Flush data ke Caddy setiap 100 baris
            if (++$counter % 100 === 0) {
                flush();
            }
            if (connection_aborted()) {
                break;
            }
        }

        // 6. Tutup array data utama
        if (!empty($pagination)) {
            echo "],";
            // 7. Masukkan object "meta"
            echo '"meta":' . json_encode($pagination, JSON_UNESCAPED_SLASHES);
        } else {
            echo "]";
        }

        // 8. Tutup semua wrapper (pagination_data -> data -> root)
        echo "}"; // tutup pagination_data

        if (!empty($pagination)) {
            echo "}"; // tutup data
        }

        echo "}"; // tutup root

        flush();
        die();
    }
}

/**
 * Mengecek apakah request saat ini mengharapkan atau mengirimkan JSON.
 */
if (!function_exists("expects_json")) {
    function expects_json(): bool
    {
        // Ambil header dengan fallback string kosong
        $contentType = $_SERVER["CONTENT_TYPE"] ?? "";
        $accept = $_SERVER["HTTP_ACCEPT"] ?? "";
        $ajax = $_SERVER["HTTP_X_REQUESTED_WITH"] ?? "";

        // Cek apakah ini AJAX request (XHR) - opsional tapi umum di backoffice
        $isAjax = strtolower((string) $ajax) === "xmlhttprequest";

        // Validasi Content-Type (untuk request yang membawa data seperti POST/PUT)
        $isJsonInput = stripos((string) $contentType, "application/json") !== false;

        // Validasi Accept (untuk request yang meminta data seperti GET)
        // Menambahkan pengecekan */json untuk menangani wildcard dari beberapa library
        $isJsonAccept =
            stripos((string) $accept, "application/json") !== false || stripos((string) $accept, "+json") !== false;

        // Validasi Tambahan: Jika method adalah POST/PUT tapi Content-Type kosong,
        // kita bisa lebih ketat (opsional tergantung arsitektur bisnis).

        return $isJsonInput || $isJsonAccept || $isAjax;
    }
}

if (!function_exists('parse_curl_cookies')) {
    /**
     * Accurately parses cookies from cURL responses.
     *
     * @string $rawResponse Raw response complete with headers from curl_exec()
     * @int $headerSize Header size obtained from curl_getinfo($ch, CURLINFO_HEADER_SIZE)
     * @return array An associative array containing a list of cookies and their attributes
     */
    function parse_curl_cookies(string $rawResponse, int $headerSize): array
    {
        $cookies = [];

        // Just take the header section based on the header size
        $headerString = substr($rawResponse, 0, $headerSize);

        // Break the header by newline
        $headerLines = explode("\r\n", $headerString);

        foreach ($headerLines as $line) {
            // Look for the line containing 'Set-Cookie:'
            if (stripos($line, 'Set-Cookie:') === 0) {
                $cookieLine = trim(substr($line, 11)); // Discard the string "Set-Cookie:"
                $cookieParts = explode(';', $cookieLine);

                // The first part is always Name=Value
                $mainPair = trim($cookieParts[0]);
                if (str_contains($mainPair, '=')) {
                    [$name, $value] = explode('=', $mainPair, 2);
                    $name = trim($name);

                    $cookieData = [
                        'value'    => trim($value),
                        'expires'  => null,
                        'path'     => '/',
                        'domain'   => null,
                        'secure'   => false,
                        'httponly' => false,
                        'samesite' => null,
                    ];

                    // Parsing additional attributes (Path, Domain, Max-Age, HttpOnly, etc)
                    for ($i = 1; $i < count($cookieParts); $i++) {
                        $attr = trim($cookieParts[$i]);
                        if ($attr === '') {
                            continue;
                        }

                        if (stripos($attr, 'Path=') === 0) {
                            $cookieData['path'] = substr($attr, 5);
                        } elseif (stripos($attr, 'Domain=') === 0) {
                            $cookieData['domain'] = substr($attr, 7);
                        } elseif (stripos($attr, 'Max-Age=') === 0) {
                            $cookieData['expires'] = time() + (int) substr($attr, 8);
                        } elseif (stripos($attr, 'Expires=') === 0) {
                            $cookieData['expires'] = strtotime(substr($attr, 8));
                        } elseif (stripos($attr, 'Secure') === 0) {
                            $cookieData['secure'] = true;
                        } elseif (stripos($attr, 'HttpOnly') === 0) {
                            $cookieData['httponly'] = true;
                        } elseif (stripos($attr, 'SameSite=') === 0) {
                            $cookieData['samesite'] = substr($attr, 9);
                        }
                    }

                    $cookies[$name] = $cookieData;
                }
            }
        }

        return $cookies;
    }
}

/**
 * Kompres data JSON
 */
if (!function_exists("compress_payload")) {
    function compress_payload($data)
    {
        $json = json_encode($data);
        // gzencode menghasilkan format yang kompatibel dengan browser (.gz)
        return gzencode($json, 9); // Level 9 adalah kompresi maksimal

        // // Contoh Penggunaan:
        // $data = ['status' => 'success', 'data' => range(1, 1000)]; // Data besar
        // $compressed = compress_payload($data);

        // header('Content-Encoding: gzip');
        // header('Content-Type: application/json');
        // echo $compressed;
    }
}

/**
 * Dekompres data
 */
if (!function_exists("decompress_payload")) {
    function decompress_payload($payload)
    {
        return json_decode(gzdecode($payload), true);
    }
}

/**
 * Mengubah format "v1/Dashboard" menjadi "v1-dashboard"
 * reserve "v1-dashboard" menjadi "Dashboard/v1"
 */
function formatRoutePath(string $path, bool $reserve = false): string
{
    // 1. Pecah string
    $parts = explode($reserve ? "-" : "/", $path);

    if (count($parts) < 2) {
        return strtolower($path); // Fallback jika tidak ada separator
    }

    // 2. Ubah bagian pertama (v1) menjadi lowercase
    $version = strtolower($parts[0]);

    // 3. Ubah bagian kedua (dashboard) menjadi Capitalize (Dashboard)
    // Menggunakan ucwords agar mendukung kebab-case jika ada (misal: user-profile)
    $module = ucwords($parts[1]);

    // 4. Gabungkan kembali
    if ($reserve) {
        return $module . "/" . $version;
    } else {
        return $version . "-" . $module;
    }
}

/**
 * Mengubah path file menjadi format Namespace PHP, memastikan diawali dengan App\,
 * mempertahankan format huruf kecil untuk versi (v1), dan membersihkan backslash ganda.
 */
function pathToNamespace(string $path): string
{
    // 1. Hilangkan ekstensi .php
    $path = str_replace(".php", "", $path);
    $path = str_replace(".php", "", $path);

    // 2. Pecah berdasarkan slash (baik / maupun \)
    $segments = explode("/", str_replace("\\", "/", $path));

    // 3. Format setiap segmen
    $formattedSegments = array_map(function ($segment) {
        // Jika segmen adalah versi (misal: v1, v2), paksa jadi huruf kecil (v1)
        if (preg_match('/^v\d+$/i', $segment)) {
            return strtolower($segment);
        }

        // Selain versi, ubah jadi PascalCase (authModel -> AuthModel)
        return ucwords($segment);
    }, $segments);

    // 4. Gabungkan kembali dengan Backslash
    $namespace = implode("\\", $formattedSegments);

    // 5. Tambahkan handler App\ jika belum ada di awal string
    if (!preg_match('/^app\\\\/i', $namespace)) {
        $namespace = 'App\\' . $namespace;
    } else {
        // Jika sudah ada kata 'app' di awal, pastikan formatnya kapital 'App\'
        $namespace = preg_replace('/^app\\\\/i', 'App\\', $namespace);
    }

    // 6. PERBAIKAN UTAMA: Bersihkan semua double backslash (\\) menjadi single backslash (\)
    // Gunakan preg_replace untuk mencari dua atau lebih backslash berturut-turut
    $namespace = preg_replace('/\\\\+/', '\\', $namespace);
    $namespace = str_replace('App\App', 'App', $namespace);

    return $namespace;
}

/**
 * toggle Logging
 */
function toggleLog(
    bool $logThis,
    mixed $message,
    ?string $moduleName = "",
    ?string $level = "info",
    ?string $file = null,
) {
    if ($logThis) {
        write_log($message, $moduleName, $level, $file);
    }
}

/**
 * Simple log system with category levels.
 */
if (!function_exists("write_log")) {
    function write_log(mixed $message, ?string $moduleName = "", ?string $level = "info", ?string $file = null)
    {
        // Specify the log folder path
        $logDir = logs_path('');

        $fileName = $file ?? "app_" . str_replace(" ", "_", $level) . ".log";
        $logFile = $logDir . $fileName;

        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }

        if (!file_exists($logFile)) {
            touch($logFile);
            chmod($logFile, 0666);
        }

        $timestamp = date("Y-m-d H:i:s");
        $levelUpper = strtoupper((string) $level);
        $datatype = gettype($message);

        if (is_array($message) || is_object($message)) {
            $message = json_encode($message, JSON_UNESCAPED_SLASHES);
        }

        $formattedMessage = sprintf(
            "[%s][%s][%s](%s): %s" . PHP_EOL,
            date("Y-m-d H:i:s"),
            $levelUpper,
            $moduleName,
            $datatype,
            $message,
        );

        file_put_contents($logFile, $formattedMessage, FILE_APPEND | LOCK_EX);
    }
}

/**
 * Helper untuk format angka atau status agar lebih cantik di log dashboard.
 */
if (!function_exists("format_log_status")) {
    function format_log_status($status)
    {
        $colors = [
            "error" => "text-red-500",
            "success" => "text-green-500",
            "warning" => "text-yellow-500",
            "info" => "text-blue-500",
        ];
        $colorClass = $colors[strtolower($status)] ?? "text-gray-400";
        return "<span class='font-bold $colorClass'>" . strtoupper($status) . "</span>";
    }
}

/**
 * Menghasilkan inisial dari nama (misal: "John Doe" -> "JD")
 */
if (!function_exists("get_initials")) {
    function get_initials($name)
    {
        $words = explode(" ", strtoupper((string) $name));
        $initials = "";

        foreach ($words as $w) {
            $initials .= $w[0] ?? "";
        }

        return substr($initials, 0, 2);
    }
}

/**
 * Membersihkan newline berlebihan dalam teks
 * * @param string $text Teks input
 * @param int $max_newlines Batas maksimal newline yang diizinkan (default 2)
 * @return string
 */
if (!function_exists("clean_newlines")) {
    function clean_newlines($text, $max_newlines = 2)
    {
        // Regex untuk mencari baris baru (\r\n atau \n)
        // {{$max_newlines + 1},} artinya cari yang jumlahnya lebih dari batas
        $pattern = "/(\r?\n){" . ($max_newlines + 1) . ",}/";

        // Ganti dengan jumlah newline yang diinginkan
        $replacement = str_repeat("\n", $max_newlines);

        return preg_replace($pattern, $replacement, trim((string) $text));
    }
}

// Pecah raw text menjadi Array
if (!function_exists("parse_crawler_logs")) {
    function parse_crawler_logs($raw_text)
    {
        // 1. Bersihkan noise log sistem di awal (Opsional)
        $clean_text = preg_replace('/\[\d{4}-\d{2}-\d{2}.*?\].*?\n/s', "", (string) $raw_text);

        // 2. Pecah berdasarkan pemisah END URL
        $blocks = explode("===========================END URL============================", $clean_text);
        $results = [];

        foreach ($blocks as $block) {
            $block = trim($block);
            if (empty($block) || strlen($block) < 5) {
                continue;
            }

            $results[] = parse_scraped_content($block);
        }

        return $results;
    }
}

// Untuk memproses teks mentah hasil scraping atau log tersebut menjadi data terstruktur (Array/JSON)
if (!function_exists("parse_scraped_content")) {
    function parse_scraped_content($block)
    {
        $entry = [
            "url" => null,
            "status" => null,
            "title" => null,
            "content" => null,
            "metadata" => [
                "posted_at" => null,
                "author" => null,
                "labels" => [],
            ],
            "links" => [],
        ];

        // 1. Ekstrak Status & URL Awal
        if (preg_match("/^(https?:\/\/[^\s]+):\s+(\d+)/m", (string) $block, $matches)) {
            $entry["url"] = $matches[1];
            $entry["status"] = (int) $matches[2];
        }

        // 2. Ekstrak Title secara spesifik
        if (preg_match('/Title:\s+(.*?)(?:\s+\||$)/m', (string) $block, $matches)) {
            $entry["title"] = trim($matches[1]);
        }

        // 3. Ekstrak Metadata (Posted & Author)
        if (preg_match('/Diposting pada (.*?) oleh ([^\s\xA0]+)/u', (string) $block, $matches)) {
            $entry["metadata"]["posted_at"] = trim($matches[1]);
            $entry["metadata"]["author"] = trim($matches[2]);

            // Tentukan "Anchor" atau titik potong
            $authorName = $matches[2];
            $searchAnchor = "oleh " . $authorName;

            // 4. Potong Content: Ambil teks HANYA SETELAH nama Author
            $contentStartPos = strpos((string) $block, $searchAnchor);
            if ($contentStartPos !== false) {
                // Ambil sisa teks setelah 'oleh Lutvi'
                $rawContent = substr((string) $block, $contentStartPos + strlen($searchAnchor));

                // Bersihkan Content dari noise sisa
                $rawContent = preg_replace("/\x{00a0}/u", " ", $rawContent); // Bersihkan &nbsp;
                $rawContent = preg_replace("/\s+Daftar Isi\s+/u", " ", (string) $rawContent); // Buang Daftar Isi

                // Ambil teks sampai sebelum bagian "Labels:" atau "Link found:"
                if (preg_match('/^(.*?)(?=Labels:|Link found:|Bagikan :|$)/s', (string) $rawContent, $contentMatches)) {
                    $entry["content"] = trim((string) preg_replace("/\s+/", " ", $contentMatches[1]));
                }
            }
        }

        // 5. Ekstrak Labels
        if (preg_match("/Labels:\s*(.*?)\s*Bagikan/s", (string) $block, $matches)) {
            $entry["metadata"]["labels"] = array_filter(array_map(trim(...), explode("\n", $matches[1])));
        }

        // 6. Ekstrak Links
        if (preg_match_all("/Link found:\s+(https?:\/\/[^\s]+)/", (string) $block, $matches)) {
            $entry["links"] = $matches[1];
        }

        return $entry;
    }
}

if (!function_exists('array_forget_multiple')) {
    /**
     * Deletes several keys at once from an array (by reference).
     *
     * @param array $array
     * @param array $keys
     * @return void
     */
    function array_forget_multiple(array &$array, array $keys): void
    {
        foreach ($keys as $key) {
            unset($array[$key]);
        }
    }
}

if (!function_exists('array_except')) {
    /**
     * Returns a new array without specified keys (Immutable).
     *
     * @param array $array
     * @param array $keys
     * @return array
     */
    function array_except(array $array, array $keys): array
    {
        return array_diff_key($array, array_flip($keys));
    }
}

if (!function_exists('array_only')) {
    /**
     * Retrieves a subset of an array based only on the specified key.
     * Is the opposite of the array_except function.
     *
     * @param array $array Array of data sources
     * @param array|string $keys List of keys to retrieve (can be an array or string argument)
     * @return array A new array containing only permitted keys
     */
    function array_only(array $array, array|string $keys): array
    {
        if (is_string($keys)) {
            $keys = func_get_args();
            array_shift($keys); // Buang argumen pertama ($array)

            // If it turns out to be sent as an array inside the first string or variadic
            if (count($keys) === 1 && is_array($keys[0])) {
                $keys = $keys[0];
            }
        }

        // Use array_intersect_key combined with array_flip for high performance
        return array_intersect_key($array, array_flip($keys));
    }
}
