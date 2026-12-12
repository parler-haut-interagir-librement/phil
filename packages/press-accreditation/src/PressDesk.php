<?php

declare(strict_types=1);

namespace Phil\PressAccreditation;

use DateTimeImmutable;
use Phil\PressAccreditation\Exception\InvalidAccreditation;
use Phil\PressAccreditation\Exception\RefusedTransition;
use Phil\PressAccreditation\Exception\UnknownApplicant;
use Phil\PressAccreditation\Internal\Rules;
use Phil\PressAccreditation\View\Badge;

/**
 * The press desk of an event, always valid: what it accredits, each request and its audit trail, the badges it
 * issued, and the coverage published since. Every change returns a new desk.
 *
 * The reviewer reads the queue with the proofs; the door reads the badges, nothing more; once the event is over by
 * the set number of days, `purged()` drops every request and keeps the coverage, which names outlets only.
 */
final readonly class PressDesk
{
    public const int MAX_REQUESTS = 2_000;

    public const int MAX_COVERAGE = 2_000;

    public const int DEFAULT_PURGE_AFTER_DAYS = 30;

    /**
     * @param non-empty-string           $event
     * @param list<AccreditationRequest> $requests
     * @param list<Coverage>             $coverage
     * @param non-negative-int           $badgesIssued
     */
    private function __construct(
        public string $event,
        public DateTimeImmutable $endsOn,
        public AccreditationPolicy $policy,
        public array $requests,
        public array $coverage,
        public int $badgesIssued,
    ) {
    }

    /**
     * @param DateTimeImmutable          $endsOn       the last day of the event, read where it was given
     * @param list<AccreditationRequest> $requests     one per applicant, at most `MAX_REQUESTS`
     * @param list<Coverage>             $coverage     each link once, at most `MAX_COVERAGE`
     * @param int                        $badgesIssued the badge numbers handed out so far: a number is never given twice,
     *                                                 even after a request is erased
     *
     * @throws InvalidAccreditation when a part breaks a rule; the message names its place, such as `requests[3]`
     */
    public static function of(string $event, DateTimeImmutable $endsOn, AccreditationPolicy $policy = new AccreditationPolicy(), array $requests = [], array $coverage = [], int $badgesIssued = 0): self
    {
        $event = Rules::id($event, 'an event');

        if ($badgesIssued < 0) {
            throw InvalidAccreditation::at('badgesIssued', 'it is 0 or more');
        }

        self::unique(array_map(static fn (AccreditationRequest $request): string => $request->applicant, $requests), 'requests', self::MAX_REQUESTS);
        $badges = [];

        foreach ($requests as $index => $request) {
            if (null === $request->badge) {
                continue;
            }

            if ($request->badge > $badgesIssued) {
                throw InvalidAccreditation::at('requests['.$index.']', \sprintf('its badge %d was not issued', $request->badge));
            }

            if (\in_array($request->badge, $badges, true)) {
                throw InvalidAccreditation::at('requests['.$index.']', \sprintf('its badge %d is held twice', $request->badge));
            }

            $badges[] = $request->badge;
        }

        self::unique(array_map(static fn (Coverage $piece): string => $piece->url, $coverage), 'coverage', self::MAX_COVERAGE);

        return new self($event, Rules::day($endsOn), $policy, $requests, $coverage, $badgesIssued);
    }

    /**
     * Changes what the desk accredits and asks from now on; the requests already made stay as they are.
     */
    public function withPolicy(AccreditationPolicy $policy): self
    {
        return new self($this->event, $this->endsOn, $policy, $this->requests, $this->coverage, $this->badgesIssued);
    }

    /**
     * Moves the last day of the event, and so the day its requests are due for purging.
     */
    public function rescheduled(DateTimeImmutable $endsOn): self
    {
        return new self($this->event, Rules::day($endsOn), $this->policy, $this->requests, $this->coverage, $this->badgesIssued);
    }

    /**
     * Takes in a request; a person whose request was cancelled may ask again, and the new request replaces it.
     *
     * @param list<Medium> $media
     * @param list<string> $proofs
     *
     * @throws InvalidAccreditation when the request breaks a rule or the policy, or the desk is full
     * @throws RefusedTransition    when the person has a request that is not cancelled
     */
    public function submit(string $applicant, string $badgeName, string $outlet, Role $role, array $media, array $proofs, DateTimeImmutable $at): self
    {
        $this->policy->checkRequest($role, $proofs, $at);
        $request = AccreditationRequest::submitted($applicant, $badgeName, $outlet, $role, $media, $proofs, $at);
        $previous = $this->request($request->applicant);

        if ($previous instanceof AccreditationRequest && Status::Cancelled !== $previous->status()) {
            throw new RefusedTransition($request->applicant, 'the person has a request already');
        }

        return $this->replaced($request);
    }

    /**
     * Accredits the person: their badge is the next number, or the one they held before a withdrawal.
     *
     * @throws UnknownApplicant
     * @throws RefusedTransition    when the request is not pending, the role is full, or the appeal goes back to the
     *                              reviewer appealed
     * @throws InvalidAccreditation when the reviewer breaks the rule of ids or the moment comes before the last step
     */
    public function approve(string $applicant, string $reviewer, DateTimeImmutable $at): self
    {
        $request = $this->existing($applicant);
        $badge = $request->badge ?? $this->badgesIssued + 1;
        $approved = $request->approved($reviewer, $badge, $at);
        $places = $this->policy->capacityOf($approved->role);

        if (null !== $places && $this->accredited($approved->role) >= $places) {
            throw new RefusedTransition($approved->applicant, \sprintf('the %d places of the role "%s" are taken', $places, $approved->role->value));
        }

        return $this->replaced($approved, max($this->badgesIssued, $badge));
    }

    /**
     * @throws UnknownApplicant
     * @throws RefusedTransition    when the request is not pending, or the appeal goes back to the reviewer appealed
     * @throws InvalidAccreditation when the reviewer breaks the rule of ids or the moment comes before the last step
     */
    public function refuse(string $applicant, string $reviewer, Reason $reason, DateTimeImmutable $at): self
    {
        return $this->replaced($this->existing($applicant)->refused($reviewer, $reason, $at));
    }

    /**
     * @throws UnknownApplicant
     * @throws RefusedTransition    when the request is not approved
     * @throws InvalidAccreditation when the reviewer breaks the rule of ids or the moment comes before the last step
     */
    public function withdraw(string $applicant, string $reviewer, Reason $reason, DateTimeImmutable $at): self
    {
        return $this->replaced($this->existing($applicant)->withdrawn($reviewer, $reason, $at));
    }

    /**
     * @throws UnknownApplicant
     * @throws RefusedTransition    when the request is neither pending nor approved
     * @throws InvalidAccreditation when the moment comes before the last step
     */
    public function cancel(string $applicant, DateTimeImmutable $at): self
    {
        return $this->replaced($this->existing($applicant)->cancelled($at));
    }

    /**
     * @param list<string> $proofs as many as the policy asks
     *
     * @throws UnknownApplicant
     * @throws RefusedTransition    when the request is neither refused nor withdrawn, or was appealed already
     * @throws InvalidAccreditation when the proofs are too few or break their rule, or the moment comes before the
     *                              last step
     */
    public function appeal(string $applicant, array $proofs, DateTimeImmutable $at): self
    {
        $request = $this->existing($applicant);
        $this->policy->checkProofs($proofs);

        return $this->replaced($request->appealed($proofs, $at));
    }

    /**
     * Removes a person's request and its trail, when they ask for their data to be erased; a person without one leaves
     * the desk as it is, so that an erasure runs again safely. Their outlet's coverage stays.
     */
    public function withoutRequest(string $applicant): self
    {
        return new self($this->event, $this->endsOn, $this->policy, array_values(array_filter($this->requests, static fn (AccreditationRequest $request): bool => $request->applicant !== $applicant)), $this->coverage, $this->badgesIssued);
    }

    /**
     * Keeps a piece an accredited person published, under their outlet; the same link again replaces it.
     *
     * @throws UnknownApplicant
     * @throws RefusedTransition    when the person is not accredited
     * @throws InvalidAccreditation when the link breaks its rule or the desk holds `MAX_COVERAGE` pieces
     */
    public function withCoverage(string $applicant, string $url, Medium $medium): self
    {
        $request = $this->existing($applicant);

        if (Status::Approved !== $request->status()) {
            throw new RefusedTransition($request->applicant, 'only an accredited person adds coverage');
        }

        $piece = Coverage::of($request->outlet, $url, $medium);

        return self::of($this->event, $this->endsOn, $this->policy, $this->requests, $this->withReplaced($this->coverage, $piece, static fn (Coverage $candidate): bool => $candidate->url === $piece->url), $this->badgesIssued);
    }

    /**
     * Removes a piece of coverage; a link the desk does not hold leaves it as it is.
     */
    public function withoutCoverage(string $url): self
    {
        return new self($this->event, $this->endsOn, $this->policy, $this->requests, array_values(array_filter($this->coverage, static fn (Coverage $piece): bool => $piece->url !== $url)), $this->badgesIssued);
    }

    /**
     * A person's request and its trail, to show them or to export on their request; `null` when they made none.
     */
    public function request(string $applicant): ?AccreditationRequest
    {
        return array_find($this->requests, static fn (AccreditationRequest $request): bool => $request->applicant === $applicant);
    }

    /**
     * Whether the person is accredited now: what opens the press kit and the press areas.
     */
    public function hasAccess(string $applicant): bool
    {
        return Status::Approved === $this->request($applicant)?->status();
    }

    /**
     * The view of the reviewers: the pending requests with their proofs, the longest waiting first.
     *
     * @return list<AccreditationRequest>
     */
    public function reviewQueue(): array
    {
        $pending = array_filter($this->requests, static fn (AccreditationRequest $request): bool => Status::Pending === $request->status());
        usort($pending, static fn (AccreditationRequest $a, AccreditationRequest $b): int => [$a->changedAt(), $a->applicant] <=> [$b->changedAt(), $b->applicant]);

        return $pending;
    }

    /**
     * The reduced view of the badges and of the list at the door: the accredited persons, by badge number.
     *
     * @return list<Badge>
     */
    public function badges(): array
    {
        $badges = [];

        foreach ($this->requests as $request) {
            if (Status::Approved === $request->status() && null !== $request->badge) {
                $badges[] = new Badge($request->badge, $request->applicant, $request->badgeName, $request->outlet, $request->role);
            }
        }

        usort($badges, static fn (Badge $a, Badge $b): int => $a->number <=> $b->number);

        return $badges;
    }

    /**
     * How many requests stand at each status, for the organiser's report: counts, never a person.
     *
     * @return array<value-of<Status>, int>
     */
    public function counts(): array
    {
        $counts = array_fill_keys(array_map(static fn (Status $status): string => $status->value, Status::cases()), 0);

        foreach ($this->requests as $request) {
            ++$counts[$request->status()->value];
        }

        return $counts;
    }

    /**
     * Whether the requests are due for purging on a day: the set number of days after the last day of the event.
     *
     * @param DateTimeImmutable $today read as a day where it was given
     *
     * @throws InvalidAccreditation when the number of days is negative
     */
    public function isDueForPurge(DateTimeImmutable $today, int $afterDays = self::DEFAULT_PURGE_AFTER_DAYS): bool
    {
        if ($afterDays < 0) {
            throw InvalidAccreditation::because('the purge comes 0 or more days after the event ends');
        }

        return Rules::day($today) >= $this->endsOn->modify(\sprintf('+%d days', $afterDays));
    }

    /**
     * The desk without a single request: the policy, the coverage and the count of badges issued stay.
     */
    public function purged(): self
    {
        return new self($this->event, $this->endsOn, $this->policy, [], $this->coverage, $this->badgesIssued);
    }

    private function accredited(Role $role): int
    {
        return \count(array_filter($this->requests, static fn (AccreditationRequest $request): bool => $role === $request->role && Status::Approved === $request->status()));
    }

    /**
     * @throws UnknownApplicant
     */
    private function existing(string $applicant): AccreditationRequest
    {
        return $this->request($applicant) ?? throw new UnknownApplicant($applicant);
    }

    /**
     * @throws InvalidAccreditation when the desk is full
     */
    private function replaced(AccreditationRequest $request, ?int $badgesIssued = null): self
    {
        $requests = $this->withReplaced($this->requests, $request, static fn (AccreditationRequest $candidate): bool => $candidate->applicant === $request->applicant);

        return self::of($this->event, $this->endsOn, $this->policy, $requests, $this->coverage, $badgesIssued ?? $this->badgesIssued);
    }

    /**
     * @template T of object
     *
     * @param list<T>           $items
     * @param T                 $item
     * @param callable(T): bool $same
     *
     * @return list<T>
     */
    private function withReplaced(array $items, object $item, callable $same): array
    {
        $index = array_find_key($items, $same);

        if (null === $index) {
            return [...$items, $item];
        }

        $items[$index] = $item;

        return $items;
    }

    /**
     * @param list<string> $ids
     *
     * @throws InvalidAccreditation
     */
    private static function unique(array $ids, string $what, int $maximum): void
    {
        if (\count($ids) > $maximum) {
            throw InvalidAccreditation::at($what, \sprintf('more than %d', $maximum));
        }

        foreach (array_count_values($ids) as $id => $count) {
            if ($count > 1) {
                throw InvalidAccreditation::at($what, \sprintf('"%s" is there twice', $id));
            }
        }
    }
}
