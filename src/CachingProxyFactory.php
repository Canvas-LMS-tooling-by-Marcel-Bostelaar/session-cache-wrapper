<?php

namespace Canvasapilibrary\SessionCacheWrapper;

use ProxyManager\Factory\AccessInterceptorValueHolderFactory;
use ReflectionMethod;

/**
 * Can be used to create session-cached proxies of api orm providers for easier local development.
 */
class CachingProxyFactory
{
    private AccessInterceptorValueHolderFactory $proxyFactory;
    private string $sessionKey = 'session_cache_wrapper';

    public function __construct()
    {
        $this->proxyFactory = new AccessInterceptorValueHolderFactory();
        $this->ensureSession();
        if (!isset($_SESSION[$this->sessionKey])) {
            $_SESSION[$this->sessionKey] = [
                'enabled' => true,
                'objects' => [],
            ];
        }
    }

    public function createProxy(object $object): object
    {
        $class = get_class($object);

        $prefix = [
            '*' => function ($proxy, $instance, $method, $parameters, &$returnEarly) use ($class) {
                if (!$this->isCachingEnabled()) {
                    return;
                }

                if (!$this->hasSkipCacheParameter($instance, $method)) {
                    return;
                }

                $skipCache = $this->getSkipCacheValue($instance, $method, $parameters);
                if ($skipCache) {
                    return;
                }

                $cacheKey = $this->generateCacheKey($method, $parameters);
                if ($this->hasCachedValue($class, $cacheKey)) {
                    $returnEarly = true;
                    return $this->getCachedValue($class, $cacheKey);
                }
            },
        ];

        $proxy = $this->proxyFactory->createProxy(
            $object,
            $prefix,
            [
                '*' => function ($proxy, $instance, $method, $parameters, $returnValue) use ($class) {
                    if (!$this->isCachingEnabled()) {
                        return $returnValue;
                    }

                    if (!$this->hasSkipCacheParameter($instance, $method)) {
                        return $returnValue;
                    }

                    $cacheKey = $this->generateCacheKey($method, $parameters);
                    $this->storeCachedValue($class, $cacheKey, $returnValue);

                    return $returnValue;
                },
            ]
        );

        return $proxy;
    }

    public function setCachingEnabled(bool $enabled): void
    {
        $this->ensureSession();
        $_SESSION[$this->sessionKey]['enabled'] = $enabled;
        if (!$enabled) {
            $_SESSION[$this->sessionKey]['objects'] = [];
        }
    }

    public function clearCache(): void
    {
        $this->ensureSession();
        $_SESSION[$this->sessionKey]['objects'] = [];
    }

    public function clearProxyCache(object $proxy): void
    {
        $this->ensureSession();
        $class = get_class($proxy);
        $this->resetClassCache($class);
    }

    private function generateCacheKey(string $method, array $parameters): string
    {
        return $method . ':' . md5(json_encode($parameters, JSON_THROW_ON_ERROR));
    }

    private function hasSkipCacheParameter(object $object, string $method): bool
    {
        $reflection = new ReflectionMethod($object, $method);
        foreach ($reflection->getParameters() as $param) {
            if ($param->getName() === 'skipCache') {
                return true;
            }
        }

        return false;
    }

    private function getSkipCacheValue(object $object, string $method, array $parameters): bool
    {
        $reflection = new ReflectionMethod($object, $method);
        foreach ($reflection->getParameters() as $param) {
            if ($param->getName() === 'skipCache') {
                $index = $param->getPosition();

                if (isset($parameters[$index])) {
                    return (bool) $parameters[$index];
                }

                if ($param->isDefaultValueAvailable()) {
                    return (bool) $param->getDefaultValue();
                }

                return false;
            }
        }

        return false;
    }

    private function hasCachedValue(string $class, string $cacheKey): bool
    {
        $this->ensureSession();
        return isset($_SESSION[$this->sessionKey]['objects'][$class])
            && array_key_exists($cacheKey, $_SESSION[$this->sessionKey]['objects'][$class]);
    }

    private function getCachedValue(string $class, string $cacheKey): mixed
    {
        $this->ensureSession();
        return $_SESSION[$this->sessionKey]['objects'][$class][$cacheKey];
    }

    private function storeCachedValue(string $class, string $cacheKey, mixed $value): void
    {
        $this->ensureSession();
        if (!isset($_SESSION[$this->sessionKey]['objects'][$class])) {
            $_SESSION[$this->sessionKey]['objects'][$class] = [];
        }
        $_SESSION[$this->sessionKey]['objects'][$class][$cacheKey] = $value;
    }

    private function resetClassCache(string $class): void
    {
        $this->ensureSession();
        if (isset($_SESSION[$this->sessionKey]['objects'][$class])) {
            $_SESSION[$this->sessionKey]['objects'][$class] = [];
        }
    }

    private function isCachingEnabled(): bool
    {
        $this->ensureSession();
        return (bool) ($_SESSION[$this->sessionKey]['enabled'] ?? true);
    }

    private function ensureSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }
}
