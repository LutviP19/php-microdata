<?php

/**
 *  @author LutviP19 <lutvip19@gmail.com>
 *  main app configurations
 */

// if (!defined("BASEPATH")) {
//     // === PERBAIKAN 1: Gunakan realpath() untuk membersihkan path dari awal ===
//     $calculatedPath = __DIR__ . "/..";

//     // === PERBAIKAN 2: Jika terdeteksi double /app/app/, bersihkan menjadi /app/ ===
//     if (str_contains(realpath($calculatedPath), '/app/app')) {
//         $calculatedPath = str_replace('/app/app', '/app', $calculatedPath);
//     }

//     define("BASEPATH", $calculatedPath);
// }

/**
 * Config values for our application.
 *
 * @return array
 */
return [

    /**
     * Application config details.
     */
    'app' => [
        'php_version' => env('PHP_VERSION', '8.5.12'),
        'lang' => env('APP_LANG', 'en'), // en || id
        'name' => env('APP_NAME', 'PHP Microdata Server'),
        'url' => env('APP_URL', 'http://localhost'),
        'path' => BASEPATH,
        'env' => env('APP_ENV', 'production'),
        'debug' => (bool) env('APP_DEBUG', false),
        'logdir' => BASEPATH . '/storage/logs/',
        'key' => env('APP_KEY', 'base64:AA2L6m2LEf0WzxHpVuHxkLZEd7vsm6TWDGUUAjmYGnk='),
        'hash_key' => env('HASH_KEY', 'base64:RUHnrVLvGQXm8SLvFv2zI+YQH8KNGOhbiy1gGAqGFt0='),
        'encrpytion_id' => (bool) env('APP_ENC_ID', true),
        'cache_driver' => env('CACHE_DRIVER', 'files'),
        'queue_driver' => env('QUEUE_DRIVER', 'redis'),

        // Auth - Token
        'jwt_secret' => env('JWT_SECRET', '152*vd61174Df9@eba3b4Y6ed9d452adae762j!b13H4Deym36i6Qo1f9m4d^n76'),
        'sodium_key' => env('SODIUM_KEY', 'd9cffa8b79abd6ff9260e1aa23ffa65af2846cbbf21e8f0910cd7a1b09178df8'),
        'sodium_private_key' => env('SODIUM_PRIVATE_KEY', '6a1a0b5ce76f343f488a71eeee8719b82900d2df8976942dc42e7bcdd8ffb52f529e7b68eb1175261dc3c100c587be4eb09f262d3f620b3d775d972765e6544c'),
        'sodium_public_key' => env('SODIUM_PUBLIC_KEY', '529e7b68eb1175261dc3c100c587be4eb09f262d3f620b3d775d972765e6544c'),
        'sodium_prefix' => env('SODIUM_PREFIX', 'v1.access.microdata'),
        'refresh_timeout' => (int) env('AUTH_REFRESH_TTL', 7),
    ],

    /**
     * Api config details.
     */
    'api' => [
        'key' => env('API_KEY', 'base64:FxfDQdiN9IguAgG5NSfESiNryDdAQf9aBiZKLIklNoE='),
        'whitelist_ips' => null, // null||[]: no filter, (Array)IP/CIDR: ['127.0.0.1', '192.168.1.0/24', '10.0.0.0/8']
    ],

    /**
     * Clients Api Credentials and default setup.
     */
    'clients' => [
        'client_web' => [
            'x-api-token' => env('CLENT_WEB_API_TOKEN', ''),

        ],
    ],

    /**
     * Database Credentials.
     */
    'default_db' => env('DB_CONNECTION', 'sqlite'),

    'database' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'dbname' => database_path(env('DB_DATABASE', 'database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            'busy_timeout' => null,
            'journal_mode' => null,
            'synchronous' => null,
        ],

        'mysql' => [
            'driver' => 'mysql',
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'dbname' => env('DB_DATABASE', 'php_microdata_server'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', 'password123'),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                // Deteksi otomatis konstanta SSL CA (Mendukung PHP < 8.5 & 8.5+)
                (defined('\Pdo\Mysql::ATTR_SSL_CA') ? \Pdo\Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA) => env('MYSQL_ATTR_SSL_CA'),

                // Konstanta standar PDO (Tidak berubah di 8.5)
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                // PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,

                // Tambahan: Jika Anda menggunakan fitur Unbuffered (Optional)
                // (defined('\Pdo\Mysql::ATTR_USE_BUFFERED_QUERY') ? \Pdo\Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY)
                //    => true,
                // Gunakan 1001 langsung untuk menjamin kompatibilitas di PHP 8.3 - 8.5
                1001 => true,
            ]) : [],
        ],

        'mariadb' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'dbname' => env('DB_DATABASE', 'php_microdata_server'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', 'password123'),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_uca1400_ai_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([

                // PENTING: Batasi timeout koneksi PDO agar tidak membuat HTTP request hang
                PDO::ATTR_TIMEOUT => 2,

                // // Deteksi otomatis konstanta SSL CA (Mendukung PHP < 8.5 & 8.5+)
                // (defined('\Pdo\Mysql::ATTR_SSL_CA') ? \Pdo\Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA) => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'pgsql' => [
            'driver'    => 'pgsql',
            'url'       => env('DB_URL'),
            'host'      => env('DB_HOST', '127.0.0.1'),
            'port'      => env('DB_PORT', '5432'),
            'dbname'    => env('DB_DATABASE', 'php_microdata_server'),
            'username'  => env('DB_USERNAME', 'postgres'),
            'password'  => env('DB_PASSWORD', 'password123'),
            'charset'   => env('DB_CHARSET', 'utf8'),
            'prefix'    => '',
            'prefix_indexes' => true,
            'search_path'    => 'public',
            'sslmode'        => env('DB_SSLMODE', 'prefer'),

            /*
            |--------------------------------------------------------------------------
            | PDO Options Optimization (Untuk QueryBuilder & OpenSwoole/FPM)
            |--------------------------------------------------------------------------
            */
            'options' => [
                // 1. Lempar Exception secara eksplisit jika terjadi SQL Error
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,

                // 2. Kembalikan nama kolom SELECT sesuai tipe aslinya (Lower/Upper case tetap presisi)
                PDO::ATTR_CASE => PDO::CASE_NATURAL,

                // 3. Kembalikan data NULL dan Empty String secara konsisten
                PDO::ATTR_ORACLE_NULLS => PDO::NULL_NATURAL,

                // 4. Menggunakan Native Prepared Statements dari PostgreSQL (Penting untuk Performa)
                PDO::ATTR_EMULATE_PREPARES => false,

                // 5. Kembalikan hasil fetch sebagai stdObject secara default
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,

                // 6. Konversi tipe data numeric PostgreSQL (INT, BIGINT, FLOAT) ke Tipe Data Asli PHP (int/float)
                //    mencegah semua angka dikembalikan sebagai 'string'.
                PDO::ATTR_STRINGIFY_FETCHES => false,

                // PENTING: Batasi timeout koneksi PDO agar tidak membuat HTTP request hang
                PDO::ATTR_TIMEOUT => 2,
            ],
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'dbname' => env('DB_DATABASE', 'php_microdata_server'),
            'username' => env('DB_USERNAME', 'sa'),
            'password' => env('DB_PASSWORD', 'password123'),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            // 'encrypt' => env('DB_ENCRYPT', 'yes'),
            // 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ],
    ],

    /**
     * Session
     */
    'session' => [
        'csrf_token' => 'csrf_token',
        'sess_name' => env('SESSION_NAME', 'PMDSESSID'),
        'lifetime' => (int) env('SESSION_LIFETIME', 120), // in minutes
        'exptime' => (int) env('SESSION_LIFETIME', 120) * 60, // in secoonds
        'regenerate' => (int) env('SESSION_REGENERATE', 300), // in secoonds
        'encrypt' => (bool) env('SESSION_ENCRYPT', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
     */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', slug(env('APP_NAME', 'backendphp'), '_') . '_database_'),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
        ],

    ],

    /**
     * Message Broker Credentials.
     */
    'default_mb' => env('MB_CONNECTION', 'rabbitmq'),

    'broker' => [
        'rabbitmq' => [
            'scheme' => env('MB_SCHEME', 'amqps'),
            'host' => env('MB_HOST', '127.0.0.1'),
            'port' => env('MB_PORT', '5672'),
            'username' => env('MB_USERNAME', 'guest'),
            'password' => env('MB_PASSWORD', 'guest'),
            'queue_name' => env('MB_QUEUE_NAME', 'backend_php-queue'),
        ],
    ],
];
