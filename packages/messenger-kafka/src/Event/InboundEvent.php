<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Event;

use VilnaCRM\MessengerKafka\Envelope\EventEnvelope;

/** An event of any service, as the Messenger bus sees it. */
final readonly class InboundEvent
{
    public function __construct(
        public string $topic,
        public string $key,
        public EventEnvelope $envelope
    ) {
    }
}
