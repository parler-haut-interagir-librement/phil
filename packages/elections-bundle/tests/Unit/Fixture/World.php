<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Phil\ElectionsBundle\Application\Ballots;
use Phil\ElectionsBundle\Application\Candidacies;
use Phil\ElectionsBundle\Application\ElectionCycle;
use Phil\ElectionsBundle\Application\ElectionDesk;
use Phil\ElectionsBundle\Application\ElectionMaintenance;
use Phil\ElectionsBundle\Application\ElectionPages;
use Phil\ElectionsBundle\Application\Elections;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Domain\Repository\ElectionRepository;
use Phil\ElectionsBundle\Domain\ValueObject\Schedule;
use Phil\ElectionsBundle\Infrastructure\Memory\InMemoryElectionRepository;
use Phil\ElectionsBundle\Infrastructure\Policy\ConfiguredElectionPolicy;
use Phil\ElectionsBundle\Infrastructure\Poll\ElectionPollPolicy;
use Phil\Poll\Counting\ChoiceCount;
use Phil\Poll\CountingMethods;
use Phil\PollBundle\Application\DefaultPollPolicy;
use Phil\PollBundle\Application\Polls;
use Phil\PollBundle\Domain\Counting\MeekStv;
use Phil\PollBundle\Infrastructure\Memory\InMemoryPollRepository;
use Phil\PollBundle\Infrastructure\Memory\InMemoryVoteRepository;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Symfony\Component\Clock\MockClock;

/**
 * The elections and the polls over memory stores, a mock clock, a dispatcher that records the events and a lot drawn
 * from a fixed seed. "boss" manages every scope; "mod" manages the scope "forum"; "judge" scrutinizes every election.
 * The schedule: nominations from 5 to 10 December 2026, a primary on the 11th when asked for, ballot from the 12th to
 * the 15th. Without `$dispatch`, the
 * services of the elections are given no dispatcher.
 */
final readonly class World
{
    public ElectionRepository $store;

    public InMemoryPollRepository $pollStore;

    public InMemoryVoteRepository $voteStore;

    public MockClock $clock;

    public Dispatcher $events;

    public ElectionDesk $desk;

    public Polls $polls;

    public Elections $elections;

    public ElectionCycle $cycle;

    public Candidacies $candidacies;

    public Ballots $ballots;

    public ElectionPages $pages;

    public ElectionMaintenance $maintenance;

    public function __construct(?ElectionRepository $store = null, int $maxCandidacies = 100, int $seed = 42, bool $dispatch = true)
    {
        $this->store = $store ?? new InMemoryElectionRepository();
        $this->pollStore = new InMemoryPollRepository();
        $this->voteStore = new InMemoryVoteRepository();
        $this->clock = new MockClock('2026-12-04 10:00:00 UTC');
        $this->events = new Dispatcher();
        $this->desk = new ElectionDesk($this->store, new ConfiguredElectionPolicy(['boss'], ['forum' => ['mod']], ['judge']));
        $this->polls = new Polls($this->pollStore, $this->voteStore, $this->clock, new ElectionPollPolicy(new DefaultPollPolicy(), $this->desk), new CountingMethods([new MeekStv(), new ChoiceCount()]), $this->events);
        $events = $dispatch ? $this->events : null;
        $this->elections = new Elections($this->desk, $this->polls, $this->clock, $events);
        $this->cycle = new ElectionCycle($this->desk, $this->polls, $this->clock, new Randomizer(new Mt19937($seed)), $events);
        $this->candidacies = new Candidacies($this->desk, $this->clock, $maxCandidacies, $events);
        $this->ballots = new Ballots($this->desk, $this->polls);
        $this->pages = new ElectionPages($this->desk, $this->polls);
        $this->maintenance = new ElectionMaintenance($this->desk);
    }

    /**
     * With `$primary`, a primary from the 11th that keeps three finalists.
     */
    public static function schedule(string $votingCloses = '2026-12-15 18:00:00 UTC', bool $primary = false): Schedule
    {
        return Schedule::of(
            new DateTimeImmutable('2026-12-05 00:00:00 UTC'),
            new DateTimeImmutable('2026-12-10 00:00:00 UTC'),
            new DateTimeImmutable('2026-12-12 00:00:00 UTC'),
            new DateTimeImmutable($votingCloses),
            $primary ? new DateTimeImmutable('2026-12-11 00:00:00 UTC') : null,
            $primary ? 3 : null,
        );
    }

    /**
     * A draft of the scope "forum", created by "boss".
     *
     * @param list<string> $questions
     */
    public function draft(int $seats = 2, array $questions = ['Why do you stand?', 'How many hours a week?'], bool $anonymous = true, bool $primary = false): Election
    {
        return $this->elections->create('boss', 'forum', 'Moderators 2027', $seats, self::schedule(primary: $primary), 'Two seats to fill.', $questions, $anonymous);
    }

    /**
     * An announced election whose nominations are open.
     *
     * @param list<string> $questions
     */
    public function nominating(int $seats = 2, array $questions = ['Why do you stand?', 'How many hours a week?'], bool $anonymous = true, bool $primary = false): Election
    {
        $election = $this->draft($seats, $questions, $anonymous, $primary);
        $this->elections->announce('boss', $election->id());

        return $this->at('2026-12-05 00:00:00', $election->id());
    }

    /**
     * An election whose ballot is open, with these members standing in the order given.
     *
     * @param list<string> $members
     *
     * @return array{Election, list<Candidacy>}
     */
    public function voting(array $members = ['ann', 'bob', 'cat', 'dan'], int $seats = 2, bool $anonymous = true): array
    {
        $election = $this->nominating($seats, anonymous: $anonymous);
        $candidacies = [];

        foreach ($members as $member) {
            $this->clock->modify('+1 minute');
            $candidacies[] = $this->candidacies->stand($member, $election->id(), ucfirst($member));
        }

        return [$this->at('2026-12-12 00:00:00', $election->id()), $candidacies];
    }

    /**
     * An election whose primary is open, keeping three finalists of these members standing in the order given.
     *
     * @param list<string> $members
     *
     * @return array{Election, list<Candidacy>}
     */
    public function primary(array $members = ['ann', 'bob', 'cat', 'dan', 'eve'], bool $anonymous = true): array
    {
        $election = $this->nominating(anonymous: $anonymous, primary: true);
        $candidacies = [];

        foreach ($members as $member) {
            $this->clock->modify('+1 minute');
            $candidacies[] = $this->candidacies->stand($member, $election->id(), ucfirst($member));
        }

        return [$this->at('2026-12-11 00:00:00', $election->id()), $candidacies];
    }

    /**
     * Sets the clock and moves the election along its schedule.
     */
    public function at(string $instant, string $electionId): Election
    {
        $this->clock->modify($instant.' UTC');

        return $this->cycle->advance($electionId);
    }
}
