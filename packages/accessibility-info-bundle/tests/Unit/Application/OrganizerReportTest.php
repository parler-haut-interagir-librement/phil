<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Tests\Unit\Application;

use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfo\Gap;
use Phil\AccessibilityInfoBundle\Application\NeedTally;
use Phil\AccessibilityInfoBundle\Application\OrganizerReport;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\AccessNeeds;
use Phil\AccessibilityInfoBundle\Tests\Unit\Fixture\Infos;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OrganizerReport::class)]
#[CoversClass(NeedTally::class)]
final class OrganizerReportTest extends TestCase
{
    public function testTheDeclaredNeedsAreCountedAgainstTheOffers(): void
    {
        $report = OrganizerReport::of(Infos::complete(), [
            'zoe' => AccessNeeds::of([Feature::QuebecSignLanguage, Feature::Braille], true),
            'ada' => AccessNeeds::of([Feature::QuebecSignLanguage, Feature::ServiceDogReliefArea]),
            'carl' => AccessNeeds::of([], false, 'A chair at the door'),
            'bob' => AccessNeeds::of([], false, 'Nothing else'),
        ]);

        self::assertSame([], $report->gaps);
        self::assertSame(1, $report->supportPersons);
        self::assertSame(['ada', 'bob', 'carl', 'zoe'], array_keys($report->participants));
        self::assertSame(
            [['lsq', 2, false, true], ['braille', 1, true, false], ['service-dog-relief-area', 1, false, false]],
            array_map(static fn (NeedTally $tally): array => [$tally->feature->value, $tally->participants, $tally->isUnmet(), $tally->answer->needsArranging()], $report->tallies),
        );
        self::assertSame([Feature::Braille], array_map(static fn (NeedTally $tally): Feature => $tally->feature, $report->unmet()));
    }

    public function testWithoutNeedsOnlyTheGapsAreLeft(): void
    {
        $report = OrganizerReport::of(Infos::empty(), []);

        self::assertContains(Gap::Map, $report->gaps);
        self::assertSame(Infos::empty()->gaps(), $report->gaps);
        self::assertSame([], $report->tallies);
        self::assertSame([], $report->unmet());
        self::assertSame(0, $report->supportPersons);
        self::assertSame([], $report->participants);
    }
}
