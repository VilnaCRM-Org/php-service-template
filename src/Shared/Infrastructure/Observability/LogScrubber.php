<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability;

/**
 * Personal data and credentials never reach the log store: neither under a name
 * that says so, nor inside a text.
 */
final class LogScrubber
{
    private const REDACTED = '[redacted]';

    private const NAMES = <<<'REGEX'
        /pass(?:word|wd)|secret|token|authorization|username
        |cookie|e-?mail|phone|api[-_]?key|dsn/ix
        REGEX;

    private const TEXTS = [
        // The user and the password in a URL.
        '~(?<=://)[^\s/@]+@~' => '[redacted]@',
        // An address of a person.
        <<<'REGEX'
        ~[^\s@<>"'(),:;=/?&[\]]+(?:@|%40)
        [^\s@<>"'(),:;=/?&[\]]+~x
        REGEX => self::REDACTED,
        '~\?[^\s"\'<>]*=[^\s"\'<>]*~' => '?[redacted]',
        '~\beyJ[\w-]+\.[\w-]+\.[\w-]*~' => self::REDACTED,
        '~\b(Bearer|Basic)\s+[\w.+/=-]+~i' => '$1 [redacted]',
        // PostgreSQL quotes the values that broke a constraint.
        <<<'REGEX'
        ~(Key\ \([^=\n]{1,500}?\)=)\(.*?(?:\)
        (?=\ (?:already\ exists|is\ (?:not|still|duplicated)|conflicts))
        |\z)~isx
        REGEX => '$1([redacted])',
        '~(Failing row contains )\(.*\)~s' => '$1([redacted])',
        // A header holds more than one word.
        <<<'REGEX'
        ~((?:authorization|cookie)\]?\s*(?>=>|[=:](?!:))\s*+)
        (?!["'\\]|\[redacted\]|(?:Bearer|Basic)\b)[^\r\n]+~ix
        REGEX => '$1[redacted]',
        // Where a list or an object ends is not certain in a text, so all of the rest goes.
        <<<'REGEX'
        ~((?:pass(?:word|wd)|secret|token|authorization|cookie|api[-_]?key)
        [\w-]*\\*["']?\]?\s*(?>=>|[=:](?!:))\s*\\*)
        (?!["']?(?:\[redacted\]|(?:Bearer|Basic)\b))
        (?:(["'])(?:\\.|(?!\2)[^\\])*+
        |(?:[[{]|array\s*\().*
        |[^\s"'&][^\s&]*)~isx
        REGEX => '$1$2[redacted]',
    ];

    /**
     * @param array<array|bool|float|int|object|string|null> $values
     *
     * @return array<array|bool|float|int|object|string|null>
     */
    public static function scrub(array $values): array
    {
        array_walk($values, self::scrubMember(...));

        return $values;
    }

    private static function scrubMember(
        array|bool|float|int|object|string|null &$value,
        int|string $name
    ): void {
        $value = match (true) {
            preg_match(self::NAMES, (string) $name) === 1 => self::REDACTED,
            is_array($value) => self::scrub($value),
            is_string($value) => self::scrubText($value),
            default => $value,
        };
    }

    /** A text that cannot be read is not written either. */
    private static function scrubText(string $text): string
    {
        return preg_replace(
            array_keys(self::TEXTS),
            self::TEXTS,
            $text
        ) ?? self::REDACTED;
    }
}
