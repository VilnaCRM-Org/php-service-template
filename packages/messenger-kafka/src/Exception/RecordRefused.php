<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Exception;

use Symfony\Component\Messenger\Exception\TransportException;

/** The broker answered and refused this record, for example because it is too large. */
final class RecordRefused extends TransportException
{
    private const OF_THE_TOPIC = [
        RD_KAFKA_RESP_ERR_TOPIC_EXCEPTION,
        RD_KAFKA_RESP_ERR_TOPIC_AUTHORIZATION_FAILED,
        RD_KAFKA_RESP_ERR_UNKNOWN_TOPIC_OR_PART,
        RD_KAFKA_RESP_ERR__UNKNOWN_TOPIC,
    ];

    /** True when every other record of the topic would be refused too. */
    public function concernsTopic(): bool
    {
        return in_array($this->getCode(), self::OF_THE_TOPIC, true);
    }
}
