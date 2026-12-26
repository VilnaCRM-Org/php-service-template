<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\DeadLetter;

use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;

interface DeadLetterStoreInterface
{
    /** Throws when the record is not safely stored: its offset must not be committed then. */
    public function store(
        KafkaRecord $record,
        string $topic,
        int $attempts,
        Failure $failure
    ): void;
}
