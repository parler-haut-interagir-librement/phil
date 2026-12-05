<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Unit;

use DateInterval;
use Phil\SecretsRotation\Exception\InvalidConfiguration;
use Phil\SecretsRotation\Interval;
use Phil\SecretsRotation\RetirementKind;
use Phil\SecretsRotation\RetirementPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RetirementPolicy::class)]
#[CoversClass(Interval::class)]
#[CoversClass(InvalidConfiguration::class)]
final class RetirementPolicyTest extends TestCase
{
    public function testImmediatelyEndsTheWindowAtTheDemotion(): void
    {
        $policy = RetirementPolicy::immediately();

        self::assertSame(RetirementKind::Immediately, $policy->kind);
        self::assertEquals(KeyTest::at('11:00'), $policy->windowEndsAt(KeyRingTest::previous(1)));
    }

    public function testAfterEndsTheWindowAfterIt(): void
    {
        $policy = RetirementPolicy::after(new DateInterval('PT2H'));

        self::assertSame(RetirementKind::After, $policy->kind);
        self::assertEquals(new DateInterval('PT2H'), $policy->window);
        self::assertEquals(KeyTest::at('13:00'), $policy->windowEndsAt(KeyRingTest::previous(1)));
    }

    public function testAnEmptyWindowIsAccepted(): void
    {
        self::assertEquals(KeyTest::at('11:00'), RetirementPolicy::after(new DateInterval('PT0S'))->windowEndsAt(KeyRingTest::previous(1)));
    }

    public function testAfterRewrapWaitsForItsWindowToo(): void
    {
        $policy = RetirementPolicy::afterRewrap(new DateInterval('PT1H'));

        self::assertSame(RetirementKind::AfterRewrap, $policy->kind);
        self::assertEquals(KeyTest::at('12:00'), $policy->windowEndsAt(KeyRingTest::previous(1)));
        self::assertEquals(KeyTest::at('11:00'), RetirementPolicy::afterRewrap()->windowEndsAt(KeyRingTest::previous(1)));
    }

    public function testForeverNeverEndsIt(): void
    {
        $policy = RetirementPolicy::forever();

        self::assertSame(RetirementKind::Forever, $policy->kind);
        self::assertNull($policy->window);
        self::assertNull($policy->windowEndsAt(KeyRingTest::previous(1)));
    }

    public function testAWindowIsNotNegative(): void
    {
        $window = new DateInterval('PT1S');
        $window->invert = 1;

        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIs('The retirement window is not negative.');

        RetirementPolicy::after($window);
    }

    public function testARewrapWindowIsNotNegative(): void
    {
        $window = new DateInterval('PT1S');
        $window->invert = 1;

        $this->expectException(InvalidConfiguration::class);

        RetirementPolicy::afterRewrap($window);
    }
}
