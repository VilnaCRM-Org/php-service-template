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

    public function __construct(
        private string $dsn,
        private string $directory,
        private string $prefix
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
                AbstractAdapter::createConnection($this->dsn, self::OPTIONS),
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
        $adapter = new RedisAdapter(
            $connection,
            $this->prefix,
            $defaultLifetime
        );
        // Symfony lets one process of a pod compute a value while the others wait. When Valkey
        // hangs, each would wait for all before it, and the health check would miss its time.
        $adapter->setCallbackWrapper(null);

        return new ProxyAdapter($adapter, $namespace, $defaultLifetime);
    }
}
