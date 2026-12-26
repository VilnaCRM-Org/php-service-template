<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Observability;

use App\Shared\Infrastructure\Observability\TraceContext;
use App\Tests\Unit\UnitTestCase;

final class TraceContextTest extends UnitTestCase
{
    private const TRACE_ID = '4bf92f3577b34da6a3ce929d0e0e4736';

    private const PARENT = <<<'HEADER'
        00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01
        HEADER;

    private const RANDOM = '/\A[0-9a-f]{32}\z/';

    private TraceContext $trace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->trace = new TraceContext();
    }

    public function testHasATraceBeforeTheFirstRequest(): void
    {
        $this->assertMatchesRegularExpression(
            self::RANDOM,
            $this->trace->traceId()
        );
    }

    public function testTakesTheTraceOfTheCaller(): void
    {
        $this->trace->start(self::PARENT);
        $this->assertSame(self::TRACE_ID, $this->trace->traceId());

        $this->trace->start(null);
        $this->trace->start('01' . substr(self::PARENT, 2) . '-more');
        $this->assertSame(self::TRACE_ID, $this->trace->traceId());
    }

    /**
     * @dataProvider wrongHeaders
     */
    public function testStartsATraceWithoutAValidHeader(?string $header): void
    {
        $this->trace->start(self::PARENT);
        $this->trace->start($header);

        $first = $this->trace->traceId();
        $this->trace->start($header);

        $this->assertMatchesRegularExpression(self::RANDOM, $first);
        $this->assertNotSame(self::TRACE_ID, $first);
        $this->assertNotSame($first, $this->trace->traceId());
    }

    public function testEachRequestIsASpanOfItsOwn(): void
    {
        $this->trace->start(self::PARENT);
        $first = $this->trace->spanId();
        $this->trace->start(self::PARENT);

        $this->assertMatchesRegularExpression('/\A[0-9a-f]{16}\z/', $first);
        $this->assertStringNotContainsString($first, self::PARENT);
        $this->assertNotSame($first, $this->trace->spanId());
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public function wrongHeaders(): iterable
    {
        $zeros = str_repeat('0', 32);

        yield 'none' => [null];
        yield 'text before' => ["x\n" . self::PARENT];
        yield 'text after' => [self::PARENT . 'x'];
        yield 'version ff' => ['ff' . substr(self::PARENT, 2)];
        yield 'zero trace' => [
            str_replace(self::TRACE_ID, $zeros, self::PARENT),
        ];
        yield 'zero parent' => [
            str_replace('00f067aa0ba902b7', '0000000000000000', self::PARENT),
        ];
    }
}
