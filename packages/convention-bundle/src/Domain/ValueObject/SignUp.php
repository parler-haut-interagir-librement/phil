<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\ConventionBundle\Domain\Exception\InvalidProgramme;
use Phil\ConventionBundle\Domain\Role;

/**
 * A person signed up for a session: seated at a table, or on its waiting list, with the table they asked for if any.
 *
 * The person is the application's reference — a member's identifier, a badge number —, never more about them. A seat
 * at a paid session keeps the number of the order that paid it.
 */
final readonly class SignUp
{
    /** The longest reference of a person. */
    public const int PERSON = 190;

    /** The longest number of an order. */
    public const int ORDER = 64;

    /** @var non-empty-string */
    public string $id;

    /** @var non-empty-string */
    public string $session;

    /** @var non-empty-string */
    public string $person;

    /** @var non-empty-string|null */
    public ?string $order;

    /**
     * @param int|null          $table    the table they are seated at, from 1; null on the waiting list
     * @param int|null          $asked    the table they asked for, from 1; null for any
     * @param DateTimeImmutable $signedAt when they signed up: the waiting list is served in that order
     * @param string|null       $order    the number of the order that paid the seat
     */
    public function __construct(
        string $id,
        string $session,
        string $person,
        public Role $role,
        public ?int $table,
        public ?int $asked,
        public DateTimeImmutable $signedAt,
        ?string $order = null,
    ) {
        $this->id = Text::id($id, 'a sign-up');
        $this->session = Text::id($session, 'a session');

        if ('' === $person || \strlen($person) > self::PERSON) {
            throw InvalidProgramme::because(\sprintf('The reference of a person is 1 to %d bytes long.', self::PERSON));
        }

        $this->person = $person;

        if ((null !== $table && $table < 1) || (null !== $asked && $asked < 1)) {
            throw InvalidProgramme::because('Tables are numbered from 1.');
        }

        if (Role::GameMaster === $role && null === $table) {
            throw InvalidProgramme::because('A game master runs a table: none waits.');
        }

        if (null !== $order && ('' === $order || \strlen($order) > self::ORDER || Role::GameMaster === $role)) {
            throw InvalidProgramme::because(\sprintf('A player pays a seat by an order of 1 to %d bytes; a game master pays nothing.', self::ORDER));
        }

        $this->order = $order;
    }

    public function isSeated(): bool
    {
        return null !== $this->table;
    }

    /**
     * The same sign-up, seated at the table.
     */
    public function seatAt(int $table): self
    {
        return new self($this->id, $this->session, $this->person, $this->role, $table, $this->asked, $this->signedAt, $this->order);
    }
}
