<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;
use VilnaCRM\MessengerKafka\Exception\RecordRefused;

/** Tells a record that the broker refuses from a broker that is away. */
final class DeliveryReport
{
    // The broker answered, and the answer is about this record or its topic.
    private const REFUSALS = [
        RD_KAFKA_RESP_ERR_MSG_SIZE_TOO_LARGE,
        RD_KAFKA_RESP_ERR_INVALID_MSG,
        RD_KAFKA_RESP_ERR_INVALID_MSG_SIZE,
        RD_KAFKA_RESP_ERR_INVALID_RECORD,
        RD_KAFKA_RESP_ERR_TOPIC_EXCEPTION,
        RD_KAFKA_RESP_ERR_TOPIC_AUTHORIZATION_FAILED,
        RD_KAFKA_RESP_ERR_UNKNOWN_TOPIC_OR_PART,
        RD_KAFKA_RESP_ERR__UNKNOWN_TOPIC,
        RD_KAFKA_RESP_ERR__UNKNOWN_PARTITION,
    ];

    /**
     * @throws BrokerUnavailable
     * @throws RecordRefused
     */
    public static function assertDelivered(int $error, string $topic): void
    {
        $message = sprintf(
            'Kafka did not take a record for "%s": %s',
            $topic,
            rd_kafka_err2str($error)
        );

        match (true) {
            $error === RD_KAFKA_RESP_ERR_NO_ERROR => null,
            in_array($error, self::REFUSALS, true) => throw new RecordRefused(
                $message,
                $error
            ),
            default => throw new BrokerUnavailable($message, $error),
        };
    }
}
