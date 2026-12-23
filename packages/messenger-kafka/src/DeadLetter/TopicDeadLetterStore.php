<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\DeadLetter;

use VilnaCRM\MessengerKafka\Kafka\Headers;
use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;
use VilnaCRM\MessengerKafka\Kafka\OutgoingRecord;
use VilnaCRM\MessengerKafka\Kafka\RecordPublisherInterface;

/** For a topic of the own service: `<topic>.dlq`. */
final readonly class TopicDeadLetterStore implements DeadLetterStoreInterface
{
    public function __construct(
        private RecordPublisherInterface $publisher,
        private string $deadLetterTopic
    ) {
    }

    public function store(
        KafkaRecord $record,
        string $topic,
        int $attempts,
        Failure $failure
    ): void {
        $this->publisher->publish(new OutgoingRecord(
            $this->deadLetterTopic,
            $record->key,
            $record->payload,
            array_replace($record->headers, [
                Headers::ATTEMPTS => (string) $attempts,
                Headers::ERROR_CLASS => $failure->class,
                Headers::ERROR_MESSAGE => $failure->message,
                Headers::ORIGINAL_TOPIC => $topic,
            ])
        ));
    }
}
