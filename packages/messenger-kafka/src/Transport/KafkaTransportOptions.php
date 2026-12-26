<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Transport;

use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;

/** The checked `options` of a `kafka://` transport in messenger.yaml. */
final readonly class KafkaTransportOptions
{
    /**
     * @param list<string> $bestEffortTopics
     */
    public function __construct(
        public string $topic,
        public string $consumerGroup,
        public string $retryTopic,
        public string $deadLetterTopic,
        public int $maxAttempts,
        public int $retryDelayMs,
        public int $pollTimeoutMs,
        public array $bestEffortTopics
    ) {
    }

    /**
     * The failed attempts of a record. Only this service writes to its retry topic,
     * so the header of a record from any other topic means nothing.
     */
    public function attemptsOf(KafkaRecord $record): int
    {
        return match ($record->topic) {
            $this->retryTopic => $record->attempts(),
            default => 0,
        };
    }

    /** No dead letter topic means the table `kafka_dead_letters`. */
    public function parksInDatabase(): bool
    {
        return $this->deadLetterTopic === '';
    }
}
