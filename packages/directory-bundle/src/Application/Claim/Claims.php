<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application\Claim;

use Phil\ContentBundle\Application\Exception\WriteConflict;
use Phil\ContentBundle\Application\Persistence\ContentTransaction;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Application\Event\ClaimDecided;
use Phil\DirectoryBundle\Application\Event\ListingClaimed;
use Phil\DirectoryBundle\Domain\Enum\ClaimRole;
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
 */
final readonly class Claims
{
    public function __construct(
        private Directory $directory,
        private ClaimRepository $claims,
        private ContentRootRepository $roots,
        private ContentTransaction $transaction,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        /** How many claims of a person wait at once. */
        private int $maxWaiting = 3,
    ) {
    }

    /**
     * The claim of a person on a listing, whatever became of it.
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

                $claim = $this->of($reference, $actor);

                if ($claim instanceof ListingClaim) {
                    $claim->askAgain($words, $this->clock->now());
                } else {
                    $claim = new ListingClaim($this->directory->listing($reference)->id(), $user, $words, $this->clock->now());
                    $this->claims->add($claim);
                }

                $this->transaction->flush();

                return $claim;
            });
        } catch (WriteConflict $writeConflict) {
            throw ListingRefused::because('This person claimed the listing in the meantime.', $writeConflict);
        }

        $this->events?->dispatch(new ListingClaimed($claim->id(), $claim->listing()));
    }

    /**
     * Takes back a claim that waits: nothing of it is kept.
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
     * The claims that wait on the listings of a genre, the oldest first.
     *
     * @return list<ListingClaim>
     */
    public function waiting(string $genre, int $limit = 50): array
    {
        return $this->claims->waiting($genre, $limit);
    }

    public function find(ClaimId $id): ListingClaim
    {
        return $this->claims->find($id) ?? throw ListingRefused::because(\sprintf('No claim is named %s.', $id->toString()));
    }

    /**
     * Makes the person an editor of the listing, or its owner: its author, the one before staying an editor.
     *
     * @throws ListingRefused when the claim is decided already, or the listing has as many editors as it may
     */
    public function accept(ClaimId $id, ClaimRole $role, Actor $actor): void
    {
        $this->decide($id, $actor, function (ListingClaim $claim, Listing $listing) use ($role): void {
            match ($role) {
                ClaimRole::Editor => $listing->addEditor($claim->claimant()),
                ClaimRole::Owner => $listing->handOver($claim->claimant()),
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

            if (!$claim->isPending()) {
                throw ListingRefused::because('This claim is already decided.');
            }

            $decision($claim, $listing);
        });
        $this->events?->dispatch(new ClaimDecided($claim->id(), $claim->listing(), $claim->status()));
    }
}
