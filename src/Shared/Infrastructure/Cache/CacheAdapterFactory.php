<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Cache;

use Symfony\Component\Cache\Adapter\AbstractAdapter;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Adapter\RedisAdapter;

/** One image for every environment: the address of Valkey decides at run time where the cache is. */
final readonly class CacheAdapterFactory
{
    public function __construct(
        private string $dsn,
        private string $directory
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
            default => new RedisAdapter(
                AbstractAdapter::createConnection($this->dsn, ['lazy' => true]),
                $namespace,
                $defaultLifetime
            ),
        };
    }
}
