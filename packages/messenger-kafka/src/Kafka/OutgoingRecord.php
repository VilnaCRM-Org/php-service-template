<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

/** A record to write. */
final readonly class OutgoingRecord
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public string $topic,
        public ?string $key,
        public string $payload,
        public array $headers = []
    ) {
    }
}
