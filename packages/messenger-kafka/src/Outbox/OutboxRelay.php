<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Outbox;

use Psr\Log\LoggerInterface;
use VilnaCRM\MessengerKafka\Exception\InvalidConfiguration;
use VilnaCRM\MessengerKafka\Observability\MetricsInterface;

/**
 * Publishes the pending rows: claim a batch under a lease, publish it, mark what
 * was confirmed. A crash between publish and mark publishes a row twice, and
 * never loses one.
 */
final readonly class OutboxRelay
{
    private int $publishForMs;

    public function __construct(
        private OutboxStore $store,
        private BatchPublisher $publisher,
        private MetricsInterface $metrics,
        private LoggerInterface $logger,
        private int $leaseMs = 30000,
        int $deliveryTimeoutMs = 5000
    ) {
        // The last publish must end inside the lease, and it may take the timeout and a second.
        $this->publishForMs = $leaseMs - $deliveryTimeoutMs
            - max($deliveryTimeoutMs, 1000);
        InvalidConfiguration::unless(
            $this->publishForMs > 0,
            'OUTBOX_LEASE_MS is too short for KAFKA_DELIVERY_TIMEOUT_MS.'
        );
    }

    /** One batch. Returns how many rows were published, and null when the broker is away. */
    public function relay(int $batch): ?int
    {
        $deadline = BatchPublisher::deadlineIn($this->publishForMs);
        $claim = $this->store->claim(
            $batch,
            $this->leaseMs,
            $this->publisher->pausedTopics()
        );
        if ($claim->rows === []) {
            return 0;
        }

        $result = $this->publisher->publish($claim, $deadline);
        $published = count($result->published());
        $this->reportLost($published - $this->store->settle($claim, $result));

        return match ($result->isComplete()) {
            true => $published,
            false => null,
        };
    }

    private function reportLost(int $count): void
    {
        if ($count > 0) {
            $this->metrics->outboxPublishFailed('lease_lost', $count);
            $this->logger->warning(
                'Published outbox rows lost their lease and are sent again.',
                ['count' => $count]
            );
        }
    }
}
