<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Application;

use Phil\IdeasBundle\Application\IdeaBox;
use Phil\IdeasBundle\Application\Ideas;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Event\IdeaDeleted;
use Phil\IdeasBundle\Domain\Event\IdeaRevised;
use Phil\IdeasBundle\Domain\Event\IdeaSubmitted;
use Phil\IdeasBundle\Domain\Exception\ActionNotAllowed;
use Phil\IdeasBundle\Domain\Exception\IdeaNotFound;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\IdeasBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Ideas::class)]
#[CoversClass(IdeaBox::class)]
final class IdeasTest extends TestCase
{
    use AssertsThrown;

    public function testAnIdeaIsSubmittedOpenWithoutSupports(): void
    {
        $world = new World();
        $idea = $world->ideas->submit('ana', 'product', '  A dark theme for the editor  ', 'Easier on the eyes.');

        self::assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $idea->id());
        self::assertSame('ana', $world->fresh($idea)->author());
        self::assertSame('A dark theme for the editor', $world->fresh($idea)->title());
        self::assertSame(IdeaStatus::Open, $world->fresh($idea)->status());
        self::assertSame(0, $world->fresh($idea)->supports());
        self::assertEquals($world->clock->now(), $world->fresh($idea)->keyRefreshedAt());
        self::assertGreaterThan($world->clock->now(), $world->fresh($idea)->keyRefreshUntil());

        $events = $world->events->all();
        self::assertEquals([new IdeaSubmitted($idea->id(), 'product', 'ana')], $events);
    }

    public function testThePolicyRefusesASubmission(): void
    {
        $world = new World();

        self::assertThrown(ActionNotAllowed::class, 'This board takes no ideas.', static fn (): Idea => $world->ideas->submit('ana', 'closed', 'A dark theme for the editor', 'Text.'));
        self::assertThrown(ActionNotAllowed::class, 'You may not submit.', static fn (): Idea => $world->ideas->submit('muted', 'product', 'A dark theme for the editor', 'Text.'));
        self::assertThrown(InvalidIdea::class, 'A member', static fn (): Idea => $world->ideas->submit('ana@example.com', 'product', 'A dark theme for the editor', 'Text.'));
        self::assertThrown(InvalidIdea::class, 'A board key', static fn (): Idea => $world->ideas->submit('ana', ' ', 'A dark theme for the editor', 'Text.'));
        self::assertSame([], $world->events->all());
    }

    public function testTheAuthorRevisesWhileOpenAndAModeratorAfter(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->events->clear();

        $revised = $world->ideas->revise('ana', $idea->id(), 'A darker theme for the editor', 'Darker.');

        self::assertSame('A darker theme for the editor', $revised->title());
        self::assertSame('Darker.', $world->fresh($idea)->body());
        self::assertEquals($world->clock->now(), $world->fresh($idea)->editedAt());
        self::assertEquals([new IdeaRevised($idea->id())], $world->events->all());

        self::assertThrown(ActionNotAllowed::class, 'Only its author or a moderator revises an idea.', static fn (): Idea => $world->ideas->revise('bob', $idea->id(), 'A darker theme for the editor', 'Mine.'));

        $world->statuses->change('mod', $idea->id(), IdeaStatus::Planned);
        self::assertThrown(ActionNotAllowed::class, 'Its author revises an idea while it is open; a moderator, after.', static fn (): Idea => $world->ideas->revise('ana', $idea->id(), 'A darker theme for the editor', 'Again.'));

        $world->ideas->revise('mod', $idea->id(), 'The dark theme for the editor', 'By the moderator.');
        self::assertSame('By the moderator.', $world->fresh($idea)->body());
    }

    public function testAMergedIdeaIsNotRevised(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->merges->merge('mod', $idea->id(), $world->idea('bob')->id());

        self::assertThrown(ActionNotAllowed::class, 'The idea was merged into another.', static fn (): Idea => $world->ideas->revise('mod', $idea->id(), 'A darker theme for the editor', 'Text.'));
    }

    public function testTheAuthorDeletesWhileOpen(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->supports->support('bob', $idea->id());
        $world->statuses->respond('mod', $idea->id(), 'We will look.');
        $world->events->clear();

        self::assertThrown(ActionNotAllowed::class, 'Only its author or a moderator deletes an idea.', static fn () => $world->ideas->delete('bob', $idea->id()));

        $world->ideas->delete('ana', $idea->id());

        self::assertNull($world->repository->find($idea->id()));
        self::assertNull($world->repository->support($idea->id(), 'bob'));
        self::assertSame([], $world->repository->updatesOf($idea->id(), 10, 0));
        self::assertEquals([new IdeaDeleted($idea->id(), 'product')], $world->events->all());
        self::assertThrown(IdeaNotFound::class, 'No idea "'.$idea->id().'".', static fn (): Idea => $world->ideas->get($idea->id()));
    }

    public function testAModeratorDeletesAfterTheIdeaLeftOpen(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->statuses->change('mod', $idea->id(), IdeaStatus::UnderReview);

        self::assertThrown(ActionNotAllowed::class, 'Its author deletes an idea while it is open; a moderator, after.', static fn () => $world->ideas->delete('ana', $idea->id()));

        $world->ideas->delete('mod', $idea->id());
        self::assertNull($world->repository->find($idea->id()));
    }

    public function testAnIdeaThatDuplicatesPointToIsKept(): void
    {
        $world = new World();
        $into = $world->idea();
        $duplicate = $world->idea('bob');
        $world->merges->merge('mod', $duplicate->id(), $into->id());

        self::assertThrown(ActionNotAllowed::class, 'Duplicates were merged into this idea', static fn () => $world->ideas->delete('mod', $into->id()));

        $world->ideas->delete('mod', $duplicate->id());
        $world->ideas->delete('mod', $into->id());
        self::assertNull($world->repository->find($into->id()));
    }

    public function testAnIdeaOfAnOpenConsultationIsNotDeleted(): void
    {
        $world = new World();
        $first = $world->idea();
        $second = $world->idea('bob');
        $world->consultations->open('mod', 'product', 'Which first?', [$first->id(), $second->id()]);

        self::assertThrown(ActionNotAllowed::class, 'An idea of an open consultation is not deleted.', static fn () => $world->ideas->delete('ana', $first->id()));
    }

    public function testShowFollowsAMergeOneStep(): void
    {
        $world = new World();
        $into = $world->idea();
        $duplicate = $world->idea('bob');
        $older = $world->idea('cy');
        $world->merges->merge('mod', $older->id(), $duplicate->id());
        $world->merges->merge('mod', $duplicate->id(), $into->id());

        self::assertSame($into->id(), $world->ideas->show($older->id())->id());
        self::assertSame($into->id(), $world->ideas->show($duplicate->id())->id());
        self::assertSame($into->id(), $world->ideas->show($into->id())->id());
        self::assertSame($older->id(), $world->ideas->get($older->id())->id());
        self::assertSame(IdeaStatus::Merged, $world->ideas->get($older->id())->status());
    }

    public function testAnUnknownIdea(): void
    {
        $world = new World();

        self::assertThrown(IdeaNotFound::class, 'No idea "01JKA00000000000000000000A".', static fn (): Idea => $world->ideas->show('01JKA00000000000000000000A'));
        self::assertThrown(InvalidIdea::class, 'The idea identifier is a ULID', static fn (): Idea => $world->ideas->get('nope'));
    }
}
