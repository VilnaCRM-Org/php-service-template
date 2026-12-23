<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Observability;

/** What a worker reports. The names are those of the Rust services, with the prefix of this one. */
interface MetricsInterface
{
    /** The worker did a round. Also its sign of life. */
    public function polled(): void;

    public function consumed(string $topic): void;

    public function failed(string $topic): void;

    public function outboxPublishFailed(string $reason, int $count = 1): void;

    /** The age is in seconds. */
    public function outboxBacklog(int $pending, float $oldestAge): void;
}
