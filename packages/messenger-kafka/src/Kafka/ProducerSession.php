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

    /** Returns the error code of the delivery, RD_KAFKA_RESP_ERR__TIMED_OUT while there is no report. */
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
            // Nothing was queued, so no report comes.
            return $exception->getCode();
        }

        $this->producer->flush($patienceMs);

        return $this->outcome->code();
    }

    /** Forgets what is not sent yet. */
    public function abandon(): void
    {
        $this->producer->purge(
            RD_KAFKA_PURGE_F_QUEUE | RD_KAFKA_PURGE_F_INFLIGHT
        );
    }
}
