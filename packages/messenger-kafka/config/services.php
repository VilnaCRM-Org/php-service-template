<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use VilnaCRM\MessengerKafka\Command\OutboxRelayCommand;
use VilnaCRM\MessengerKafka\Command\PurgeCommand;
use VilnaCRM\MessengerKafka\DeadLetter\DatabaseDeadLetterStore;
use VilnaCRM\MessengerKafka\DeadLetter\DeadLetterStoreInterface;
use VilnaCRM\MessengerKafka\Envelope\EnvelopeCodec;
use VilnaCRM\MessengerKafka\Envelope\EnvelopeRules;
use VilnaCRM\MessengerKafka\Event\InboundEventDispatcher;
use VilnaCRM\MessengerKafka\Idempotency\IdempotencyMiddleware;
use VilnaCRM\MessengerKafka\Idempotency\ProcessedMessages;
use VilnaCRM\MessengerKafka\Kafka\BrokerProbeInterface;
use VilnaCRM\MessengerKafka\Kafka\KafkaConfig;
use VilnaCRM\MessengerKafka\Kafka\RdKafkaBrokerProbe;
use VilnaCRM\MessengerKafka\Kafka\RdKafkaConf;
use VilnaCRM\MessengerKafka\Kafka\RdKafkaPublisher;
use VilnaCRM\MessengerKafka\Kafka\RdKafkaSourceFactory;
use VilnaCRM\MessengerKafka\Kafka\RecordPublisherInterface;
use VilnaCRM\MessengerKafka\Kafka\RecordSourceFactoryInterface;
use VilnaCRM\MessengerKafka\Kafka\SaslCredentials;
use VilnaCRM\MessengerKafka\Observability\MetricsInterface;
use VilnaCRM\MessengerKafka\Observability\SnapshotMetrics;
use VilnaCRM\MessengerKafka\Outbox\BatchPublisher;
use VilnaCRM\MessengerKafka\Outbox\OutboxRelay;
use VilnaCRM\MessengerKafka\Outbox\OutboxStore;
use VilnaCRM\MessengerKafka\Outbox\OutboxWriter;
use VilnaCRM\MessengerKafka\Outbox\PausedTopics;
use VilnaCRM\MessengerKafka\Outbox\RelayRound;
use VilnaCRM\MessengerKafka\Transport\KafkaServices;
use VilnaCRM\MessengerKafka\Transport\KafkaTransportFactory;

return static function (ContainerConfigurator $container): void {
    $setting = static fn (string $name): string => sprintf('%%vilnacrm_messenger_kafka.%s%%', $name);
    $services = $container->services()->defaults()->autowire();

    $services->set(SaslCredentials::class)->args([
        $setting('client.sasl_mechanism'),
        $setting('client.sasl_username'),
        $setting('client.sasl_password'),
    ]);
    $services->set(KafkaConfig::class)->args([
        $setting('client.bootstrap_servers'),
        $setting('client.client_id'),
        $setting('client.security_protocol'),
        service(SaslCredentials::class),
        $setting('client.ca_file'),
        $setting('client.delivery_timeout_ms'),
        $setting('client.require_encryption'),
    ]);
    $services->set(RdKafkaConf::class);
    $services->set(RecordPublisherInterface::class, RdKafkaPublisher::class);
    $services->set(RecordSourceFactoryInterface::class, RdKafkaSourceFactory::class);
    $services->set(BrokerProbeInterface::class, RdKafkaBrokerProbe::class)->public();
    $services->set(EnvelopeRules::class);
    $services->set(EnvelopeCodec::class);
    $services->set(MetricsInterface::class, SnapshotMetrics::class)
        ->arg('$prefix', $setting('metrics.prefix'))
        ->arg('$snapshotFile', $setting('metrics.snapshot_file'))
        ->arg('$heartbeatFile', $setting('metrics.heartbeat_file'));

    $services->set(OutboxWriter::class);
    $services->set(OutboxStore::class);
    $services->set(PausedTopics::class);
    $services->set(BatchPublisher::class);
    $services->set(RelayRound::class);
    $services->set(OutboxRelay::class)
        ->arg('$leaseMs', $setting('outbox.lease_ms'))
        ->arg('$deliveryTimeoutMs', $setting('client.delivery_timeout_ms'));
    $services->set(ProcessedMessages::class);
    $services->set(IdempotencyMiddleware::class);
    $services->set(DeadLetterStoreInterface::class, DatabaseDeadLetterStore::class);
    $services->set(InboundEventDispatcher::class)
        ->args([tagged_iterator('vilnacrm_messenger_kafka.inbound_handler')])
        ->tag('messenger.message_handler');

    $services->set(KafkaServices::class);
    $services->set(KafkaTransportFactory::class)->tag('messenger.transport_factory');
    $services->set(OutboxRelayCommand::class)
        ->arg('$batch', $setting('outbox.batch_size'))
        ->arg('$pollIntervalMs', $setting('outbox.poll_interval_ms'))
        ->tag('console.command');
    $services->set(PurgeCommand::class)->tag('console.command');
};
