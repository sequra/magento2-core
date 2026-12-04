<?php

namespace Sequra\Core\Services\BusinessLogic\ExpressCheckout;

use Magento\Framework\App\CacheInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\ExpressCheckout\ExpressCheckoutRateLimitCacheInterface;

/**
 * Class RateLimitCache
 *
 * Stores integration-core's Express Checkout rate-limit windows in Magento's cache, which every web
 * node shares.
 */
class RateLimitCache implements ExpressCheckoutRateLimitCacheInterface
{
    /**
     * @var CacheInterface
     */
    private CacheInterface $cache;

    /**
     * RateLimitCache constructor.
     *
     * @param CacheInterface $cache
     */
    public function __construct(CacheInterface $cache)
    {
        $this->cache = $cache;
    }

    /**
     * The value saved under the key, or null when absent or expired.
     *
     * @param string $key
     *
     * @return string|null
     */
    public function load(string $key): ?string
    {
        $value = $this->cache->load($key);

        return is_string($value) ? $value : null;
    }

    /**
     * Saves the value under the key for the given lifetime.
     *
     * @param string $key
     * @param string $value
     * @param int $ttlSeconds
     *
     * @return void
     */
    public function save(string $key, string $value, int $ttlSeconds): void
    {
        $this->cache->save($value, $key, [], $ttlSeconds);
    }
}
