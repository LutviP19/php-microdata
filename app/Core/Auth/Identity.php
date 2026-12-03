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

        // Set session from cache
        $expTime = config("session.exptime", 7200);
        $cacheDataRedis = isset($_COOKIE[config("session.sess_name")]) ? (cacheContent('get', '*'. $_COOKIE[config("session.sess_name")] .'*', $expTime) ?? []) : [];
        $cacheData = [];
        foreach($cacheDataRedis as $key => $value) {
            $parts = explode(':', $key);
            $sessionValue = $parts[0] ?? null;
            if(!is_null($sessionValue) && $sessionValue === 'session') {
                $cacheData = $value;
            }
            continue;
        }
        // dd($cacheData);

        $dataUser = array_merge($_SESSION, $data);
        // dd($dataUser);

        // Set $dataUser to Session (auto detect encryption and filtering)
        foreach ($dataUser as $sKey => $sVal) {
            Session::set($sKey, $sVal);
        }

        $_SESSION = array_merge($cacheData, Session::all());
        // dd($_SESSION, true);

        self::$user = $_SESSION;
    }

    /**
     * Retrieve user data or specific fields
     * @param string|null $key Field name to retrieve (optional)
     * @return mixed|null
     */
    public static function get(?string $key = null)
    {
        if (!is_null($key)) {
            $value = self::$user[$key] ?? "";
            $ignoredKeys = config('app.debug') ? ['fingerprint'] : []; // default value is readable on debug mode
            if (config("session.encrypt") && !in_array($key, $ignoredKeys)) {
                // Decrypt the raw data from the session
                $decrypted = decryptData($value);
                $decoded = json_decode((string) $decrypted, true);
                return json_last_error() === JSON_ERROR_NONE ? $decoded : $decrypted;
            } else {
                return is_array(json_decode((string) $value, true)) ? json_decode((string) $value, true) : $value;
            }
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
