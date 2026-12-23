<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use RdKafka\Conf;
use RdKafka\Exception as RdKafkaException;
use RdKafka\Message;
use RdKafka\Producer;

/** One producer, which sends one record at a time and waits for its report. */
final class ProducerSession
{
    // No report has this value: a record that timed out has RD_KAFKA_RESP_ERR__MSG_TIMED_OUT.
    private const PENDING = RD_KAFKA_RESP_ERR__TIMED_OUT;

    private readonly Producer $producer;
    private int $outcome = self::PENDING;

    public function __construct(Conf $conf)
    {
        $conf->setDrMsgCb(
            function (Producer $producer, Message $message): void {
                $this->outcome = $message->err;
            }
        );
        $this->producer = new Producer($conf);
    }

    /** Returns the error code of the delivery. */
    public function send(OutgoingRecord $record, int $patienceMs): int
    {
        $this->outcome = self::PENDING;

        try {
            $this->producer->newTopic($record->topic)->producev(
                RD_KAFKA_PARTITION_UA,
                0,
                $record->payload,
                $record->key,
                $record->headers
            );
        } catch (RdKafkaException $exception) {
            return $exception->getCode();
        }

        $this->producer->flush($patienceMs);

        return $this->outcome;
    }

    /** The report of the last record can still come, and would be taken for the next one. */
    public function isWaiting(): bool
    {
        return $this->outcome === self::PENDING;
    }

    public function abandon(): void
    {
        $this->producer->purge(
            RD_KAFKA_PURGE_F_QUEUE | RD_KAFKA_PURGE_F_INFLIGHT
        );
    }
}
