<?php

declare(strict_types=1);

namespace App\Internal\HealthCheck\Application\EventSub;

use App\Internal\HealthCheck\Domain\Event\HealthCheckEvent;
use Doctrine\DBAL\Connection;

final class DBCheckSubscriber extends BaseHealthCheckSubscriber
{
    public function __construct(private Connection $connection)
    {
    }

    public function onHealthCheck(HealthCheckEvent $healthCheckEvent): void
    {
        $this->connection->executeQuery('SELECT 1');
    }
}
