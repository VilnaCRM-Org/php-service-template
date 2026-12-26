<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\DeadLetter;

/** Keeps addresses and credentials out of a stored error message, by the rule of the Rust services. */
final class MessageScrubber
{
    private const LIMIT = 200;
    private const REDACTED = '[redacted]';
    // An address, or a pair like `password=x` with the name of a secret.
    private const SECRET = <<<'REGEX'
        /@|(?=.*[=:]).*
        (?:password|passwd|secret|token|key|authorization)/ix
        REGEX;
    // Long enough for a key; a UUID is as long, and says which event it was.
    private const TOKEN = <<<'REGEX'
        ~\A(?![0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z)
        [A-Za-z0-9\-_.+/=]{24,}\z~xi
        REGEX;

    public static function scrub(string $message): string
    {
        $words = preg_split('/\s+/u', trim(mb_scrub($message)));
        $clean = implode(' ', array_map(self::word(...), (array) $words));
        $line = (string) preg_replace('/\p{Cc}/u', '', $clean);

        return mb_substr($line, 0, self::LIMIT);
    }

    private static function word(string $word): string
    {
        $matches = array_filter(
            [self::SECRET, self::TOKEN],
            static fn (string $rule): bool => preg_match($rule, $word) === 1
        );

        return match ($matches) {
            [] => $word,
            default => self::REDACTED,
        };
    }
}
