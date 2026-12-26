<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Cache;

use Symfony\Component\Cache\Adapter\AbstractAdapter;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Adapter\ProxyAdapter;
use Symfony\Component\Cache\Adapter\RedisAdapter;

/** One image for every environment: the address of Valkey decides at run time where the cache is. */
final readonly class CacheAdapterFactory
{
    // Seconds. A Valkey that hangs costs the health check four of them, for two reads and two
    // writes, and the probe waits 4 seconds. Without a limit each would last a minute.
    private const OPTIONS = [
        'lazy' => true,
        'timeout' => 0.5,
        'read_timeout' => 0.5,
    ];

    // Valkey never evicts a key, and a full one refuses writes. So a key without
    // an expiry of its own lives a day.
    private const LIFETIME = 86400;

    public function __construct(
        private string $dsn,
        private string $directory,
        private string $prefix,
        private string $caFile = ''
    ) {
    }

    public function create(
        string $namespace,
        int $defaultLifetime
    ): AdapterInterface {
        return match ($this->dsn) {
            '' => new FilesystemAdapter(
                $namespace,
                $defaultLifetime,
                $this->directory
            ),
            default => $this->shared(
                AbstractAdapter::createConnection($this->dsn, $this->options()),
                $namespace,
                $defaultLifetime
            ),
        };
    }

    /**
     * The services share one Valkey, and each may use only the keys that begin
     * with `<prefix>:`. So the prefix stands before the namespace of the pool.
     */
    public function shared(
        object $connection,
        string $namespace,
        int $defaultLifetime
    ): AdapterInterface {
        $lifetime = match ($defaultLifetime) {
            0 => self::LIFETIME,
            default => $defaultLifetime,
        };
        $redisAdapter = new RedisAdapter($connection, $this->prefix, $lifetime);
        // Symfony lets one process of a pod compute a value while the others wait. When Valkey
        // hangs, each would wait for all before it, and the health check would miss its time.
        $redisAdapter->setCallbackWrapper(null);

        return new ProxyAdapter($redisAdapter, $namespace, $lifetime);
    }

    /**
     * Without a file PHP trusts the authorities of the system. It always checks
     * the certificate and the name in it, for Valkey and for Sentinel.
     *
     * @return array<string, array<string, string>|bool|float>
     */
    private function options(): array
    {
        return match ($this->caFile) {
            '' => self::OPTIONS,
            default => self::OPTIONS + ['ssl' => ['cafile' => $this->caFile]],
        };
    }
}
