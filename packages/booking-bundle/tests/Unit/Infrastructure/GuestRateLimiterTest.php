<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\BookingBundle\Infrastructure\RateLimiter\GuestRateLimiter;
use Phil\RateLimit\Exception\StoreUnavailable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\LimiterStateInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\RateLimiter\Storage\StorageInterface;

#[CoversClass(GuestRateLimiter::class)]
final class GuestRateLimiterTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function networks(): iterable
    {
        yield 'the same address' => ['192.0.2.1', '192.0.2.1', true];
        yield 'another IPv4 address' => ['192.0.2.1', '192.0.2.2', false];
        yield 'the same /64' => ['2001:db8:1:2::1', '2001:db8:1:2:ffff:ffff:ffff:ffff', true];
        yield 'another /64' => ['2001:db8:1:2::1', '2001:db8:1:3::1', false];
        yield 'two IPv4 addresses mapped in IPv6' => ['::ffff:192.0.2.1', '::ffff:192.0.2.2', false];
        yield 'the same one mapped' => ['::ffff:192.0.2.1', '::ffff:192.0.2.1', true];
    }

    #[DataProvider('networks')]
    public function testANetworkIsCountedOnce(string $first, string $second, bool $same): void
    {
        $limiter = new GuestRateLimiter($this->factory(new InMemoryStorage()), 'secret');

        self::assertNull($limiter->retryAfter($this->from($first)));
        self::assertSame($same, null !== $limiter->retryAfter($this->from($second)));
    }

    public function testTheMomentToTryAgain(): void
    {
        $limiter = new GuestRateLimiter($this->factory(new InMemoryStorage()), 'secret');
        $limiter->retryAfter($this->from('192.0.2.1'));

        $retryAfter = $limiter->retryAfter($this->from('192.0.2.1'));

        self::assertNotNull($retryAfter);
        $moment = DateTimeImmutable::createFromFormat('!D, d M Y H:i:s \G\M\T', $retryAfter);
        self::assertInstanceOf(DateTimeImmutable::class, $moment);
        self::assertEqualsWithDelta(time() + 600, $moment->getTimestamp(), 5);
    }

    public function testTheAddressIsKeptUnderAKeyedHash(): void
    {
        $keys = [];
        $factory = $this->createMock(RateLimiterFactoryInterface::class);
        $factory->expects(self::exactly(3))->method('create')->willReturnCallback(static function (?string $key) use (&$keys): never {
            $keys[] = $key;

            throw StoreUnavailable::notSaved();
        });
        $limiter = new GuestRateLimiter($factory, 'secret');
        self::assertSame('60', $limiter->retryAfter($this->from('192.0.2.1')));
        $limiter->retryAfter($this->from('2001:db8:1:2::1'));
        $limiter->retryAfter(new Request());

        $key = hash_hkdf('sha256', 'secret', 32, 'phil_booking.guest_limiter');

        self::assertSame([hash_hmac('sha256', '192.0.2.1', $key), hash_hmac('sha256', '2001:db8:1:2::', $key), hash_hmac('sha256', '', $key)], $keys);
    }

    public function testAStoreThatKeepsNothingRefuses(): void
    {
        $storage = self::createStub(StorageInterface::class);
        $storage->method('save')->willReturnCallback(static fn (LimiterStateInterface $state): never => throw StoreUnavailable::notSaved());

        self::assertSame('60', new GuestRateLimiter($this->factory($storage), 'secret')->retryAfter($this->from('192.0.2.1')));
    }

    private function factory(StorageInterface $storage): RateLimiterFactory
    {
        return new RateLimiterFactory(['id' => 'guest', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '10 minutes'], $storage);
    }

    private function from(string $address): Request
    {
        return Request::create('/', server: ['REMOTE_ADDR' => $address]);
    }
}
