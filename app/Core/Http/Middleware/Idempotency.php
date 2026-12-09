<?php

/**
 * Idempotency class
 * @author Lutvi <lutvip19@gmail.com>
 * @package Backend PHP
 */

namespace App\Core\Http\Middleware;


class Idempotency
{
    private ?\Predis\Client $redis;
    private string $keyPrefix = 'idempotency:';
    protected array $redisConnection;
    public ?int $ttl;

    public function __construct(?int $ttl = null, array $redisConnection = [])
    {
        $this->redisConnection = !empty($redisConnection)  
                                    ? $redisConnection 
                                    : $config = [ // Set default db
                                        // 'host' => '',
                                        // 'port' => '',
                                        // 'username' => '',
                                        // 'password' => '',
                                        'database' => '2',
                                    ];
        
        $this->redis = setupRedisConnection($this->redisConnection);
        $this->ttl = $ttl ?? 60;
    }

    /**
     * Check key idempotency status of Cache.
     */
    public function check(string $key): array
    {
        $cacheKey = $this->keyPrefix . $key;
        $getCache = $this->redis->get($cacheKey);        

        if (empty($getCache)) {
            return [
                    'http_code' => 404,
                    'status' => 'NOT_FOUND',
                    'response' => []
                ];
        }

        $responseKeyBody = $this->keyPrefix . 'res:' . $key;
        $responseBody = $this->redis->get($responseKeyBody) ?? [];
        $data = is_array($responseBody) ? $responseBody : json_decode((string) $responseBody, true);
        $statusCode = isset($data['statusCode']) ? (isset($data['http_code']) ? $data['http_code'] : $data['statusCode']) : 404;

        return [
            'http_code' => (int) $statusCode,
            'status'    => $getCache,
            'response'  => $data
        ];
    }

    /**
     * Check and lock requests based on Idempotency Key.
     *
     * @param string $key Unique key of the client (e.g. UUID or Transaction Token)
     * @param int $ttl Lock timeout in seconds (default 5 seconds)
     * @return bool Returns TRUE if it is safe to run, FALSE if a duplicate is detected
     */
    public function lock(string $key, ?int $ttl = null): bool
    {
        if (empty($key) || !$this->redis) {
            return true; // If the key is empty or Redis is down, a safe bypass prevents the application from crashing
        }

        $redisKey = $this->keyPrefix . $key;
        $this->ttl = $ttl ?? $this->ttl;

        try {
            /**
             * Using NX (Not Exists) and EX (Expire) commands atomically.
             * This command will ONLY succeed (return true/1) if the key DOES NOT EXIST in Redis.
             * If the key ALREADY EXISTS, it will return false/0 (meaning duplicate request).
             */
            $isLocked = $this->redis->set($redisKey, 'PROCESSING', 'NX', 'EX', $this->ttl);

            return (bool) $isLocked;
        } catch (\Throwable $e) {
            // Log error if Redis has problems, but let the request still pass (fail-safe)
            if(config('app.debug')) {
                $date = date('Y-m-d');
                write_log("lock error: " . $e->getMessage(), "Idempotency.lock", "error", "error_Idempotency_{$date}.log");
            }
            
            return true;
        }
    }

    /**
     * Save successful response results to Redis (Optional, if you want to return the same response).
     *
     * @param string $key
     * @param mixed $responseBody Response data (array/string) to cache
     * @param int $ttl Hold time in seconds
     */
    public function saveResponse(string $key, $responseBody, ?int $ttl = null): void
    {
        if (empty($key) || !$this->redis) {
            return;
        }

        $redisKeyLock = $this->keyPrefix . $key;
        $redisKey = $this->keyPrefix . 'res:' . $key;
        $this->ttl = $ttl ?? $this->ttl;
        $data = is_array($responseBody) || is_object($responseBody) ? json_encode($responseBody) : $responseBody;

        try {
            $this->redis->setex($redisKeyLock, $this->ttl, 'COMPLETED');
            $this->redis->setex($redisKey, $this->ttl, $data);
        } catch (\Throwable $e) {
            // Fail-safe
            throw($e);
        }
    }

    /**
     * Retrieve responses that have been successfully processed before.
     *
     * @param string $key
     * @return mixed
     */
    public function getSavedResponse(string $key, $responseBody, ?int $ttl = null): mixed
    {
        if (empty($key) || !$this->redis) {
            return null;
        }

        $redisKey = $this->keyPrefix . 'res:' . $key;
        $this->ttl = $ttl ?? $this->ttl;

        try {
            $data = $this->redis->get($redisKey);
            if ($data) {
                $decoded = json_decode($data, true);
                return json_last_error() === JSON_ERROR_NONE ? $decoded : $data;
            } else {
                $this->saveResponse($key, $responseBody, $ttl);
                return $responseBody;
            }
        } catch (\Throwable $e) {
            // Fail-safe
            throw($e);
        }

        return null;
    }

    /**
     * Deleting idempotency keys (used if the process fails/errors midway,
     * so that the client is allowed to immediately try clicking submit again).
     *
     * @param string $key
     */
    public function unlock(string $key): void
    {
        if (empty($key) || !$this->redis) {
            return;
        }

        $redisKeyLock = $this->keyPrefix . $key;
        $redisKey = $this->keyPrefix . 'res:' . $key;

        try {
            $this->redis->del([$redisKeyLock]);
            $this->redis->del([$redisKey]);
        } catch (\Throwable $e) {
            // Fail-safe
            throw($e);
        }
    }
}
