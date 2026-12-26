<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application;

use DateTimeImmutable;
use Phil\BookingBundle\Application\Exception\AppointmentRefused;
use Phil\BookingBundle\Application\Exception\GuestRefused;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\Model\BookingLink;
use Phil\BookingBundle\Domain\Model\TimeProposal;
use Phil\BookingBundle\Domain\Repository\BookingLinkRepository;
use Phil\BookingBundle\Domain\Repository\TimeProposalRepository;
use Psr\Clock\ClockInterface;

/**
 * What the organiser sends to someone: a private link good for so many bookings, or several times to choose from.
 * `GuestLinks` gives the address of each.
 */
final readonly class Invitations
{
    public function __construct(
        private PageTypes $types,
        private Appointments $appointments,
        private BookingLinkRepository $links,
        private TimeProposalRepository $proposals,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws AppointmentRefused when no type with a page has the identifier
     * @throws InvalidDefinition  when the uses are out of bounds or the expiry is past
     */
    public function link(string $type, DateTimeImmutable $expiresAt, int $maxUses = 1): BookingLink
    {
        $link = BookingLink::create($this->types->get($type)->type->id, $maxUses, $expiresAt, $this->clock->now());
        $this->links->save($link);

        return $link;
    }

    /**
     * Closes a private link; the appointments booked by it stay.
     *
     * @throws GuestRefused when no link has the identifier
     */
    public function revoke(string $link): BookingLink
    {
        $found = $this->links->get($link) ?? throw GuestRefused::linkNotUsable();
        $found->revoke();

        $this->links->save($found);

        return $found;
    }

    /**
     * Proposes several times to one person. None is held: the first one booked by someone else is no longer offered.
     *
     * @param list<DateTimeImmutable> $starts
     * @param ?int                    $minutes the length, the type's first one when left out
     *
     * @throws AppointmentRefused when no type with a page has the identifier
     * @throws GuestRefused       when a time cannot be booked now
     * @throws InvalidDefinition  when there are no times or too many, or the expiry is past
     */
    public function propose(string $type, array $starts, DateTimeImmutable $expiresAt, ?int $minutes = null): TimeProposal
    {
        $appointmentType = $this->types->get($type)->type;
        $minutes ??= $appointmentType->durations[0];
        $proposal = TimeProposal::create($appointmentType->id, $minutes, $starts, $expiresAt, $this->clock->now());

        if (!array_all($starts, fn (DateTimeImmutable $start): bool => $this->appointments->isFree($type, $start, $minutes))) {
            throw GuestRefused::notFree();
        }

        $this->proposals->save($proposal);

        return $proposal;
    }

    /**
     * Closes a proposal not answered yet.
     *
     * @throws GuestRefused when no proposal has the identifier
     */
    public function withdraw(string $proposal): TimeProposal
    {
        $found = $this->proposals->get($proposal) ?? throw GuestRefused::proposalClosed();
        $found->withdraw();

        $this->proposals->save($found);

        return $found;
    }

    /**
     * The times of a proposal, still to come, that can still be booked.
     *
     * @return list<DateTimeImmutable> in order, in UTC
     */
    public function free(TimeProposal $proposal): array
    {
        $now = $this->clock->now();
        $starts = array_map(static fn (int $start): DateTimeImmutable => new DateTimeImmutable('@'.$start), $proposal->starts);

        return array_values(array_filter($starts, fn (DateTimeImmutable $start): bool => $start > $now && $this->appointments->isFree($proposal->type, $start, $proposal->minutes)));
    }
}
