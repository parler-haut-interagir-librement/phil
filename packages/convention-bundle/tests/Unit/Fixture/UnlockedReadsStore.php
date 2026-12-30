<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Fixture;

use Override;
use Phil\ConventionBundle\Domain\Contract\ProgrammeStore;
use Phil\ConventionBundle\Domain\ValueObject\Room;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Domain\ValueObject\SignUp;
use Phil\ConventionBundle\Domain\ValueObject\Slot;

/**
 * A store that behaves like MySQL or PostgreSQL at their usual isolation: what a transaction reads is not locked, so a
 * process that reads the seats while another is about to take the last one sees it free.
 *
 * SQLite would serialise the two transactions itself, or refuse one of them, so the work runs without one and each
 * write waits for the others on a file, as a row lock would. After reading a list, a process waits for the other
 * readers it is told to expect to read it too, so that processes started together all read before any writes, however
 * late the scheduler starts one; a reader a lock keeps out never comes, and the wait ends on its timeout.
 */
final class UnlockedReadsStore implements ProgrammeStore
{
    /**
     * @var array<string, int> how many times this process has read each list, to meet the others at the same read
     */
    private array $reads = [];

    public function __construct(
        private readonly ProgrammeStore $store,
        private readonly string $directory,
        private readonly int $readers = 1,
        private readonly int $waitMicroseconds = 0,
    ) {
    }

    #[Override]
    public function transactional(callable $work): mixed
    {
        return $work();
    }

    #[Override]
    public function saveRoom(Room $room): void
    {
        $this->write(fn () => $this->store->saveRoom($room));
    }

    #[Override]
    public function room(string $id): ?Room
    {
        return $this->store->room($id);
    }

    #[Override]
    public function rooms(): array
    {
        return $this->store->rooms();
    }

    #[Override]
    public function removeRoom(string $id): void
    {
        $this->write(fn () => $this->store->removeRoom($id));
    }

    #[Override]
    public function saveSlot(Slot $slot): void
    {
        $this->write(fn () => $this->store->saveSlot($slot));
    }

    #[Override]
    public function slot(string $id): ?Slot
    {
        return $this->store->slot($id);
    }

    #[Override]
    public function slots(): array
    {
        return $this->store->slots();
    }

    #[Override]
    public function removeSlot(string $id): void
    {
        $this->write(fn () => $this->store->removeSlot($id));
    }

    #[Override]
    public function saveSession(Session $session): void
    {
        $this->write(fn () => $this->store->saveSession($session));
    }

    #[Override]
    public function session(string $id): ?Session
    {
        return $this->store->session($id);
    }

    #[Override]
    public function sessions(): array
    {
        return $this->store->sessions();
    }

    #[Override]
    public function sessionsWhere(?string $room = null, ?string $slot = null): array
    {
        $sessions = $this->store->sessionsWhere($room, $slot);
        $this->meetTheOtherReaders(__FUNCTION__);

        return $sessions;
    }

    #[Override]
    public function sessionFromSource(string $source): ?Session
    {
        return $this->store->sessionFromSource($source);
    }

    #[Override]
    public function removeSession(string $id): void
    {
        $this->write(fn () => $this->store->removeSession($id));
    }

    #[Override]
    public function saveSignUp(SignUp $signUp): void
    {
        $this->write(fn () => $this->store->saveSignUp($signUp));
    }

    #[Override]
    public function signUp(string $id): ?SignUp
    {
        return $this->store->signUp($id);
    }

    #[Override]
    public function signUpsOf(string $session): array
    {
        $signUps = $this->store->signUpsOf($session);
        $this->meetTheOtherReaders(__FUNCTION__);

        return $signUps;
    }

    #[Override]
    public function signUpsOfPerson(string $person): array
    {
        $signUps = $this->store->signUpsOfPerson($person);
        $this->meetTheOtherReaders(__FUNCTION__);

        return $signUps;
    }

    #[Override]
    public function signUpsOfOrder(string $order): array
    {
        return $this->store->signUpsOfOrder($order);
    }

    #[Override]
    public function removeSignUp(string $id): void
    {
        $this->write(fn () => $this->store->removeSignUp($id));
    }

    #[Override]
    public function recordRefund(string $id, string $order): bool
    {
        return $this->store->recordRefund($id, $order);
    }

    /**
     * @param callable(): void $write
     */
    private function write(callable $write): void
    {
        $handle = fopen($this->directory.'/write.lock', 'c');
        \assert(false !== $handle);
        flock($handle, \LOCK_EX);

        try {
            $write();
        } finally {
            flock($handle, \LOCK_UN);
            fclose($handle);
        }
    }

    private function meetTheOtherReaders(string $list): void
    {
        $this->reads[$list] = ($this->reads[$list] ?? 0) + 1;
        $marks = \sprintf('%s/read-%s-%d-', $this->directory, $list, $this->reads[$list]);
        touch($marks.getmypid());
        $giveUpAt = hrtime(true) + $this->waitMicroseconds * 1_000;

        $met = glob($marks.'*');

        while ((false === $met || \count($met) < $this->readers) && hrtime(true) < $giveUpAt) {
            usleep(1_000);
            $met = glob($marks.'*');
        }
    }
}
