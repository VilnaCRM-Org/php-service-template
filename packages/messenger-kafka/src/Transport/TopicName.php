<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Transport;

use VilnaCRM\MessengerKafka\Exception\InvalidConfiguration;

/** `<producer-context>.<stream>.v<major>`, and `notifications`, which is older than the rule. */
final class TopicName
{
    private const PATTERN = <<<'REGEX'
        /\A(?:notifications
        |[a-z0-9][a-z0-9-]*(?:\.[a-z0-9][a-z0-9-]*)+\.v[1-9]\d*)\z/x
        REGEX;

    public static function assert(string $topic, string $option): string
    {
        InvalidConfiguration::unless(
            preg_match(self::PATTERN, $topic) === 1,
            sprintf(
                '%s "%s" is not <producer-context>.<stream>.v<major>.',
                $option,
                $topic
            )
        );

        return $topic;
    }

    /** A service may write only topics of its own. An empty prefix allows every topic. */
    public static function assertOwn(string $topic, string $prefix): void
    {
        InvalidConfiguration::unless(
            in_array($prefix, ['', strstr($topic, '.', true)], true),
            sprintf('"%s" is not a topic of "%s".', $topic, $prefix)
        );
    }
}
