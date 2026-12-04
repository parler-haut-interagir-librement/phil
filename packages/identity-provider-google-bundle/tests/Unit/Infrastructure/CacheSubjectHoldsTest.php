<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Tests\Unit\Infrastructure;

use Phil\IdentityProviderGoogleBundle\Application\Exception\StateNotKept;
use Phil\IdentityProviderGoogleBundle\Infrastructure\Cache\CacheSubjectHolds;
use Phil\IdentityProviderGoogleBundle\Tests\Fixture\RefusingPool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(CacheSubjectHolds::class)]
final class CacheSubjectHoldsTest extends TestCase
{
    public function testASubjectIsHeldUntilReleased(): void
    {
        $holds = new CacheSubjectHolds(new ArrayAdapter());

        self::assertFalse($holds->isHeld('google', 's'));
        $holds->hold('google', 's');
        self::assertTrue($holds->isHeld('google', 's'));
        self::assertFalse($holds->isHeld('google', 't'));
        self::assertFalse($holds->isHeld('googles', ''));
        $holds->release('google', 's');
        self::assertFalse($holds->isHeld('google', 's'));
    }

    public function testAHoldThePoolDoesNotSaveThrows(): void
    {
        $this->expectExceptionObject(StateNotKept::hold());
        new CacheSubjectHolds(new RefusingPool())->hold('google', 's');
    }

    public function testAReleaseThePoolDoesNotWriteThrows(): void
    {
        $this->expectExceptionObject(StateNotKept::release());
        new CacheSubjectHolds(new RefusingPool(saves: 1))->release('google', 's');
    }

    #[DoesNotPerformAssertions]
    public function testReleasingASubjectNotHeldIsNoFailure(): void
    {
        new CacheSubjectHolds(new ArrayAdapter())->release('google', 's');
    }

    public function testAHoldDoesNotExpire(): void
    {
        $cache = new ArrayAdapter(defaultLifetime: 0);
        new CacheSubjectHolds($cache)->hold('google', 's');

        $items = $cache->getValues();
        self::assertCount(1, $items);
        self::assertStringStartsWith('phil_idp_google.hold.', (string) array_key_first($items));
    }

    public function testTheProviderAndTheSubjectBothTellHoldsApart(): void
    {
        $holds = new CacheSubjectHolds(new ArrayAdapter());
        $holds->hold('google', 's');

        self::assertFalse($holds->isHeld('other', 's'));
        self::assertFalse($holds->isHeld('s', 'google'));
    }
}
