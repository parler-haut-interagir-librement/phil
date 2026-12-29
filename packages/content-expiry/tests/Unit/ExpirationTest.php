<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit;

use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Event\ContentExpired;
use Phil\ContentExpiry\Event\ExpiryClosed;
use Phil\ContentExpiry\Exception\ActionRefused;
use Phil\ContentExpiry\Exception\ContentGone;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Exception\NothingToExpire;
use Phil\ContentExpiry\Expiration;
use Phil\ContentExpiry\Record\ClosureReason;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Tests\Unit\Fixture\Interrupted;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(Expiration::class)]
#[CoversClass(ExpiryRecord::class)]
#[CoversClass(NothingToExpire::class)]
final class ExpirationTest extends TestCase
{
    public function testTheActionIsAppliedAtTheDate(): void
    {
        $world = new World();
        $page = $world->online();
        $world->store->save(self::due($page, 'unpublish', 'x', 'Refused.'));

        $world->expiration->expire($page);

        self::assertSame([['page:1@en', 'x']], $world->unpublish->done);
        self::assertEquals(World::at('2027-03-01 12:00:00'), $world->record()?->expiredAt);
        self::assertNull($world->record()?->blockedReason);
        // Nobody is asked to verify what readers no longer see.
        self::assertSame([null, null, null], $world->delays());
        self::assertEquals([new ContentExpired($page, 'unpublish', 'x')], $world->announced->events);
    }

    public function testAnActionThatLeavesTheContentOnlineLeavesItsVerification(): void
    {
        $world = new World();
        $page = $world->online();
        $world->store->save(self::due($page, 'move', 'archives'));

        $world->expiration->expire($page);

        self::assertSame([['page:1@en', 'archives']], $world->move->done);
        self::assertSame([null, '2027-02-01 00:00:00', '2027-02-02 00:00:00'], $world->delays());
    }

    #[DataProvider('nothingDue')]
    public function testNothingIsAppliedWithoutADateThatIsDue(?ExpiryRecord $record): void
    {
        $world = new World();
        $page = $world->online();

        if ($record instanceof ExpiryRecord) {
            $world->store->save($record);
        }

        try {
            $world->expiration->expire($page);
            self::fail('Nothing is due.');
        } catch (NothingToExpire $nothingToExpire) {
            self::assertSame('page:1@en has nothing to expire now.', $nothingToExpire->getMessage());
            self::assertSame([], $world->unpublish->done);
            self::assertSame([], $world->announced->events);
        }
    }

    /**
     * @return iterable<string, array{ExpiryRecord|null}>
     */
    public static function nothingDue(): iterable
    {
        $due = self::due(World::page(), 'unpublish');

        yield 'no record' => [null];

        yield 'a date taken away' => [$due->expiring(null, null, null)];

        yield 'a date moved' => [$due->expiring(World::at('2027-03-01 12:00:01'), 'unpublish', null)];

        yield 'an action already applied' => [$due->expired(World::at('2027-03-01'))];

        yield 'a closed record' => [$due->closed(World::at('2027-03-01'), ClosureReason::ContentDeleted)];

        yield 'no action' => [$due->expiring(World::at('2027-03-01'), null, null)];
    }

    /**
     * The message of any other error names files, servers or people: whoever plans a date reads a sentence that does not,
     * and the log has the error.
     */
    public function testAnUnexpectedErrorStaysInTheLog(): void
    {
        $world = new World();
        $page = $world->online();
        $world->store->save(self::due($page, 'unpublish'));
        $world->unpublish->fails = new RuntimeException('SQLSTATE[HY000] [2002] db.internal:3306 for ada@example.org');

        foreach ([1, 2] as $attempt) {
            try {
                $world->expiration->expire($page);
                self::fail('The action failed.');
            } catch (RuntimeException $runtimeException) {
                self::assertSame($world->unpublish->fails, $runtimeException);
            }

            self::assertSame(['An unexpected error stopped the action. The log has the details.', null, 2], [$world->record()?->blockedReason, $world->record()?->expiredAt, $world->record()?->revision]);
            self::assertCount($attempt, $world->logged->lines);
            self::assertSame(['error', 'The action of an expiry failed.', ['content' => 'page:1@en', 'action' => 'unpublish', 'exception' => $world->unpublish->fails]], $world->logged->lines[$attempt - 1]);
        }

        self::assertSame([], $world->announced->events);
        self::assertFalse($world->visibility->isVisible($page));

        $world->unpublish->fails = null;
        $world->expiration->expire($page);
        self::assertNull($world->record()?->blockedReason);
    }

    public function testAnActionThatIsRefusedLeavesItsReason(): void
    {
        $world = new World();
        $world->store->save(self::due($page = $world->online(), 'unpublish'));
        $world->unpublish->fails = ActionRefused::because("A draft\0 is in progress.");

        try {
            $world->expiration->expire($page);
            self::fail('The action was refused.');
        } catch (ActionRefused) {
            self::assertSame('A draft is in progress.', $world->record()?->blockedReason);
            self::assertSame([], $world->logged->lines);
        }
    }

    public function testWithoutALoggerAnUnexpectedErrorIsStillThrown(): void
    {
        $world = new World();
        $world->store->save(self::due($page = $world->online(), 'unpublish'));
        $world->unpublish->fails = new RuntimeException('SQLSTATE');

        $this->expectExceptionObject($world->unpublish->fails);
        new Expiration($world->store, $world->site, $world->plans, $world->actions, $world->clock, $world->announced)->expire($page);
    }

    public function testAnActionNoLongerOfferedLeavesItsReasonToo(): void
    {
        $world = new World();
        $world->store->save(self::due($page = $world->online(), 'archive'));

        try {
            $world->expiration->expire($page);
            self::fail('The action is not offered.');
        } catch (InvalidExpiry $invalidExpiry) {
            self::assertSame($invalidExpiry->getMessage(), $world->record()?->blockedReason);
        }
    }

    /**
     * Someone moves the date while its action runs: their date stands, whatever the action does.
     */
    #[TestWith([true])]
    #[TestWith([false])]
    public function testADateMovedMeanwhileStands(bool $fails): void
    {
        $world = new World();
        $page = $world->online();
        $world->store->save(self::due($page, 'unpublish'));
        $store = new Interrupted($world->store, static fn (ExpiryRecord $record): ExpiryRecord => $world->store->save($record->expiring(World::at('2028-01-01'), 'mark', null)), $fails ? 2 : 1);
        $world->unpublish->fails = $fails ? new RuntimeException('Refused.') : null;
        $expiration = new Expiration($store, $world->site, $world->plans, $world->actions, $world->clock, $world->announced);

        try {
            $expiration->expire($page);
            self::fail('The record changed.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($fails ? 'Refused.' : 'The expiry record of page:1@en changed in the meantime.', $runtimeException->getMessage());
            self::assertEquals(World::at('2028-01-01'), $world->record()?->expiresAt);
            self::assertNull($world->record()?->blockedReason);
        }
    }

    public function testAContentThatIsGoneDoesNotExpire(): void
    {
        $this->expectExceptionObject(ContentGone::named('page:1@en'));

        new World()->expiration->expire(World::page());
    }

    public function testTheRecordOfAContentThatIsGoneIsClosedOnce(): void
    {
        $world = new World();
        $page = World::page();
        $world->store->save(self::due($page, 'unpublish'));
        $world->plans->planned = ['page:1@en expire' => '', 'page:1@en publish' => '', 'page:1@fr publish' => ''];

        self::assertTrue($world->expiration->closeIfGone($page));
        self::assertTrue($world->expiration->closeIfGone($page));

        $record = $world->record();
        self::assertSame([ClosureReason::ContentDeleted, 2], [$record?->closure, $record?->revision]);
        self::assertSame('closure.content_deleted', $record?->closure?->translationKey());
        self::assertEquals(World::at('2027-03-01 12:00:00'), $record->closedAt);
        self::assertSame(['page:1@fr publish' => ''], $world->plans->planned);
        self::assertEquals([new ExpiryClosed($page, ClosureReason::ContentDeleted)], $world->announced->events);
    }

    /**
     * The scheduler is applying the transition: it must stay planned until it is classed.
     */
    public function testTheRunThatFindsItGoneKeepsItsPlan(): void
    {
        $world = new World();
        $world->plans->planned = ['page:1@en publish' => ''];

        self::assertTrue($world->expiration->closeIfGone(World::page(), cancelPlans: false));
        self::assertSame(['page:1@en publish' => ''], $world->plans->planned);
        self::assertTrue($world->record()?->isClosed());
    }

    public function testAContentThatIsThereIsNotClosed(): void
    {
        $world = new World();
        $page = $world->draft();
        $world->store->save(new ExpiryRecord($page));

        self::assertFalse($world->expiration->closeIfGone($page));
        self::assertSame(1, $world->record()?->revision);
    }

    #[TestWith([0])]
    #[TestWith([100])]
    #[TestWith([101])]
    public function testEveryContentThatIsGoneIsClosed(int $count): void
    {
        $world = new World();
        $world->store->save(new ExpiryRecord($world->online(id: 'there')));

        for ($id = 0; $id < $count; ++$id) {
            $world->store->save(new ExpiryRecord(World::page(id: (string) $id)));
        }

        self::assertSame($count, $world->expiration->closeGone());
        self::assertSame(0, $world->expiration->closeGone());
        self::assertCount($count, $world->announced->events);
        self::assertCount(1, $world->store->openAfter(null, 1000));
    }

    /**
     * The scheduler closes one at the same moment: the others are closed all the same.
     */
    public function testARecordClosedMeanwhileStopsNoOther(): void
    {
        $world = new World();
        $world->store->save(new ExpiryRecord(World::page()));
        $world->store->save(new ExpiryRecord(World::page('fr')));

        $store = new Interrupted($world->store, static fn (ExpiryRecord $record): ExpiryRecord => $world->store->save($record), 1);

        self::assertSame(1, new Expiration($store, $world->site, $world->plans, $world->actions, $world->clock, $world->announced)->closeGone());
        self::assertTrue($world->record(World::page('fr'))?->isClosed());
    }

    private static function due(Publication $page, string $action, ?string $target = null, ?string $reason = null): ExpiryRecord
    {
        return new ExpiryRecord($page, remindAt: World::at('2027-02-01'), nextReviewAt: World::at('2027-02-02'), expiresAt: World::at('2027-03-01 12:00:00'), action: $action, target: $target, blockedReason: $reason);
    }
}
