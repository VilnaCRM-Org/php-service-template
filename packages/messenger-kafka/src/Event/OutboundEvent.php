<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Event;

use VilnaCRM\MessengerKafka\Envelope\EventEnvelope;

/** An event to publish. The key is the id of the aggregate, which keeps its events in order. */
final readonly class OutboundEvent
{
    public function __construct(
        public string $topic,
        public string $key,
        public EventEnvelope $envelope
    ) {
    }
}
