<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Outbox;

use Psr\Log\LoggerInterface;
use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;
use VilnaCRM\MessengerKafka\Exception\RecordRefused;
use VilnaCRM\MessengerKafka\Kafka\OutgoingRecord;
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
        $record = $row->record();
        match (true) {
            ! $result->isOpen() => null,
            $result->isClosed($record->topic) => $result
                ->addRefused($row->position()),
            default => $this->send($record, $row->position(), $result),
        };
    }

    private function send(
        OutgoingRecord $record,
        int $position,
        BatchResult $result
    ): void {
        try {
            $this->publisher->publish($record);
            $result->addPublished($position);
        } catch (RecordRefused | BrokerUnavailable $exception) {
            match ($exception::class) {
                RecordRefused::class => $result
                    ->refuse($position, $record->topic, $exception),
                BrokerUnavailable::class => $result->interrupt(),
            };
            $this->report($exception);
        }
    }
}
