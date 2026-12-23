<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use RdKafka\Conf;
use RdKafka\Exception as RdKafkaException;
use RdKafka\Producer;

/** One producer, which sends one record at a time and waits for its report. */
final class ProducerSession
{
    private readonly Producer $producer;
    private readonly DeliveryOutcome $outcome;

    public function __construct(Conf $conf)
    {
        $this->outcome = new DeliveryOutcome();
        $conf->setDrMsgCb($this->outcome);
        $this->producer = new Producer($conf);
    }

    /** Returns the error code of the delivery. */
    public function send(OutgoingRecord $record, int $patienceMs): int
    {
        $this->outcome->reset();

        try {
            $this->producer->newTopic($record->topic)->producev(
                RD_KAFKA_PARTITION_UA,
                0,
                $record->payload,
                $record->key,
                $record->headers
            );
        } catch (RdKafkaException $exception) {
            // Nothing was queued, so no report can come and the producer stays.
            return $this->outcome->settle($exception->getCode());
        }

        $this->producer->flush($patienceMs);

        return $this->outcome->code();
    }

    /** The report of the last record can still come, and would be taken for the next one. */
    public function isWaiting(): bool
    {
        return $this->outcome->isPending();
    }

    public function abandon(): void
    {
        $this->producer->purge(
            RD_KAFKA_PURGE_F_QUEUE | RD_KAFKA_PURGE_F_INFLIGHT
        );
    }
}
