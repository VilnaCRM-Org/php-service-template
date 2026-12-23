<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Outbox;

use Psr\Log\LoggerInterface;
use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;
use VilnaCRM\MessengerKafka\Exception\RecordRefused;
use VilnaCRM\MessengerKafka\Kafka\RecordPublisherInterface;
use VilnaCRM\MessengerKafka\Observability\MetricsInterface;

/** Publishes the rows of a claim while its lease lasts. */
final readonly class BatchPublisher
{
    private const NANOSECONDS = 1_000_000;

    public function __construct(
        private RecordPublisherInterface $publisher,
        private MetricsInterface $metrics,
        private LoggerInterface $logger
    ) {
    }

    /**
     * @param int $deadline by `hrtime`: no publish begins after it
     */
    public function publish(Claim $claim, int $deadline): BatchResult
    {
        $result = new BatchResult($deadline);
        $rows = $claim->rows;
        array_walk(
            $rows,
            fn (OutboxRow $row) => $this->publishRow($row, $result)
        );

        return $result;
    }

    public static function deadlineIn(int $milliseconds): int
    {
        return hrtime(true) + $milliseconds * self::NANOSECONDS;
    }

    private function report(RecordRefused|BrokerUnavailable $exception): void
    {
        $reason = match ($exception::class) {
            RecordRefused::class => 'rejected',
            BrokerUnavailable::class => 'broker',
        };
        $this->metrics->outboxPublishFailed($reason);
        $this->logger->warning(
            'The outbox relay could not publish a message: {error}',
            ['error' => $exception->getMessage(), 'reason' => $reason]
        );
    }

    private function publishRow(OutboxRow $row, BatchResult $result): void
    {
        if (! $result->isOpen()) {
            return;
        }

        try {
            $this->publisher->publish($row->record());
            $result->addPublished($row->position());
        } catch (RecordRefused | BrokerUnavailable $exception) {
            match ($exception::class) {
                RecordRefused::class => $result->addRefused($row->position()),
                BrokerUnavailable::class => $result->interrupt(),
            };
            $this->report($exception);
        }
    }
}
