<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Application;

use Phil\ElectionsBundle\Application\ElectionPages;
use Phil\ElectionsBundle\Domain\Exception\ActionNotAllowed;
use Phil\ElectionsBundle\Domain\Exception\ElectionNotFound;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ElectionsBundle\Tests\Unit\Fixture\World;
use Phil\PollBundle\Domain\ValueObject\PollOption;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ElectionPages::class)]
final class ElectionPagesTest extends TestCase
{
    use AssertsThrown;

    public function testADraftIsSeenByItsManagersOnly(): void
    {
        $world = new World();
        $draft = $world->draft();
        $world->clock->modify('+1 minute');
        $announced = $world->draft();
        $world->elections->announce('boss', $announced->id());

        self::assertSame([$announced->id(), $draft->id()], $this->ids($world->pages->ofScope('forum', 'mod')));
        self::assertSame([$announced->id(), $draft->id()], $this->ids($world->pages->ofScope('forum', 'boss')));
        self::assertSame([$announced->id()], $this->ids($world->pages->ofScope('forum', 'ann')));
        self::assertSame([$announced->id()], $this->ids($world->pages->ofScope('forum', null)));
        self::assertSame([], $world->pages->ofScope('help', 'mod'));
        self::assertSame([$announced->id()], $this->ids($world->pages->ofScope('forum', 'mod', 1)));
        self::assertSame([$draft->id()], $this->ids($world->pages->ofScope('forum', 'mod', 1, 1)));

        self::assertSame($draft->id(), $world->pages->election($draft->id(), 'mod')->id());
        self::assertSame($announced->id(), $world->pages->election($announced->id(), null)->id());
        self::assertThrown(ElectionNotFound::class, null, static fn (): Election => $world->pages->election($draft->id(), 'ann'));
        self::assertThrown(ElectionNotFound::class, null, static fn (): Election => $world->pages->election($draft->id(), null));
        self::assertThrown(ElectionNotFound::class, null, static fn (): array => $world->pages->candidacies($draft->id(), null));
    }

    public function testWhoManages(): void
    {
        $world = new World();
        $election = $world->nominating();
        $world->candidacies->stand('mod', $election->id(), 'Mod');

        self::assertTrue($world->pages->manages('boss', $election->id()));
        self::assertFalse($world->pages->manages('mod', $election->id()));
        self::assertFalse($world->pages->manages('ann', $election->id()));
        self::assertThrown(ElectionNotFound::class, null, static fn (): bool => $world->pages->manages('boss', '01JDRZ00000000000000000000'));
    }

    public function testAListingIsBounded(): void
    {
        $world = new World();

        self::assertThrown(InvalidElection::class, null, static fn (): array => $world->pages->ofScope('forum', null, 0));
        self::assertThrown(InvalidElection::class, null, static fn (): array => $world->pages->ofScope('forum', null, 201));
        self::assertThrown(InvalidElection::class, null, static fn (): array => $world->pages->ofScope('forum', null, 20, -1));
        self::assertThrown(InvalidElection::class, null, static fn (): array => $world->pages->ofScope('not a scope', null));
        self::assertThrown(InvalidElection::class, null, static fn (): array => $world->pages->ofScope('forum', 'a@b'));
        self::assertSame([], $world->pages->ofScope('forum', null, 200));
    }

    public function testTheCandidaciesWithTheirStatesAndTheBallotInItsOrder(): void
    {
        $world = new World();
        $election = $world->nominating();
        $ann = $world->candidacies->stand('ann', $election->id(), 'Ann');
        $world->clock->modify('+1 minute');
        $bob = $world->candidacies->stand('bob', $election->id(), 'Bob');
        $world->clock->modify('+1 minute');
        $cat = $world->candidacies->stand('cat', $election->id(), 'Cat');
        $world->clock->modify('+1 minute');
        $dan = $world->candidacies->stand('dan', $election->id(), 'Dan');
        $world->candidacies->withdraw('dan', $dan->id());

        self::assertSame([], $world->pages->ballot($election->id()));
        self::assertSame([$ann->id(), $bob->id(), $cat->id(), $dan->id()], $this->ids($world->pages->candidacies($election->id(), null)));
        self::assertSame($bob->id(), $world->pages->candidacyOf($election->id(), 'bob')?->id());
        self::assertNull($world->pages->candidacyOf($election->id(), 'eve'));

        $world->at('2026-12-12 00:00:00', $election->id());
        $ballot = $world->pages->ballot($election->id());
        $options = array_map(static fn (PollOption $option): string => $option->id, $world->polls->get((string) $world->store->find($election->id())?->pollId())->options());

        self::assertSame($options, $this->ids($ballot));
        self::assertEqualsCanonicalizing([$ann->id(), $bob->id(), $cat->id()], $this->ids($ballot));
    }

    public function testTheCountIsSeenByTheScrutineersOnceTheBallotClosesThenByEveryone(): void
    {
        $world = new World();
        [$election, [$ann, $bob, $cat]] = $world->voting(['ann', 'bob', 'cat']);
        $world->ballots->vote('eve', $election->id(), [$ann->id(), $bob->id()]);
        $world->ballots->vote('fay', $election->id(), [$bob->id()]);
        $world->ballots->vote('gus', $election->id(), [$cat->id()]);
        $world->ballots->vote('hal', $election->id(), [$ann->id()]);

        foreach (['judge', 'boss', null] as $viewer) {
            self::assertFalse($world->pages->maySeeCount($world->pages->election($election->id(), $viewer), $viewer));
            self::assertThrown(ActionNotAllowed::class, 'The count of this election is not yours to see yet.', static fn (): ?\Phil\PollBundle\Domain\Counting\Election => $world->pages->count($election->id(), $viewer));
        }

        $closed = $world->at('2026-12-15 18:00:00', $election->id());

        self::assertTrue($world->pages->maySeeCount($closed, 'judge'));
        self::assertFalse($world->pages->maySeeCount($closed, 'boss'));
        self::assertFalse($world->pages->maySeeCount($closed, null));
        self::assertSame([], $world->pages->elected($election->id()));

        $count = $world->pages->count($election->id(), 'judge');

        self::assertNotNull($count);
        self::assertSame(4, $count->ballots);
        self::assertSame(2, $count->seats);
        self::assertSame([$ann->id(), $bob->id()], $count->elected);

        $world->elections->publish('judge', $election->id());

        self::assertTrue($world->pages->maySeeCount($world->pages->election($election->id(), null), null));
        self::assertEquals($count, $world->pages->count($election->id(), null));
        self::assertSame([$ann->id(), $bob->id()], $this->ids($world->pages->elected($election->id())));
    }

    public function testAnAcclaimedElectionHasNoCount(): void
    {
        $world = new World();
        $election = $world->nominating();
        $ann = $world->candidacies->stand('ann', $election->id(), 'Ann');
        $world->at('2026-12-12 00:00:00', $election->id());

        self::assertNull($world->pages->count($election->id(), 'judge'));
        self::assertSame([], $world->pages->ballot($election->id()));

        $world->elections->publish('judge', $election->id());

        self::assertSame([$ann->id()], $this->ids($world->pages->elected($election->id())));
    }

    public function testACancelledElectionHasNoCount(): void
    {
        $world = new World();
        [$election] = $world->voting();
        $world->elections->cancel('boss', $election->id(), 'Stopped.');

        self::assertFalse($world->pages->maySeeCount($world->pages->election($election->id(), null), 'judge'));
    }

    /**
     * @param list<Election>|list<Candidacy> $items
     *
     * @return list<string>
     */
    private function ids(array $items): array
    {
        return array_map(static fn (Election|Candidacy $item): string => $item->id(), $items);
    }

    public function testTwentyElectionsAPageByDefault(): void
    {
        $world = new World();

        for ($i = 0; $i < 21; ++$i) {
            $world->draft();
        }

        self::assertCount(20, $world->pages->ofScope('forum', 'boss'));
    }

    public function testTheElectionsOfAScopeAreAList(): void
    {
        $world = new World();
        $first = $world->draft();
        $world->elections->announce('boss', $first->id());
        $world->clock->modify('+1 minute');
        $world->draft();
        $world->clock->modify('+1 minute');

        $last = $world->draft();
        $world->elections->announce('boss', $last->id());

        $read = $world->pages->ofScope('forum', null);

        self::assertSame([0, 1], array_keys($read));
        self::assertSame([$last->id(), $first->id()], array_map(static fn (Election $election): string => $election->id(), $read));
    }

    public function testNobodyIsElectedBeforeThePublication(): void
    {
        $world = new World();
        $election = $world->nominating();
        $world->candidacies->stand('ann', $election->id(), 'Ann');
        $world->at('2026-12-12 00:00:00', $election->id());

        self::assertSame([], $world->pages->elected($election->id()));
    }
}
