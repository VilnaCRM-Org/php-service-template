<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Transport;

use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;
use VilnaCRM\MessengerKafka\Exception\InvalidConfiguration;
use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;
use VilnaCRM\MessengerKafka\Kafka\RecordSourceInterface;

/** Reads the topic and its retry topic in one consumer group. */
final class RecordReader
{
    private readonly RecordSourceInterface $source;
    private readonly RetryDelay $delay;
    private ?KafkaRecord $waiting = null;
    private int $waitsUntil = 0;

    public function __construct(
        private readonly KafkaServices $services,
        private readonly KafkaTransportOptions $options
    ) {
        // It connects with the first poll, so a transport that only sends has no consumer.
        $this->source = $services->sources->create(
            $options->consumerGroup,
            [$options->topic, $options->retryTopic]
        );
        $this->delay = new RetryDelay($services, $options);
    }

    /**
     * A record of the retry topic waits until its delay is over, and until then
     * nothing else is read.
     */
    public function next(): ?KafkaRecord
    {
        $this->waiting ??= $this->poll();
        if (! $this->delay->isOver($this->waitsUntil)) {
            // Waiting is a sign of life too.
            $this->services->metrics->alive();

            return null;
        }

        $record = $this->waiting;
        $this->waiting = null;

        return $record;
    }

    public function commit(KafkaRecord $record): void
    {
        $this->source->commit($record);
    }

    private function poll(): ?KafkaRecord
    {
        InvalidConfiguration::unless(
            $this->options->consumerGroup !== '',
            'Set consumer_group to consume from Kafka.'
        );

        try {
            $record = $this->source->poll($this->options->pollTimeoutMs);
            $this->waitsUntil = $this->endOf($record);
        } catch (BrokerUnavailable $exception) {
            // librdkafka connects again by itself, so an outage is an empty round.
            $this->services->logger->warning(
                'The consumer could not poll: {error}',
                ['error' => $exception->getMessage()]
            );
            $this->services->metrics->alive();

            return null;
        }

        $this->services->metrics->polled();

        return $record;
    }

    private function endOf(?KafkaRecord $record): int
    {
        return match ($record) {
            null => 0,
            default => $this->delay->endOf($record),
        };
    }
}
