<?php

declare(strict_types=1);

namespace App\Tests\Integration\Internal\HealthCheck\Application\EventSub;

use App\Internal\HealthCheck\Application\EventSub\BrokerCheckSubscriber;
use App\Internal\HealthCheck\Domain\Event\HealthCheckEvent;
use App\Tests\Integration\IntegrationTestCase;
use VilnaCRM\MessengerKafka\Kafka\BrokerProbeInterface;

final class BrokerCheckSubscriberTest extends IntegrationTestCase
{
    private BrokerCheckSubscriber $subscriber;

    protected function setUp(): void
    {
        parent::setUp();

        $this->subscriber = new BrokerCheckSubscriber(
            $this->container->get(BrokerProbeInterface::class)
        );
    }

    public function testOnHealthCheckReachesTheBroker(): void
    {
        $this->expectNotToPerformAssertions();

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
