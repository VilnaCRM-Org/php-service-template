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
    }

    /**
     * @dataProvider wrong
     *
     * @param array<string, mixed> $settings
     */
    public function testRefuses(array $settings): void
    {
        $this->expectException(InvalidConfiguration::class);

        new KafkaConfig(...$settings + ['bootstrapServers' => 'kafka:9092', 'clientId' => 'core']);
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
        yield 'unknown mechanism' => [[
            'securityProtocol' => 'sasl_ssl',
            'sasl' => new SaslCredentials('GSSAPI', 'a', 'b'),
        ]];
        yield 'timeout' => [['deliveryTimeoutMs' => 0]];
    }
}
