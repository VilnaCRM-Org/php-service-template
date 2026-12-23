<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

final class RdKafkaPublisher implements RecordPublisherInterface
{
    // The report comes after the delivery timeout at the latest; this is for the callback itself.
    private const GRACE_MS = 1000;

    private ?ProducerSession $session = null;

    public function __construct(
        private readonly KafkaConfig $config,
        private readonly RdKafkaConf $conf
    ) {
    }

    public function publish(OutgoingRecord $record): void
    {
        $session = $this->session ??= new ProducerSession(
            $this->conf->create($this->config->producer())
        );
        $error = $session->send(
            $record,
            $this->config->deliveryTimeoutMs + self::GRACE_MS
        );
        if (! DeliveryReport::isAnswer($error)) {
            $session->abandon();
            $this->session = null;
        }

        DeliveryReport::assertDelivered($error, $record->topic);
    }
}
