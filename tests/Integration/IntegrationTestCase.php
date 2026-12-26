<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Faker\Factory;
use Faker\Generator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The base of the integration tests of a service, with a container and test data.
 *
 * @psalm-api
 */
abstract class IntegrationTestCase extends KernelTestCase
{
    protected Generator $faker;

    protected ContainerInterface $container;

    protected function setUp(): void
    {
        parent::setUp();

        $this->container = $this->getContainer();

        $this->faker = Factory::create();
    }
}
