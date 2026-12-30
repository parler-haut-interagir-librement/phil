<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Infrastructure\Memory;

use Override;
use Phil\ConventionBundle\Domain\Contract\ProgrammeStore;
use Phil\ConventionBundle\Domain\ValueObject\Room;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Domain\ValueObject\SignUp;
use Phil\ConventionBundle\Domain\ValueObject\Slot;
use Throwable;

/**
 * The programme in memory, for tests and demonstrations: lost at the end of the request, emptied by `reset()`.
 *
 * The lists are sorted by `usort()`, which numbers them from zero.
 */
final class InMemoryProgrammeStore implements ProgrammeStore
{
    /** @var array<string, Room> */
    private array $rooms = [];

    /** @var array<string, Slot> */
    private array $slots = [];

    /** @var array<string, Session> */
    private array $sessions = [];

    /** @var array<string, SignUp> */
    private array $signUps = [];

    /** @var array<string, string> the order of each refund handled */
    private array $refunds = [];

    #[Override]
    public function transactional(callable $work): mixed
    {
        $saved = [$this->rooms, $this->slots, $this->sessions, $this->signUps, $this->refunds];

        try {
            return $work();
        } catch (Throwable $throwable) {
            [$this->rooms, $this->slots, $this->sessions, $this->signUps, $this->refunds] = $saved;

            throw $throwable;
        }
    }

    #[Override]
    public function saveRoom(Room $room): void
    {
        $this->rooms[$room->id] = $room;
    }

    #[Override]
    public function room(string $id): ?Room
    {
        return $this->rooms[$id] ?? null;
    }

    #[Override]
    public function rooms(): array
    {
        $rooms = $this->rooms;
        usort($rooms, static fn (Room $a, Room $b): int => [$a->name, $a->id] <=> [$b->name, $b->id]);

        return $rooms;
    }

    #[Override]
    public function removeRoom(string $id): void
    {
        unset($this->rooms[$id]);
    }

    #[Override]
    public function saveSlot(Slot $slot): void
    {
        $this->slots[$slot->id] = $slot;
    }

    #[Override]
    public function slot(string $id): ?Slot
    {
        return $this->slots[$id] ?? null;
    }

    #[Override]
    public function slots(): array
    {
        $slots = $this->slots;
        usort($slots, static fn (Slot $a, Slot $b): int => [$a->interval->from, $a->name, $a->id] <=> [$b->interval->from, $b->name, $b->id]);

        return $slots;
    }

    #[Override]
    public function removeSlot(string $id): void
    {
        unset($this->slots[$id]);
    }

    #[Override]
    public function saveSession(Session $session): void
    {
        $this->sessions[$session->id] = $session;
    }

    #[Override]
    public function session(string $id): ?Session
    {
        return $this->sessions[$id] ?? null;
    }

    #[Override]
    public function sessions(): array
    {
        return $this->sessionsWhere();
    }

    #[Override]
    public function sessionsWhere(?string $room = null, ?string $slot = null): array
    {
        $sessions = array_filter($this->sessions, static fn (Session $session): bool => (null === $room || $room === $session->room) && (null === $slot || $slot === $session->slot));
        usort($sessions, static fn (Session $a, Session $b): int => [$a->title, $a->id] <=> [$b->title, $b->id]);

        return $sessions;
    }

    #[Override]
    public function sessionFromSource(string $source): ?Session
    {
        return array_find($this->sessions, static fn (Session $session): bool => $session->source === $source);
    }

    #[Override]
    public function removeSession(string $id): void
    {
        unset($this->sessions[$id]);
        $this->signUps = array_filter($this->signUps, static fn (SignUp $signUp): bool => $signUp->session !== $id);
    }

    #[Override]
    public function saveSignUp(SignUp $signUp): void
    {
        $this->signUps[$signUp->id] = $signUp;
    }

    #[Override]
    public function signUp(string $id): ?SignUp
    {
        return $this->signUps[$id] ?? null;
    }

    #[Override]
    public function signUpsOf(string $session): array
    {
        return $this->signUpsWhere(static fn (SignUp $signUp): bool => $signUp->session === $session);
    }

    #[Override]
    public function signUpsOfPerson(string $person): array
    {
        return $this->signUpsWhere(static fn (SignUp $signUp): bool => $signUp->person === $person);
    }

    #[Override]
    public function signUpsOfOrder(string $order): array
    {
        return $this->signUpsWhere(static fn (SignUp $signUp): bool => $signUp->order === $order);
    }

    #[Override]
    public function removeSignUp(string $id): void
    {
        unset($this->signUps[$id]);
    }

    #[Override]
    public function recordRefund(string $id, string $order): bool
    {
        if (isset($this->refunds[$id])) {
            return false;
        }

        $this->refunds[$id] = $order;

        return true;
    }

    /**
     * Forgets the whole programme.
     */
    public function reset(): void
    {
        $this->rooms = [];
        $this->slots = [];
        $this->sessions = [];
        $this->signUps = [];
        $this->refunds = [];
    }

    /**
     * @param callable(SignUp): bool $keep
     *
     * @return list<SignUp>
     */
    private function signUpsWhere(callable $keep): array
    {
        $signUps = array_filter($this->signUps, $keep);
        usort($signUps, static fn (SignUp $a, SignUp $b): int => [$a->signedAt, $a->id] <=> [$b->signedAt, $b->id]);

        return $signUps;
    }
}
