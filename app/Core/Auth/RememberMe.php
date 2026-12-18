<?php

/**
 * RememberMe class
 * This RememberMe class is to store remember state of logged user.
 * @author LutviP19 <lutvip19@gmail.com>
 */

namespace App\Core\Auth;

use App\Core\Database\QueryBuilderV2 as QueryBuilder;
use App\Core\Support\Cookie;
use App\Core\Auth\SodiumAuthV4;

class RememberMe
{
    protected $authV4;

    public function __construct(
        public ?string $rememberToken = null,  
        protected ?string $user_table = null, 
        protected ?string $table_primary_id = null        
    ) {
        // unique rememberToken
        $this->rememberToken = !is_null(decryptData($rememberToken)) ? decryptData($rememberToken) : $rememberToken;

        // user_table to get user data - users
        $this->user_table = $user_table ?? 'users';

        // primary id column - ulid
        $this->table_primary_id = $table_primary_id ?? 'ulid';

        $this->authV4 = new SodiumAuthV4();
    }

    public function getRefreshToken(): ?string
    {
        // Retrieve the token from the request if any, then fallback to the cookie
        $rawCookieUserId = Cookie::get('user_id');
        $decryptedId = is_string($rawCookieUserId) && $rawCookieUserId !== ''
            ? decryptData($rawCookieUserId)
            : '';

        $tokenKey = is_string($decryptedId) ? trim($decryptedId) : '';

        if ($tokenKey === '') {
            return null;
        }
        // dd($tokenKey);

        $cacheResult = cacheContent('get', $tokenKey);

        $refreshToken = is_array($cacheResult)
            ? ($cacheResult[$tokenKey] ?? null)
            : $cacheResult;

        if (!is_string($refreshToken) || $refreshToken === '') {
            return null;
        }

        return $refreshToken;
    }

    public function parseToken(?string $token = null): ?array
    {
        // Retrieve the token from the /POST parameter then fallback to the decrypted cookie
        $rawCookieUserId = Cookie::get('user_id');
        $decryptedCookie = is_string($rawCookieUserId) && $rawCookieUserId !== ''
            ? decryptData($rawCookieUserId)
            : '';
        $tokenFromCookie = is_string($decryptedCookie) ? $decryptedCookie : '';

        $candidateToken = $token
            ?? $tokenFromCookie 
            ?? ($_POST['remember_token'] ?? $_REQUEST['remember_token'] ?? null);

        if (! \is_string($candidateToken) || trim($candidateToken) === '') {
            $this->rememberToken = null;
            return null;
        }

        $this->rememberToken = trim($candidateToken);

        if (! \str_contains($this->rememberToken, ':')) {
            return null;
        }

        return explode(':', $this->rememberToken);
    }

    // Check token from cookie or param
    public function tokenIsValid(bool $isEncrypted = true, ?string $token = null): mixed
    {
        $this->rememberToken = $token ?? $this->rememberToken;

        // parse the token to get the selector and validator
        [$type, $userId, $sessionId] = $this->parseToken($this->rememberToken);

        if ($userId === '' || \is_null($userId) || $type !== 'refresh_token' || !\str_starts_with($sessionId, 'pmdapi-')) {
            if(is_json_request()) {
                unauthorized_response("Invalid token remember_me.");
            }

            return false;
        }

        if (! \is_string($this->rememberToken) || ! \is_string(base64url_decode($this->rememberToken))) {
            return false;
        }


        // Refresh token
        $clientToken = '';
        $refreshToken = $this->getRefreshToken();
        if (! is_null($refreshToken)) {
            $decodeRefreshToken = $this->authV4->decode($refreshToken);        
        
            if (! \is_null($decodeRefreshToken) && isset($decodeRefreshToken['iss'])) {
                $issuer = $decodeRefreshToken['iss'];
                $clientToken = str_replace("php-microdata.", "", $issuer);
            }
        }
        // dd($clientToken);


        $getUser = $this->findUserByUid($userId, $clientToken);
        // write_log($getUser, 'RememberMe.tokenIsValid.$tokens', 'debug');
        // dd($getUser, true);
        if (
            \is_null($getUser)
            || !is_object($getUser)
            || !isset($getUser->refresh_token)
            || !\is_string($getUser->refresh_token)
            || trim($getUser->refresh_token) === ''
        ) {
            if(is_json_request()) {
                unauthorized_response("Invalid token remember_me.");
            }
            
            return false;
        }

        try {
            $json = json_encode($getUser, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }

        if (!$isEncrypted) {
            return $json;
        }

        $encrypted = \encryptData($json);

        return is_string($encrypted) && $encrypted !== '' ? base64url_encode($encrypted) : false;
    }

    public function extractToken(?string $token, bool $isEncrypted = true): mixed
    {
        if ($token === '' || \is_null($token)) {
            if(is_json_request()) {
                unauthorized_response("Invalid token remember_me.");
            }
            
            return null;
        }

        // Extract Token
        if ($isEncrypted) {
            $token = decryptData(base64url_decode($token));
        }

        return \json_decode($token, true);
    }

    // Get data from user_table
    private function findUserByUid(string $userId, string $clientToken)
    {
        $getUser = QueryBuilder::table($this->user_table)
            ->select(['email', 'client_token'])
            ->where($this->table_primary_id, '=', $userId)
            ->whereAnd('client_token', '=', $clientToken)
            ->whereAnd('status', '=', true)
            ->first();

        if (!empty($getUser)) {
            $getUser->password = base64_encode(\encryptData($getUser->client_token));
            $getUser->refresh_token = $this->getRefreshToken();
            unset($getUser->client_token);
            return $getUser;
        }

        return null;
    }
}