<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

final readonly class TraceIdProcessor implements ProcessorInterface
{
    public function __construct(private TraceContext $trace)
    {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $record->extra['trace_id'] = $this->trace->traceId();

        return $record;
    }
}
