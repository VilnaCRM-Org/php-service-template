<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Observability;

use Psr\Clock\ClockInterface;

/**
 * Keeps the numbers of one worker process and writes them as a Prometheus text
 * file, which a sidecar serves. An empty path writes nothing, so a web process
 * or a test has no file.
 */
final class SnapshotMetrics implements MetricsInterface
{
    private readonly SnapshotFile $snapshot;
    private readonly SnapshotFile $heartbeat;
    /** @var array<string, float|int> */
    private array $values = [];
    private int $writtenAt = 0;

    public function __construct(
        private readonly ClockInterface $clock,
        private readonly string $prefix,
        string $snapshotFile = '',
        string $heartbeatFile = ''
    ) {
        $this->snapshot = new SnapshotFile($snapshotFile);
        $this->heartbeat = new SnapshotFile($heartbeatFile);
    }

    public function polled(): void
    {
        $this->values['consumer_last_poll_timestamp_seconds'] =
            $this->clock->now()->getTimestamp();
        $this->alive();
    }

    public function alive(): void
    {
        $now = $this->clock->now()->getTimestamp();
        if ($now === $this->writtenAt) {
            return;
        }

        $this->writtenAt = $now;
        $this->heartbeat->write((string) $now);
        $this->snapshot->write($this->render());
    }

    public function consumed(string $topic): void
    {
        $this->count('consumer_messages_consumed_total', 'topic', $topic);
        $this->values['consumer_last_processed_timestamp_seconds'] =
            $this->clock->now()->getTimestamp();
    }

    public function failed(string $topic): void
    {
        $this->count('consumer_messages_failed_total', 'topic', $topic);
    }

    public function outboxPublishFailed(string $reason, int $count = 1): void
    {
        $name = 'outbox_publish_failures_total';
        $this->count($name, 'reason', $reason, $count);
    }

    public function outboxBacklog(int $pending, float $oldestAge): void
    {
        $this->values['outbox_pending'] = $pending;
        $this->values['outbox_oldest_age_seconds'] = round($oldestAge, 3);
    }

    public function render(): string
    {
        return PrometheusText::render($this->prefix, $this->values);
    }

    private function count(
        string $name,
        string $label,
        string $value,
        int $count = 1
    ): void {
        $series = PrometheusText::series($name, $label, $value);
        $this->values[$series] = ($this->values[$series] ?? 0) + $count;
    }
}
