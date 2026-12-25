<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Uid\Uuid;
use VilnaCRM\MessengerKafka\Envelope\EventEnvelope;
use VilnaCRM\MessengerKafka\Event\OutboundEvent;
use VilnaCRM\MessengerKafka\Kafka\KafkaConfig;
use VilnaCRM\MessengerKafka\Kafka\RdKafkaConf;
use VilnaCRM\MessengerKafka\Tests\Double\FixedClock;

/** Uses a real PostgreSQL, through PgBouncer in transaction mode, and a real Kafka. */
abstract class IntegrationTestCase extends TestCase
{
    private const DATABASE = 'messenger_kafka_test';

    protected Connection $connection;

    public static function setUpBeforeClass(): void
    {
        $server = self::connect('PACKAGE_TEST_DB_HOST', 'postgres');
        $server->executeStatement('DROP DATABASE IF EXISTS ' . self::DATABASE . ' WITH (FORCE)');
        $server->executeStatement('CREATE DATABASE ' . self::DATABASE);
        $server->close();

        $database = self::connect('PACKAGE_TEST_DB_HOST', self::DATABASE);
        $tables = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/tables.sql');
        foreach (array_filter(array_map(trim(...), explode(';', $tables))) as $statement) {
            $database->executeStatement($statement);
        }

        $database->close();
    }

    protected function setUp(): void
    {
        $this->connection = self::pooled();
        $this->connection->executeStatement(
            'TRUNCATE outbox_messages, processed_messages, kafka_dead_letters'
        );
    }

    protected function tearDown(): void
    {
        $this->connection->close();
    }

    protected static function pooled(): Connection
    {
        return self::connect('PACKAGE_TEST_POOLER_HOST', self::DATABASE);
    }

    protected static function kafka(int $deliveryTimeoutMs = 5000, ?string $servers = null): KafkaConfig
    {
        return new KafkaConfig(
            $servers ?? (string) getenv('KAFKA_BOOTSTRAP_SERVERS'),
            'package-tests',
            deliveryTimeoutMs: $deliveryTimeoutMs
        );
    }

    protected static function conf(): RdKafkaConf
    {
        return new RdKafkaConf(new NullLogger());
    }

    protected static function clockThatRuns(): ClockInterface
    {
        return new class() implements ClockInterface {
            public function now(): \DateTimeImmutable
            {
                return new \DateTimeImmutable();
            }
        };
    }

    protected static function clock(): FixedClock
    {
        return new FixedClock((int) (microtime(true) * 1000));
    }

    protected static function event(
        string $key,
        string $type = 'thing.changed',
        string $topic = 'messenger-kafka.events.v1'
    ): OutboundEvent {
        return new OutboundEvent($topic, $key, new EventEnvelope(
            Uuid::v7()->toRfc4122(),
            $type,
            new \DateTimeImmutable(),
            ['key' => $key]
        ));
    }

    private static function connect(string $host, string $database): Connection
    {
        return DriverManager::getConnection([
            'driver' => 'pdo_pgsql',
            'host' => (string) getenv($host),
            'port' => 5432,
            'user' => (string) getenv('DB_USER'),
            'password' => (string) getenv('DB_PASSWORD'),
            'dbname' => $database,
            'driverOptions' => [\PDO::PGSQL_ATTR_DISABLE_PREPARES => true],
        ]);
    }
}
