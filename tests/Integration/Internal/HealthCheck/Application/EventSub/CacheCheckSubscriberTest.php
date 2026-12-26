<?php

declare(strict_types=1);

namespace App\Tests\Integration\Internal\HealthCheck\Application\EventSub;

use App\Internal\HealthCheck\Application\EventSub\CacheCheckSubscriber;
use App\Internal\HealthCheck\Domain\Event\HealthCheckEvent;
use App\Internal\HealthCheck\Domain\Exception\CacheUnavailableException;
use App\Shared\Infrastructure\Cache\CacheAdapterFactory;
use App\Tests\Integration\IntegrationTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Contracts\Cache\CacheInterface;

final class CacheCheckSubscriberTest extends IntegrationTestCase
{
    private CacheCheckSubscriber $subscriber;

    private CacheInterface $cache;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cache = new ArrayAdapter();
        $this->subscriber = new CacheCheckSubscriber($this->cache);
    }

    public function testOnHealthCheckCachesResult(): void
    {
        $healthCheckEvent = new HealthCheckEvent();
        $this->subscriber->onHealthCheck($healthCheckEvent);

        $result = $this->cache->get(
            'health_check',
            static fn (): string => 'not_ok'
        );

        $this->assertEquals(
            'ok',
            $result,
            'The cache should return "ok" for health_check key'
        );
    }

    public function testACacheThatIsAwayFailsTheCheck(): void
    {
        $cacheAdapterFactory = new CacheAdapterFactory(
            'redis://127.0.0.1:1',
            '',
            'svc'
        );
        $cacheCheckSubscriber = new CacheCheckSubscriber(
            $cacheAdapterFactory->create('app', 0)
        );

        $this->expectException(CacheUnavailableException::class);

        $cacheCheckSubscriber->onHealthCheck(new HealthCheckEvent());
    }

    public function testGetSubscribedEvents(): void
    {
        $expected = [HealthCheckEvent::class => 'onHealthCheck'];
        $this->assertSame(
            $expected,
            CacheCheckSubscriber::getSubscribedEvents(),
            'Events should correctly bind to onHealthCheck method'
        );
    }
}
