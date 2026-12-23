<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Outbox;

use Doctrine\DBAL\Exception as DbalException;
use Psr\Log\LoggerInterface;
use VilnaCRM\MessengerKafka\Observability\MetricsInterface;

/** One round of the relay process: a batch, the backlog and a sign of life. */
final class RelayRound
{
    // The count reads every pending row, so it is not part of each round.
    private const BACKLOG_EVERY_S = 15;

    private int $countAt = 0;

    public function __construct(
        private readonly OutboxRelay $relay,
        private readonly OutboxStore $store,
        private readonly MetricsInterface $metrics,
        private readonly LoggerInterface $logger
    ) {
    }

    /** Returns how many rows were published, and null when Kafka or the database is away. */
    public function run(int $batch): ?int
    {
        try {
            $published = $this->relay->relay($batch);
            $this->countBacklog();
            $this->metrics->polled();
        } catch (DbalException $exception) {
            // No sign of life in this round: when it lasts, the pod is started again.
            $this->logger->error(
                'The outbox relay could not use the database: {error}',
                ['error' => $exception->getMessage()]
            );
            $this->store->reconnect();

            return null;
        }

        return $published;
    }

    private function countBacklog(): void
    {
        $now = hrtime()[0];
        if ($now < $this->countAt) {
            return;
        }

        $this->countAt = $now + self::BACKLOG_EVERY_S;
        $backlog = $this->store->backlog();
        $this->metrics->outboxBacklog($backlog['pending'], $backlog['oldest']);
    }
}
