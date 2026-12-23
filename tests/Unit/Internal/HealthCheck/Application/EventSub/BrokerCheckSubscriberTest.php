<?php

declare(strict_types=1);

namespace App\Tests\Unit\Internal\HealthCheck\Application\EventSub;

use App\Internal\HealthCheck\Application\EventSub\BrokerCheckSubscriber;
use App\Internal\HealthCheck\Domain\Event\HealthCheckEvent;
use App\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\MockObject\MockObject;
use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;
use VilnaCRM\MessengerKafka\Kafka\BrokerProbeInterface;

final class BrokerCheckSubscriberTest extends UnitTestCase
{
    private MockObject $broker;

    private BrokerCheckSubscriber $subscriber;

    protected function setUp(): void
    {
        parent::setUp();

        $this->broker = $this->createMock(BrokerProbeInterface::class);
        $this->subscriber = new BrokerCheckSubscriber($this->broker);
    }

    public function testOnHealthCheckAsksTheBroker(): void
    {
        $this->broker->expects($this->once())->method('check');

        $this->subscriber->onHealthCheck(new HealthCheckEvent());
    }

    public function testOnHealthCheckFailsWhenTheBrokerIsAway(): void
    {
        $this->broker->method('check')
            ->willThrowException(
                new BrokerUnavailable('Kafka is not available')
            );

        $this->expectException(BrokerUnavailable::class);
        $this->expectExceptionMessage('Kafka is not available');

        $this->subscriber->onHealthCheck(new HealthCheckEvent());
    }

    public function testGetSubscribedEvents(): void
    {
        $this->assertSame(
            [HealthCheckEvent::class => 'onHealthCheck'],
            BrokerCheckSubscriber::getSubscribedEvents()
        );
    }
}
