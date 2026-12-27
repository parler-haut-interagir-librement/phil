<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Tests\Unit\Application;

use Phil\IdentityClientBundle\Application\Identity\ActingParty;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ActingParty::class)]
final class ActingPartyTest extends TestCase
{
    public function testWithoutTheClaimTheUserActsForThemselves(): void
    {
        self::assertNull(ActingParty::fromClaims(['sub' => 'subject-1', 'may_act' => ['sub' => 'support']]));
        self::assertNull(ActingParty::fromClaims(['act' => null]));
    }

    public function testTheOutermostActorIsTheOneWhoActs(): void
    {
        $actor = ActingParty::fromClaims(['act' => ['sub' => 'support', 'iss' => 'https://desk.example.test', 'act' => ['sub' => 'earlier']]]);

        self::assertSame('support', $actor?->subject);
        self::assertSame('https://desk.example.test', $actor->issuer);
    }

    public function testTheIssuerMayBeLeftOut(): void
    {
        $actor = ActingParty::fromClaims(['act' => ['sub' => str_repeat('a', 255), 'iss' => '']]);

        self::assertSame(str_repeat('a', 255), $actor?->subject);
        self::assertNull($actor->issuer);
        self::assertNull(ActingParty::fromClaims(['act' => ['sub' => 'support', 'iss' => 7]])?->issuer);
    }

    #[DataProvider('unnamedActors')]
    public function testAClaimThatNamesNobodyStillSaysSomeoneActs(mixed $claim): void
    {
        $actor = ActingParty::fromClaims(['act' => $claim]);

        self::assertInstanceOf(ActingParty::class, $actor);
        self::assertNull($actor->subject);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unnamedActors(): iterable
    {
        yield 'a string' => ['support'];
        yield 'false' => [false];
        yield 'an empty object' => [[]];
        yield 'an empty subject' => [['sub' => '']];
        yield 'a number' => [['sub' => 7]];
        yield 'a subject too long' => [['sub' => str_repeat('a', 256)]];
    }
}
