<?php

declare(strict_types=1);

namespace App\Tests\Platform;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;
use VilnaCRM\MessengerKafka\Exception\RecordRefused;
use VilnaCRM\MessengerKafka\Kafka\KafkaConfig;
use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;
use VilnaCRM\MessengerKafka\Kafka\OutgoingRecord;
use VilnaCRM\MessengerKafka\Kafka\RdKafkaBrokerProbe;
use VilnaCRM\MessengerKafka\Kafka\RdKafkaConf;
use VilnaCRM\MessengerKafka\Kafka\RdKafkaPublisher;
use VilnaCRM\MessengerKafka\Kafka\RdKafkaSourceFactory;
use VilnaCRM\MessengerKafka\Kafka\SaslCredentials;

/** Kafka here has TLS, logins and the rights of deploy/kafka/access.yaml. */
final class PlatformKafkaTest extends TestCase
{
    private const USER = 'php-service-template';
    private const SECONDS = 30;

    /**
     * @dataProvider topics
     */
    public function testWritesAndReadsEachTopicOfTheService(string $topic): void
    {
        $key = uniqid('key-', true);
        $this->publisher()->publish(new OutgoingRecord($topic, $key, '{}'));

        $record = $this->poll(self::USER . uniqid('-', true), $topic, $key);

        $this->assertSame($key, $record?->key);
        $this->assertSame('{}', $record->payload);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function topics(): iterable
    {
        yield 'events' => ['template.events.v1'];
        yield 'retry' => ['template.events.v1.retry'];
        yield 'dead letters' => ['template.events.v1.dlq'];
    }

    public function testTheHealthCheckNeedsNoMoreRights(): void
    {
        (new RdKafkaBrokerProbe(self::config(), self::conf()))->check();
        $this->addToAssertionCount(1);
    }

    public function testTheTopicOfAnotherServiceIsRefused(): void
    {
        $this->expectException(RecordRefused::class);

        $this->publisher()->publish(
            new OutgoingRecord('other.events.v1', 'key', '{}')
        );
    }

    public function testTheGroupOfAnotherServiceIsRefused(): void
    {
        $this->expectException(BrokerUnavailable::class);

        $this->poll('other-group', 'template.events.v1', 'no such key');
    }

    /**
     * @dataProvider strangers
     */
    public function testNobodyConnects(KafkaConfig $config): void
    {
        $this->expectException(BrokerUnavailable::class);

        (new RdKafkaBrokerProbe($config, self::conf()))->check();
    }

    /**
     * @return iterable<string, array{KafkaConfig}>
     */
    public static function strangers(): iterable
    {
        yield 'with a wrong password' => [self::config('wrong')];
        yield 'to an unknown authority' => [
            self::config(null, '/platform/stranger.crt'),
        ];
        yield 'without the authority' => [self::config(null, '')];
    }

    private static function config(
        ?string $password = null,
        string $caFile = '/platform/ca.crt'
    ): KafkaConfig {
        $password ??= trim((string) file_get_contents('/platform/password'));

        return new KafkaConfig(
            'platform-kafka:9093',
            'platform-tests',
            'sasl_ssl',
            new SaslCredentials('SCRAM-SHA-512', self::USER, $password),
            $caFile,
            requireEncryption: true
        );
    }

    private static function conf(): RdKafkaConf
    {
        return new RdKafkaConf(new NullLogger());
    }

    private function publisher(): RdKafkaPublisher
    {
        return new RdKafkaPublisher(self::config(), self::conf());
    }

    private function poll(
        string $group,
        string $topic,
        string $key
    ): ?KafkaRecord {
        $source = (new RdKafkaSourceFactory(
            self::config(),
            self::conf(),
            new NullLogger()
        ))->create($group, [$topic]);
        $deadline = time() + self::SECONDS;
        do {
            $record = $source->poll(500);
        } while ($record?->key !== $key && time() < $deadline);

        return $record;
    }
}
