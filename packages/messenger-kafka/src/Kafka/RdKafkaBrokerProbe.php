<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use RdKafka\Exception as RdKafkaException;
use RdKafka\Producer;
use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;

/** Asks for the metadata of the cluster. It creates nothing and needs no right on a topic. */
final class RdKafkaBrokerProbe implements BrokerProbeInterface
{
    // The first answer comes only after the client connected again, and the default pause before that
    // is most of the time that a check takes.
    private const SETTINGS = ['reconnect.backoff.ms' => '10'];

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
            $this->conf->create(self::SETTINGS + $this->config->connection())
        );

        try {
            // `false` and no topic: only the topics this client already knows, which are none.
            $this->client->getMetadata(false, null, $this->timeoutMs);
        } catch (RdKafkaException $exception) {
            throw BrokerUnavailable::because($exception);
        }
    }
}
