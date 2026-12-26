<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use RdKafka\KafkaConsumer;

/**
 * An empty poll looks the same without messages and without a broker. So an idle
 * consumer asks for the metadata of the cluster now and then.
 */
final class IdleCheck
{
    private const EVERY_S = 15;
    private const TIMEOUT_MS = 2000;

    private int $nextAt = 0;

    /**
     * @throws \RdKafka\Exception when no broker answers
     */
    public function confirm(KafkaConsumer $consumer): void
    {
        $now = hrtime()[0];
        if ($now < $this->nextAt) {
            return;
        }

        $consumer->getMetadata(false, null, self::TIMEOUT_MS);
        $this->nextAt = $now + self::EVERY_S;
    }
}
