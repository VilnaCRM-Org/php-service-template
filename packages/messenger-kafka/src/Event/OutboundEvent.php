<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Event;

use VilnaCRM\MessengerKafka\Envelope\EventEnvelope;

/**
 * An event to publish. The key is the id of the aggregate: the events of one key
 * are written to the topic in their order. A consumer that has to retry one can
 * handle a later one first.
 */
final readonly class OutboundEvent
{
    public function __construct(
        public string $topic,
        public string $key,
        public EventEnvelope $envelope
    ) {
    }
}
