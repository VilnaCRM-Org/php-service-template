<?php

declare(strict_types=1);

namespace App\Internal\HealthCheck\Domain\Exception;

use RuntimeException;

final class CacheUnavailableException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The cache does not keep a value.');
    }
}
