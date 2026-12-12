<?php

declare(strict_types=1);

namespace Phil\PressAccreditation;

use DateTimeImmutable;
use Phil\PressAccreditation\Exception\InvalidAccreditation;
use Phil\PressAccreditation\Exception\RefusedTransition;
use Phil\PressAccreditation\Internal\Rules;

/**
 * A person's request for accreditation, always valid, with its audit trail: who they are on their badge, the outlet
 * they cover for, their role, where the coverage appears, the links to their published work, and every step since
 * they asked. Every change returns a new request.
 *
 * The proofs are read by the reviewer and dropped at the decision: the step keeps the decision and its reason, not
 * the evidence. An appeal shows them again.
 */
final readonly class AccreditationRequest
{
    public const int MAX_PROOFS = 5;

    public const int MAX_NAME = 100;

    public const int MAX_OUTLET = 150;

    /**
     * @param non-empty-string       $applicant
     * @param non-empty-string       $badgeName
     * @param non-empty-string       $outlet
     * @param non-empty-list<Medium> $media
     * @param list<string>           $proofs
     * @param positive-int|null      $badge
     * @param non-empty-list<Step>   $steps
     */
    private function __construct(
        public string $applicant,
        public string $badgeName,
        public string $outlet,
        public Role $role,
        public array $media,
        public array $proofs,
        public ?int $badge,
        public array $steps,
    ) {
    }

    /**
     * A new request, pending.
     *
     * @param string       $applicant the application's opaque id of the person
     * @param string       $badgeName the name printed on the badge, as the person gives it
     * @param list<Medium> $media     where the coverage will appear, at least one
     * @param list<string> $proofs    links to published work, at most `MAX_PROOFS`, each once
     *
     * @throws InvalidAccreditation when a part breaks its rule
     */
    public static function submitted(string $applicant, string $badgeName, string $outlet, Role $role, array $media, array $proofs, DateTimeImmutable $at): self
    {
        return self::of($applicant, $badgeName, $outlet, $role, $media, $proofs, null, [Step::of(Status::Pending, $at)]);
    }

    /**
     * A request as it was stored: its steps must follow one another as the decisions allow.
     *
     * @param list<Medium> $media
     * @param list<string> $proofs kept only while the request is pending
     * @param int|null     $badge  the number of its badge, once it was approved
     * @param list<Step>   $steps  from the request on, in order
     *
     * @throws InvalidAccreditation when a part or the trail breaks a rule
     */
    public static function of(string $applicant, string $badgeName, string $outlet, Role $role, array $media, array $proofs, ?int $badge, array $steps): self
    {
        $applicant = Rules::id($applicant, 'an applicant');
        $badgeName = Rules::text($badgeName, 'the name on a badge', self::MAX_NAME);
        $outlet = Rules::text($outlet, 'an outlet', self::MAX_OUTLET);

        $sortedMedia = Medium::sorted($media);

        if ([] === $sortedMedia) {
            throw InvalidAccreditation::because('a request names at least one medium');
        }

        $steps = self::trail($steps);
        $status = $steps[\count($steps) - 1]->status;

        return new self($applicant, $badgeName, $outlet, $role, $sortedMedia, self::proofs($proofs, $status), self::badge($badge, $steps), $steps);
    }

    public function status(): Status
    {
        return $this->steps[\count($this->steps) - 1]->status;
    }

    public function submittedAt(): DateTimeImmutable
    {
        return $this->steps[0]->at;
    }

    /**
     * When the request reached its status: for a pending request, when it was asked or appealed.
     */
    public function changedAt(): DateTimeImmutable
    {
        return $this->steps[\count($this->steps) - 1]->at;
    }

    public function wasAppealed(): bool
    {
        return \count(array_filter($this->steps, static fn (Step $step): bool => Status::Pending === $step->status)) > 1;
    }

    /**
     * @param positive-int $badge the next badge number, unless the request kept one from an earlier approval
     *
     * @throws RefusedTransition    when the request is not pending, or the appeal goes back to the reviewer appealed
     * @throws InvalidAccreditation when the reviewer breaks the rule of ids or the moment comes before the last step
     */
    public function approved(string $reviewer, int $badge, DateTimeImmutable $at): self
    {
        $this->decidable($reviewer);

        return $this->stepped(Step::of(Status::Approved, $at, $reviewer), $this->badge ?? $badge);
    }

    /**
     * @throws RefusedTransition    when the request is not pending, or the appeal goes back to the reviewer appealed
     * @throws InvalidAccreditation when the reviewer breaks the rule of ids or the moment comes before the last step
     */
    public function refused(string $reviewer, Reason $reason, DateTimeImmutable $at): self
    {
        $this->decidable($reviewer);

        return $this->stepped(Step::of(Status::Refused, $at, $reviewer, $reason), $this->badge);
    }

    /**
     * @throws RefusedTransition    when the request is not approved
     * @throws InvalidAccreditation when the reviewer breaks the rule of ids or the moment comes before the last step
     */
    public function withdrawn(string $reviewer, Reason $reason, DateTimeImmutable $at): self
    {
        if (Status::Approved !== $this->steps[\count($this->steps) - 1]->status) {
            throw new RefusedTransition($this->applicant, 'only an approved accreditation is withdrawn');
        }

        return $this->stepped(Step::of(Status::Withdrawn, $at, $reviewer, $reason), $this->badge);
    }

    /**
     * The applicant takes back their request or gives up their accreditation; it is final.
     *
     * @throws RefusedTransition    when the request is neither pending nor approved
     * @throws InvalidAccreditation when the moment comes before the last step
     */
    public function cancelled(DateTimeImmutable $at): self
    {
        if (!\in_array($this->steps[\count($this->steps) - 1]->status, [Status::Pending, Status::Approved], true)) {
            throw new RefusedTransition($this->applicant, 'only a pending request or an approved accreditation is cancelled');
        }

        return $this->stepped(Step::of(Status::Cancelled, $at), $this->badge);
    }

    /**
     * The applicant contests a refusal or a withdrawal, once, with their proofs again: the request is pending, for
     * another reviewer.
     *
     * @param list<string> $proofs
     *
     * @throws RefusedTransition    when the request is neither refused nor withdrawn, or was appealed already
     * @throws InvalidAccreditation when a proof breaks its rule or the moment comes before the last step
     */
    public function appealed(array $proofs, DateTimeImmutable $at): self
    {
        if (!\in_array($this->steps[\count($this->steps) - 1]->status, [Status::Refused, Status::Withdrawn], true)) {
            throw new RefusedTransition($this->applicant, 'only a refusal or a withdrawal is appealed');
        }

        if ($this->wasAppealed()) {
            throw new RefusedTransition($this->applicant, 'a request is appealed once');
        }

        return self::of($this->applicant, $this->badgeName, $this->outlet, $this->role, $this->media, $proofs, $this->badge, [...$this->steps, Step::of(Status::Pending, $at)]);
    }

    /**
     * @throws RefusedTransition
     */
    private function decidable(string $reviewer): void
    {
        if (Status::Pending !== $this->steps[\count($this->steps) - 1]->status) {
            throw new RefusedTransition($this->applicant, 'only a pending request is decided');
        }

        if ($reviewer === self::appealedReviewer($this->steps, \count($this->steps))) {
            throw new RefusedTransition($this->applicant, 'an appeal is decided by another reviewer');
        }
    }

    private function stepped(Step $step, ?int $badge): self
    {
        return self::of($this->applicant, $this->badgeName, $this->outlet, $this->role, $this->media, [], $badge, [...$this->steps, $step]);
    }

    /**
     * @param list<Step> $steps
     *
     * @return non-empty-list<Step>
     *
     * @throws InvalidAccreditation when a step does not follow the one before it
     */
    private static function trail(array $steps): array
    {
        if ([] === $steps) {
            throw InvalidAccreditation::because('a request has at least one step');
        }

        $appeals = 0;

        foreach ($steps as $index => $step) {
            $previous = $steps[$index - 1] ?? null;

            if (null !== $previous && $step->at < $previous->at) {
                throw InvalidAccreditation::at('steps['.$index.']', 'it comes before the step it follows');
            }

            $allowed = match ($previous?->status) {
                null => [Status::Pending],
                Status::Pending => [Status::Approved, Status::Refused, Status::Cancelled],
                Status::Approved => [Status::Withdrawn, Status::Cancelled],
                Status::Refused, Status::Withdrawn => [Status::Pending],
                Status::Cancelled => [],
            };

            if (!\in_array($step->status, $allowed, true)) {
                throw InvalidAccreditation::at('steps['.$index.']', \sprintf('"%s" does not follow "%s"', $step->status->value, $previous->status->value ?? 'nothing'));
            }

            $decided = \in_array($step->status, [Status::Approved, Status::Refused, Status::Withdrawn], true);

            if ($decided !== (null !== $step->by)) {
                throw InvalidAccreditation::at('steps['.$index.']', $decided ? 'a decision names its reviewer' : 'a step of the applicant names no reviewer');
            }

            $explained = \in_array($step->status, [Status::Refused, Status::Withdrawn], true);

            if ($explained !== (null !== $step->reason)) {
                throw InvalidAccreditation::at('steps['.$index.']', $explained ? 'a refusal or a withdrawal gives its reason' : 'only a refusal or a withdrawal gives a reason');
            }

            if (Status::Pending === $step->status && null !== $previous && ++$appeals > 1) {
                throw InvalidAccreditation::at('steps['.$index.']', 'a request is appealed once');
            }

            if (null !== $step->by && $step->by === self::appealedReviewer($steps, $index)) {
                throw InvalidAccreditation::at('steps['.$index.']', 'an appeal is decided by another reviewer');
            }
        }

        return $steps;
    }

    /**
     * The reviewer whose decision an appeal contests, when the step at the index decides that appeal. A decision
     * follows a pending step, or an approval that itself follows one; two steps back, only an appealed decision names
     * a reviewer.
     *
     * @param list<Step> $steps
     */
    private static function appealedReviewer(array $steps, int $index): ?string
    {
        return $steps[$index - 2]->by ?? null;
    }

    /**
     * @param list<string> $proofs
     *
     * @return list<string>
     *
     * @throws InvalidAccreditation
     */
    private static function proofs(array $proofs, Status $status): array
    {
        if ([] !== $proofs && Status::Pending !== $status) {
            throw InvalidAccreditation::because('the proofs are dropped at the decision');
        }

        if (\count($proofs) > self::MAX_PROOFS) {
            throw InvalidAccreditation::because(\sprintf('more than %d proofs', self::MAX_PROOFS));
        }

        $checked = [];

        foreach ($proofs as $proof) {
            $proof = Rules::url($proof, 'a proof');

            if (\in_array($proof, $checked, true)) {
                throw InvalidAccreditation::because(\sprintf('"%s" is among the proofs twice', $proof));
            }

            $checked[] = $proof;
        }

        return $checked;
    }

    /**
     * @param non-empty-list<Step> $steps
     *
     * @return positive-int|null
     *
     * @throws InvalidAccreditation when a request holds a badge without an approval, or lacks one after it
     */
    private static function badge(?int $badge, array $steps): ?int
    {
        $approved = [] !== array_filter($steps, static fn (Step $step): bool => Status::Approved === $step->status);

        if (null === $badge) {
            if ($approved) {
                throw InvalidAccreditation::because('an approved request holds a badge');
            }

            return null;
        }

        if (!$approved) {
            throw InvalidAccreditation::because('only an approved request holds a badge');
        }

        if ($badge < 1) {
            throw InvalidAccreditation::because('a badge number is 1 or more');
        }

        return $badge;
    }
}
