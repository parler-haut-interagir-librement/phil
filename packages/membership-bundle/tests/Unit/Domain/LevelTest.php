<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Tests\Unit\Domain;

use Phil\MembershipBundle\Domain\Exception\MembershipRefused;
use Phil\MembershipBundle\Domain\Level\LevelCatalog;
use Phil\MembershipBundle\Domain\Level\MembershipLevel;
use Phil\MembershipBundle\Domain\Level\Term;
use Phil\MembershipBundle\Tests\Unit\Support\Levels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MembershipLevel::class)]
#[CoversClass(LevelCatalog::class)]
#[CoversClass(MembershipRefused::class)]
final class LevelTest extends TestCase
{
    public function testALevelHasDefaults(): void
    {
        $level = new MembershipLevel('basic', Term::anniversary(12));

        self::assertSame(['basic', 0, null, true, false, 0, [], [], []], [$level->code, $level->graceDays, $level->uses, $level->parallelUse, $level->transferable, $level->attachedMembers, $level->quotas, $level->offers, $level->products]);
    }

    public function testTheGracePeriodFollowsTheEnd(): void
    {
        self::assertEquals(Levels::at('2027-07-10 14:30'), Levels::individual()->graceEnd(Levels::at('2027-06-10 14:30')));
        self::assertEquals(Levels::at('2027-06-10'), Levels::honorary()->graceEnd(Levels::at('2027-06-10')));
    }

    public function testALevelOpensItsQuotasAndProducts(): void
    {
        $family = Levels::family();

        self::assertSame(2, $family->quota('guest-tickets'));
        self::assertNull($family->quota('bookings'));
        self::assertTrue($family->opens('family-picnic'));
        self::assertFalse($family->opens('family'));
        self::assertTrue($family->paidBy('family-monthly'));
        self::assertFalse($family->paidBy('individual-yearly'));
    }

    /**
     * @return iterable<string, array{callable(): MembershipLevel, string}>
     */
    public static function invalid(): iterable
    {
        yield 'an empty code' => [static fn (): MembershipLevel => new MembershipLevel('', Term::lifetime()), 'its code is 1 to 64 lowercase letters, digits, dots, dashes or underscores'];
        yield 'capitals' => [static fn (): MembershipLevel => new MembershipLevel('Gold', Term::lifetime()), 'its code is 1 to 64 lowercase letters, digits, dots, dashes or underscores'];
        yield 'a leading dash' => [static fn (): MembershipLevel => new MembershipLevel('-gold', Term::lifetime()), 'its code is 1 to 64 lowercase letters, digits, dots, dashes or underscores'];
        yield 'a trailing line' => [static fn (): MembershipLevel => new MembershipLevel("gold\n", Term::lifetime()), 'its code is 1 to 64 lowercase letters, digits, dots, dashes or underscores'];
        yield 'too long' => [static fn (): MembershipLevel => new MembershipLevel(str_repeat('a', 65), Term::lifetime()), 'its code is 1 to 64 lowercase letters, digits, dots, dashes or underscores'];
        yield 'a negative grace' => [static fn (): MembershipLevel => new MembershipLevel('gold', Term::lifetime(), graceDays: -1), 'its grace period lasts 0 to 366 days'];
        yield 'a grace over a year' => [static fn (): MembershipLevel => new MembershipLevel('gold', Term::lifetime(), graceDays: 367), 'its grace period lasts 0 to 366 days'];
        yield 'no use' => [static fn (): MembershipLevel => new MembershipLevel('gold', Term::lifetime(), uses: 0), 'it serves at least one use'];
        yield 'negative attached members' => [static fn (): MembershipLevel => new MembershipLevel('gold', Term::lifetime(), attachedMembers: -1), 'it attaches no negative number of members'];
        yield 'a negative quota' => [static fn (): MembershipLevel => new MembershipLevel('gold', Term::lifetime(), quotas: ['a' => 1, 'b' => -1]), 'a quota is zero or more'];
    }

    /**
     * @param callable(): MembershipLevel $level
     */
    #[DataProvider('invalid')]
    public function testAnInvalidLevelIsRefused(callable $level, string $why): void
    {
        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('is invalid: '.$why.'.');

        $level();
    }

    public function testTheBoundsAreAccepted(): void
    {
        $level = new MembershipLevel('a', Term::lifetime(), graceDays: 366, uses: 1, quotas: ['a' => 0]);
        $long = new MembershipLevel(str_repeat('a', 64), Term::lifetime(), graceDays: 0, attachedMembers: 0);

        self::assertSame([366, 1, 0], [$level->graceDays, $level->uses, $level->quota('a')]);
        self::assertSame(64, \strlen($long->code));
        self::assertSame('a1_.-', new MembershipLevel('a1_.-', Term::lifetime())->code);
    }

    public function testTheCatalogFindsLevels(): void
    {
        $catalog = Levels::catalog();

        self::assertSame('family', $catalog->get('family')->code);
        self::assertSame('pass', $catalog->find('pass')?->code);
        self::assertNull($catalog->find('gold'));
        self::assertSame('family', $catalog->paidBy('family-monthly')?->code);
        self::assertNull($catalog->paidBy('newsletter'));
        self::assertSame(['individual', 'family'], $catalog->opening('members-tee'));
        self::assertSame([], $catalog->opening('poster'));
    }

    public function testAnUnknownLevelIsRefused(): void
    {
        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('No membership level is known as "gold".');

        Levels::catalog()->get('gold');
    }
}
