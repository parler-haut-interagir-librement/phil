<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Command;

use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Infrastructure\Scheduling\PublicationReferences;
use Phil\ContentExpiry\Command\RunExpiryCommand;
use Phil\ContentExpiry\Event\ExpiryBlocked;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Rule\ExpiryRule;
use Phil\ContentExpiry\Tests\Functional\ExpiryTestCase;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use Phil\ScheduledTransitionsBundle\Application\Scheduler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(RunExpiryCommand::class)]
final class RunExpiryCommandTest extends ExpiryTestCase
{
    public function testTheDailyRunSaysWhatItDid(): void
    {
        $late = ['remindAt' => World::at('2027-02-01'), 'nextReviewAt' => World::at('2027-02-02')];
        $this->keep(new ExpiryRecord(Publication::of($this->online('article', 'en'), 'en'), ...$late));
        $this->keep(new ExpiryRecord(Publication::of($this->online('procedure', 'en'), 'en'), ...$late));
        $this->keep(new ExpiryRecord(World::page(kind: 'article')));
        $embargoed = $this->written('article', 'fr');
        $this->keep(new ExpiryRecord(Publication::of($embargoed, 'fr'), visibleFrom: World::at('2027-04-01')));

        $tester = $this->tester();
        self::assertSame(0, $tester->execute(['--limit' => 1], ['capture_stderr_separately' => true]));
        self::assertSame([
            '1 records of deleted contents closed.',
            '0 missed expiries and 1 missed publications planned again.',
            '1 reminders sent, 0 failed.',
        ], $this->lines($tester->getDisplay()));
        self::assertSame('', $tester->getErrorOutput());

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('1 reminders sent, 0 failed.', $tester->getDisplay());
        self::assertStringNotContainsString('followed', $tester->getDisplay());
    }

    public function testContentsAlreadyOnlineAreFollowedOnRequest(): void
    {
        $procedure = Publication::of($this->online('procedure', 'en', 'fr'), 'fr');
        $this->written('procedure', 'fr_CA');
        $this->online('article', 'en');
        $this->entityManager()->getConnection()->executeStatement('DELETE FROM phil_content_expiry');
        $this->clock()->modify('+1 day');

        $tester = $this->tester();
        self::assertSame(0, $tester->execute(['--track' => true]));
        self::assertStringContainsString('3 contents followed.', $tester->getDisplay());
        self::assertEquals(self::at('2027-08-29 12:00:00 UTC'), $this->record($procedure)->nextReviewAt);

        $this->clock()->modify('+1 day');
        $tester->execute(['--track' => true]);
        self::assertSame(1, $this->record($procedure)->revision);
    }

    #[TestWith([0, 2])]
    #[TestWith([1, 0])]
    #[TestWith([1000, 0])]
    #[TestWith([1001, 2])]
    public function testTheLimitHasBounds(int $limit, int $code): void
    {
        $tester = $this->tester();

        self::assertSame($code, $tester->execute(['--limit' => $limit], ['capture_stderr_separately' => true]));
        self::assertSame(2 === $code, str_contains($tester->getErrorOutput(), 'The limit is from 1 to 1000.'));
        self::assertSame(2 === $code, '' === $tester->getDisplay());
    }

    /**
     * What failed is due again; the code of the run tells whoever watches it.
     */
    public function testAFailureIsTold(): void
    {
        $this->keep(new ExpiryRecord(Publication::of($this->online('article', 'en'), 'en'), remindAt: World::at('2027-02-01'), nextReviewAt: World::at('2027-02-02')));
        $this->announcements()->fails = true;
        $tester = $this->tester();

        self::assertSame(1, $tester->execute([]));
        self::assertStringContainsString('0 reminders sent, 1 failed.', $tester->getDisplay());
    }

    public function testAMissedExpiryIsAWarning(): void
    {
        $page = Publication::of($this->online('article', 'en'), 'en');
        $this->keep(new ExpiryRecord($page, expiresAt: World::at('2027-03-01 12:00:00'), action: 'unpublish', blockedReason: 'Refused.'));
        $tester = $this->tester();

        self::assertSame(0, $tester->execute([], ['capture_stderr_separately' => true]));
        self::assertStringContainsString('1 contents could not expire at their date.', $tester->getErrorOutput());
        self::assertStringContainsString('1 missed expiries and 0 missed publications planned again.', $tester->getDisplay());
        self::assertSame('Refused.', $this->announcements()->of(ExpiryBlocked::class)[0]->reason ?? null);

        // The team was not told: the run fails.
        $this->service(Scheduler::class)->cancel($this->service(PublicationReferences::class)->referenceOf($page));
        $this->announcements()->fails = true;
        self::assertSame(1, $tester->execute([]));
    }

    public function testAContentThatCannotBeFollowedStopsNoOther(): void
    {
        $world = new World(new ExpiryRule('page', expiresAfterDays: 10));
        $world->online('en');
        $world->online('fr');
        $world->plans->refuses = true;

        $tester = $this->alone($world);

        self::assertSame(1, $tester->execute(['--track' => true], ['capture_stderr_separately' => true]));
        self::assertSame(2, substr_count($tester->getErrorOutput(), 'It is in a batch.'));
        self::assertSame(['0 contents followed.', '0 records of deleted contents closed.', '0 missed expiries and 0 missed publications planned again.', '0 reminders sent, 0 failed.'], $this->lines($tester->getDisplay()));

        $world->plans->refuses = false;
        self::assertSame(0, $tester->execute(['--track' => true]));
        self::assertSame('2 contents followed.', $this->lines($tester->getDisplay())[0] ?? null);
    }

    /**
     * None makes up for another.
     */
    #[TestWith([true, false])]
    #[TestWith([false, true])]
    public function testEveryFailureCounts(bool $refused, bool $unannounced): void
    {
        $world = new World(new ExpiryRule('page', expiresAfterDays: 10));
        $world->online();
        $world->store->save(new ExpiryRecord($world->online(id: '2'), trackedAt: World::at('2027-01-01'), remindAt: World::at('2027-02-01'), nextReviewAt: World::at('2027-02-02'), expiresAt: World::at('2027-04-01'), action: 'mark'));
        $world->announced->fails = true;

        if ($unannounced) {
            $world->store->save(new ExpiryRecord($world->online(id: '3'), trackedAt: World::at('2027-01-01'), expiresAt: World::at('2027-02-01'), action: 'mark'));
        }

        $world->plans->refuses = $refused;
        $tester = $this->alone($world);

        self::assertSame(1, $tester->execute(['--track' => $refused]));
        self::assertStringContainsString('0 reminders sent, 1 failed.', $tester->getDisplay());
        self::assertSame($unannounced, str_contains($tester->getDisplay(), '1 missed expiries'));
        self::assertSame($refused, str_contains($tester->getDisplay(), 'It is in a batch.'));
    }

    public function testAHundredRemindersUnlessTold(): void
    {
        self::assertNotNull(self::$kernel);

        self::assertSame(100, new Application(self::$kernel)->find('phil:content-expiry:run')->getDefinition()->getOption('limit')->getDefault());
    }

    /**
     * The command over records in memory.
     */
    private function alone(World $world): CommandTester
    {
        $application = new \Symfony\Component\Console\Application();
        $application->addCommand(new RunExpiryCommand($world->expiration, $world->missedDates, $world->reminders, $world->planner, $world->site, $world->rules));

        return new CommandTester($application->find('phil:content-expiry:run'));
    }

    private function tester(): CommandTester
    {
        self::assertNotNull(self::$kernel);

        return new CommandTester(new Application(self::$kernel)->find('phil:content-expiry:run'));
    }

    /**
     * @return list<string>
     */
    private function lines(string $display): array
    {
        return array_values(array_filter(array_map(trim(...), explode("\n", $display)), static fn (string $line): bool => '' !== $line));
    }

    public function testWhatTheTeamMustSeeIsAWarning(): void
    {
        $world = new World();
        $world->store->save(new ExpiryRecord($world->draft(), visibleFrom: World::at('2027-02-01')));
        $world->store->save(new ExpiryRecord($world->draft('fr'), visibleFrom: World::at('2027-04-01')));
        $world->store->save(new ExpiryRecord($world->online(id: '2'), remindAt: World::at('2027-02-01'), nextReviewAt: World::at('2027-02-02'), reminderFailures: 4));
        $world->announced->fails = true;

        $tester = $this->alone($world);

        self::assertSame(1, $tester->execute([], ['capture_stderr_separately' => true]));
        self::assertStringContainsString('0 missed expiries and 2 missed publications planned again.', $tester->getDisplay());
        self::assertStringContainsString('1 contents were not published at the end of their embargo.', $tester->getErrorOutput());
        self::assertStringContainsString('1 reminders failed too many times: they are not tried any more.', $tester->getErrorOutput());

        self::assertSame(0, $tester->execute([], ['capture_stderr_separately' => true]));
        self::assertSame('', $tester->getErrorOutput());
    }
}
