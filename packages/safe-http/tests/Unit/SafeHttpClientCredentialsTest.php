<?php

declare(strict_types=1);

namespace Phil\SafeHttp\Tests\Unit;

use ArrayObject;
use Phil\SafeHttp\Exception\FetchFailed;
use Phil\SafeHttp\Exception\RefusedAddress;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\Retries;
use Phil\SafeHttp\SafeHttpClient;
use Phil\SafeHttp\SystemResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Random\Randomizer;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The credentials the decorated client sets by default stay on the origin of the first address, and the host of each
 * address is resolved within the whole duration.
 */
#[CoversClass(SafeHttpClient::class)]
#[CoversClass(FetchFailed::class)]
#[CoversClass(SystemResolver::class)]
final class SafeHttpClientCredentialsTest extends TestCase
{
    private const array RESOLVE = ['example.com' => '93.184.215.14', 'example.org' => '93.184.215.15'];

    public function testTheDefaultCredentialsOfTheDecoratedClientNeverFollowARedirectToAnotherOrigin(): void
    {
        /** @var list<list<string>> $sent */
        $sent = [];
        $decorated = new MockHttpClient(static function (string $method, string $url, array $options) use (&$sent): MockResponse {
            /** @var list<string> $headers */
            $headers = $options['headers'];
            $sent[] = $headers;

            return str_starts_with($url, 'https://example.com/')
                ? new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location' => 'https://example.org/next']])
                : new MockResponse('done');
        })->withOptions(['headers' => ['Authorization' => 'Bearer global', 'Cookie' => 'session=global'], 'auth_basic' => 'user:secret']);

        new SafeHttpClient($decorated, new Limits(), self::RESOLVE)->get('https://example.com/');

        self::assertCount(2, $sent);
        self::assertContains('Cookie: session=global', $sent[0]);
        self::assertNotSame([], preg_grep('/^Authorization: /', $sent[0]));
        self::assertSame([], preg_grep('/^(?:Authorization|Cookie): /i', $sent[1]));
    }

    public function testTheDefaultCredentialsStayOnARedirectWithinTheOrigin(): void
    {
        /** @var list<list<string>> $sent */
        $sent = [];
        $decorated = new MockHttpClient(static function (string $method, string $url, array $options) use (&$sent): MockResponse {
            /** @var list<string> $headers */
            $headers = $options['headers'];
            $sent[] = $headers;

            return 'https://example.com/' === $url
                ? new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location' => '/next']])
                : new MockResponse('done');
        })->withOptions(['headers' => ['Cookie' => 'session=global']]);

        new SafeHttpClient($decorated, new Limits(), self::RESOLVE)->get('https://example.com/');

        self::assertCount(2, $sent);
        self::assertContains('Cookie: session=global', $sent[1]);
    }

    public function testAHostIsResolvedWithTheTimeThatRemainsAndItsAddressIsPinned(): void
    {
        $resolver = new FixedResolver('93.184.215.16');
        /** @var ArrayObject<int, mixed> $resolved */
        $resolved = new ArrayObject();
        $decorated = new MockHttpClient(static function (string $method, string $url, array $options) use ($resolved): MockResponse {
            $resolved[] = $options['resolve'];

            return new MockResponse('done');
        });

        $response = new SafeHttpClient($decorated, new Limits(maxDuration: 5.0), self::RESOLVE, resolver: $resolver)->get('https://news.example.net/');

        self::assertSame('done', $response->body);
        self::assertSame(['news.example.net'], $resolver->hosts);
        self::assertGreaterThan(4.0, $resolver->timeouts[0]);
        self::assertLessThanOrEqual(5.0, $resolver->timeouts[0]);
        self::assertSame(['news.example.net' => '93.184.215.16', ...self::RESOLVE], $resolved[0]);
    }

    public function testAHostTheFixedAddressesNameIsNotResolved(): void
    {
        $resolver = new FixedResolver('93.184.215.16');

        new SafeHttpClient(new MockHttpClient(new MockResponse('done')), new Limits(), self::RESOLVE, resolver: $resolver)->get('https://example.com/');

        self::assertSame([], $resolver->hosts);
    }

    public function testAHostThatResolvesToNoAddressIsNotRead(): void
    {
        $this->expectExceptionObject(FetchFailed::unresolved('https://news.example.net/'));

        new SafeHttpClient(new MockHttpClient(new MockResponse('done')), new Limits(), resolver: new FixedResolver(null))->get('https://news.example.net/');
    }

    public function testAnAddressResolvedToAPrivateNetworkIsStillRefused(): void
    {
        $this->expectException(RefusedAddress::class);

        new SafeHttpClient(new MockHttpClient(new MockResponse('done')), new Limits(), resolver: new FixedResolver('10.0.0.7'))->get('https://news.example.net/');
    }

    public function testALookupThatUsesUpTheWholeDurationEndsTheReadBeforeAnyConnection(): void
    {
        $connected = false;
        $decorated = new MockHttpClient(static function () use (&$connected): MockResponse {
            $connected = true;

            return new MockResponse('done');
        });

        try {
            new SafeHttpClient($decorated, new Limits(maxDuration: 0.1), resolver: new FixedResolver('93.184.215.16', 0.15))->get('https://slow.example.net/');
            self::fail('The read should have ended.');
        } catch (FetchFailed $fetchFailed) {
            self::assertSame(FetchFailed::outOfTime('https://slow.example.net/')->getMessage(), $fetchFailed->getMessage());
        }

        self::assertFalse($connected);
    }

    public function testARedirectPastTheWholeDurationIsNeitherResolvedNorRead(): void
    {
        $resolver = new FixedResolver('93.184.215.16');
        $decorated = new MockHttpClient(static function (): MockResponse {
            usleep(150_000);

            return new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location' => 'https://news.example.net/']]);
        });

        try {
            new SafeHttpClient($decorated, new Limits(maxDuration: 0.1), self::RESOLVE, resolver: $resolver)->get('https://example.com/');
            self::fail('The read should have ended.');
        } catch (FetchFailed $fetchFailed) {
            self::assertSame(FetchFailed::outOfTime('https://news.example.net/')->getMessage(), $fetchFailed->getMessage());
        }

        self::assertSame([], $resolver->hosts);
    }

    public function testALookupThatUsesUpTheWholeDurationIsNotRetried(): void
    {
        $resolver = new FixedResolver('93.184.215.16', 0.15);

        try {
            new SafeHttpClient(new MockHttpClient(new MockResponse('done')), new Limits(maxDuration: 0.1), [], new Retries(max: 2), null, new Randomizer(), $resolver)->get('https://slow.example.net/');
        } catch (FetchFailed) {
        }

        self::assertCount(1, $resolver->hosts);
    }

    public function testTheSystemResolverGivesAnAddressOfLocalhostAndNoneForAnInvalidName(): void
    {
        $resolver = new SystemResolver();

        self::assertSame('127.0.0.1', $resolver->resolve('localhost', 1.0));
        self::assertNull($resolver->resolve('no-such-host.invalid', 1.0));
    }
}
