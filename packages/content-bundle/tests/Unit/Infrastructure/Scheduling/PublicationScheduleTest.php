<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Unit\Infrastructure\Scheduling;

use DateTimeImmutable;
use Override;
use Phil\ContentBundle\Application\ContentManager;
use Phil\ContentBundle\Application\Publication\ApprovedDrafts;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Application\Publication\PublicationMarkingStore;
use Phil\ContentBundle\Application\Publication\PublicationWorkflow;
use Phil\ContentBundle\Application\Publication\ScheduledPublication;
use Phil\ContentBundle\Domain\Draft\ApprovedDraft;
use Phil\ContentBundle\Domain\Exception\ContentNotFound;
use Phil\ContentBundle\Domain\Exception\DraftChanged;
use Phil\ContentBundle\Domain\Exception\InvalidContent;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Infrastructure\Doctrine\ContentRoots;
use Phil\ContentBundle\Infrastructure\Scheduling\PublicationReferences;
use Phil\ContentBundle\Infrastructure\Scheduling\PublicationSubjects;
use Phil\ContentBundle\Infrastructure\Scheduling\ScheduledTransitionsPublicationSchedule;
use Phil\ContentBundle\Infrastructure\Workflow\ApprovedDraftGuard;
use Phil\ContentBundle\Tests\Unit\Fixture\InMemoryContents;
use Phil\ContentBundle\Tests\Unit\Fixture\InMemoryScheduledTransitions;
use Phil\ContentBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\Article;
use Phil\Resource\ResourceReference;
use Phil\ScheduledTransitionsBundle\Application\Scheduler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Workflow\TransitionBlocker;

#[CoversClass(ContentManager::class)]
#[CoversClass(PublicationReferences::class)]
#[CoversClass(PublicationSubjects::class)]
#[CoversClass(ScheduledTransitionsPublicationSchedule::class)]
#[CoversClass(ScheduledPublication::class)]
#[CoversClass(ApprovedDrafts::class)]
#[CoversClass(ApprovedDraft::class)]
#[CoversClass(ApprovedDraftGuard::class)]
#[CoversClass(Publication::class)]
#[CoversClass(PublicationMarkingStore::class)]
final class PublicationScheduleTest extends TestCase
{
    private InMemoryContents $contents;

    private InMemoryScheduledTransitions $transitions;

    private ContentReference $news;

    #[Override]
    protected function setUp(): void
    {
        $this->contents = new InMemoryContents();
        $this->transitions = new InMemoryScheduledTransitions();
        $this->news = $this->contents->manager->create('example', 'fr', ['excerptTitle' => 'Ouverture']);
    }

    public function testAPublicationIsNamedByItsKindItsIdentifierAndItsLocale(): void
    {
        $references = new PublicationReferences(['news']);
        $resource = $references->referenceOf(Publication::of(ContentReference::of('news', '42'), 'fr_CA'));

        self::assertSame('news:42@fr_CA', $resource->toString());

        $publication = $references->publicationOf($resource);
        self::assertNotNull($publication);
        self::assertTrue($publication->reference->equals(ContentReference::of('news', '42')));
        self::assertSame('fr_CA', $publication->locale->value);
    }

    public function testTheKindsAreReadFromTheRoots(): void
    {
        $references = PublicationReferences::fromRoots(ContentRoots::fromClassNames([Article::class]));
        $key = ContentRoots::fromClassNames([Article::class])->resourceKeys()[0];

        self::assertNotNull($references->publicationOf(ResourceReference::of($key, '1@fr')));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notPublications(): iterable
    {
        yield 'another kind' => ['page', '42@fr'];
        yield 'no locale' => ['example', '42'];
        yield 'two locales' => ['example', '42@fr@en'];
        yield 'a malformed identifier' => ['example', '4 2@fr'];
        yield 'a malformed locale' => ['example', '42@f'];
    }

    #[DataProvider('notPublications')]
    public function testWhatIsNotAPublicationIsLeftToOtherResolvers(string $key, string $id): void
    {
        $resource = ResourceReference::of($key, $id);
        $this->scheduler()->schedule($resource, 'publish', new DateTimeImmutable('2026-12-03 08:00 UTC'));

        self::assertNull($this->subjects()->resolve($resource));
    }

    public function testTheResolverHandsThePublicationBackWithTheDraftApprovedForItsPendingPublish(): void
    {
        $subjects = $this->subjects();
        $schedule = $this->schedule();
        $publication = Publication::of($this->news, 'fr');
        $resource = new PublicationReferences(['example'])->referenceOf($publication);

        self::assertEquals($publication, $subjects->resolve($resource));

        $schedule->schedule($publication, 'unpublish', new DateTimeImmutable('2026-12-01 08:00 UTC'));
        self::assertEquals($publication, $subjects->resolve($resource), 'Taking offline needs no approved draft.');
        self::assertSame([], $this->contents->approvedDrafts->approved);

        $schedule->schedule($publication, 'publish', new DateTimeImmutable('2026-12-02 08:00 UTC'));
        $approved = $subjects->resolve($resource);
        self::assertEquals($publication->approving($this->contents->manager->draftRevision($this->news, 'fr')), $approved);
        self::assertInstanceOf(Publication::class, $approved);
        $subjects->saved($approved);

        $this->transitions->pendingFor($resource)[1]->cancel();
        self::assertEquals($publication, $subjects->resolve($resource), 'The approval ends with its transition.');
        $this->scheduler()->schedule($resource, 'publish', new DateTimeImmutable('2026-12-03 08:00 UTC'));
        self::assertEquals($publication, $subjects->resolve($resource), 'It is not the approval of another one.');
    }

    public function testThePublicationIsScheduledRescheduledAndCancelled(): void
    {
        $schedule = $this->schedule();
        $publication = Publication::of($this->news, 'fr');
        $other = Publication::of($this->news, 'en');

        $schedule->schedule($publication, 'unpublish', new DateTimeImmutable('2026-12-31 23:00 UTC'));
        $schedule->schedule($publication, 'publish', new DateTimeImmutable('2026-12-02 08:00 UTC'));
        $schedule->schedule($publication, 'publish', new DateTimeImmutable('2026-12-01 08:00 UTC'));

        $pending = $schedule->pending($publication);
        self::assertSame(['publish', 'unpublish'], array_map(static fn (ScheduledPublication $planned): string => $planned->transition, $pending));
        self::assertSame('2026-12-01 08:00', $pending[0]->dueAt->format('Y-m-d H:i'));
        self::assertSame([], $schedule->pending($other));

        self::assertSame(1, $schedule->cancel($publication, 'unpublish'));
        self::assertArrayHasKey('fr', $this->contents->approvedDrafts->approved[$this->news->toString()]);
        self::assertSame(1, $schedule->cancel($publication, 'publish'));
        self::assertSame([], $schedule->pending($publication));
        self::assertSame([$this->news->toString() => []], $this->contents->approvedDrafts->approved);

        $schedule->schedule($publication, 'publish', new DateTimeImmutable('2026-12-01 08:00 UTC'));
        self::assertSame(1, $schedule->cancel($publication));
        self::assertSame([$this->news->toString() => []], $this->contents->approvedDrafts->approved);
    }

    public function testAPublishScheduledWithoutApprovalIsHandedBackAsItIs(): void
    {
        $publication = Publication::of($this->news, 'fr');
        $resource = new PublicationReferences(['example'])->referenceOf($publication);
        $this->scheduler()->schedule($resource, 'publish', new DateTimeImmutable('2026-12-03 08:00 UTC'));

        self::assertEquals($publication, $this->subjects()->resolve($resource));
        self::assertFalse(new ScheduledPublication('publish', new DateTimeImmutable('2026-12-03 08:00 UTC'))->draftChanged);
    }

    public function testDeletingTheContentForgetsTheApprovedDrafts(): void
    {
        $this->schedule()->schedule(Publication::of($this->news, 'fr'), 'publish', new DateTimeImmutable('2026-12-01 08:00 UTC'));

        $this->contents->manager->delete($this->news);

        self::assertSame([], $this->contents->approvedDrafts->approved);
    }

    public function testADraftChangedSinceItWasScheduledIsToldAndApprovedBySchedulingAgain(): void
    {
        $schedule = $this->schedule();
        $publication = Publication::of($this->news, 'fr');
        $schedule->schedule($publication, 'unpublish', new DateTimeImmutable('2026-12-31 23:00 UTC'));
        $schedule->schedule($publication, 'publish', new DateTimeImmutable('2026-12-01 08:00 UTC'));

        $changed = static fn (): array => array_map(static fn (ScheduledPublication $planned): bool => $planned->draftChanged, $schedule->pending($publication));

        self::assertSame([false, false], $changed());
        $this->contents->manager->edit($this->news, 'fr', ['excerptTitle' => 'Autre']);
        self::assertSame([true, false], $changed());

        $schedule->schedule($publication, 'publish', new DateTimeImmutable('2026-12-01 08:00 UTC'));
        self::assertSame([false, false], $changed());
    }

    public function testAPublicationOfAnotherRevisionIsNotScheduled(): void
    {
        $schedule = $this->schedule();
        $publication = Publication::of($this->news, 'fr')->approving($this->contents->manager->draftRevision($this->news, 'fr'));
        $schedule->schedule($publication, 'publish', new DateTimeImmutable('2026-12-01 08:00 UTC'));
        $this->contents->manager->edit($this->news, 'fr', ['excerptTitle' => 'Autre']);
        $locked = \count($this->contents->roots->locked);

        try {
            $schedule->schedule($publication, 'publish', new DateTimeImmutable('2026-12-05 08:00 UTC'));
            self::fail('The publication was scheduled.');
        } catch (DraftChanged) {
            self::assertSame('2026-12-01', $schedule->pending($publication)[0]->dueAt->format('Y-m-d'));
            self::assertCount($locked + 1, $this->contents->roots->locked);
        }

        $schedule->schedule($publication, 'unpublish', new DateTimeImmutable('2026-12-05 08:00 UTC'));
        self::assertCount(2, $schedule->pending($publication), 'Taking offline does not depend on the draft.');
    }

    public function testAContentThatDoesNotExistIsNotScheduledForPublication(): void
    {
        $this->expectException(ContentNotFound::class);

        $this->schedule()->schedule(Publication::of(ContentReference::of('example', '99'), 'fr'), 'publish', new DateTimeImmutable('2026-12-01 08:00 UTC'));
    }

    public function testTheGuardOfTheWorkflowRefusesAnotherDraft(): void
    {
        $manager = $this->contents->manager;
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(ApprovedDraftGuard::EVENT, new ApprovedDraftGuard($this->approved()));

        $workflow = PublicationWorkflow::create(new PublicationMarkingStore($manager), $dispatcher);
        $any = Publication::of($this->news, 'fr');
        $approved = $any->approving($manager->draftRevision($this->news, 'fr'));

        self::assertTrue($workflow->can($approved, 'publish'));
        $manager->edit($this->news, 'fr', ['excerptTitle' => 'Autre']);
        self::assertTrue($workflow->can($any, 'publish'));
        self::assertFalse($workflow->can($approved, 'publish'));
        self::assertSame(['The draft changed since its publication was approved.'], array_map(static fn (TransitionBlocker $blocker): string => $blocker->getMessage(), iterator_to_array($workflow->buildTransitionBlockerList($approved, 'publish'))));

        // Without the guard, the publication itself refuses.
        $this->expectException(DraftChanged::class);
        PublicationWorkflow::create(new PublicationMarkingStore($manager))->apply($approved, 'publish');
    }

    public function testOnlyPublishingAndUnpublishingAreScheduled(): void
    {
        $this->expectException(InvalidContent::class);
        $this->expectExceptionMessageIs('A publication is scheduled to "publish" or to "unpublish", not to "remove_draft".');

        $this->schedule()->schedule(Publication::of(ContentReference::of('news', '42'), 'fr'), 'remove_draft', new DateTimeImmutable('2026-12-01 08:00 UTC'));
    }

    public function testTheMessageCutsALongTransitionByCharacters(): void
    {
        $this->expectException(InvalidContent::class);
        $this->expectExceptionMessageIs('A publication is scheduled to "publish" or to "unpublish", not to "'.str_repeat('é', 64).'".');

        $this->schedule()->schedule(Publication::of(ContentReference::of('news', '42'), 'fr'), str_repeat('é', 70), new DateTimeImmutable('2026-12-01 08:00 UTC'));
    }

    private function schedule(): ScheduledTransitionsPublicationSchedule
    {
        return new ScheduledTransitionsPublicationSchedule($this->scheduler(), new PublicationReferences(['example']), $this->approved());
    }

    private function subjects(): PublicationSubjects
    {
        return new PublicationSubjects(new PublicationReferences(['example']), $this->transitions, $this->approved());
    }

    private function scheduler(): Scheduler
    {
        return new Scheduler($this->transitions, [], new MockClock('2026-11-11 12:00 UTC'));
    }

    private function approved(): ApprovedDrafts
    {
        return new ApprovedDrafts($this->contents->roots, $this->contents->revisions, $this->contents->approvedDrafts, $this->contents->transaction);
    }
}
