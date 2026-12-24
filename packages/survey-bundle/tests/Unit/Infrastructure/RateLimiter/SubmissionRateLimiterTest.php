<?php

declare(strict_types=1);

namespace Phil\SurveyBundle\Tests\Unit\Infrastructure\RateLimiter;

use Override;
use Phil\RateLimit\StrictCacheStorage;
use Phil\SurveyBundle\Infrastructure\RateLimiter\SubmissionRateLimiter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;

#[CoversClass(SubmissionRateLimiter::class)]
final class SubmissionRateLimiterTest extends TestCase
{
    private const string SECRET = 'a test secret that is long enough';

    public function testANetworkIsRefusedPastItsLimitUntilTheTimeItIsTold(): void
    {
        $limiter = $this->limiter(new ArrayAdapter());
        $start = time();

        self::assertNull($limiter->retryAfter($this->from('192.0.2.1'), 'colour'));

        $retryAfter = $limiter->retryAfter($this->from('192.0.2.1'), 'colour');
        self::assertIsString($retryAfter);
        self::assertMatchesRegularExpression('/^\w{3}, \d{2} \w{3} \d{4} \d{2}:\d{2}:\d{2} GMT$/D', $retryAfter);
        self::assertGreaterThan($start, strtotime($retryAfter));
        self::assertLessThanOrEqual(time() + 1200, strtotime($retryAfter));
    }

    public function testEachQuestionnaireAndEachNetworkIsCountedApart(): void
    {
        $limiter = $this->limiter(new ArrayAdapter());
        $limiter->retryAfter($this->from('192.0.2.1'), 'colour');

        self::assertNull($limiter->retryAfter($this->from('192.0.2.1'), 'games'));
        self::assertNull($limiter->retryAfter($this->from('192.0.2.2'), 'colour'));
    }

    #[TestWith(['2001:db8:1:2::1', '2001:db8:1:2:ffff::9', true])]
    #[TestWith(['2001:db8:1:2::1', '2001:db8:1:3::1', false])]
    #[TestWith(['::ffff:192.0.2.1', '::ffff:192.0.2.2', false])]
    public function testTheAddressesOfAnIpv6NetworkShareItsLimit(string $first, string $second, bool $refused): void
    {
        $limiter = $this->limiter(new ArrayAdapter());
        $limiter->retryAfter($this->from($first), 'colour');

        self::assertSame($refused, null !== $limiter->retryAfter($this->from($second), 'colour'));
    }

    public function testARequestWithoutAnAddressIsLimitedToo(): void
    {
        $limiter = $this->limiter(new ArrayAdapter());
        $request = new Request();

        self::assertNull($limiter->retryAfter($request, 'colour'));
        self::assertNotNull($limiter->retryAfter($request, 'colour'));
    }

    public function testTheStoreHoldsAKeyedHashAndNoAddress(): void
    {
        $pool = new ArrayAdapter();
        $this->limiter($pool)->retryAfter($this->from('192.0.2.1'), 'colour');

        $id = 'test-'.hash_hmac('sha256', "colour\n192.0.2.1", hash_hkdf('sha256', self::SECRET, 32, 'phil_survey.submission_limiter'));
        self::assertSame([hash('sha256', $id)], array_keys($pool->getValues()));
        self::assertStringNotContainsString('192.0.2.1', serialize($pool->getValues()));
    }

    public function testAStoreThatKeepsNothingRefuses(): void
    {
        $down = new class extends ArrayAdapter {
            #[Override]
            public function save(CacheItemInterface $item): bool
            {
                return false;
            }
        };

        self::assertSame('60', $this->limiter($down)->retryAfter($this->from('192.0.2.1'), 'colour'));
    }

    private function limiter(ArrayAdapter $pool): SubmissionRateLimiter
    {
        return new SubmissionRateLimiter(
            new RateLimiterFactory(['id' => 'test', 'policy' => 'sliding_window', 'limit' => 1, 'interval' => '10 minutes'], new StrictCacheStorage($pool)),
            self::SECRET,
        );
    }

    private function from(string $address): Request
    {
        return new Request(server: ['REMOTE_ADDR' => $address]);
    }
}
