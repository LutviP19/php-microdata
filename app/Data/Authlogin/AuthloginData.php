<?php

/**
 *  @author LutviP19 <lutvip19@gmail.com>
 */

namespace App\Data\Authlogin;

use App\Structs\Authlogin\AuthloginStruct;
use PDO; // new PDO object
use App\Core\Database\ConnectionV2; // Uncomment to use custom DB connection
use App\Core\Support\{Session, Hash};
use App\Core\Auth\{Gate, SodiumAuthV4};

class AuthloginData extends AuthloginStruct
{
    /**
     * static table name for this Class.
     *
     * @var string
     */
    protected static string $table = "users";

    /**
     * Primary key column name
     */
    // protected static string $primaryKey = 'id';
    protected static string $primaryKey = 'ulid';

    /**
     * Enable or disable Soft Deletes
     */
    protected static bool $useSoftDeletes = true;

    /**
     * Soft delete timestamp column
     */
    protected static string $deletedAtColumn = 'deleted_at';

    /**
     * Auth Vars
     */
    protected $activeClientMiddleware = true;
    protected $headers;
    protected $sessionId;
    protected $sessionName;

    public function __construct(?PDO $pdo = null)
    {
        // Default connection
        $conn = $pdo ?? ConnectionV2::make(config('default_db'));

        // save it to static properties
        static::$staticPdo = $conn;

        // Session state
        $this->headers = getallheaders();
        $this->sessionName = \session_name() ?? '';
        $this->sessionId = $_COOKIE[$this->sessionName] ?? null;
    }

    /**
     * getAllData
     *
     * @param  mixed $id
     * @param  mixed $selectCols
     * @return void
     */
    public function getAllData($id = null, $selectCols = '*')
    {
        if (!is_null($id)) {
            // Logic to getUserProfile
            return static::select($selectCols)->where(static::$primaryKey, '=', $id)->limit(10)->get();
        }

        return static::select($selectCols)->limit(10)->get();
    }

    /**
     * checkCredentials
     */
    public function checkCredentials(?string $email, ?string $password, $isRefresh = false): mixed
    {
        $normalizedEmail = is_string($email) ? trim($email) : '';
        $rawPassword = $password ?? '';

        // Reject if the email is empty/only spaces, the email format is invalid, or the password is empty
        if ($normalizedEmail === '' || $rawPassword === '') {
            return false;
        }

        if (filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        // Limit the maximum length to avoid excessive hashing load (DoS)
        if (strlen($normalizedEmail) > 254 || strlen($rawPassword) > 4096) {
            return false;
        }

        $user = static::select(['id', 'ulid', 'name', 'email', 'password','client_token', 'current_team_id', 'profile_photo_path', 'first_name', 'last_name', 'default_url'])
                ->where('email', '=', $normalizedEmail)
                ->whereAnd('status', '=', true)
                ->first();
        // dd($user, true);

        $isValid = false;
        if (!empty($user)) {
            // Check ULID - Create if not exists
            if (is_null($user->ulid)) {
                $newUlid = generateUlid();
                static::$primaryKey = 'id'; // make sure primaryKey set to default: 'id'
                static::updateById($user->id, ['ulid' => $newUlid]);
                $user->ulid = $newUlid;
            }

            if ($isRefresh && isValidBase64($rawPassword) && $rawPassword === $user->client_token) {
                $isValid = true;
            } else {
                $hash = new Hash();
                // $pass = $hash->makePassword($rawPassword);
                // dd($pass); // Generate password
                if ($hash->matchPassword($rawPassword, $user->password)) {
                    $isValid = true;
                }
            }

            if (true === $isValid) {
                $user->uniqid = base64_encode(\encryptData($user->client_token));
                unset($user->password);
                return $user;
            }
        }

        return $isValid;
    }

    /**
     * setLoginSession function, Set session for login user
     *
     * @param  object  $user
     * @param  bool  $isRefresh
     * @return mixed
     */
    protected function setLoginSession($user, $isRefresh = false, $isRemember = false)
    {
        $sessionData = [];
        $userId = $user->ulid ?? null;

        if (!$userId || is_null($userId)) {
            unauthorized_response("Invalid Credentials!");
        }

        foreach ($user as $key => $value) {
            [$newKey, $newValue] = match ($key) {
                'id', 'user_id' => ['user_id', encryptData($value)],
                'ulid'          => ['uid', $value],
                default         => [$key, $value],
            };

            $sessionData[$newKey] = $newValue;
        }

        // delete cache by userId
        delCache("user_abilities:{$userId}");

        // Validate Client
        $validateClient = new \App\Core\Http\Middleware\ValidateClient($userId);
        $validateClient->delToken();
        $clientToken = $validateClient->getToken();

        $sessionData['client_token'] = $clientToken;
        $sessionData['isRemember'] = $isRemember;        

        // Set Basic Sessions
        // dd(config("session.encrypt"));
        foreach ($sessionData as $sKey => $sVal) {
            Session::set($sKey, $sVal);
        }

        // Secret initialization
        $gnr = generateRandomString(32, true);
        $sessionData['gnr'] = $gnr;
        $sessionData['secret'] = encryptData(\base64_decode($clientToken), $gnr);
        $sessionData['authId'] = generateUlid();
        
        // initAuthToken
        $authToken = "";
        if ($this->activeClientMiddleware) {
            // Persistence Session in
            $baseFingerprint = $_POST['fingerprint'] ?? $_REQUEST['fingerprint'] ?? get_device_fingerprint(!config('app.debug'));
            $formatFingerprint = str_contains($baseFingerprint, $userId) ? $baseFingerprint : $baseFingerprint . "_{$userId}";
            // Refine separator
            $fingerprint = preg_replace('/_{2,}/', '_', $formatFingerprint);

            $this->sessionId = session_create_id('pmdapi-');
            $prefixKey = sessionKeyFormat($userId, $this->sessionId);
            $sessionData['sessionKeyApi'] = $prefixKey;
            $sessionData['sessionId'] = $this->sessionId;
            $sessionData['fingerprint'] = $fingerprint;

            // Generate token
            $now = time();
            $authV4 = new SodiumAuthV4();
            $expToken = $now + config('session.exptime');
            $expTokenRefresh = 7;

            $tokenData = [
                'uid' => $userId,
                'jti' => $this->sessionId,
                // 'role' => $payload['role'] ?? 'access_backend',
                "fingerprint" => $fingerprint,
                "iss" => "php-microdata.{$clientToken}",
                "aud" => config("app.url"),
                // "iat" => $now,
                // // "user_permissions" => $user_permissions,
            ];
            // dd($tokenData, true);

            if ($isRefresh) {
                // delCache(sessionKeyFormat($userId));
                $refreshToken = $_POST['refresh_token'];
                $authToken = Gate::refreshSodiumAuthV4($refreshToken, $tokenData);
            } else {
                $authV4->setExpiration($expToken, $expTokenRefresh);
                $authToken = $authV4->generateToken($tokenData);
            }
            // dd($authToken, true);

            $sessionData['authToken'] = $authToken ?? null;

            // Cache refresh Token
            if (!is_null($sessionData['authToken']) && isset($sessionData['authToken']['refresh_token'])) {
                $refreshTokenTimeout = days_to_seconds($expTokenRefresh);
                $prefixKeyRefreshToken = "refresh_token:{$userId}:".$this->sessionId;
                delCache("refresh_token:{$userId}*");
                cacheContent('set', $prefixKeyRefreshToken, $sessionData['authToken']['refresh_token'], $refreshTokenTimeout);
            }

            foreach ($sessionData as $sKey => $sVal) {
                if ($sKey !== 'fingerprint' && Session::has($sKey)) {
                    continue;
                }

                Session::set($sKey, $sVal);
            }

            // Cache session
            delCache(sessionKeyFormat($userId));
            cacheContent('set', $prefixKey, $_SESSION, config('session.exptime'));
            // dd($_SESSION, true);
            // dd(Session::get('authToken'), true);
        }

        return $authToken;
    }

}
