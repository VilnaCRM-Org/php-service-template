<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;
use VilnaCRM\MessengerKafka\Exception\RecordRefused;

interface RecordPublisherInterface
{
    /**
     * Returns once every in-sync replica has the record.
     *
     * @throws BrokerUnavailable when nobody confirmed it within the delivery timeout
     * @throws RecordRefused when the broker will never take this record
     */
    public function publish(OutgoingRecord $record): void;
}
