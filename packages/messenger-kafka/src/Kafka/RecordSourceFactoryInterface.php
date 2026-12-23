<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

interface RecordSourceFactoryInterface
{
    /**
     * @param list<string> $topics
     */
    public function create(
        string $consumerGroup,
        array $topics
    ): RecordSourceInterface;
}
