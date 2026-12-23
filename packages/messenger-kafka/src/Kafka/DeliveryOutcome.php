<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use RdKafka\Message;
use RdKafka\Producer;

/**
 * The report of one record. The producer holds its callback, and PHP does not see that cycle, so
 * the callback is this object and not the session: else no producer would ever be freed.
 */
final class DeliveryOutcome
{
    // No report has this value: a record that timed out has RD_KAFKA_RESP_ERR__MSG_TIMED_OUT.
    private const PENDING = RD_KAFKA_RESP_ERR__TIMED_OUT;

    private int $code = self::PENDING;

    public function __invoke(Producer $producer, Message $message): void
    {
        $this->settle($message->err);
    }

    public function reset(): void
    {
        $this->code = self::PENDING;
    }

    public function settle(int $code): int
    {
        return $this->code = $code;
    }

    public function code(): int
    {
        return $this->code;
    }

    public function isPending(): bool
    {
        return $this->code === self::PENDING;
    }
}
