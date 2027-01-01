<?php

declare(strict_types=1);

namespace Phil\ProposalReview\Internal;

use Phil\ProposalReview\ConflictOfInterest;
use Phil\ProposalReview\Contract\ProposalStore;
use Phil\ProposalReview\Proposal;

/**
 * The conflicts of the members of a jury, read once per member however many proposals are looked at. Made for one
 * computation, then dropped: a conflict declared meanwhile is not seen.
 *
 * @internal
 */
final class DeclaredConflicts
{
    /** @var array<string, list<ConflictOfInterest>> */
    private array $known = [];

    public function __construct(
        private readonly ProposalStore $proposals,
    ) {
    }

    /**
     * Whether the member is an author of the proposal, or declared in conflict with it.
     */
    public function between(string $member, Proposal $proposal): bool
    {
        return $proposal->isAuthoredBy($member)
            || array_any(
                $this->known[$proposal->campaign."\0".$member] ??= $this->proposals->conflictsOf($proposal->campaign, $member),
                static fn (ConflictOfInterest $conflict): bool => $conflict->concerns($proposal),
            );
    }
}
