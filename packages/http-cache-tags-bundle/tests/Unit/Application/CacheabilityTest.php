<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Tests\Unit\Application;

use DateTime;
use DateTimeImmutable;
use LogicException;
use Phil\HttpCacheTagsBundle\Application\CacheContext;
use Phil\HttpCacheTagsBundle\Application\ContextFingerprint;
use Phil\HttpCacheTagsBundle\Application\ResponseTags;
use Phil\HttpCacheTagsBundle\Domain\Exception\InvalidVaryHeader;
use Phil\HttpCacheTagsBundle\Domain\Exception\UndeclaredContextValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ResponseTags::class)]
#[CoversClass(InvalidVaryHeader::class)]
#[CoversClass(ContextFingerprint::class)]
#[CoversClass(UndeclaredContextValue::class)]
final class CacheabilityTest extends TestCase
{
    public function testTheShortestLifetimeIsKept(): void
    {
        $tags = new ResponseTags();
        self::assertNull($tags->shortestMaxAge());

        $tags->maxAge(600);
        $tags->maxAge(60);
        $tags->maxAge(300);
        self::assertSame(60, $tags->shortestMaxAge());

        $tags->maxAge(60);
        $tags->maxAge(-5);
        self::assertSame(0, $tags->shortestMaxAge());

        $tags->reset();
        self::assertNull($tags->shortestMaxAge());
    }

    public function testTheLifetimesOfBrowsersAndSharedCachesAreKeptApart(): void
    {
        $tags = new ResponseTags();
        self::assertSame([null, null], [$tags->shortestBrowserMaxAge(), $tags->shortestSharedMaxAge()]);

        $tags->lifetimes(10, 120);
        self::assertSame([10, 120, 10], [$tags->shortestBrowserMaxAge(), $tags->shortestSharedMaxAge(), $tags->shortestMaxAge()]);
        $tags->lifetimes(300, 60);
        $tags->lifetimes(null, null);
        self::assertSame([10, 60], [$tags->shortestBrowserMaxAge(), $tags->shortestSharedMaxAge()]);
        $tags->maxAge(30);
        self::assertSame([10, 30], [$tags->shortestBrowserMaxAge(), $tags->shortestSharedMaxAge()]);
        $tags->lifetimes(-1, null);
        self::assertSame([0, 30], [$tags->shortestBrowserMaxAge(), $tags->shortestSharedMaxAge()]);

        $tags->reset();
        self::assertSame([null, null], [$tags->shortestBrowserMaxAge(), $tags->shortestSharedMaxAge()]);

        $tags->lifetimes(null, 5);
        self::assertSame([null, 5, 5], [$tags->shortestBrowserMaxAge(), $tags->shortestSharedMaxAge(), $tags->shortestMaxAge()]);
    }

    public function testAFragmentNeverStoredIsRememberedUntilReset(): void
    {
        $tags = new ResponseTags();
        self::assertFalse($tags->isNeverStored());

        $tags->neverStore();
        self::assertTrue($tags->isNeverStored());

        $tags->reset();
        self::assertFalse($tags->isNeverStored());
    }

    public function testAPrivateFragmentIsKeptUntilReset(): void
    {
        $tags = new ResponseTags();
        self::assertFalse($tags->isPrivate());

        $tags->makePrivate();
        self::assertTrue($tags->isPrivate());

        $tags->reset();
        self::assertFalse($tags->isPrivate());
    }

    public function testEveryChangeIsKeptAsAMoment(): void
    {
        $tags = new ResponseTags();
        $publication = new DateTime('2026-12-18 09:00:00+00:00');
        $tags->changesAt($publication);
        $tags->changesAt(null);
        $tags->changesAt(new DateTimeImmutable('2026-12-17 09:00:00+00:00'));

        $publication->modify('+1 day');

        self::assertEquals([new DateTimeImmutable('2026-12-18 09:00:00+00:00'), new DateTimeImmutable('2026-12-17 09:00:00+00:00')], $tags->changes());
        self::assertContainsOnlyInstancesOf(DateTimeImmutable::class, $tags->changes());

        $tags->reset();
        self::assertSame([], $tags->changes());
    }

    public function testTheHeadersAResponseVariesByAreKeptOnce(): void
    {
        $tags = new ResponseTags();
        $tags->varyBy('Accept-Language', 'Cookie');
        $tags->varyBy('accept-language', 'Sec-GPC', 'COOKIE', '*', str_repeat('X', 64));

        self::assertSame(['Accept-Language', 'Cookie', 'Sec-GPC', '*', str_repeat('X', 64)], $tags->vary());

        $tags->reset();
        self::assertSame([], $tags->vary());

        foreach (['', 'Accept Language', 'Cookie,Sec-GPC', "Cookie\n", '**', str_repeat('X', 65), 'Accept_Language'] as $bad) {
            try {
                $tags->varyBy('Cookie', $bad);
                self::fail($bad);
            } catch (InvalidVaryHeader $invalidVaryHeader) {
                self::assertSame(\sprintf('A response varies by a header name — letters, digits and "-", at most 64 — or by "*"; "%s" is not one.', $bad), $invalidVaryHeader->getMessage());
            }
        }

        self::assertSame(['Cookie'], $tags->vary());
    }

    public function testDefaultContextsMakeNoFingerprint(): void
    {
        self::assertNull(new ContextFingerprint([], 'secret', 32)->current());
        self::assertNull(new ContextFingerprint([$this->context('currency', ['CAD', 'USD'], 'CAD')], 'secret', 32)->current());
    }

    public function testTheFingerprintIsKeyedAndOrderFree(): void
    {
        $usd = $this->context('currency', ['CAD', 'USD', 'EUR'], 'USD');
        $taxes = $this->context('taxes', ['included', 'excluded'], 'excluded');
        $fingerprint = new ContextFingerprint([$usd, $taxes], 'secret', 32)->current();

        self::assertSame(substr(hash_hmac('sha256', 'currency=USD&taxes=excluded', hash_hkdf('sha256', 'secret', 32, 'phil_http_cache_tags.context')), 0, 32), $fingerprint);
        self::assertSame($fingerprint, new ContextFingerprint([$taxes, $usd], 'secret', 32)->current());
        self::assertNotSame($fingerprint, new ContextFingerprint([$usd, $taxes], 'another secret', 32)->current());
        self::assertSame(substr(hash_hmac('sha256', 'currency=USD', hash_hkdf('sha256', 'secret', 32, 'phil_http_cache_tags.context')), 0, 32), new ContextFingerprint([$usd, $this->context('taxes', ['included', 'excluded'], 'included')], 'secret', 32)->current());
    }

    public function testAFingerprintNeedsTheKernelSecret(): void
    {
        self::assertNull(new ContextFingerprint([$this->context('currency', ['CAD', 'USD'], 'CAD')], '', 32)->current());

        $this->expectExceptionObject(new LogicException('The context fingerprint is keyed by the kernel secret: set framework.secret.'));
        new ContextFingerprint([$this->context('currency', ['CAD', 'USD'], 'USD')], '', 32)->current();
    }

    public function testAnUndeclaredValueIsRefused(): void
    {
        $this->expectExceptionObject(new UndeclaredContextValue('The cache context "currency" gave "GBP", which is not one of its values: "CAD", "USD".'));

        new ContextFingerprint([$this->context('currency', ['CAD', 'USD'], 'GBP')], 'secret', 32)->current();
    }

    public function testTheVariantsAreBounded(): void
    {
        $contexts = [$this->context('currency', ['CAD', 'USD', 'EUR'], 'CAD'), $this->context('taxes', ['included', 'excluded'], 'included')];
        self::assertNull(new ContextFingerprint($contexts, 'secret', 6)->current());

        $this->expectExceptionObject(new LogicException('The cache contexts make 6 variants of a page, more than phil_http_cache_tags.context.max_variants, 5: each variant is cached apart.'));
        new ContextFingerprint($contexts, 'secret', 5)->current();
    }

    /**
     * @param non-empty-string       $name
     * @param non-empty-list<string> $values
     */
    private function context(string $name, array $values, string $current): CacheContext
    {
        return new readonly class($name, $values, $current) implements CacheContext {
            /**
             * @param non-empty-string       $name
             * @param non-empty-list<string> $values
             */
            public function __construct(
                private string $name,
                private array $values,
                private string $current,
            ) {
            }

            public function name(): string
            {
                return $this->name;
            }

            public function values(): array
            {
                return $this->values;
            }

            public function current(): string
            {
                return $this->current;
            }
        };
    }
}
