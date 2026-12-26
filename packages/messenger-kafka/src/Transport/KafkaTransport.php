<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Transport;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\TransportInterface;

final readonly class KafkaTransport implements TransportInterface
{
    public function __construct(
        private KafkaReceiver $receiver,
        private KafkaSender $sender
    ) {
    }

    /**
     * @return list<Envelope>
     */
    public function get(): array
    {
        return $this->receiver->get();
    }

    public function ack(Envelope $envelope): void
    {
        $this->receiver->ack($envelope);
    }

    public function reject(Envelope $envelope): void
    {
        $this->receiver->reject($envelope);
    }

    public function send(Envelope $envelope): Envelope
    {
        return $this->sender->send($envelope);
    }
}
