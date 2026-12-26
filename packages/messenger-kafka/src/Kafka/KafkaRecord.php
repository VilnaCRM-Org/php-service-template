<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use RdKafka\Message;

/** A record read from a topic. */
final readonly class KafkaRecord
{
    private const MOST = 2_147_483_646;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public string $topic,
        public int $partition,
        public int $offset,
        public ?string $key,
        public string $payload,
        public array $headers = [],
        public int $timestampMs = 0
    ) {
    }

    public static function of(Message $message): self
    {
        return new self(
            (string) $message->topic_name,
            $message->partition,
            $message->offset,
            $message->key,
            (string) $message->payload,
            array_map(strval(...), (array) $message->headers),
            (int) $message->timestamp
        );
    }

    /**
     * How many attempts failed before this delivery. A header that is no such
     * number, or that a dead letter could not store plus one, counts as none.
     */
    public function attempts(): int
    {
        return (int) filter_var(
            $this->headers[Headers::ATTEMPTS] ?? '0',
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => self::MOST]]
        );
    }
}
