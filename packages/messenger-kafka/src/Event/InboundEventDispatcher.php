<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Event;

/**
 * The one Messenger handler of the package. A type that nobody handles is skipped.
 *
 * @psalm-api Messenger calls it
 */
final readonly class InboundEventDispatcher
{
    /**
     * @param iterable<InboundEventHandlerInterface> $handlers
     */
    public function __construct(private iterable $handlers)
    {
    }

    public function __invoke(InboundEvent $event): void
    {
        $type = $event->envelope->type;
        $interested = array_filter(
            iterator_to_array($this->handlers, false),
            static fn (InboundEventHandlerInterface $handler): bool => in_array(
                $type,
                $handler::eventTypes(),
                true
            )
        );
        array_walk(
            $interested,
            static fn (InboundEventHandlerInterface $handler) => $handler
                ->handle($event)
        );
    }
}
