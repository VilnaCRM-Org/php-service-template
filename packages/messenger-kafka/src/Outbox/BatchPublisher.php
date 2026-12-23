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
        private LoggerInterface $logger,
        private PausedTopics $pausedTopics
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

    /**
     * @return list<string>
     */
    public function pausedTopics(): array
    {
        return $this->pausedTopics->names();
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
            // It was not tried, so it is free again after the batch.
            $this->pausedTopics->has($record->topic) => null,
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
            $this->pausedTopics->resume($record->topic);
        } catch (RecordRefused | BrokerUnavailable $exception) {
            match ($exception::class) {
                RecordRefused::class => $this
                    ->refuse($record, $position, $result, $exception),
                BrokerUnavailable::class => $result->interrupt(),
            };
            $this->report($exception);
        }
    }

    private function refuse(
        OutgoingRecord $record,
        int $position,
        BatchResult $result,
        RecordRefused $reason
    ): void {
        $result->addRefused($position);
        match ($reason->concernsTopic()) {
            true => $this->pausedTopics->pause($record->topic),
            false => null,
        };
    }
}
