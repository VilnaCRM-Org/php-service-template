<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Cache;

use App\Shared\Infrastructure\Cache\CacheAdapterFactory;
use App\Tests\Unit\UnitTestCase;
use Redis;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Component\Cache\Adapter\AbstractAdapter;
use Symfony\Component\Cache\Adapter\ProxyAdapter;
use Symfony\Component\Cache\LockRegistry;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Cache\ItemInterface;

final class CacheAdapterFactoryTest extends UnitTestCase
{
    public function testKeepsFilesInTheDirectoryWithoutAnAddress(): void
    {
        $directory = sys_get_temp_dir() . '/' . uniqid('cache-', true);
        $cacheAdapterFactory = new CacheAdapterFactory('', $directory, 'core');
        $adapter = $cacheAdapterFactory->create('space', 60);
        $adapter->save($adapter->getItem('name')->set('value'));

        $this->assertDirectoryExists($directory . '/space');
        $this->assertSame('value', $adapter->getItem('name')->get());
        (new Filesystem())->remove($directory);
    }

    public function testUsesValkeyWithAnAddressAndConnectsLater(): void
    {
        $cacheAdapterFactory = new CacheAdapterFactory(
            'redis://nowhere.invalid',
            '/',
            'core'
        );

        $this->assertInstanceOf(
            ProxyAdapter::class,
            $cacheAdapterFactory->create('space', 60)
        );
    }

    public function testEachKeyInValkeyBeginsWithThePrefixOfTheService(): void
    {
        $redis = $this->createMock(Redis::class);
        $redis->expects($this->once())
            ->method('mget')
            ->with(['core:space:name'])
            ->willReturn([false]);
        $cacheAdapterFactory = new CacheAdapterFactory('', '/', 'core');
        $adapter = $cacheAdapterFactory->shared($redis, 'space', 60);

        $this->assertFalse($adapter->getItem('name')->isHit());
    }

    /**
     * @dataProvider lifetimes
     */
    public function testEachKeyInValkeyExpires(
        int $lifetime,
        int $seconds
    ): void {
        $redis = $this->createMock(Redis::class);
        $redis->method('exec')->willReturn([true]);
        $redis->expects($this->once())
            ->method('setEx')
            ->with('core:space:name', $seconds);
        $adapter = (new CacheAdapterFactory('', '/', 'core'))
            ->shared($redis, 'space', $lifetime);

        $cacheItem = $adapter->getItem('name')->set('value');

        $this->assertTrue($adapter->save($cacheItem));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function lifetimes(): iterable
    {
        yield 'a day without a lifetime' => [0, 86400];
        yield 'the lifetime of the pool' => [60, 60];
    }

    /**
     * @dataProvider authorities
     *
     * @param array<string, array<string, string>> $expected
     */
    public function testNamesTheAuthorityOfValkey(
        string $file,
        array $expected
    ): void {
        $cacheAdapterFactory = new CacheAdapterFactory('', '/', 'core', $file);
        $options = (new ReflectionMethod($cacheAdapterFactory, 'options'))
            ->invoke($cacheAdapterFactory);

        $this->assertSame(
            [
                'lazy' => true,
                'timeout' => 0.5,
                'read_timeout' => 0.5,
            ] + $expected,
            $options
        );
    }

    /**
     * @return iterable<string, array{string, array<string, array<string, string>>}>
     */
    public static function authorities(): iterable
    {
        yield 'of the system' => ['', []];
        yield 'private' => ['/ca.crt', ['ssl' => ['cafile' => '/ca.crt']]];
    }

    public function testNoProcessWaitsForAnotherOneToCompute(): void
    {
        $redis = $this->createMock(Redis::class);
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

    /** On the command line, where the tests run, Symfony 7.4 has no lock anyway. */
    public function testTheLockIsOffInTheServerToo(): void
    {
        $adapter = (new CacheAdapterFactory('', '/', 'core'))
            ->shared($this->createMock(Redis::class), 'space', 60);
        $pool = (new ReflectionProperty(ProxyAdapter::class, 'pool'))
            ->getValue($adapter);
        $reflectionProperty = new ReflectionProperty(
            AbstractAdapter::class,
            'callbackWrapper'
        );

        $this->assertTrue($reflectionProperty->isInitialized($pool));
        $reflectionFunction = new ReflectionFunction(
            $reflectionProperty->getValue($pool)
        );
        $this->assertNotSame(
            LockRegistry::class,
            $reflectionFunction->getClosureScopeClass()?->getName()
        );
    }
}
