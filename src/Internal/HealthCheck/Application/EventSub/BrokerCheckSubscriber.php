<?php

declare(strict_types=1);

namespace App\Internal\HealthCheck\Application\EventSub;

use App\Internal\HealthCheck\Domain\Event\HealthCheckEvent;
use VilnaCRM\MessengerKafka\Kafka\BrokerProbeInterface;

final class BrokerCheckSubscriber extends BaseHealthCheckSubscriber
{
    public function __construct(private readonly BrokerProbeInterface $broker)
    {
    }

    public function onHealthCheck(HealthCheckEvent $healthCheckEvent): void
    {
        $this->broker->check();
    }
}
