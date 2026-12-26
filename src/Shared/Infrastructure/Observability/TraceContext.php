<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability;

/** The trace that the current request belongs to. A worker has one of its own. */
final class TraceContext
{
    // W3C Trace Context, version 00 and later: <version>-<trace id>-<parent id>-<flags>.
    private const TRACEPARENT = <<<'REGEX'
        /\A(?!ff)[0-9a-f]{2}-(?!0{32})([0-9a-f]{32})
        -(?!0{16})[0-9a-f]{16}-[0-9a-f]{2}(?:\z|-)/x
        REGEX;

    private string $traceId;

    private string $spanId;

    public function __construct()
    {
        $this->start(null);
    }

    /** Takes the trace id of the caller, or starts a trace when the header is missing or wrong. */
    public function start(?string $traceparent): void
    {
        preg_match(self::TRACEPARENT, (string) $traceparent, $matches);
        $this->traceId = $matches[1] ?? bin2hex(random_bytes(16));
        $this->spanId = bin2hex(random_bytes(8));
    }

    public function traceId(): string
    {
        return $this->traceId;
    }

    /** The part of the trace that this service does. */
    public function spanId(): string
    {
        return $this->spanId;
    }
}
