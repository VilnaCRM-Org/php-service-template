<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Transport;

use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;

/** The pause before a record of the retry topic is handled again. */
final readonly class RetryDelay
{
    public function __construct(
        private KafkaServices $services,
        private KafkaTransportOptions $options
    ) {
    }

    /**
     * When the pause of a record that was just read ends, in milliseconds. A
     * time stamp from the future makes the pause no longer than the setting.
     */
    public function endOf(KafkaRecord $record): int
    {
        return match ($this->options->attemptsOf($record)) {
            0 => 0,
            default => min($record->timestampMs, $this->now())
                + $this->options->retryDelayMs,
        };
    }

    public function isOver(int $end): bool
    {
        return $this->now() >= $end;
    }

    private function now(): int
    {
        return (int) $this->services->clock->now()->format('Uv');
    }
}
