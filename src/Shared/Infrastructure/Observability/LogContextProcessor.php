<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/** Says which service, environment and trace a log line is from. */
final readonly class LogContextProcessor implements ProcessorInterface
{
    public function __construct(
        private TraceContext $trace,
        private string $service,
        private string $environment
    ) {
    }

    public function __invoke(LogRecord $logRecord): LogRecord
    {
        return $logRecord->with(extra: [
            'service' => $this->service,
            'env' => $this->environment,
            'trace_id' => $this->trace->traceId(),
            'span_id' => $this->trace->spanId(),
        ] + $logRecord->extra);
    }
}
