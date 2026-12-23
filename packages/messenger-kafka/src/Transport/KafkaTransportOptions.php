<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Transport;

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

    /** No dead letter topic means the table `kafka_dead_letters`. */
    public function parksInDatabase(): bool
    {
        return $this->deadLetterTopic === '';
    }
}
