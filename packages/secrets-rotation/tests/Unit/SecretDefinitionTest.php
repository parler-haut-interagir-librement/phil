<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Unit;

use DateInterval;
use Phil\SecretsRotation\Exception\InvalidConfiguration;
use Phil\SecretsRotation\Exception\InvalidStep;
use Phil\SecretsRotation\Generator\RandomBytes;
use Phil\SecretsRotation\Interval;
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\RetirementPolicy;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotation\SecretDefinition;
use Phil\SecretsRotation\Store\InMemoryKeyRingStore;
use Phil\SecretsRotation\Tests\Fixtures\FrozenClock;
use Phil\SecretsRotation\Tests\Fixtures\ScriptedRewrap;
use Phil\SecretsRotation\Tests\Fixtures\ScriptedTester;
use Phil\SecretsRotation\Tests\Fixtures\SequenceGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecretDefinition::class)]
#[CoversClass(Interval::class)]
final class SecretDefinitionTest extends TestCase
{
    /**
     * @return iterable<string, array{RetirementPolicy, string|null, string, bool}>
     */
    public static function rates(): iterable
    {
        yield 'twenty-three previous keys held' => [RetirementPolicy::after(new DateInterval('PT24H')), 'PT1H', 'PT0S', true];
        yield 'a second into the last one' => [RetirementPolicy::after(new DateInterval('PT23H1S')), 'PT1H', 'PT0S', true];
        yield 'one less' => [RetirementPolicy::after(new DateInterval('PT23H')), 'PT1H', 'PT0S', false];
        yield 'the propagation slows the rotations' => [RetirementPolicy::after(new DateInterval('PT24H')), 'PT1H', 'PT1H', false];
        yield 'twice the window' => [RetirementPolicy::after(new DateInterval('PT45H1S')), 'PT1H', 'PT1H', true];
        yield 'twice the window, one less' => [RetirementPolicy::after(new DateInterval('PT45H')), 'PT1H', 'PT1H', false];
        yield 'at once' => [RetirementPolicy::immediately(), 'PT1H', 'PT0S', false];
        yield 'on demand' => [RetirementPolicy::after(new DateInterval('P90D')), null, 'PT0S', false];
        yield 'kept forever' => [RetirementPolicy::forever(), null, 'PT0S', false];
    }

    #[DataProvider('rates')]
    public function testAWindowLongerThanTheRotationsAllowFillsTheRing(RetirementPolicy $retirement, ?string $maxAge, string $propagation, bool $fills): void
    {
        $definition = new SecretDefinition('app', $retirement, null === $maxAge ? null : new DateInterval($maxAge), new DateInterval($propagation));
        self::assertSame($fills, $definition->outrunsRetirement());

        $clock = new FrozenClock();
        $rotator = new Rotator(new Inventory($definition), new InMemoryKeyRingStore(), $clock);
        $refused = false;

        for ($hour = 0; $hour < 100; ++$hour) {
            try {
                $rotator->advance('app');
            } catch (InvalidStep) {
                $refused = true;
            }

            $clock->advance('+1 hour');
        }

        self::assertSame($fills, $refused, 'the rotations stop as foretold');
    }

    public function testASecretKeptForeverIsNotWarnedAbout(): void
    {
        self::assertFalse(new SecretDefinition('app', RetirementPolicy::forever(), new DateInterval('P1D'))->outrunsRetirement());
    }

    public function testADefinitionHasSafeDefaults(): void
    {
        $definition = new SecretDefinition('kernel.secret', RetirementPolicy::immediately());

        self::assertSame('kernel.secret', $definition->name);
        self::assertNull($definition->maxAge);
        self::assertEquals(new DateInterval('PT0S'), $definition->propagation);
        self::assertInstanceOf(RandomBytes::class, $definition->generator);
        self::assertSame(32, \strlen($definition->generator->generate()));
        self::assertSame('', $definition->impact);
        self::assertFalse($definition->placement);
        self::assertSame([], $definition->testers);
        self::assertNull($definition->rewrap);
    }

    public function testADefinitionKeepsWhatItIsGiven(): void
    {
        $generator = new SequenceGenerator();
        $tester = new ScriptedTester();
        $rewrap = new ScriptedRewrap();
        $definition = new SecretDefinition(
            'totp-seeds',
            RetirementPolicy::afterRewrap(),
            new DateInterval('P90D'),
            new DateInterval('PT10M'),
            $generator,
            str_repeat('é', 1000),
            true,
            [$tester],
            $rewrap,
        );

        self::assertEquals(new DateInterval('P90D'), $definition->maxAge);
        self::assertEquals(new DateInterval('PT10M'), $definition->propagation);
        self::assertSame($generator, $definition->generator);
        self::assertTrue($definition->placement);
        self::assertSame([$tester], $definition->testers);
        self::assertSame($rewrap, $definition->rewrap);
    }

    #[DataProvider('names')]
    public function testANameIsAlsoAFileName(string $name, bool $accepted): void
    {
        if (!$accepted) {
            $this->expectException(InvalidConfiguration::class);
            $this->expectExceptionMessageIs(\sprintf('A secret name is 1 to 64 lower-case letters, digits, dots, dashes and underscores, starting with a letter or a digit; got "%s".', $name));
        }

        self::assertSame($name, new SecretDefinition($name, RetirementPolicy::immediately())->name);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function names(): iterable
    {
        yield 'letters' => ['app', true];
        yield 'digits' => ['42', true];
        yield 'dots, dashes and underscores' => ['a.b-c_d', true];
        yield '64 characters' => [str_repeat('a', 64), true];
        yield '65 characters' => [str_repeat('a', 65), false];
        yield 'empty' => ['', false];
        yield 'a leading dot' => ['.app', false];
        yield 'a slash' => ['a/b', false];
        yield 'upper case' => ['App', false];
        yield 'a trailing newline' => ["app\n", false];
    }

    public function testANameIsCheckedFromOutside(): void
    {
        SecretDefinition::checkName('app');

        $this->expectException(InvalidConfiguration::class);

        SecretDefinition::checkName('../app');
    }

    public function testTheMaximalAgeIsLongerThanZero(): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIs('The maximal age of secret "app" is longer than zero.');

        new SecretDefinition('app', RetirementPolicy::immediately(), new DateInterval('PT0S'));
    }

    public function testAMaximalAgeOfOneSecondIsAccepted(): void
    {
        self::assertEquals(new DateInterval('PT1S'), new SecretDefinition('app', RetirementPolicy::immediately(), new DateInterval('PT1S'))->maxAge);
    }

    public function testThePropagationDelayIsNotNegative(): void
    {
        $delay = new DateInterval('PT1S');
        $delay->invert = 1;

        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIs('The propagation delay of secret "app" is not negative.');

        new SecretDefinition('app', RetirementPolicy::immediately(), propagation: $delay);
    }

    public function testTheImpactHolds1000CharactersAtMost(): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIs('The impact of secret "app" is UTF-8 text of 1000 characters at most.');

        new SecretDefinition('app', RetirementPolicy::immediately(), impact: str_repeat('é', 1001));
    }

    public function testTheImpactIsUtf8(): void
    {
        $this->expectException(InvalidConfiguration::class);

        new SecretDefinition('app', RetirementPolicy::immediately(), impact: "\xff");
    }

    public function testTheImpactMayRunOnSeveralLines(): void
    {
        self::assertSame("Signs out.\nLinks expire.\n", new SecretDefinition('app', RetirementPolicy::immediately(), impact: "Signs out.\nLinks expire.\n")->impact);
    }

    public function testARetirementAfterARewrapReadsWhatRemains(): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIs('Secret "app" retires after a rewrap: give it the RewrapProgressInterface that reads what remains.');

        new SecretDefinition('app', RetirementPolicy::afterRewrap());
    }
}
