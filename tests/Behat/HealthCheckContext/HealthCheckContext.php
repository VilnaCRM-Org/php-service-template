<?php

declare(strict_types=1);

namespace App\Tests\Behat\HealthCheckContext;

use Behat\Behat\Context\Context;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver;
use Exception;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Exception\CacheException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Contracts\Cache\CacheInterface;
use VilnaCRM\MessengerKafka\Kafka\BrokerProbeInterface;

/**
 * Behat creates it and calls its steps.
 *
 * @psalm-api
 */
final class HealthCheckContext extends KernelTestCase implements Context
{
    private Response $response;

    public function __construct(
        private KernelInterface $kernelInterface
    ) {
        parent::__construct();
    }

    /**
     * @When :method request is sent to :path
     */
    public function sendRequestTo(string $method, string $path): void
    {
        $this->response = $this->kernelInterface->handle(Request::create(
            $path,
            $method,
        ));
    }

    /**
     * @Then the response status code should be :statusCode
     */
    public function theResponseStatusCodeShouldBe(string $statusCode): void
    {
        Assert::assertSame((int) $statusCode, $this->response->getStatusCode());
    }

    /**
     * @Then the response body should contain :text
     */
    public function theResponseBodyShouldContain(string $text): void
    {
        $responseContent = $this->response->getContent();
        Assert::assertStringContainsString(
            $text,
            $responseContent,
            sprintf(
                "The response body does not contain the expected text: '%s'.",
                $text
            )
        );
    }

    /**
     * @Given the cache is not working
     */
    public function theCacheIsNotWorking(): void
    {
        /** @var CacheInterface|MockObject $cacheMock */
        $cacheMock = $this->createMock(CacheInterface::class);

        $cacheMock->method('get')
            ->willThrowException(new CacheException('Cache is not working'));

        $container = $this->kernelInterface->getContainer();
        $container->set(CacheInterface::class, $cacheMock);
    }

    /**
     * @Given the database is not available
     */
    public function theDatabaseIsNotAvailable(): void
    {
        $driverMock = $this->createMock(Driver::class);

        $connectionMock = $this->getMockBuilder(Connection::class)
            ->setConstructorArgs([
                [],
                $driverMock,
                new Configuration(),
                new EventManager(),
            ])
            ->onlyMethods(['executeQuery'])
            ->getMock();

        $connectionMock->method('executeQuery')
            ->willThrowException(new Exception('Database is not available'));

        $container = $this->kernelInterface
            ->getContainer()
            ->get('test.service_container');
        $container->set(Connection::class, $connectionMock);
    }

    /**
     * @Given the message broker is not available
     */
    public function theMessageBrokerIsNotAvailable(): void
    {
        $brokerMock = $this->createMock(BrokerProbeInterface::class);

        $brokerMock->method('check')
            ->willThrowException(
                new Exception(
                    'Message broker is not available'
                )
            );

        $container = $this->kernelInterface
            ->getContainer()
            ->get('test.service_container');
        $container->set(BrokerProbeInterface::class, $brokerMock);
    }
}
