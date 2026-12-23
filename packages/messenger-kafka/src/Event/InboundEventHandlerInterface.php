<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Event;

/** Implement it once per kind of event; the bundle finds every implementation. */
interface InboundEventHandlerInterface
{
    /**
     * @return list<string> the event types that this handler takes
     */
    public static function eventTypes(): array;

    public function handle(InboundEvent $event): void;
}
