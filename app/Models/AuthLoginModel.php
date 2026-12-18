<?php

/**
 *  @author LutviP19 <lutvip19@gmail.com>
 */

namespace App\Models;

use App\Data\Authlogin\{AuthloginData};
use PDO; // new PDO object
use App\Core\Database\ConnectionV2;
use App\Core\Support\Session;
use App\Core\Auth\Gate;

class AuthLoginModel extends AuthloginData
{
    public function __construct(?PDO $pdo = null)
    {
        // Use Default connection
        $conn = $pdo ?? ConnectionV2::make(config('default_db'));
        parent::__construct($conn);

        // Middleware - Model for API Only
        if (!is_json_request() || !expects_json()) {
            dd('KO');
        }

        $requestMethod = $_SERVER["REQUEST_METHOD"];
        $ignoreMethod = ['POST'];
        if (!in_array($requestMethod, $ignoreMethod)) {
            // Validate authToken
            Gate::authorizeSodiumV4();
        }
        // End Middleware
    }

    public function index(?array $request = [])
    {
        return invalid_method_response();

        // // Create instance
        // $conn = null;
        // $mainData = new AuthloginData($conn);
        // $statsData = new AuthloginData($conn);

        // // Cache data
        // $cache = new \App\Core\Support\Cache();

        // // Ambil data untuk paginate result
        // $page = (int) ($request['page'] ?? 1);
        // $limit = (int) ($request['limit'] ?? 10); // total data perpage


        // // Ambil data stats dari cache selama 5 menit
        // $dataStats = $cache->remember('auth_index', fn () => $statsData->getAllData(), 300);

        // // Query dasar
        // $query = "SELECT * FROM ".$mainData::getTableName()." ORDER BY updated_at DESC";


        // // Set limit agar bisa auto Stream
        // $mainData->limitToStream = 2;
        // $dataAuth = null;
        // // Cek limit agar otomatis masuk ke Mode Stream
        // if ($limit > $mainData->limitToStream) {
        //     $dataAuth = $mainData->paginate($page, $limit);
        // } else {
        //     $cleanQuery = preg_replace('/\s+/', ' ', trim($query));
        //     $queryString = md5((string) $cleanQuery);
        //     $cacheKeyId = "auth_data:{$mainData::getTableName()}:" . $queryString . ":p{$page}:l{$limit}";
        //     $dataAuth = $cache->remember($cacheKeyId, fn () => $mainData->paginate($page, $limit), 300);
        // }

        // $modelA = [
        //     // 'result' => $result,
        //     'request' => $request,
        //     'table' => $mainData::getTableName(),
        //     'title' => $request['title'] ?? 'Testing model',
        //     'stats_data' => $dataStats ?: null,
        //     'pagination_data' => $dataAuth, // Ini mode cache
        // ];

        // $data = [
        //     'data' => $modelA,
        //     'status' => $status ?? 200,
        //     'message' => $message ?? 'testing index',
        // ];
        // // $data = array_merge($data, $dataAuth);

        // // Output Stream
        // if ($limit > $mainData->limitToStream) {
        //     $realData = $dataAuth['data'];
        //     $paginationMeta = $dataAuth['meta'];

        //     unset($modelA['pagination_data']);
        //     return json_response_stream(
        //         $data['status'],
        //         $data['message'],
        //         $realData,
        //         $paginationMeta,
        //         $modelA
        //     );
        // }

        // // Return normal
        // return handle_response_error($data, $modelA);
    }

    public function store(?array $request = [])
    {
        // Middleware
        $email = $request['email'] ?? $_POST['email'] ?? $_REQUEST['email'];
        $isRemember = resolveRememberMe([
            is_array($request ?? null) ? $_POST : $_REQUEST,
        ]);
        // dd($isRemember);
        $isRefresh = (isset($request['refresh_token']) || isset($_POST['refresh_token']) || isset($_REQUEST['refresh_token']));
        $rateId = [($isRefresh ? 'refresh_AuthLoginModel' : 'store_AuthLoginModel'), $email, $request['refresh_token'] ?? ''];
        setRatelimiter(join("-", $rateId), $isRefresh ? 600 : 300, $isRefresh ? 5 : 3);
        

        // Set model Data
        $modelData = new AuthloginData();
        $headers = [];
        $token = null;
        
        $password = $request['password'];
        $callback = $modelData->checkCredentials($email ?? null, $password ?? null, $isRefresh);

        if (false === $callback) {
            $modelA = [
                'errors' => [
                    'status' => 401,
                    'message' => 'Invalid Credentials!',
                    'auth' => 'Invalid email or password.'
                ]
            ];
        } else {
            $token = $this->setLoginSession($callback, (bool) $isRefresh, (bool) $isRemember);

            if (!is_null($token) && Session::has('uid') && Session::get('uid') === $callback->ulid) {
                // Set cookie
                $sessionName = config("session.sess_name");
                $sessionId = trim(Session::get('sessionId') ?? '');
                $sessionExp = config('session.exptime');
                $userId = Session::get('uid');

                // Refresh Token ID
                $expTokenRefresh = (int) config("app.refresh_timeout");
                $refreshTokenTimeout = days_to_seconds($expTokenRefresh);
                $refreshTokenKey = str_replace('session', 'refresh_token', sessionKeyFormat($userId, $sessionId));
                $refreshTokenId = encryptData($refreshTokenKey);

                if ($sessionId !== "") {
                    $setCookies = [
                        "{$sessionName}={$sessionId}; Max-Age={$sessionExp}; Path=/; SameSite=Lax; HttpOnly",
                    ];

                    $hasRefreshTokenId = $isRemember === true && is_string($refreshTokenId) && trim($refreshTokenId) !== '';
                    if ($hasRefreshTokenId) {
                        $setCookies[] = "user_id={$refreshTokenId}; Max-Age={$refreshTokenTimeout}; Path=/; SameSite=Lax";
                    } else {
                        // Clean Refresh token
                        $oldRefreshTokenKey = str_replace('session', 'refresh_token', sessionKeyFormat($userId));
                        delCache($oldRefreshTokenKey);
                        $refreshTokenExpired = time() - 3600;
                        $setCookies[] = "user_id=; Max-Age={$refreshTokenExpired}; Path=/; SameSite=Lax";
                    }

                    $headers = [
                        'Set-Cookie' => $setCookies,
                    ];
                }
            }

            $modelA = [
                'account' => Session::all(),
                'token' => $token,
            ];
        }

        $data = [
            'data' => $modelA,
            'status' => $status ?? 201,
            'message' => $message ?? 'auth_login',
        ];

        return handle_response_error($data, $modelA, $headers);
    }

    public function edit(?array $request = [])
    {
        return invalid_method_response();
    }

    public function update(?array $request = [])
    {
        return invalid_method_response();
    }

    public function destroy(?array $request = [])
    {
        return invalid_method_response();
    }
}
