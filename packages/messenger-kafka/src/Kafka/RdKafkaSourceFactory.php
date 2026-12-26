<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use Psr\Log\LoggerInterface;

final readonly class RdKafkaSourceFactory implements
    RecordSourceFactoryInterface
{
    public function __construct(
        private KafkaConfig $config,
        private RdKafkaConf $conf,
        private LoggerInterface $logger
    ) {
    }

    /**
     * @param list<string> $topics
     */
    public function create(
        string $consumerGroup,
        array $topics
    ): RecordSourceInterface {
        return new RdKafkaSource(
            $this->conf,
            $this->config->consumer($consumerGroup),
            $topics,
            $this->logger
        );
    }
}
