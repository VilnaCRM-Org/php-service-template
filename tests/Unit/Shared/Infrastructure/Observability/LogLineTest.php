<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Observability;

use App\Shared\Infrastructure\Observability\LogContextProcessor;
use App\Shared\Infrastructure\Observability\ScrubbingJsonFormatter;
use App\Shared\Infrastructure\Observability\TraceContext;
use App\Tests\Unit\UnitTestCase;
use DateTimeImmutable;
use JsonSerializable;
use LogicException;
use Monolog\Level;
use Monolog\LogRecord;
use RuntimeException;

final class LogLineTest extends UnitTestCase
{
    public function testSaysWhereALineIsFrom(): void
    {
        $traceContext = new TraceContext();
        $logContextProcessor = new LogContextProcessor(
            $traceContext,
            'core',
            'test'
        );
        $line = $this->line($logContextProcessor($this->record('started', [])));

        $this->assertSame('started', $line['message']);
        $this->assertSame([
            'service' => 'core',
            'env' => 'test',
            'trace_id' => $traceContext->traceId(),
            'span_id' => $traceContext->spanId(),
        ], $line['extra']);
    }

    public function testScrubsMembersByTheirName(): void
    {
        $line = $this->line($this->record('m', [
            'userEmail' => 'x',
            'id' => 1,
            'request' => ['Authorization' => 'x', 'list' => ['b']],
            'DB_PASSWORD' => ['nested'],
            'body' => (object) ['phone' => '1', 'size' => 2],
        ]));

        $this->assertSame([
            'userEmail' => '[redacted]',
            'id' => 1,
            'request' => ['Authorization' => '[redacted]', 'list' => ['b']],
            'DB_PASSWORD' => '[redacted]',
            'body' => ['phone' => '[redacted]', 'size' => 2],
        ], $line['context']);
    }

    public function testScrubsTheMessagesOfAnExceptionAndOfThoseBeforeIt(): void
    {
        $runtimeException = new RuntimeException(
            'no route to jane@example.com'
        );
        $logicException = new LogicException(
            'password=hunter2',
            0,
            $runtimeException
        );
        $line = $this->line(
            $this->record('m', ['exception' => $logicException])
        );
        $logged = $line['context']['exception'];

        $this->assertSame('password=[redacted]', $logged['message']);
        $this->assertSame(
            'no route to [redacted]',
            $logged['previous']['message']
        );
        $this->assertNotEmpty($logged['trace']);
    }

    /**
     * @dataProvider texts
     * @dataProvider credentials
     * @dataProvider wholeValues
     * @dataProvider severalWords
     * @dataProvider dumps
     * @dataProvider brackets
     * @dataProvider harmless
     */
    public function testScrubsATextAndKeepsTheRest(
        string $text,
        string $clean
    ): void {
        $record = $this->record($text, ['reason' => $text]);
        $line = $this->line($record);

        $this->assertSame($clean, $line['message']);
        $this->assertSame($clean, $line['context']['reason']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function texts(): iterable
    {
        yield 'a page that does not exist' => [
            'No route for "GET http://a/b" (from "https://c/d?code=1&x=2")',
            'No route for "GET http://a/b" (from "https://c/d?[redacted]")',
        ];
        yield 'a unique violation' => [
            'DETAIL:  Key (phone, name)=(+3801, Jane (J)) already exists.',
            'DETAIL:  Key (phone, name)=([redacted]) already exists.',
        ];
        yield 'a row' => [
            'DETAIL:  Failing row contains (1, Jane, null).',
            'DETAIL:  Failing row contains ([redacted]).',
        ];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function credentials(): iterable
    {
        yield 'the address of a database' => [
            'cannot open postgresql://app:pw@db:5432/app',
            'cannot open postgresql://[redacted]@db:5432/app',
        ];
        yield 'an address in a path' => ['/a/j%40b.com/c', '/a/[redacted]/c'];
        yield 'a header' => [
            'Authorization: Bearer abc.def refused',
            'Authorization: Bearer [redacted] refused',
        ];
        yield 'a signed token' => ['got eyJh.eyJz.c2ln', 'got [redacted]'];
        yield 'JSON' => [
            '{"api_key": "abc", "id": 1}',
            '{"api_key": "[redacted]", "id": 1}',
        ];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function wholeValues(): iterable
    {
        yield 'a value with signs, quoted' => [
            '{"password":"ab,cd;e\\"f gh","size":2}',
            '{"password":"[redacted]","size":2}',
        ];
        yield 'a value with signs, not quoted' => [
            'password=ab,cd;ef&size=2',
            'password=[redacted]&size=2',
        ];
        yield 'brackets in a value that broke a constraint' => [
            'Key (name, city)=(Doe (Jane) Smith, Kyiv) already exists.',
            'Key (name, city)=([redacted]) already exists.',
        ];
        yield 'a constraint without its end' => [
            "Key (name)=(Doe (Jane) Smi\nnext",
            'Key (name)=([redacted])',
        ];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function severalWords(): iterable
    {
        yield 'two cookies' => [
            "Cookie: a=b; PHPSESSID=deadbeef\nHost: x",
            "Cookie: [redacted]\nHost: x",
        ];
        yield 'another scheme' => [
            'Authorization: Token abc',
            'Authorization: [redacted]',
        ];
        yield 'a constraint with two lines' => [
            "Key (name)=(Jane\nDoe) is duplicated.",
            'Key (name)=([redacted]) is duplicated.',
        ];
        yield 'a constraint with two keys' => [
            'Key (a)=(Jane) conflicts with existing key (a)=(Joan).',
            'Key (a)=([redacted]) conflicts with existing key (a)=([redacted])',
        ];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function dumps(): iterable
    {
        yield 'an array of PHP' => [
            "'password' => 'correct horse', 'size' => 2",
            "'password' => '[redacted]', 'size' => 2",
        ];
        yield 'print_r' => [
            "[password] => hunter2\n[size] => 2",
            "[password] => [redacted]\n[size] => 2",
        ];
        yield 'print_r of a header' => [
            "[Authorization] => Token abc\n[size] => 2",
            "[Authorization] => [redacted]\n[size] => 2",
        ];
        yield 'a list' => [
            '{"password":["a b","c d"],"size":2}',
            '{"password":[redacted]',
        ];
    }

    /**
     * @return iterable<array{string, string}>
     */
    public function brackets(): iterable
    {
        foreach ([
            'password=' => '[abc]hunter2 size=2',
            'Invalid tokens: ' => '[abc, hunter2].',
            'No "password=' => '[my hunter2]" here',
            '[password] => ' => "Array\n(\n [0] => hunter2\n)",
            "'password' => " => "array (\n 0 => 'hunter2',\n)",
            '{"token":' => '[["a"], ["hunter2"]]}',
            '{"password":' => '["a]b hunter2","ab[c", "hunter2"]}',
            '{"secret":' => '{"a": "b hunter2"}, "size": 2}',
        ] as $before => $value) {
            yield [$before . $value, $before . '[redacted]'];
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function harmless(): iterable
    {
        yield 'code' => [
            'App\Token::of() at TokenStore.php:12, is it?',
            'App\Token::of() at TokenStore.php:12, is it?',
        ];
    }

    public function testAValueThatIsNoJsonDoesNotBreakTheRequest(): void
    {
        $value = $this->createMock(JsonSerializable::class);
        $value->method('jsonSerialize')->willReturn(NAN);
        $line = $this->line($this->record('m', ['value' => $value]));

        $this->assertSame('m', $line['message']);
    }

    public function testDropsATextThatIsNoText(): void
    {
        $line = $this->line($this->record('m', ['a' => str_repeat("\xff", 3)]));

        $this->assertArrayHasKey('a', $line['context']);
    }

    /**
     * @param array<string, array|int|object|string> $context
     */
    private function record(string $message, array $context): LogRecord
    {
        $now = new DateTimeImmutable();

        return new LogRecord($now, 'app', Level::Info, $message, $context);
    }

    /**
     * @return array<string, array|int|string>
     */
    private function line(LogRecord $logRecord): array
    {
        $scrubbingJsonFormatter = new ScrubbingJsonFormatter(
            ignoreEmptyContextAndExtra: true,
            includeStacktraces: true
        );
        $line = $scrubbingJsonFormatter->format($logRecord);
        $this->assertStringEndsWith("}\n", $line);

        return json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    }
}
