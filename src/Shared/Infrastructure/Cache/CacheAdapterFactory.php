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
    // Without a limit a request, or the health check, would wait a minute for a Valkey that hangs.
    private const OPTIONS = [
        'lazy' => true,
        'timeout' => 1,
        'read_timeout' => 1,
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
        return new ProxyAdapter(
            new RedisAdapter($connection, $this->prefix, $defaultLifetime),
            $namespace,
            $defaultLifetime
        );
    }
}
