<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Transport;

use VilnaCRM\MessengerKafka\Exception\InvalidConfiguration;

final class KafkaTransportOptionsFactory
{
    private const DEFAULTS = [
        'topic' => '',
        'consumer_group' => '',
        'retry_topic' => '',
        'dead_letter' => 'topic',
        'max_attempts' => 3,
        'retry_delay_ms' => 60000,
        'poll_timeout_ms' => 500,
        'topic_prefix' => '',
        'best_effort_topics' => [],
        'auto_setup' => false,
        // Symfony adds the name of the transport itself.
        'transport_name' => '',
    ];
    // librdkafka gives the partitions away when nobody polls for 5 minutes.
    private const LONGEST_DELAY_MS = 240000;

    /**
     * @param array<string, array|bool|float|int|string|null> $options
     */
    public static function create(array $options): KafkaTransportOptions
    {
        $values = array_replace(self::DEFAULTS, $options);
        self::assertNames($options);
        self::assertValues($values);
        $topic = TopicName::assert((string) $values['topic'], 'topic');
        $created = new KafkaTransportOptions(
            $topic,
            (string) $values['consumer_group'],
            self::retryTopic((string) $values['retry_topic'], $topic),
            match ($values['dead_letter']) {
                'topic' => $topic . '.dlq',
                default => '',
            },
            (int) $values['max_attempts'],
            (int) $values['retry_delay_ms'],
            (int) $values['poll_timeout_ms'],
            self::bestEffortTopics((array) $values['best_effort_topics'])
        );
        self::assertOwnTopics($created, (string) $values['topic_prefix']);

        return $created;
    }

    /**
     * @param array<string, array|bool|float|int|string|null> $options
     */
    private static function assertNames(array $options): void
    {
        $unknown = array_diff_key($options, self::DEFAULTS);
        InvalidConfiguration::unless(
            $unknown === [],
            sprintf(
                'Unknown option(s) of the Kafka transport: %s.',
                implode(', ', array_keys($unknown))
            )
        );
    }

    /**
     * @param array<string, array|bool|float|int|string|null> $values
     */
    private static function assertValues(array $values): void
    {
        InvalidConfiguration::unless(
            ! filter_var($values['auto_setup'], FILTER_VALIDATE_BOOL),
            'auto_setup is refused: declare topics in deploy/kafka/topics.yaml.'
        );
        InvalidConfiguration::unless(
            in_array($values['dead_letter'], ['topic', 'database'], true),
            'dead_letter must be "topic" or "database".'
        );
        InvalidConfiguration::unless(
            min((int) $values['max_attempts'], (int) $values['poll_timeout_ms'])
                > 0,
            'max_attempts and poll_timeout_ms must be positive.'
        );
        $delay = (int) $values['retry_delay_ms'];
        InvalidConfiguration::unless(
            max(0, min($delay, self::LONGEST_DELAY_MS)) === $delay,
            'retry_delay_ms must be from 0 to ' . self::LONGEST_DELAY_MS . '.'
        );
    }

    private static function retryTopic(
        string $retryTopic,
        string $topic
    ): string {
        return match ($retryTopic) {
            '' => $topic . '.retry',
            default => $retryTopic,
        };
    }

    /**
     * @param array<array-key, string> $topics
     *
     * @return list<string>
     */
    private static function bestEffortTopics(array $topics): array
    {
        return array_map(
            static fn (string $topic): string => TopicName::assert(
                $topic,
                'best_effort_topics'
            ),
            array_values($topics)
        );
    }

    /**
     * A consumer of a foreign topic names a retry topic of its own and keeps its
     * dead letters in its own database.
     */
    private static function assertOwnTopics(
        KafkaTransportOptions $options,
        string $prefix
    ): void {
        // Without a group nothing is consumed; dead letters in the database have no topic.
        $topics = match ($options->consumerGroup) {
            '' => [],
            default => array_filter(
                [$options->retryTopic, $options->deadLetterTopic]
            ),
        };
        array_map(
            static fn (string $topic) => TopicName::assertOwn($topic, $prefix),
            $topics
        );
    }
}
