<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Unit\Kafka;

use PHPUnit\Framework\TestCase;
use VilnaCRM\MessengerKafka\Exception\InvalidConfiguration;
use VilnaCRM\MessengerKafka\Kafka\KafkaConfig;
use VilnaCRM\MessengerKafka\Kafka\SaslCredentials;

final class KafkaConfigTest extends TestCase
{
    public function testThePlatformConnection(): void
    {
        $config = new KafkaConfig(
            'kafka:9093',
            'core',
            'SASL_SSL',
            new SaslCredentials('SCRAM-SHA-512', 'core', 'hidden'),
            '/ca.crt',
            5000,
            true
        );
        $consumer = $config->consumer('group');

        self::assertSame('/ca.crt', $consumer['ssl.ca.location']);
        self::assertSame('SCRAM-SHA-512', $consumer['sasl.mechanism']);
        self::assertSame('false', $consumer['enable.auto.commit']);
        self::assertSame('earliest', $consumer['auto.offset.reset']);
        self::assertSame('all', $config->producer()['acks']);
        self::assertSame('true', $config->producer()['enable.idempotence']);
        self::assertStringNotContainsString('hidden', print_r($config, true));
        self::assertStringContainsString('SCRAM-SHA-512', print_r($config, true));
    }

    public function testTheSettingsOfTheClients(): void
    {
        $config = new KafkaConfig(
            'kafka:9093',
            'core',
            'sasl_ssl',
            new SaslCredentials(username: 'core', password: 'hidden')
        );
        $connection = [
            'bootstrap.servers' => 'kafka:9093',
            'client.id' => 'core',
            'security.protocol' => 'sasl_ssl',
            'sasl.mechanism' => 'SCRAM-SHA-512',
            'sasl.username' => 'core',
            'sasl.password' => 'hidden',
        ];

        self::assertSame($connection, $config->connection());
        self::assertSame($connection + [
            'acks' => 'all',
            'enable.idempotence' => 'true',
            'message.timeout.ms' => '5000',
            'topic.metadata.propagation.max.ms' => '2500',
            'partitioner' => 'murmur2_random',
        ], $config->producer());
        self::assertSame($connection + [
            'group.id' => 'g',
            'auto.offset.reset' => 'earliest',
            'enable.auto.commit' => 'false',
            'enable.auto.offset.store' => 'false',
            'isolation.level' => 'read_committed',
            'allow.auto.create.topics' => 'false',
        ], $config->consumer('g'));
    }

    public function testPlainTextNeedsNoCredentials(): void
    {
        self::assertSame([
            'bootstrap.servers' => 'kafka:9092',
            'client.id' => 'core',
            'security.protocol' => 'plaintext',
        ], (new KafkaConfig('kafka:9092', 'core'))->connection());
    }

    /**
     * @dataProvider wrong
     *
     * @param array<string, mixed> $settings
     */
    public function testRefuses(array $settings): void
    {
        $this->expectException(InvalidConfiguration::class);

        $settings += ['bootstrapServers' => 'kafka:9092', 'clientId' => 'core'];
        self::fail('It was made for ' . (new KafkaConfig(...$settings))->clientId);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function wrong(): iterable
    {
        yield 'no server' => [['bootstrapServers' => '']];
        yield 'plain text in production' => [['requireEncryption' => true]];
        yield 'SASL without TLS in production' => [[
            'securityProtocol' => 'sasl_plaintext',
            'sasl' => new SaslCredentials('PLAIN', 'a', 'b'),
            'requireEncryption' => true,
        ]];
        yield 'unknown protocol' => [['securityProtocol' => 'tls']];
        yield 'no password' => [[
            'securityProtocol' => 'sasl_ssl',
            'sasl' => new SaslCredentials('PLAIN', 'a'),
        ]];
        yield 'no user' => [[
            'securityProtocol' => 'sasl_ssl',
            'sasl' => new SaslCredentials('PLAIN', '', 'b'),
        ]];
        yield 'unknown mechanism' => [[
            'securityProtocol' => 'sasl_ssl',
            'sasl' => new SaslCredentials('GSSAPI', 'a', 'b'),
        ]];
        yield 'timeout' => [['deliveryTimeoutMs' => 0]];
    }
}
