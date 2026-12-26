<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Idempotency;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use VilnaCRM\MessengerKafka\Event\InboundEvent;
use VilnaCRM\MessengerKafka\Transport\KafkaRecordStamp;

/**
 * Kafka delivers an event at least once; this makes its handler take effect once. The effect must be
 * in the same database: a mail or an HTTP call is not undone by a rollback.
 */
final readonly class IdempotencyMiddleware implements MiddlewareInterface
{
    public function __construct(private ProcessedMessages $processed)
    {
    }

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $stamp = $envelope->last(KafkaRecordStamp::class);

        return match ($stamp) {
            null => $stack->next()->handle($envelope, $stack),
            default => $this->once($stamp->consumerGroup, $envelope, $stack),
        };
    }

    private function once(
        string $consumerGroup,
        Envelope $envelope,
        StackInterface $stack
    ): Envelope {
        /** @var InboundEvent $event the receiver puts the stamp on nothing else */
        $event = $envelope->getMessage();

        return $this->processed->once(
            $consumerGroup,
            $event->envelope->id,
            $event->envelope->type,
            static fn (): Envelope => $stack->next()->handle($envelope, $stack)
        ) ?? $envelope;
    }
}
