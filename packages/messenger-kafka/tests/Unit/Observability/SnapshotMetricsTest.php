<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Unit\Observability;

use PHPUnit\Framework\TestCase;
use VilnaCRM\MessengerKafka\Observability\SnapshotMetrics;
use VilnaCRM\MessengerKafka\Tests\Double\FixedClock;

final class SnapshotMetricsTest extends TestCase
{
    public function testWritesTheNumbersAndTheHeartbeat(): void
    {
        $directory = sys_get_temp_dir() . '/metrics-' . bin2hex(random_bytes(4));
        $clock = new FixedClock();
        $metrics = new SnapshotMetrics($clock, 'svc', $directory . '/m.prom', $directory . '/beat');
        $metrics->consumed('a.b.v1');
        $metrics->consumed('a.b.v1');
        $metrics->outboxPublishFailed('lease_lost', 3);
        $metrics->outboxBacklog(4, 1.5);
        $metrics->polled();

        self::assertSame(<<<'PROM'
            # TYPE svc_consumer_last_poll_timestamp_seconds gauge
            svc_consumer_last_poll_timestamp_seconds 1800000000
            # TYPE svc_consumer_last_processed_timestamp_seconds gauge
            svc_consumer_last_processed_timestamp_seconds 1800000000
            # TYPE svc_consumer_messages_consumed_total counter
            svc_consumer_messages_consumed_total{topic="a.b.v1"} 2
            # TYPE svc_outbox_oldest_age_seconds gauge
            svc_outbox_oldest_age_seconds 1.5
            # TYPE svc_outbox_pending gauge
            svc_outbox_pending 4
            # TYPE svc_outbox_publish_failures_total counter
            svc_outbox_publish_failures_total{reason="lease_lost"} 3

            PROM, file_get_contents($directory . '/m.prom'));
        self::assertSame('1800000000', file_get_contents($directory . '/beat'));

        $clock->ms += 1000;
        $metrics->polled();
        self::assertSame('1800000001', file_get_contents($directory . '/beat'));
        self::assertSame(['beat', 'm.prom'], array_values(array_diff((array) scandir($directory), ['.', '..'])));

        $clock->ms += 1000;
        $metrics->alive();
        self::assertSame('1800000002', file_get_contents($directory . '/beat'));
        self::assertStringContainsString(
            'last_poll_timestamp_seconds 1800000001',
            (string) file_get_contents($directory . '/m.prom')
        );
        array_map(unlink(...), (array) glob($directory . '/*'));
        rmdir($directory);
    }
}
