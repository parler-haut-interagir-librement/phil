<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Integration\Privacy;

use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\RoadmapBundle\Application\RoadmapMaintenance;
use Phil\RoadmapBundle\Domain\Model\IdeaLink;
use Phil\RoadmapBundle\Integration\Privacy\RoadmapPrivacy;
use Phil\RoadmapBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoadmapPrivacy::class)]
final class RoadmapPrivacyTest extends TestCase
{
    public function testTheMemberIsForgottenAndTheReportStaysTheSameOnASecondRun(): void
    {
        $world = new World();
        $item = $world->item();
        $idea = $world->idea();
        $world->links->link('ed', $item->id(), $idea->id());
        $eraser = new RoadmapPrivacy(new RoadmapMaintenance($world->desk));

        $report = $eraser->erase(DataSubject::fromString('ed'));

        self::assertSame('roadmap', $eraser->module()->value);
        self::assertSame('roadmap', $report->module->value);
        self::assertSame('deleted-member', $world->freshItem($item)->createdBy());
        self::assertSame(['deleted-member'], array_map(static fn (IdeaLink $link): string => $link->linkedBy(), $world->store->linksOf($item->id(), 1)));
        self::assertSame([
            'phil_roadmap_item.created_by' => 'pseudonymised',
            'phil_roadmap_link.linked_by' => 'pseudonymised',
        ], array_map(static fn (ErasureEffect $effect): string => $effect->value, $report->effects));
        self::assertEquals($report, $eraser->erase(DataSubject::fromString('ed')));
    }

    public function testASubjectThatCannotBeAMemberHasNothingHere(): void
    {
        $world = new World();
        $item = $world->item();

        $report = new RoadmapPrivacy(new RoadmapMaintenance($world->desk))->erase(DataSubject::fromString('ed@example.org'));

        self::assertSame('ed', $world->freshItem($item)->createdBy());
        self::assertSame('roadmap', $report->module->value);
    }
}
