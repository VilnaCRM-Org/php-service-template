<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Unit\Transport;

use PHPUnit\Framework\TestCase;
use VilnaCRM\MessengerKafka\Exception\InvalidConfiguration;
use VilnaCRM\MessengerKafka\Transport\KafkaTransportOptions;
use VilnaCRM\MessengerKafka\Transport\KafkaTransportOptionsFactory;

final class KafkaTransportOptionsTest extends TestCase
{
    public function testDerivesTheOtherTopics(): void
    {
        $options = KafkaTransportOptionsFactory::create(['topic' => 'core.events.v1']);

        self::assertSame('core.events.v1.retry', $options->retryTopic);
        self::assertSame('core.events.v1.dlq', $options->deadLetterTopic);
        self::assertFalse($options->parksInDatabase());
    }

    public function testTheDefaultsAndTheTextOfADsn(): void
    {
        self::assertEquals(
            new KafkaTransportOptions('a.b.v1', '', 'a.b.v1.retry', 'a.b.v1.dlq', 3, 60000, 500, []),
            KafkaTransportOptionsFactory::create(['topic' => 'a.b.v1'])
        );
        self::assertEquals(
            new KafkaTransportOptions('a.b.v1', 'g', 'a.b.v1.retry', 'a.b.v1.dlq', 1, 240000, 1, ['a.c.v1']),
            KafkaTransportOptionsFactory::create([
                'topic' => 'a.b.v1',
                'consumer_group' => 'g',
                'max_attempts' => '1',
                'retry_delay_ms' => '240000',
                'poll_timeout_ms' => '1',
                'best_effort_topics' => ['x' => 'a.c.v1'],
            ])
        );
        self::assertSame(
            0,
            KafkaTransportOptionsFactory::create(['topic' => 'a.b.v1', 'retry_delay_ms' => 0])->retryDelayMs
        );
    }

    public function testNamesWhatIsWrong(): void
    {
        $messages = [
            'Unknown option(s) of the Kafka transport: partitions, replicas.' => ['partitions' => 3, 'replicas' => 1],
            'retry_delay_ms must be from 0 to 240000.' => ['retry_delay_ms' => 240001],
        ];
        foreach ($messages as $message => $options) {
            try {
                KafkaTransportOptionsFactory::create($options + ['topic' => 'a.b.v1']);
                self::fail('The options must be refused.');
            } catch (InvalidConfiguration $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
    }

    public function testAForeignTopicNeedsAnOwnRetryTopicAndTheDatabase(): void
    {
        $options = KafkaTransportOptionsFactory::create([
            'topic_prefix' => 'core',
            'topic' => 'user.events.v1',
            'consumer_group' => 'core-service',
            'retry_topic' => 'core.user-events.v1.retry',
            'dead_letter' => 'database',
        ]);

        self::assertSame('core.user-events.v1.retry', $options->retryTopic);
        self::assertTrue($options->parksInDatabase());
    }

    /**
     * @dataProvider wrong
     *
     * @param array<string, mixed> $options
     */
    public function testRefuses(array $options): void
    {
        $this->expectException(InvalidConfiguration::class);

        KafkaTransportOptionsFactory::create($options + ['topic' => 'core.events.v1']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function wrong(): iterable
    {
        yield 'auto_setup' => [['auto_setup' => true]];
        yield 'auto_setup from the DSN' => [['auto_setup' => '1']];
        yield 'no version' => [['topic' => 'core.events']];
        yield 'unknown option' => [['partitions' => 3]];
        yield 'no attempt' => [['max_attempts' => 0]];
        yield 'no time to poll' => [['poll_timeout_ms' => 0]];
        yield 'delay before now' => [['retry_delay_ms' => -1]];
        yield 'wrong best effort topic' => [['best_effort_topics' => ['clicks']]];
        yield 'long delay' => [['retry_delay_ms' => 300000]];
        yield 'dead_letter' => [['dead_letter' => 'nowhere']];
        yield 'foreign retry topic' => [['topic_prefix' => 'crm', 'consumer_group' => 'g', 'dead_letter' => 'database']];
        yield 'foreign dead letter topic' => [[
            'topic_prefix' => 'crm',
            'consumer_group' => 'g',
            'retry_topic' => 'crm.core-events.v1.retry',
        ]];
    }
}
