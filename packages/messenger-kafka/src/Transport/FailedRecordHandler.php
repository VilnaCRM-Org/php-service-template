<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Transport;

use VilnaCRM\MessengerKafka\DeadLetter\DeadLetterStoreInterface;
use VilnaCRM\MessengerKafka\DeadLetter\Failure;
use VilnaCRM\MessengerKafka\Kafka\Headers;
use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;
use VilnaCRM\MessengerKafka\Kafka\OutgoingRecord;

/** Sends a failed record to the retry topic, or stores it as a dead letter. */
final readonly class FailedRecordHandler
{
    public function __construct(
        private KafkaServices $services,
        private KafkaTransportOptions $options,
        private DeadLetterStoreInterface $deadLetters
    ) {
    }

    public function handle(KafkaRecord $record, Failure $failure): void
    {
        $attempts = $this->options->attemptsOf($record) + 1;
        match (true) {
            $attempts >= $this->options->maxAttempts,
            ! $failure->isTransient() => $this
                ->park($record, $attempts, $failure),
            default => $this->retry($record, $attempts),
        };
    }

    private function retry(KafkaRecord $record, int $attempts): void
    {
        $this->services->publisher->publish(new OutgoingRecord(
            $this->options->retryTopic,
            $record->key,
            $record->payload,
            array_replace($record->headers, [
                Headers::ATTEMPTS => (string) $attempts,
                Headers::ORIGINAL_TOPIC => $this->options->topic,
            ])
        ));
    }

    private function park(
        KafkaRecord $record,
        int $attempts,
        Failure $failure
    ): void {
        $topic = $this->options->topic;
        $this->deadLetters->store($record, $topic, $attempts, $failure);
        $this->services->logger->warning(
            'A message was stored as a dead letter.',
            [
                'topic' => $topic,
                'event_id' => $record->headers[Headers::EVENT_ID] ?? null,
                'class' => $failure->class,
                'attempts' => $attempts,
            ]
        );
    }
}
