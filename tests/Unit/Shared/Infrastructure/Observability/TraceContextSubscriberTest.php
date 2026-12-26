<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Observability;

use App\Shared\Infrastructure\Observability\TraceContext;
use App\Shared\Infrastructure\Observability\TraceContextSubscriber;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class TraceContextSubscriberTest extends UnitTestCase
{
    private const TRACE_ID = '4bf92f3577b34da6a3ce929d0e0e4736';

    private const PARENT = <<<'HEADER'
        00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01
        HEADER;

    private TraceContext $trace;

    private TraceContextSubscriber $subscriber;

    protected function setUp(): void
    {
        parent::setUp();

        $this->trace = new TraceContext();
        $this->subscriber = new TraceContextSubscriber($this->trace);
    }

    public function testRunsFirstOnARequest(): void
    {
        $this->assertSame(
            [
                'kernel.request' => ['onRequest', 4096],
                'kernel.response' => 'onResponse',
            ],
            TraceContextSubscriber::getSubscribedEvents()
        );
    }

    public function testAnswersWithTheTraceOfTheRequest(): void
    {
        $this->request(HttpKernelInterface::MAIN_REQUEST);
        $response = new Response();
        $this->subscriber->onResponse(new ResponseEvent(
            $this->createMock(HttpKernelInterface::class),
            new Request(),
            HttpKernelInterface::MAIN_REQUEST,
            $response
        ));

        $this->assertSame(self::TRACE_ID, $this->trace->traceId());
        $this->assertSame(
            self::TRACE_ID,
            $response->headers->get('X-Trace-Id')
        );
    }

    public function testASubRequestStartsNoTrace(): void
    {
        $before = $this->trace->traceId();
        $this->request(HttpKernelInterface::SUB_REQUEST);

        $this->assertSame($before, $this->trace->traceId());
    }

    private function request(int $type): void
    {
        $request = new Request();
        $request->headers->set('traceparent', self::PARENT);

        $kernel = $this->createMock(HttpKernelInterface::class);

        $this->subscriber->onRequest(
            new RequestEvent($kernel, $request, $type)
        );
    }
}
