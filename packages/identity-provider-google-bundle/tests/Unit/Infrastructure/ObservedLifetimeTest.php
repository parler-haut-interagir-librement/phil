<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Tests\Unit\Infrastructure;

use DateInterval;
use DateTimeImmutable;
use Phil\IdentityProviderGoogleBundle\Infrastructure\Cache\ObservedLifetime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Contracts\Cache\ItemInterface;

#[CoversClass(ObservedLifetime::class)]
final class ObservedLifetimeTest extends TestCase
{
    private const int NOW = 1_795_176_000;

    public function testEverythingIsPassedOnToTheItem(): void
    {
        $pool = new TagAwareAdapter(new ArrayAdapter());
        $value = $pool->get('a.key', static function (ItemInterface $item): string {
            $observed = new ObservedLifetime($item, new DateTimeImmutable('@'.self::NOW));

            self::assertSame('a.key', $observed->getKey());
            self::assertFalse($observed->isHit());
            self::assertSame($observed, $observed->set('a value'));
            self::assertSame('a value', $observed->get());
            self::assertSame($item->get(), $observed->get());
            self::assertSame($observed, $observed->tag(['a-tag']));
            self::assertSame($item->getMetadata(), $observed->getMetadata());

            return 'returned';
        });

        self::assertSame('returned', $value);
        self::assertSame(['a-tag' => 'a-tag'], $pool->getItem('a.key')->getMetadata()[ItemInterface::METADATA_TAGS] ?? null);
    }

    public function testTheExpiryGivenIsNotedAndPassedOn(): void
    {
        $pool = new ArrayAdapter();
        $now = new DateTimeImmutable('@'.self::NOW);

        $pool->get('a', static function (ItemInterface $item) use ($now): string {
            $observed = new ObservedLifetime($item, $now);
            self::assertNull($observed->expiry);

            self::assertSame($observed, $observed->expiresAfter(60));
            self::assertSame(self::NOW + 60, $observed->expiry);

            self::assertSame($observed, $observed->expiresAfter(new DateInterval('PT1H')));
            self::assertSame(self::NOW + 3600, $observed->expiry);

            self::assertSame($observed, $observed->expiresAt(new DateTimeImmutable('@'.(self::NOW + 120))));
            self::assertSame(self::NOW + 120, $observed->expiry);

            self::assertSame($observed, $observed->expiresAt(null));
            self::assertNull($observed->expiry);

            $observed->expiresAfter(30)->expiresAfter(null);
            self::assertNull($observed->expiry);

            $observed->expiresAfter(4000);

            return 'value';
        });

        $expiry = $pool->getItem('a')->getMetadata()[ItemInterface::METADATA_EXPIRY] ?? null;
        self::assertIsFloat($expiry);
        self::assertEqualsWithDelta(microtime(true) + 4000, $expiry, 5);
    }

    public function testAnExpiryAtADateIsPassedOn(): void
    {
        $pool = new ArrayAdapter();
        $at = new DateTimeImmutable('@'.(time() + 7200));

        $pool->get('a', static function (ItemInterface $item) use ($at): string {
            new ObservedLifetime($item, new DateTimeImmutable('@'.self::NOW))->expiresAt($at);

            return 'value';
        });

        self::assertSame((float) $at->getTimestamp(), $pool->getItem('a')->getMetadata()[ItemInterface::METADATA_EXPIRY] ?? null);
    }
}
