<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;

interface RecordSourceInterface
{
    /**
     * @throws BrokerUnavailable
     */
    public function poll(int $timeoutMs): ?KafkaRecord;

    /**
     * Marks the record, and all before it in its partition, as done.
     *
     * @throws BrokerUnavailable
     */
    public function commit(KafkaRecord $record): void;
}
