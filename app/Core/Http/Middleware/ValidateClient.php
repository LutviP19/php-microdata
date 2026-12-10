<?php

declare(strict_types=1);

namespace App\Core\Http\Middleware;

use App\Data\Auth\v2\AuthData;
use App\Core\Support\Config;
use App\Core\Support\Hash;

/**
 * ValidateClient class
 * @author Lutvi <lutvip19@gmail.com>
 */
class ValidateClient
{
    protected $time_to_expire;
    protected $hash;
    protected $redis;

    public function __construct(
        protected ?string $clientId, 
        protected string $columnId = 'ulid', 
        protected string $prefixRedis = 'client_token:'
    ) {
        $this->time_to_expire = (int) config("session.exptime", 7200);
        $this->hash = new Hash();
        $this->redis = setupRedisConnection([
                            'host' => Config::get('redis.cache.host'),
                            'port' => Config::get('redis.cache.port'),
                            'username' => Config::get('redis.cache.username'),
                            'password' => Config::get('redis.cache.password'),
                            'database' => Config::get('redis.cache.database')
                        ]);
    }

    /**
     * getToken function
     *
     * @return mixed
     */
    public function getToken(): ?string 
    {
        $key = $this->prefixRedis . $this->clientId;
        $token = $this->redis->get($key);

        if ($token !== false && !is_null($token) && $token !== '') {
            return base64_decode($token);
        }

        // Populate token from db
        $token = AuthData::getClientId($this->clientId, $this->columnId);

        if (!is_null($token) || $token != '') {
            $this->redis->setex($key, $this->time_to_expire, base64_encode($token));

            return $token;
        }

        return null;
    }

    /**
     * generateToken function
     *
     * @return mixed
     */
    public function generateToken(): ?string 
    {
        $token = $this->getToken();

        if (! is_null($token)) {
            return $this->hash->create($token);
        }

        return null;
    }

    /**
     * updateToken function
     *
     * @return void
     */
    public function updateToken()
    {
        $token = AuthData::updateClientToken($this->clientId, $this->columnId);

        if (! is_null($token)) { // delete cache from redis
            $key = $this->prefixRedis . $this->clientId;
            $this->redis->mset([$key => base64_encode($token)]);
            $this->redis->expire($key, $this->time_to_expire);
        } else {
            return false;
        }

        return $token;
    }

    /**
     * matchToken function
     *
     * @param  [string]  $clientToken
     *
     * @return boolean
     */
    public function matchToken($clientToken): bool
    {
        $token = $this->getToken();

        if (is_null($token) ||
            false === $clientToken ||
            ! is_string($clientToken)) {

            return false;
        }

        return $this->hash->matchHash($token, $clientToken);
    }

    /**
     * delToken function
     *
     * @return void
     */
    public function delToken(): void
    {
        $prefix = $this->prefixRedis . $this->clientId;
        $keysToDelete = $this->redis->keys($prefix);

        if (!empty($keysToDelete)) {
            // delete cache from redis
            $this->redis->del($keysToDelete);
        }
    }
}