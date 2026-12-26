<?php

declare(strict_types=1);

namespace App\Internal\HealthCheck\Application\EventSub;

use App\Internal\HealthCheck\Domain\Event\HealthCheckEvent;
use App\Internal\HealthCheck\Domain\Exception\CacheUnavailableException;
use Symfony\Contracts\Cache\CacheInterface;

final class CacheCheckSubscriber extends BaseHealthCheckSubscriber
{
    private CacheInterface $cache;

    public function __construct(CacheInterface $cache)
    {
        $this->cache = $cache;
    }

    public function onHealthCheck(HealthCheckEvent $event): void
    {
        $misses = 0;
        $answer = static function () use (&$misses): string {
            ++$misses;

            return 'ok';
        };

        // A pool answers a lost connection like an empty cache, so only a value that does
        // not stay tells it. The last argument switches the early expiration off.
        $this->cache->get('health_check', $answer, 0.0);
        $this->cache->get('health_check', $answer, 0.0);

        match ($misses) {
            0, 1 => null,
            default => throw new CacheUnavailableException(),
        };
    }
}
