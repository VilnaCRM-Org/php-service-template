<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Unit\DeadLetter;

use PHPUnit\Framework\TestCase;
use VilnaCRM\MessengerKafka\DeadLetter\MessageScrubber;

final class MessageScrubberTest extends TestCase
{
    /**
     * @dataProvider messages
     */
    public function testScrubs(string $message, string $expected): void
    {
        self::assertSame($expected, MessageScrubber::scrub($message));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function messages(): iterable
    {
        yield 'address' => ['mail to <jane@example.com> failed', 'mail to [redacted] failed'];
        yield 'pair' => ['Password=hunter2 api_key:x a=b', '[redacted] [redacted] a=b'];
        yield 'token' => ['got eyJhbGciOiJIUzI1NiJ9.eyJzdWIi', 'got [redacted]'];
        yield 'uuid stays' => [
            'user 0192f3a0-7c00-7000-8000-0000000000aa',
            'user 0192f3a0-7c00-7000-8000-0000000000aa',
        ];
        yield 'one line' => ["a\n\tb\x07", 'a b'];
        yield 'spaces around' => ["  a ", 'a'];
        yield 'letters of more bytes' => [str_repeat('ї ', 150), trim(str_repeat('ї ', 100)) . ' '];
        yield 'broken text' => ["a\xffb", 'a?b'];
        yield 'length' => [str_repeat('ab ', 100), substr(str_repeat('ab ', 100), 0, 200)];
    }
}
