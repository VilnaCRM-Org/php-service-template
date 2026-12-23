<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Observability;

final class NullMetrics implements MetricsInterface
{
    public function alive(): void
    {
    }

    public function polled(): void
    {
    }

    public function consumed(string $topic): void
    {
    }

    public function failed(string $topic): void
    {
    }

    public function outboxPublishFailed(string $reason, int $count = 1): void
    {
    }

    public function outboxBacklog(int $pending, float $oldestAge): void
    {
    }
}
