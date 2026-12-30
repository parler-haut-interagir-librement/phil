<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\Contract;

use Phil\ConventionBundle\Domain\ValueObject\Room;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Domain\ValueObject\SignUp;
use Phil\ConventionBundle\Domain\ValueObject\Slot;

/**
 * Where the programme is kept: its rooms, slots, sessions and sign-ups, each saved whole under its identifier.
 *
 * The lists come in a stable order: rooms and slots by name then identifier — slots by start first —, sessions by
 * title then identifier, sign-ups by when they were made then identifier.
 */
interface ProgrammeStore
{
    /**
     * Runs the work as one unit: what it saved is kept only if it returns.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function transactional(callable $work): mixed;

    public function saveRoom(Room $room): void;

    public function room(string $id): ?Room;

    /**
     * @return list<Room>
     */
    public function rooms(): array;

    public function removeRoom(string $id): void;

    public function saveSlot(Slot $slot): void;

    public function slot(string $id): ?Slot;

    /**
     * @return list<Slot>
     */
    public function slots(): array;

    public function removeSlot(string $id): void;

    public function saveSession(Session $session): void;

    public function session(string $id): ?Session;

    /**
     * @return list<Session>
     */
    public function sessions(): array;

    /**
     * The sessions of a room, or of a slot.
     *
     * @return list<Session>
     */
    public function sessionsWhere(?string $room = null, ?string $slot = null): array;

    /**
     * The session imported from that source.
     */
    public function sessionFromSource(string $source): ?Session;

    /**
     * Removes the session and its sign-ups.
     */
    public function removeSession(string $id): void;

    public function saveSignUp(SignUp $signUp): void;

    public function signUp(string $id): ?SignUp;

    /**
     * @return list<SignUp>
     */
    public function signUpsOf(string $session): array;

    /**
     * @return list<SignUp>
     */
    public function signUpsOfPerson(string $person): array;

    /**
     * The sign-ups an order paid.
     *
     * @return list<SignUp>
     */
    public function signUpsOfOrder(string $order): array;

    public function removeSignUp(string $id): void;

    /**
     * Keeps that a refund of an order was handled.
     *
     * @return bool false when it was already
     */
    public function recordRefund(string $id, string $order): bool;
}
