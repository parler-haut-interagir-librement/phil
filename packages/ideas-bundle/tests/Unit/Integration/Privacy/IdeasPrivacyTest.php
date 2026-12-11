<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Integration\Privacy;

use Phil\IdeasBundle\Integration\Privacy\IdeasPrivacy;
use Phil\IdeasBundle\Tests\Unit\Fixture\World;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(IdeasPrivacy::class)]
final class IdeasPrivacyTest extends TestCase
{
    public function testTheMemberIsForgottenAndTheReportStaysTheSameOnASecondRun(): void
    {
        $world = new World();
        $theirs = $world->idea('bob');
        $other = $world->idea('ana');
        $world->supports->support('bob', $other->id());
        $eraser = new IdeasPrivacy($world->maintenance);

        $report = $eraser->erase(DataSubject::fromString('bob'));

        self::assertSame('ideas', $eraser->module()->value);
        self::assertSame('ghost', $world->fresh($theirs)->author());
        self::assertSame(0, $world->fresh($other)->supports());
        self::assertNull($world->repository->support($other->id(), 'bob'));
        self::assertSame([
            'phil_ideas_support' => 'deleted',
            'phil_ideas_idea.author' => 'pseudonymised',
            'phil_ideas_update.author' => 'pseudonymised',
            'phil_ideas_idea.responded_by' => 'pseudonymised',
            'phil_ideas_consultation.opened_by' => 'pseudonymised',
            'phil_ideas_consultation.closed_by' => 'pseudonymised',
        ], array_map(static fn (ErasureEffect $effect): string => $effect->value, $report->effects));
        self::assertEquals($report, $eraser->erase(DataSubject::fromString('bob')));
    }

    public function testASubjectThatCannotBeAMemberHasNothingHere(): void
    {
        $world = new World();
        $idea = $world->idea('ana');

        $report = new IdeasPrivacy($world->maintenance)->erase(DataSubject::fromString('ana@example.org'));

        self::assertSame('ana', $world->fresh($idea)->author());
        self::assertSame('ideas', $report->module->value);
    }
}
