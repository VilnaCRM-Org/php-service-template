<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Observability;

/** For a service that has no metrics file. */
final class NullMetrics implements MetricsInterface
{
    public function alive(): void
    {
        // Nobody reads the metrics.
    }

    public function polled(): void
    {
        // Nobody reads the metrics.
    }

    public function consumed(string $topic): void
    {
        // Nobody reads the metrics.
    }

    public function failed(string $topic): void
    {
        // Nobody reads the metrics.
    }

    public function outboxPublishFailed(string $reason, int $count = 1): void
    {
        // Nobody reads the metrics.
    }

    public function outboxBacklog(int $pending, float $oldestAge): void
    {
        // Nobody reads the metrics.
    }
}
