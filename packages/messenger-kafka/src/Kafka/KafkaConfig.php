<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use VilnaCRM\MessengerKafka\Exception\InvalidConfiguration;

/** The connection settings, as librdkafka reads them. */
final readonly class KafkaConfig
{
    private SecurityProtocol $protocol;

    public function __construct(
        public string $bootstrapServers,
        public string $clientId,
        string $securityProtocol = 'plaintext',
        private SaslCredentials $sasl = new SaslCredentials(),
        private string $caFile = '',
        public int $deliveryTimeoutMs = 5000,
        bool $requireEncryption = false
    ) {
        InvalidConfiguration::unless(
            ! in_array('', [$bootstrapServers, $clientId], true),
            'KAFKA_BOOTSTRAP_SERVERS and KAFKA_CLIENT_ID must be set.'
        );
        InvalidConfiguration::unless(
            $deliveryTimeoutMs > 0,
            'KAFKA_DELIVERY_TIMEOUT_MS must be positive.'
        );
        $this->protocol = new SecurityProtocol(
            $securityProtocol,
            $requireEncryption
        );
        // Credentials that are not complete stop the service now, not with the first record.
        $this->connection();
    }

    /**
     * @return array<string, string>
     */
    public function producer(): array
    {
        return $this->connection() + [
            'acks' => 'all',
            'enable.idempotence' => 'true',
            'message.timeout.ms' => (string) $this->deliveryTimeoutMs,
            // A topic that does not exist must fail as such, before the delivery timeout: it blocks
            // only its own records, and a timeout means that the whole broker is away.
            'topic.metadata.propagation.max.ms' => (string) intdiv(
                $this->deliveryTimeoutMs,
                2
            ),
            // The partitioner of the Java and Rust clients: one key, one partition, in every service.
            'partitioner' => 'murmur2_random',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function consumer(string $group): array
    {
        return $this->connection() + [
            'group.id' => $group,
            'auto.offset.reset' => 'earliest',
            'enable.auto.commit' => 'false',
            'enable.auto.offset.store' => 'false',
            'isolation.level' => 'read_committed',
            'allow.auto.create.topics' => 'false',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function connection(): array
    {
        $settings = [
            'bootstrap.servers' => $this->bootstrapServers,
            'client.id' => $this->clientId,
            'security.protocol' => $this->protocol->name(),
            'ssl.ca.location' => $this->caFile,
        ] + match ($this->protocol->usesSasl()) {
            true => $this->sasl->settings(),
            false => [],
        };

        // Without a file of its own librdkafka trusts the authorities of the system.
        return array_diff($settings, ['']);
    }
}
