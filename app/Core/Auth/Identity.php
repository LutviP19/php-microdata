<?php

/**
 * Identity class
 * This Identity class is specifically designed for FrankenPHP Worker Mode.
 * @author LutviP19 <lutvip19@gmail.com>
 */

namespace App\Core\Auth;

use App\Core\Support\Session;

class Identity
{
    private static ?array $user = null;

    /**
     * Set user data from SodiumAuth decode results
     * @param array<int,mixed> $data
     */
    public static function set(array $data): void
    {
        if (!isset($_SESSION)) {
            $_SESSION = [];
        }

        // Get session from cache
        $cacheDataRedis = isset($_COOKIE[config("session.sess_name")]) ? (cacheContent('get', '*'. $_COOKIE[config("session.sess_name")] .'*') ?? []) : [];
        $cacheData = [];
        foreach($cacheDataRedis as $key => $value) {
            $parts = explode(':', $key);
            $sessionValue = $parts[0] ?? null;
            if(!is_null($sessionValue) && $sessionValue === 'session') {
                $cacheData = $value;
            }
            continue;
        }

        $dataUser = array_merge($_SESSION, $data);

        // Set $dataUser to Session (auto detect encryption and filtering)
        foreach ($dataUser as $sKey => $sVal) {
            Session::set($sKey, $sVal);
        }

        $_SESSION = array_merge($cacheData, Session::all());

        self::$user = $_SESSION;
    }

    /**
     * Retrieve user data or specific fields
     * @param string|null $key Field name to retrieve (optional)
     * @return mixed|null
     */
    public static function get(?string $key = null)
    {
        // default value is readable on debug mode
        $ignoredKeys = config('app.debug') ? ['fingerprint'] : []; 

        // Get data by key
        if (!is_null($key)) {
            $value = self::$user[$key] ?? "";            
            if (config("session.encrypt") && !in_array($key, $ignoredKeys)) {
                // Decrypt the raw data from the session
                $decrypted = decryptData($value);
                $decoded = json_decode((string) $decrypted, true);
                return json_last_error() === JSON_ERROR_NONE ? $decoded : $decrypted;
            } else {
                return is_array(json_decode((string) $value, true)) ? json_decode((string) $value, true) : $value;
            }
        }

        // Get All data
        if (config("session.encrypt") && !empty(self::$user)) {
            $dataUser = [];
            foreach(self::$user as $key => $value) {                
                if(!in_array($key, $ignoredKeys)) {
                    // Decrypt the raw data from the session
                    $decrypted = decryptData($value);
                    $decoded = json_decode((string) $decrypted, true);
                    $dataUser[$key] = json_last_error() === JSON_ERROR_NONE ? $decoded : $decrypted;
                } else {
                    $dataUser[$key] = $value;
                }                
            }

            self::$user = $dataUser;
        }

        return self::$user;
    }

    /**
     * Check whether the user is authenticated
     * @return bool
     */
    public static function check(): bool
    {
        return self::$user !== null;
    }

    /**
     * CRITICAL: Required to be called at the end of the FrankenPHP loop
     * To free up memory so that it doesn't leak to the next request
     */
    public static function clear(): void
    {
        // Clear session data
        Session::destroy();
        self::$user = null;

        if (!isset($_SESSION)) {
            $_SESSION = [];
        }
    }
}
