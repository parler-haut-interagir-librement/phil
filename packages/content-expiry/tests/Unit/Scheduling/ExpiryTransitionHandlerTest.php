<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Scheduling;

use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Infrastructure\Scheduling\PublicationReferences;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Event\ContentExpired;
use Phil\ContentExpiry\Event\ExpiryClosed;
use Phil\ContentExpiry\Exception\ActionRefused;
use Phil\ContentExpiry\Record\ClosureReason;
use Phil\ContentExpiry\Scheduling\ExpiryTransitionHandler;
use Phil\ContentExpiry\Scheduling\SchedulerExpirySchedule;
use Phil\ContentExpiry\Tests\Functional\ExpiryTestCase;
use Phil\Resource\ResourceReference;
use Phil\ScheduledTransitionsBundle\Application\BatchEntry;
use Phil\ScheduledTransitionsBundle\Application\RunReport;
use Phil\ScheduledTransitionsBundle\Application\Scheduler;
use Phil\ScheduledTransitionsBundle\Domain\Model\ScheduledTransition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(ExpiryTransitionHandler::class)]
#[CoversClass(SchedulerExpirySchedule::class)]
final class ExpiryTransitionHandlerTest extends ExpiryTestCase
{
    #[TestWith(['mark', null])]
    #[TestWith(['unpublish', null])]
    #[TestWith(['move', 'archives'])]
    #[TestWith(['trash', null])]
    public function testEachActionIsAppliedAtItsSecond(string $action, ?string $target): void
    {
        $article = $this->online('article', 'en');
        $page = Publication::of($article, 'en');
        $this->planner()->expireAt('ada', $page, self::at('2027-04-01 UTC'), $action, $target);

        self::assertSame(0, $this->runAt('2027-03-31 23:59:59 UTC')->applied);
        self::assertNull($this->record($page)->expiredAt);
        self::assertEquals(new RunReport(applied: 1), $this->runAt('2027-04-01 00:00:00 UTC'));

        self::assertEquals(self::at('2027-04-01 UTC'), $this->record($page)->expiredAt);
        self::assertSame('trash' !== $action, $this->contents()->exists($article));
        self::assertEquals([new ContentExpired($page, $action, $target)], $this->announcements()->of(ContentExpired::class));
        self::assertSame(\in_array($action, ['mark', 'move'], true) ? 200 : 404, $this->request('/en/articles/secret')->getStatusCode());
    }

    /**
     * Without this handler, the publication of a deleted page fails until its attempts are spent, and nobody knows why.
     */
    #[TestWith(['publish'])]
    #[TestWith(['expire'])]
    public function testATransitionOfADeletedContentIsStaleAtOnce(string $transition): void
    {
        $article = $this->written('article', 'en');
        $page = Publication::of($article, 'en');
        'publish' === $transition ? $this->planner()->embargo('ada', $page, self::at('2027-04-01 UTC')) : $this->planner()->expireAt('ada', $page, self::at('2027-04-01 UTC'), 'mark');
        $this->contents()->delete($article);

        self::assertEquals(new RunReport(stale: 1), $this->runAt('2027-04-01 UTC'));

        self::assertSame([[$transition, 'stale', 'Content deleted: '.$article->toString().'@en no longer exists.']], $this->transitions());
        self::assertSame(ClosureReason::ContentDeleted, $this->record($page)->closure);
        self::assertCount(1, $this->announcements()->of(ExpiryClosed::class));
    }

    public function testADateMovedMeanwhileIsStale(): void
    {
        $page = Publication::of($this->online('article', 'en'), 'en');
        $this->planner()->expireAt('ada', $page, self::at('2027-04-01 UTC'), 'mark');
        $store = $this->service(ExpiryStore::class);
        $store->save($this->record($page)->expiring(null, null, null));

        self::assertEquals(new RunReport(stale: 1), $this->runAt('2027-04-01 UTC'));
        self::assertStringEndsWith('@en has nothing to expire now.', (string) $this->transitions()[0][2]);
    }

    /**
     * One content deleted undoes its batch; the other one is published by the next.
     */
    public function testABatchIsUndoneWhole(): void
    {
        $scheduler = $this->service(Scheduler::class);
        $references = $this->service(PublicationReferences::class);
        $kept = $this->written('article', 'en');
        $gone = $this->written('procedure', 'en');
        $scheduler->scheduleBatch('launch', self::at('2027-04-01 UTC'), ...array_map(static fn (ContentReference $content): BatchEntry => BatchEntry::of($references->referenceOf(Publication::of($content, 'en')), 'publish'), [$kept, $gone]));

        try {
            $this->planner()->embargo('ada', Publication::of($kept, 'en'), self::at('2027-05-01 UTC'));
            self::fail('A batch moves whole.');
        } catch (ActionRefused $actionRefused) {
            self::assertStringContainsString('is in the batch "launch"', $actionRefused->getMessage());
            self::assertNull($this->service(ExpiryStore::class)->find(Publication::of($kept, 'en')));
        }

        $this->contents()->delete($gone);
        self::assertEquals(new RunReport(stale: 2), $this->runAt('2027-04-01 UTC'));
        self::assertSame(404, $this->request('/en/articles/secret')->getStatusCode());
    }

    public function testATransitionOfAnotherResourceIsLeftToItsHandler(): void
    {
        $handler = $this->service(ExpiryTransitionHandler::class);
        $references = $this->service(PublicationReferences::class);
        $article = $references->referenceOf(Publication::of($this->online('article', 'en'), 'en'));

        self::assertTrue($handler->supports($article, 'expire'));
        self::assertFalse($handler->supports($article, 'publish'));
        self::assertFalse($handler->supports(ResourceReference::of('invoice', '1'), 'expire'));
        $handler->apply(ResourceReference::of('invoice', '1'), 'expire');
        self::assertSame([], $this->announcements()->heard);
    }

    public function testOnlyTheTransitionAskedForIsCancelled(): void
    {
        $schedule = $this->service(SchedulerExpirySchedule::class);
        $page = Publication::of($this->written('article', 'en'), 'en');
        $schedule->plan($page, 'publish', self::at('2027-04-01 UTC'));
        $schedule->plan($page, 'expire', self::at('2027-05-01 UTC'));
        $schedule->plan($page, 'expire', self::at('2027-06-01 UTC'));

        self::assertSame([true, true], [$schedule->isPlanned($page, 'publish'), $schedule->isPlanned($page, 'expire')]);
        $schedule->cancel($page, 'publish');
        self::assertSame([false, true], [$schedule->isPlanned($page, 'publish'), $schedule->isPlanned($page, 'expire')]);
        $schedule->plan($page, 'publish', self::at('2027-04-01 UTC'));
        $schedule->cancel($page);
        self::assertSame([false, false], [$schedule->isPlanned($page, 'publish'), $schedule->isPlanned($page, 'expire')]);
    }

    /**
     * @return list<array{string, string, string|null}>
     */
    private function transitions(): array
    {
        return array_map(static fn (ScheduledTransition $transition): array => [$transition->transition(), $transition->status()->value, $transition->lastError()], $this->entityManager()->getRepository(ScheduledTransition::class)->findAll());
    }
}
