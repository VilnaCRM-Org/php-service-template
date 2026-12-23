<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Factory;

use App\Shared\Infrastructure\Factory\UuidV7EventIdFactory;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\Uid\UuidV7;

final class UuidV7EventIdFactoryTest extends UnitTestCase
{
    public function testCreatesIdsThatGrow(): void
    {
        $uuidV7EventIdFactory = new UuidV7EventIdFactory();
        $first = $uuidV7EventIdFactory->create();
        $second = $uuidV7EventIdFactory->create();

        $this->assertTrue(UuidV7::isValid($first));
        $this->assertGreaterThan($first, $second);
    }
}
