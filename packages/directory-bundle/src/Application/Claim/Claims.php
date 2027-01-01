<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application\Claim;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Phil\ContentBundle\Application\Exception\WriteConflict;
use Phil\ContentBundle\Application\Persistence\ContentTransaction;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Application\Event\ClaimDecided;
use Phil\DirectoryBundle\Application\Event\ListingClaimed;
use Phil\DirectoryBundle\Domain\Enum\ClaimRole;
use Phil\DirectoryBundle\Domain\Enum\FormerAuthor;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Model\ListingClaim;
use Phil\DirectoryBundle\Domain\Repository\ClaimRepository;
use Phil\DirectoryBundle\Domain\ValueObject\ClaimId;
use Phil\DirectoryBundle\Domain\ValueObject\Words;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The claims on the listings: someone signed in says that a listing online is theirs and what proves it, and an
 * administrator makes them an editor or the owner, or refuses with a reason. Nothing is decided without an
 * administrator.
 *
 * What proves a claim stays for some months after the answer, for the administrators to settle a disagreement, then
 * `forgetAnswered()` deletes it.
 */
final readonly class Claims
{
    /** How many claims an administrator reads at once. */
    private const int SHOWN = 50;

    public function __construct(
        private Directory $directory,
        private ClaimRepository $claims,
        private ContentRootRepository $roots,
        private ContentTransaction $transaction,
        private ClockInterface $clock,
        private EventDispatcherInterface $events,
        /** How many claims of a person wait at once. */
        private int $maxWaiting,
        /** How many months the proof and the reason stay after the answer. */
        private int $proofMonths,
    ) {
    }

    /**
     * The latest claim of a person on a listing, whatever became of it.
     */
    public function of(ContentReference $reference, Actor $actor): ?ListingClaim
    {
        return null === $actor->user ? null : $this->claims->of($this->directory->listing($reference)->id(), $actor->user);
    }

    /**
     * Why a person may not claim a listing now, or `null` when they may.
     */
    public function obstacle(ContentReference $reference, Actor $actor): ?ClaimObstacle
    {
        $user = $actor->user ?? '';

        return match (true) {
            $this->directory->listing($reference)->mayEdit($user) => ClaimObstacle::Writes,
            true === $this->of($reference, $actor)?->isPending() => ClaimObstacle::Waits,
            $this->claims->countWaiting($user) >= $this->maxWaiting => ClaimObstacle::TooMany,
            default => null,
        };
    }

    /**
     * @throws ListingRefused when the listing is not online in the locale, as for one that does not exist, when the
     *                        person may not claim it now, or when the proof is not accepted
     */
    public function ask(ContentReference $reference, string $locale, string $proof, Actor $actor): void
    {
        $user = $actor->user ?? throw ListingRefused::because('Only someone signed in claims a listing.');

        if (!$this->directory->isOnline($reference, $locale)) {
            throw ListingRefused::because(\sprintf('The directory has no listing %s.', $reference->toString()));
        }

        Listing::checkUser($user);
        $words = Words::of($proof);

        try {
            $claim = $this->transaction->run(function () use ($reference, $actor, $user, $words): ListingClaim {
                $obstacle = $this->obstacle($reference, $actor);

                if ($obstacle instanceof ClaimObstacle) {
                    throw ListingRefused::because(\sprintf('This person may not claim the listing now: %s.', $obstacle->value));
                }

                $claim = new ListingClaim($this->directory->listing($reference)->id(), $user, $words, $this->clock->now());
                $this->claims->add($claim);
                $this->transaction->flush();

                return $claim;
            });
        } catch (WriteConflict $writeConflict) {
            throw ListingRefused::because('This person claimed the listing in the meantime.', $writeConflict);
        }

        $this->events->dispatch(new ListingClaimed($claim->id(), $claim->listing()));
    }

    /**
     * Takes back a claim that waits: nothing of it is kept. Those answered before stay.
     */
    public function withdraw(ContentReference $reference, Actor $actor): void
    {
        $claim = $this->of($reference, $actor);

        if (!$claim instanceof ListingClaim || !$claim->isPending()) {
            throw ListingRefused::because('No claim of this person waits on this listing.');
        }

        $this->transaction->run(fn () => $this->claims->remove($claim));
    }

    /**
     * The claims that wait on the listings of a genre, the 50 oldest first.
     *
     * @return list<ListingClaim>
     */
    public function waiting(string $genre): array
    {
        return $this->claims->waiting($genre, self::SHOWN);
    }

    /**
     * The claims on the listings of a genre whose proof is still kept, the 50 answered last first.
     *
     * @return list<ListingClaim>
     */
    public function answered(string $genre): array
    {
        return $this->claims->answered($genre, $this->forgottenUntil(), self::SHOWN);
    }

    /**
     * Deletes the proof and the reason of the claims answered long enough ago; the answer and its date stay.
     *
     * @return int how many claims changed
     */
    public function forgetAnswered(): int
    {
        return $this->claims->forgetAnswered($this->forgottenUntil());
    }

    /**
     * How many months the proof and the reason of a claim stay after the answer.
     */
    public function proofMonths(): int
    {
        return $this->proofMonths;
    }

    public function find(ClaimId $id): ListingClaim
    {
        return $this->claims->find($id) ?? throw ListingRefused::because(\sprintf('No claim is named %s.', $id->toString()));
    }

    /**
     * Makes the person an editor of the listing, or its owner: its author.
     *
     * @param ?FormerAuthor $former what becomes of the author when the person becomes the owner; `null` is refused when
     *                              the listing has one
     *
     * @throws ListingRefused when the claim is decided already, when nobody said what becomes of the author, or when
     *                        the listing has as many editors as it may
     */
    public function accept(ClaimId $id, ClaimRole $role, Actor $actor, ?FormerAuthor $former = null): void
    {
        $this->decide($id, $actor, function (ListingClaim $claim, Listing $listing) use ($role, $former): void {
            match ($role) {
                ClaimRole::Editor => $listing->addEditor($claim->claimant()),
                ClaimRole::Owner => $listing->handOver($claim->claimant(), $former),
            };
            $claim->accept($this->clock->now());
        });
    }

    /**
     * @throws ListingRefused when the claim is decided already, or the reason is not accepted
     */
    public function refuse(ClaimId $id, string $reason, Actor $actor): void
    {
        $words = Words::of($reason);
        $this->decide($id, $actor, fn (ListingClaim $claim) => $claim->refuse($words, $this->clock->now()));
    }

    /**
     * The latest moment a claim was answered at for its proof to have been kept long enough.
     */
    private function forgottenUntil(): DateTimeImmutable
    {
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
        $kept = new DateInterval(\sprintf('P%dM', $this->proofMonths));
        $until = $now->sub($kept);

        // Six months before 31 August is 31 February, which PHP reads as 3 March: too late a day, whose proofs would go
        // early.
        while ($until->add($kept) > $now) {
            $until = $until->sub(new DateInterval('P1D'));
        }

        return $until;
    }

    /**
     * @param callable(ListingClaim, Listing): void $decision
     */
    private function decide(ClaimId $id, Actor $actor, callable $decision): void
    {
        if (!$actor->admin) {
            throw ListingRefused::because('Only an administrator decides a claim.');
        }

        $claim = $this->find($id);
        $listing = $this->directory->listing(ContentReference::of(Directory::RESOURCE_KEY, $claim->listing()->toString()));

        $this->transaction->run(function () use ($claim, $listing, $decision): void {
            // Two administrators decide one after the other: the second reads what the first wrote.
            $this->roots->lock($listing);
            $this->claims->refresh($claim);
            $decision($claim, $listing);
        });
        $this->events->dispatch(new ClaimDecided($claim->id(), $claim->listing(), $claim->status()));
    }
}
