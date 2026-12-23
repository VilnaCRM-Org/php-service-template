<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Transport;

use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;

final readonly class RetryDelay
{
    public function __construct(
        private KafkaServices $services,
        private int $delayMs
    ) {
    }

    /** No record, or one that never failed, has no delay. */
    public function isOver(?KafkaRecord $record): bool
    {
        return match ($record?->attempts()) {
            null, 0 => true,
            default => $this->hasPassed($record->timestampMs),
        };
    }

    private function hasPassed(int $timestampMs): bool
    {
        // Waiting is a sign of life too.
        $this->services->metrics->polled();
        $now = (int) $this->services->clock->now()->format('Uv');

        return $now >= $timestampMs + $this->delayMs;
    }
}
