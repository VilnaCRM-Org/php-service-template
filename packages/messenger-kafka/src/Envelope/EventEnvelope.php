<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Envelope;

/**
 * The event envelope that every VilnaCRM service writes, in Rust and in PHP:
 * `{"id","type","occurredAt","data"}`, and `userId` and `projectId` before `data`
 * in a notification.
 */
final readonly class EventEnvelope
{
    /**
     * @param array<array-key, array|bool|float|int|object|string|null> $data
     */
    public function __construct(
        public string $id,
        public string $type,
        public \DateTimeImmutable $occurredAt,
        public array $data,
        public ?string $userId = null,
        public ?string $projectId = null
    ) {
    }
}
