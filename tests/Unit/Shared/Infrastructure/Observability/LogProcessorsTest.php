<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Observability;

use App\Shared\Infrastructure\Observability\ScrubbingProcessor;
use App\Shared\Infrastructure\Observability\TraceContext;
use App\Shared\Infrastructure\Observability\TraceIdProcessor;
use App\Tests\Unit\UnitTestCase;
use Monolog\Level;
use Monolog\LogRecord;

final class LogProcessorsTest extends UnitTestCase
{
    public function testAddsTheTraceId(): void
    {
        $trace = new TraceContext();
        $record = (new TraceIdProcessor($trace))($this->record([]));

        $this->assertSame(['trace_id' => $trace->traceId()], $record->extra);
    }

    public function testScrubsPersonalDataAndCredentials(): void
    {
        $record = $this->record([
            'userEmail' => 'jane@example.com',
            'id' => 1,
            'request' => ['Authorization' => 'Bearer x', 'list' => ['b']],
            'DB_PASSWORD' => ['nested'],
        ]);
        $record->extra['api_key'] = 'x';
        $scrubbed = (new ScrubbingProcessor())($record);

        $this->assertSame([
            'userEmail' => '[redacted]',
            'id' => 1,
            'request' => ['Authorization' => '[redacted]', 'list' => ['b']],
            'DB_PASSWORD' => '[redacted]',
        ], $scrubbed->context);
        $this->assertSame(['api_key' => '[redacted]'], $scrubbed->extra);
    }

    /**
     * @param array<string, array|int|string> $context
     */
    private function record(array $context): LogRecord
    {
        $now = new \DateTimeImmutable();

        return new LogRecord($now, 'app', Level::Info, 'message', $context);
    }
}
