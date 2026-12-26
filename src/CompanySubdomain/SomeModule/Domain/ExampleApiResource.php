<?php

declare(strict_types=1);

namespace App\CompanySubdomain\SomeModule\Domain;

final readonly class ExampleApiResource
{
    /**
     * Represents the placeholder API payload exposed by the template endpoint.
     */
    public function __construct(
        public string $name,
        public string $description
    ) {
    }
}
