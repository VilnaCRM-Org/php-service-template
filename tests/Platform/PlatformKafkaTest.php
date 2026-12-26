<?php

declare(strict_types=1);

namespace App\Tests\Platform;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Yaml\Yaml;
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

/** Kafka here has TLS, logins and what deploy/kafka/*.yaml declare. */
final class PlatformKafkaTest extends TestCase
{
    private const SECONDS = 30;

    /**
     * @dataProvider topics
     */
    public function testWritesAndReadsEachTopicOfTheService(string $topic): void
    {
        $key = uniqid('key-', true);
        $this->publisher()->publish(new OutgoingRecord($topic, $key, '{}'));

        $record = $this->poll(self::user() . uniqid('-', true), $topic, $key);

        $this->assertSame($key, $record?->key);
        $this->assertSame('{}', $record->payload);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function topics(): iterable
    {
        foreach (self::declared('topics') as $topic) {
            yield $topic['name'] => [$topic['name']];
        }
    }

    public function testTheHealthCheckNeedsNoMoreRights(): void
    {
        (new RdKafkaBrokerProbe(self::config(), $this->conf()))->check();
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
        $topic = self::declared('topics')[0]['name'];
        $this->expectException(BrokerUnavailable::class);

        $this->poll('other-group', $topic, 'no such key');
    }

    /**
     * @dataProvider strangers
     */
    public function testNobodyConnects(KafkaConfig $kafkaConfig): void
    {
        $this->expectException(BrokerUnavailable::class);

        (new RdKafkaBrokerProbe($kafkaConfig, $this->conf()))->check();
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

    private static function user(): string
    {
        return self::declared('access', 'users')[0]['name'];
    }

    /**
     * @return list<array{name: string}>
     */
    private static function declared(string $file, ?string $key = null): array
    {
        $path = dirname(__DIR__, 2) . sprintf('/deploy/kafka/%s.yaml', $file);

        return Yaml::parseFile($path)[$key ?? $file];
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
            new SaslCredentials('SCRAM-SHA-512', self::user(), $password),
            $caFile,
            requireEncryption: true
        );
    }

    private function conf(): RdKafkaConf
    {
        return new RdKafkaConf(new NullLogger());
    }

    private function publisher(): RdKafkaPublisher
    {
        return new RdKafkaPublisher(self::config(), $this->conf());
    }

    private function poll(
        string $group,
        string $topic,
        string $key
    ): ?KafkaRecord {
        $recordSource = (new RdKafkaSourceFactory(
            self::config(),
            $this->conf(),
            new NullLogger()
        ))->create($group, [$topic]);
        $deadline = time() + self::SECONDS;
        do {
            $record = $recordSource->poll(500);
        } while ($record?->key !== $key && time() < $deadline);

        return $record;
    }
}
