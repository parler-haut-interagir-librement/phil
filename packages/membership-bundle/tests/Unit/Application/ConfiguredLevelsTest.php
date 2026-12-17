<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Tests\Unit\Application;

use Phil\MembershipBundle\Application\ConfiguredLevels;
use Phil\MembershipBundle\Domain\Exception\MembershipRefused;
use Phil\MembershipBundle\Domain\Level\Term;
use Phil\MembershipBundle\Domain\Level\TermKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfiguredLevels::class)]
final class ConfiguredLevelsTest extends TestCase
{
    public function testTheConfigurationIsReadIntoLevels(): void
    {
        $catalog = ConfiguredLevels::catalog([
            'family' => $this->level(['term' => 'fixed', 'months' => 6, 'anchor' => '09-15', 'grace_days' => 30, 'uses' => 4, 'parallel_use' => false, 'transferable' => true, 'attached_members' => 3, 'quotas' => ['guests' => 2], 'offers' => ['family-yearly'], 'products' => ['picnic']]),
            'yearly' => $this->level(['months' => 24]),
            'honorary' => $this->level(['term' => 'lifetime']),
        ]);
        $family = $catalog->get('family');

        self::assertEquals(Term::fixed(6, 9, 15), $family->term);
        self::assertSame([30, 4, false, true, 3, ['guests' => 2], ['family-yearly'], ['picnic']], [$family->graceDays, $family->uses, $family->parallelUse, $family->transferable, $family->attachedMembers, $family->quotas, $family->offers, $family->products]);
        self::assertEquals(Term::anniversary(24), $catalog->get('yearly')->term);
        self::assertSame(TermKind::Lifetime, $catalog->get('honorary')->term->kind);
    }

    public function testAnOfferPaysOneLevel(): void
    {
        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('The membership level "b" is invalid: the offer "yearly" already pays the level "a".');

        ConfiguredLevels::catalog(['a' => $this->level(['offers' => ['yearly']]), 'b' => $this->level(['offers' => ['monthly', 'yearly']])]);
    }

    /**
     * @return iterable<string, array{array{term?: string, months?: int, anchor?: string, grace_days?: int, uses?: int|null, parallel_use?: bool, transferable?: bool, attached_members?: int, quotas?: array<string, int>, offers?: list<string>, products?: list<string>}, string}>
     */
    public static function invalidTerms(): iterable
    {
        yield 'an unknown kind' => [['term' => 'weekly'], '"weekly" is none of anniversary, fixed or lifetime'];
        yield 'an anchor without a day' => [['term' => 'fixed', 'anchor' => '09'], 'the anchor "09" is not a month and a day, as "09-01"'];
        yield 'an anchor in another format' => [['term' => 'fixed', 'anchor' => '9-1'], 'the anchor "9-1" is not a month and a day, as "09-01"'];
        yield 'an anchor with a trailing line' => [['term' => 'fixed', 'anchor' => "09-01\n"], "the anchor \"09-01\n\" is not a month and a day, as \"09-01\""];
        yield 'an anchor after a date' => [['term' => 'fixed', 'anchor' => '2026-09-01'], 'the anchor "2026-09-01" is not a month and a day, as "09-01"'];
    }

    /**
     * @param array{term?: string, months?: int, anchor?: string, grace_days?: int, uses?: int|null, parallel_use?: bool, transferable?: bool, attached_members?: int, quotas?: array<string, int>, offers?: list<string>, products?: list<string>} $term
     */
    #[DataProvider('invalidTerms')]
    public function testAnInvalidTermIsRefused(array $term, string $why): void
    {
        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('The term of a membership is invalid: '.$why.'.');

        ConfiguredLevels::catalog(['a' => $this->level($term)]);
    }

    /**
     * @param array{term?: string, months?: int, anchor?: string, grace_days?: int, uses?: int|null, parallel_use?: bool, transferable?: bool, attached_members?: int, quotas?: array<string, int>, offers?: list<string>, products?: list<string>} $level
     *
     * @return array{term: string, months: int, anchor: string, grace_days: int, uses: int|null, parallel_use: bool, transferable: bool, attached_members: int, quotas: array<string, int>, offers: list<string>, products: list<string>}
     */
    private function level(array $level): array
    {
        return [...['term' => 'anniversary', 'months' => 12, 'anchor' => '01-01', 'grace_days' => 0, 'uses' => null, 'parallel_use' => true, 'transferable' => false, 'attached_members' => 0, 'quotas' => [], 'offers' => [], 'products' => []], ...$level];
    }
}
