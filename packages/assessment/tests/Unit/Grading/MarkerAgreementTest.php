<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Grading;

use Phil\Assessment\Grading\Disagreement;
use Phil\Assessment\Grading\MarkerAgreement;
use Phil\Assessment\Score\Decimal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MarkerAgreement::class)]
#[CoversClass(Disagreement::class)]
final class MarkerAgreementTest extends TestCase
{
    public function testExactAgreementOnTheCopiesBothMarked(): void
    {
        // Twenty copies: sixteen marked twice, twelve of them alike; four await their second mark.
        $first = [];
        $second = [];

        foreach (range(1, 20) as $number) {
            $copy = \sprintf('c%02d', $number);
            $first[$copy] = Decimal::fromInt($number % 4);

            if ($number <= 16) {
                $second[$copy] = Decimal::fromInt($number <= 12 ? $number % 4 : 9);
            }
        }

        $agreement = MarkerAgreement::of($first, $second);

        self::assertSame(16, $agreement->comparable());
        self::assertCount(12, $agreement->agreed);
        self::assertSame('75', $agreement->percent()?->toString());
        self::assertSame(['c13', 'c14', 'c15', 'c16'], array_map(static fn (Disagreement $disagreement): string => $disagreement->copy, $agreement->disagreements));
        self::assertSame(['1', '9'], [$agreement->disagreements[0]->first->toString(), $agreement->disagreements[0]->second->toString()]);
        self::assertSame(['c17', 'c18', 'c19', 'c20'], $agreement->awaiting);
    }

    public function testCopiesFollowTheirIdentifiersFromEitherMarker(): void
    {
        $agreement = MarkerAgreement::of(['b' => Decimal::of('2.5'), 'a' => Decimal::of('3')], ['9' => Decimal::of('1'), 'b' => Decimal::of('2.50'), '10' => Decimal::of('1')]);

        self::assertSame(['b'], $agreement->agreed);
        self::assertSame(['10', '9', 'a'], $agreement->awaiting);
        self::assertSame('100', $agreement->percent()?->toString());
        self::assertSame('33.333333', MarkerAgreement::of(['a' => Decimal::zero(), 'b' => Decimal::zero(), 'c' => Decimal::zero()], ['a' => Decimal::zero(), 'b' => Decimal::of('1'), 'c' => Decimal::of('1')])->percent()?->toString());
    }

    public function testNoShareWhileNoCopyHasBothMarks(): void
    {
        $agreement = MarkerAgreement::of(['a' => Decimal::zero()], []);

        self::assertSame(0, $agreement->comparable());
        self::assertNull($agreement->percent());
        self::assertSame(['a'], $agreement->awaiting);
    }
}
