<?php

declare(strict_types=1);

namespace App\Tests\Unit\Internal\HealthCheck\Application\EventSub;

use App\Internal\HealthCheck\Application\EventSub\CacheCheckSubscriber;
use App\Internal\HealthCheck\Domain\Event\HealthCheckEvent;
use App\Internal\HealthCheck\Domain\Exception\CacheUnavailableException;
use App\Shared\Infrastructure\Cache\CacheAdapterFactory;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\NullAdapter;
use Symfony\Contracts\Cache\CacheInterface;

final class CacheCheckSubscriberTest extends UnitTestCase
{
    private CacheInterface $cache;
    private CacheCheckSubscriber $subscriber;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cache = $this->createMock(CacheInterface::class);
        $this->subscriber = new CacheCheckSubscriber($this->cache);
    }

    public function testOnHealthCheck(): void
    {
        $this->cache->expects($this->exactly(2))
            ->method('get')
            ->with(
                $this->equalTo('health_check'),
                $this->isInstanceOf(\Closure::class),
                0.0
            )
            ->willReturn('ok');

        $event = new HealthCheckEvent();
        $this->subscriber->onHealthCheck($event);
    }

    public function testACacheThatKeepsTheValuePasses(): void
    {
        $cache = new ArrayAdapter();
        (new CacheCheckSubscriber($cache))->onHealthCheck(
            new HealthCheckEvent()
        );

        $this->assertTrue($cache->hasItem('health_check'));
    }

    public function testACacheThatKeepsNothingFails(): void
    {
        $subscriber = new CacheCheckSubscriber(new NullAdapter());

        $this->expectException(CacheUnavailableException::class);
        $this->expectExceptionMessage('does not keep a value');

        $subscriber->onHealthCheck(new HealthCheckEvent());
    }

    public function testACacheThatHangsFailsBeforeTheProbeGivesUp(): void
    {
        // It takes the connection and never answers.
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $address = 'redis://' . stream_socket_get_name($server, false);
        $factory = new CacheAdapterFactory($address, '', 'svc');
        $subscriber = new CacheCheckSubscriber($factory->create('app', 0));
        $begin = microtime(true);

        try {
            $subscriber->onHealthCheck(new HealthCheckEvent());
            $this->fail('The check passed.');
        } catch (CacheUnavailableException) {
            $this->assertLessThan(3, microtime(true) - $begin);
        } finally {
            fclose($server);
        }
    }

    public function testGetSubscribedEvents(): void
    {
        $this->assertSame(
            [HealthCheckEvent::class => 'onHealthCheck'],
            CacheCheckSubscriber::getSubscribedEvents()
        );
    }
}
