<?php

declare(strict_types=1);

namespace App\Tests\Behat;

use Behat\Behat\Context\Context;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Behat creates it and calls its steps.
 *
 * @psalm-api
 */
final class DemoContext implements Context
{
    public function __construct(
        private readonly KernelInterface $kernel,
        private ?Response $response
    ) {
    }

    /**
     * @When a demo scenario sends a request to :path
     */
    public function aDemoScenarioSendsARequestTo(string $path): void
    {
        $this->response = $this->kernel->handle(
            Request::create($path, Request::METHOD_GET)
        );
    }

    /**
     * @Then the response should be received
     */
    public function theResponseShouldBeReceived(): void
    {
        if (!$this->response instanceof Response) {
            throw new RuntimeException('No response received');
        }

        if ($this->response->getStatusCode() !== Response::HTTP_OK) {
            throw new RuntimeException('Response status code is not 200');
        }
    }
}
