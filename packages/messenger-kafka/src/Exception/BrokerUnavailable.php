<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Exception;

use Symfony\Component\Messenger\Exception\TransportException;

/** Kafka did not answer in time. A later attempt can succeed. */
final class BrokerUnavailable extends TransportException
{
    public static function because(\Exception $exception): self
    {
        return new self(
            sprintf('Kafka is not available: %s', $exception->getMessage()),
            $exception->getCode(),
            $exception
        );
    }
}
