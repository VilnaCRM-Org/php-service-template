<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Cache;

use App\Shared\Infrastructure\Cache\CacheAdapterFactory;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Filesystem\Filesystem;

final class CacheAdapterFactoryTest extends UnitTestCase
{
    public function testKeepsFilesInTheDirectoryWithoutAnAddress(): void
    {
        $directory = sys_get_temp_dir() . '/' . uniqid('cache-', true);
        $factory = new CacheAdapterFactory('', $directory);
        $adapter = $factory->create('space', 60);
        $adapter->save($adapter->getItem('name')->set('value'));

        $this->assertDirectoryExists($directory . '/space');
        $this->assertSame('value', $adapter->getItem('name')->get());
        (new Filesystem())->remove($directory);
    }

    public function testUsesValkeyWithAnAddressAndConnectsLater(): void
    {
        $factory = new CacheAdapterFactory('redis://nowhere.invalid', '/');

        $this->assertInstanceOf(
            RedisAdapter::class,
            $factory->create('space', 60)
        );
    }
}
