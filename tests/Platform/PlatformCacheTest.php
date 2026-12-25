<?php

declare(strict_types=1);

namespace App\Tests\Platform;

use App\Shared\Infrastructure\Cache\CacheAdapterFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\AbstractAdapter;
use Symfony\Component\Cache\Exception\InvalidArgumentException;

/** Valkey here has TLS, logins and the rights that a service gets. */
final class PlatformCacheTest extends TestCase
{
    private const USER = 'php-service-template';
    private const CA = '/platform/ca.crt';

    /**
     * @dataProvider addresses
     */
    public function testKeepsAValue(string $address): void
    {
        $name = uniqid('value-', true);
        $this->factory($address)
            ->create('space', 60)
            ->get($name, static fn () => 'kept');

        $item = $this->factory($address)
            ->create('space', 60)
            ->getItem($name);

        $this->assertTrue($item->isHit());
        $this->assertSame('kept', $item->get());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function addresses(): iterable
    {
        yield 'one Valkey, as in test' => [
            self::address('platform-valkey:6379'),
        ];
        yield 'Sentinel, as in prod' => [self::sentinel()];
    }

    /** The store never evicts a key, and a full one refuses writes. */
    public function testEachKeyExpires(): void
    {
        $address = self::address('platform-valkey:6379');
        $name = uniqid('value-', true);
        $adapter = $this->factory($address)->create('space', 0);
        $adapter->save($adapter->getItem($name)->set('kept'));

        $left = $this->connection($address, self::CA)
            ->ttl('template:space:' . $name);

        $this->assertGreaterThan(86000, $left);
        $this->assertLessThanOrEqual(86400, $left);
    }

    public function testTheKeysOfAnotherServiceAreRefused(): void
    {
        $address = self::address('platform-valkey:6379');
        $factory = new CacheAdapterFactory($address, '/', 'other', self::CA);
        $adapter = $factory->create('space', 60);
        $item = $adapter->getItem('name')->set('value');

        $this->assertFalse($adapter->save($item));
    }

    /**
     * @dataProvider strangers
     */
    public function testAnotherAuthorityIsRefused(
        string $address,
        string $caFile
    ): void {
        $this->expectException(InvalidArgumentException::class);

        $this->connection($address, $caFile)->ping();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function strangers(): iterable
    {
        foreach (self::addresses() as $name => [$address]) {
            yield $name . ', another authority' => [
                $address,
                '/platform/stranger.crt',
            ];
            yield $name . ', those of the system' => [$address, ''];
        }
    }

    private static function address(string $host): string
    {
        return sprintf(
            'rediss://%s:%s@%s',
            self::USER,
            self::password(),
            $host
        );
    }

    private static function sentinel(): string
    {
        return self::address('platform-sentinel:26379') . sprintf(
            '?sentinel=valkey&auth[]=%s&auth[]=%s',
            self::USER,
            self::password()
        );
    }

    private static function password(): string
    {
        return trim((string) file_get_contents('/platform/password'));
    }

    private function factory(
        string $address,
        string $caFile = self::CA
    ): CacheAdapterFactory {
        return new CacheAdapterFactory($address, '/', 'template', $caFile);
    }

    /** The connection of the factory: a pool would not say why it misses. */
    private function connection(string $address, string $caFile): \Redis
    {
        $factory = $this->factory($address, $caFile);
        $options = (new \ReflectionMethod($factory, 'options'))
            ->invoke($factory);

        return AbstractAdapter::createConnection($address, $options);
    }
}
