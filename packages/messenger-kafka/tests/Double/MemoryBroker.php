<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Double;

use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;
use VilnaCRM\MessengerKafka\Kafka\OutgoingRecord;
use VilnaCRM\MessengerKafka\Kafka\RecordPublisherInterface;
use VilnaCRM\MessengerKafka\Kafka\RecordSourceFactoryInterface;
use VilnaCRM\MessengerKafka\Kafka\RecordSourceInterface;

/** A publisher and a source that remember what happened to them, in order. */
final class MemoryBroker implements
    RecordPublisherInterface,
    RecordSourceInterface,
    RecordSourceFactoryInterface
{
    /** @var list<KafkaRecord|\Throwable> */
    public array $incoming = [];
    /** @var list<OutgoingRecord> */
    public array $published = [];
    /** @var list<KafkaRecord> */
    public array $committed = [];
    /** @var list<\Throwable|null> one per publish; null takes the record */
    public array $failures = [];
    /** @var list<string> */
    public array $topics = [];
    /** @var list<string> */
    public array $log = [];

    public function publish(OutgoingRecord $record): void
    {
        $failure = array_shift($this->failures);
        if ($failure !== null) {
            throw $failure;
        }

        $this->published[] = $record;
        $this->log[] = 'publish';
    }

    public function poll(int $timeoutMs): ?KafkaRecord
    {
        $next = array_shift($this->incoming);
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next;
    }

    public function commit(KafkaRecord $record): void
    {
        $this->committed[] = $record;
        $this->log[] = 'commit';
    }

    public function create(string $consumerGroup, array $topics): RecordSourceInterface
    {
        $this->topics = $topics;

        return $this;
    }
}
