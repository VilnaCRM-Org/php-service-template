<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Transport;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;
use VilnaCRM\MessengerKafka\Event\OutboundEvent;
use VilnaCRM\MessengerKafka\Event\OutboundRecordFactory;
use VilnaCRM\MessengerKafka\Exception\InvalidConfiguration;

/**
 * Publishes without the outbox. An event is lost when the process dies between
 * the commit and the publish, so only `best_effort_topics` are taken.
 */
final readonly class KafkaSender implements SenderInterface
{
    private OutboundRecordFactory $records;

    public function __construct(
        private KafkaServices $services,
        private KafkaTransportOptions $options
    ) {
        $this->records = new OutboundRecordFactory($services->codec);
    }

    public function send(Envelope $envelope): Envelope
    {
        // Messenger sends a message that failed with a recoverable exception again, whatever
        // `max_retries` is. Right after that it calls reject(), which uses the retry topic.
        if ($envelope->last(KafkaRecordStamp::class) !== null) {
            return $envelope;
        }

        InvalidConfiguration::unless(
            $envelope->last(RedeliveryStamp::class) === null,
            'Set retry_strategy.max_retries to 0: Kafka has a retry topic.'
        );

        $this->services->publisher->publish(
            $this->records->create($this->event($envelope->getMessage()))
        );

        return $envelope;
    }

    private function event(object $message): OutboundEvent
    {
        InvalidConfiguration::unless(
            $message instanceof OutboundEvent,
            sprintf('Kafka takes only %s.', OutboundEvent::class)
        );
        InvalidConfiguration::unless(
            in_array($message->topic, $this->options->bestEffortTopics, true),
            sprintf(
                '"%s" is not in best_effort_topics: use the outbox.',
                $message->topic
            )
        );

        return $message;
    }
}
