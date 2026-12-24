<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Cache;

use App\Shared\Infrastructure\Cache\CacheAdapterFactory;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\Cache\Adapter\ProxyAdapter;
use Symfony\Component\Cache\LockRegistry;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Cache\ItemInterface;

final class CacheAdapterFactoryTest extends UnitTestCase
{
    public function testKeepsFilesInTheDirectoryWithoutAnAddress(): void
    {
        $directory = sys_get_temp_dir() . '/' . uniqid('cache-', true);
        $factory = new CacheAdapterFactory('', $directory, 'core');
        $adapter = $factory->create('space', 60);
        $adapter->save($adapter->getItem('name')->set('value'));

        $this->assertDirectoryExists($directory . '/space');
        $this->assertSame('value', $adapter->getItem('name')->get());
        (new Filesystem())->remove($directory);
    }

    public function testUsesValkeyWithAnAddressAndConnectsLater(): void
    {
        $factory = new CacheAdapterFactory(
            'redis://nowhere.invalid',
            '/',
            'core'
        );

        $this->assertInstanceOf(
            ProxyAdapter::class,
            $factory->create('space', 60)
        );
    }

    public function testEachKeyInValkeyBeginsWithThePrefixOfTheService(): void
    {
        $redis = $this->createMock(\Redis::class);
        $redis->expects($this->once())
            ->method('mget')
            ->with(['core:space:name'])
            ->willReturn([false]);
        $factory = new CacheAdapterFactory('', '/', 'core');
        $adapter = $factory->shared($redis, 'space', 60);

        $this->assertFalse($adapter->getItem('name')->isHit());
    }

    public function testNoProcessWaitsForAnotherOneToCompute(): void
    {
        $redis = $this->createMock(\Redis::class);
        $redis->method('mget')->willReturn([false]);
        $adapter = (new CacheAdapterFactory('', '/', 'core'))
            ->shared($redis, 'space', 60);

        $callers = $adapter->get('name', static function (
            ItemInterface $item,
            bool &$save
        ): array {
            $save = false;

            return array_column(debug_backtrace(), 'class');
        });

        $this->assertContains(ProxyAdapter::class, $callers);
        $this->assertNotContains(LockRegistry::class, $callers);
    }
}
