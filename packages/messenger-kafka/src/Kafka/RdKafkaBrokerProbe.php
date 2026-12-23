<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use RdKafka\Exception as RdKafkaException;
use RdKafka\Producer;
use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;

/** Asks for the metadata of the cluster. It creates nothing and needs no right on a topic. */
final class RdKafkaBrokerProbe implements BrokerProbeInterface
{
    private ?Producer $client = null;

    public function __construct(
        private readonly KafkaConfig $config,
        private readonly RdKafkaConf $conf,
        private readonly int $timeoutMs = 2000
    ) {
    }

    public function check(): void
    {
        $this->client ??= new Producer(
            $this->conf->create($this->config->connection())
        );

        try {
            // `false` and no topic: only the topics this client already knows, which are none.
            $this->client->getMetadata(false, null, $this->timeoutMs);
        } catch (RdKafkaException $exception) {
            throw BrokerUnavailable::because($exception);
        }
    }
}
