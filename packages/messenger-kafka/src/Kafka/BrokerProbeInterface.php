<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;

/** A read-only question to the broker, for a readiness check. */
interface BrokerProbeInterface
{
    /**
     * @throws BrokerUnavailable
     */
    public function check(): void;
}
