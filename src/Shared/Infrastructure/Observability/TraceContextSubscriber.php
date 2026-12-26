<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final readonly class TraceContextSubscriber implements EventSubscriberInterface
{
    // Before every other listener, so that each log line of the request has the trace id.
    private const FIRST = 4096;

    public function __construct(private TraceContext $trace)
    {
    }

    /**
     * @return array<string, string|array{string, int}>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onRequest', self::FIRST],
            KernelEvents::RESPONSE => 'onResponse',
        ];
    }

    public function onRequest(RequestEvent $requestEvent): void
    {
        if ($requestEvent->isMainRequest()) {
            $headers = $requestEvent->getRequest()->headers;
            $this->trace->start($headers->get('traceparent'));
        }
    }

    public function onResponse(ResponseEvent $responseEvent): void
    {
        $responseEvent->getResponse()->headers
            ->set('X-Trace-Id', $this->trace->traceId());
    }
}
