<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Event;

use VilnaCRM\MessengerKafka\Envelope\EnvelopeCodec;
use VilnaCRM\MessengerKafka\Kafka\Headers;
use VilnaCRM\MessengerKafka\Kafka\OutgoingRecord;

final readonly class OutboundRecordFactory
{
    public function __construct(private EnvelopeCodec $codec)
    {
    }

    public function create(OutboundEvent $event): OutgoingRecord
    {
        return self::record(
            $event->topic,
            $event->key,
            $this->codec->encode($event->envelope),
            strtolower($event->envelope->id),
            $event->envelope->type
        );
    }

    public static function record(
        string $topic,
        string $key,
        string $payload,
        string $eventId,
        string $eventType
    ): OutgoingRecord {
        return new OutgoingRecord($topic, $key, $payload, [
            Headers::EVENT_ID => $eventId,
            Headers::EVENT_TYPE => $eventType,
        ]);
    }
}
