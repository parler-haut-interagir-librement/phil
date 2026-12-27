<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Infrastructure\RateLimiter;

use Override;
use Phil\RateLimit\StrictCacheStorage;
use Phil\SpeakersBundle\Infrastructure\RateLimiter\PageRateLimiter;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\RateLimiter\Storage\StorageInterface;

#[CoversClass(PageRateLimiter::class)]
final class PageRateLimiterTest extends TestCase
{
    public function testEachSenderHasACountOfTheirOwn(): void
    {
        $limiter = new PageRateLimiter($this->factory(new InMemoryStorage()), World::KEY);
        self::assertSame([null, null], [$limiter->retryAfter('zoe'), $limiter->retryAfter('ben')]);
        $until = $limiter->retryAfter('zoe');
        self::assertNotNull($until);
        self::assertMatchesRegularExpression('/^[A-Z][a-z]{2}, \d{2} [A-Z][a-z]{2} \d{4} \d{2}:\d{2}:\d{2} GMT$/D', $until);
        self::assertEqualsWithDelta(time() + 3600, strtotime($until), 5);
    }

    /**
     * A store that keeps nothing would let every form through.
     */
    public function testAStoreThatDoesNotKeepTheCountRefuses(): void
    {
        $pool = new class extends ArrayAdapter {
            #[Override]
            public function save(CacheItemInterface $item): bool
            {
                return false;
            }
        };
        self::assertSame('60', new PageRateLimiter($this->factory(new StrictCacheStorage($pool)), World::KEY)->retryAfter('zoe'));
    }

    /**
     * What the store sees is a hash under a key derived for this use alone.
     */
    public function testTheStoreNeverHasTheAddress(): void
    {
        $factory = new class($this->factory(new InMemoryStorage())) implements RateLimiterFactoryInterface {
            public ?string $key = null;

            public function __construct(private readonly RateLimiterFactoryInterface $factory)
            {
            }

            public function create(?string $key = null): LimiterInterface
            {
                $this->key = $key;

                return $this->factory->create($key);
            }
        };
        new PageRateLimiter($factory, World::KEY)->retryAfter('zoe@example.org');
        self::assertSame(hash_hmac('sha256', 'zoe@example.org', hash_hkdf('sha256', World::KEY, 32, 'phil_speakers.page_limiter')), $factory->key);
    }

    public function testAPersonIsNeverTakenForANetwork(): void
    {
        self::assertSame('person:network:192.0.2.17', PageRateLimiter::person('network:192.0.2.17'));
    }

    public function testTheNetworkOfARequest(): void
    {
        foreach ([
            '192.0.2.17' => 'network:192.0.2.17',
            '::ffff:192.0.2.17' => 'network:::ffff:192.0.2.17',
            '2001:db8:1:2:3:4:5:6' => 'network:2001:db8:1:2::',
            '2001:db8:1:2:ffff::1' => 'network:2001:db8:1:2::',
            '2001:db8:1:3::1' => 'network:2001:db8:1:3::',
        ] as $address => $network) {
            self::assertSame($network, PageRateLimiter::network(Request::create('/', server: ['REMOTE_ADDR' => $address])));
        }

        self::assertSame('network:', PageRateLimiter::network(new Request()));
    }

    private function factory(StorageInterface $storage): RateLimiterFactory
    {
        return new RateLimiterFactory(['id' => 'test', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 hour'], $storage);
    }
}
