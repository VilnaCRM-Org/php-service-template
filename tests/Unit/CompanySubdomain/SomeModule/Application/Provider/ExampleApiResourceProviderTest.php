<?php

declare(strict_types=1);

namespace App\Tests\Unit\CompanySubdomain\SomeModule\Application\Provider;

use ApiPlatform\Metadata\Get;
use App\CompanySubdomain\SomeModule\Application\Provider as Module;
use App\CompanySubdomain\SomeModule\Domain as SomeModuleDomain;
use App\Tests\Unit\UnitTestCase;

/**
 * Covers the template resource provider wiring used by the sample endpoint.
 */
final class ExampleApiResourceProviderTest extends UnitTestCase
{
    /**
     * Ensures the provider returns the documented placeholder payload.
     */
    public function testProvideReturnsTemplatePlaceholderPayload(): void
    {
        $exampleApiResourceProvider = new Module\ExampleApiResourceProvider();

        $exampleApiResource = $exampleApiResourceProvider->provide(new Get());
        $expectedDescription = <<<'TEXT'
Replace this placeholder endpoint with a real bounded-context API resource.
TEXT;

        $this->assertInstanceOf(
            SomeModuleDomain\ExampleApiResource::class,
            $exampleApiResource,
        );
        $this->assertSame('php-service-template', $exampleApiResource->name);
        $this->assertSame(
            $expectedDescription,
            $exampleApiResource->description
        );
    }
}
