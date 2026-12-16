<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\ElectionsBundle\Domain\Repository\ElectionRepository;
use Phil\ElectionsBundle\Infrastructure\Memory\InMemoryElectionRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryElectionRepository::class)]
final class InMemoryElectionRepositoryTest extends RepositoryContract
{
    private InMemoryElectionRepository $store;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryElectionRepository();
    }

    #[Override]
    protected function store(): ElectionRepository
    {
        return $this->store;
    }

    #[Override]
    protected function refresh(): void
    {
    }

    public function testAReadIsACopy(): void
    {
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $this->store->insert($election);
        $this->store->addCandidacy($election, $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00'));

        self::assertNotSame($this->store->find(self::E1), $this->store->find(self::E1));
        self::assertNotSame($election, $this->store->find(self::E1));
        self::assertNotSame($this->store->candidacy(self::C1), $this->store->candidacy(self::C1));
        self::assertNotSame($this->store->candidacyOf(self::E1, 'ann'), $this->store->candidacyOf(self::E1, 'ann'));
        self::assertNotSame($this->store->candidacies(self::E1)[0], $this->store->candidacies(self::E1)[0]);
        self::assertNotSame($this->store->ofScope('forum', 1, 0)[0], $this->store->find(self::E1));
    }

    public function testAKeptElectionIsACopy(): void
    {
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $this->store->insert($election);
        $election->announce(new DateTimeImmutable('2026-12-04 11:00:00 UTC'));

        self::assertSame('draft', $this->store->find(self::E1)?->phase()->value);

        $this->store->update($election);
        $election->openNominations(new DateTimeImmutable('2026-12-05 00:00:00 UTC'));

        $read = $this->store->find(self::E1);

        self::assertSame('scheduled', $read->phase()->value);
        self::assertNotSame($this->store->due(new DateTimeImmutable('2026-12-06 00:00:00 UTC'), 1)[0], $read);
    }

    public function testAKeptCandidacyIsACopy(): void
    {
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $this->store->insert($election);
        $candidacy = $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00');
        $this->store->addCandidacy($election, $candidacy);
        $candidacy->withdraw(new DateTimeImmutable('2026-12-05 11:00:00 UTC'));

        self::assertTrue($this->store->candidacy(self::C1)?->isStanding());

        $this->store->updateCandidacies($election, $candidacy);
        $candidacy->forget('ann', 'ghost', 'Ghost');
        $read = $this->store->candidacy(self::C1);

        self::assertSame('ann', $read->member());
    }

    public function testACandidacyWithTheIdentifierOfAnotherIsRefused(): void
    {
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $this->store->insert($election);
        $this->store->addCandidacy($election, $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00'));

        self::assertFalse($this->store->addCandidacy($election, $this->candidacy(self::C1, self::E1, 'bob', '2026-12-05 10:00:00')));
        self::assertSame(1, $election->revision());
    }

    public function testResetForgetsEverything(): void
    {
        $election = $this->election(self::E1, '2026-12-04 10:00:00');
        $this->store->insert($election);
        $this->store->addCandidacy($election, $this->candidacy(self::C1, self::E1, 'ann', '2026-12-05 10:00:00'));

        $this->store->reset();

        self::assertNull($this->store->find(self::E1));
        self::assertNull($this->store->candidacy(self::C1));
    }
}
