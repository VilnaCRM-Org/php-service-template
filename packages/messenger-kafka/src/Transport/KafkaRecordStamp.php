<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Transport;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\NonSendableStampInterface;
use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;

/** The record that a message was read from. */
final readonly class KafkaRecordStamp implements NonSendableStampInterface
{
    public function __construct(
        public KafkaRecord $record,
        public string $consumerGroup
    ) {
    }

    public static function of(Envelope $envelope): self
    {
        return $envelope->last(self::class)
            ?? throw new \LogicException('The message is not from Kafka.');
    }
}
