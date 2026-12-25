<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Application;

use DateTimeImmutable;
use Phil\ClassifiedsBundle\Domain\Contract\AdRepository;
use Phil\ClassifiedsBundle\Domain\Contract\AdResponseRepository;
use Phil\ClassifiedsBundle\Domain\DeclineReason;
use Phil\ClassifiedsBundle\Domain\Event\AdClosed;
use Phil\ClassifiedsBundle\Domain\Event\AdPublished;
use Phil\ClassifiedsBundle\Domain\Event\AdRejected;
use Phil\ClassifiedsBundle\Domain\Event\ResponseDeclined;
use Phil\ClassifiedsBundle\Domain\Exception\ConcurrentChange;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidAd;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownAd;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Outcome;
use Phil\Listings\Exception\ForbiddenTransition;
use Phil\Listings\Exception\InvalidListing;
use Phil\Listings\KindPolicy;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\ModerationReason;
use Phil\Listings\ResponseId;
use Psr\Clock\ClockInterface;

/**
 * The life of an ad: written, submitted, edited, extended, relaunched and closed by its author; reported by members;
 * approved, rejected or removed by moderators.
 *
 * The author's methods take the author, and answer `UnknownAd` for the ad of someone else. Who may moderate is the
 * application's authorization.
 */
final readonly class Ads
{
    /**
     * @param int $closedDays how many days the page of an ad sold, given or swapped stays, marked so; 0 for none
     */
    public function __construct(
        private AdRepository $ads,
        private AdResponseRepository $responses,
        private AdChanges $changes,
        private AdRules $rules,
        private KindPolicy $policy,
        private ClockInterface $clock,
        private int $closedDays,
    ) {
    }

    /**
     * A new ad, seen by its author only until it is submitted.
     *
     * @throws InvalidAd
     * @throws InvalidListing
     * @throws ConcurrentChange when an ad has the identifier already
     */
    public function draft(ListingId $id, MemberId $author, AdContent $content): Ad
    {
        $now = $this->clock->now();
        $details = $this->rules->details($content, $now);
        $ad = Ad::draft($id, $this->policy, $author, $content->title, $details, $content->location, $this->rules->minimumAge($content), $now);
        $this->ads->add($ad);

        return $ad;
    }

    /**
     * Sends a draft, or a rejected ad, on: to the moderators, or straight to publication, as the site is moderated.
     *
     * @throws UnknownAd
     * @throws ForbiddenTransition
     */
    public function submit(ListingId $id, MemberId $author): Ad
    {
        return $this->changes->changeOwn($id, $author, function (Ad $ad, DateTimeImmutable $now): array {
            $from = $ad->status();
            $ad->follow($ad->listing()->submit($this->policy, $now), $now);

            return $this->changes->moved($from, $ad);
        });
    }

    /**
     * The author rewrites their ad, as long as {@see self::isEditable()} says they may. A published or an expired ad
     * goes back to the moderators when the site reads the ads before they are published.
     *
     * @throws UnknownAd
     * @throws InvalidAd
     * @throws InvalidListing
     * @throws ForbiddenTransition
     */
    public function edit(ListingId $id, MemberId $author, AdContent $content): Ad
    {
        $details = $this->rules->details($content, $this->clock->now());

        return $this->changes->changeOwn($id, $author, function (Ad $ad, DateTimeImmutable $now) use ($content, $details): array {
            $from = $ad->status();
            $listing = $ad->listing()->at($now);
            $ad->rewrite($listing->editByAuthor($this->policy, $content->title, $details->criteria(), $content->location, $this->rules->minimumAge($content), $now), $details, $now);

            return $this->changes->moved($from, $ad);
        });
    }

    /**
     * The team rewrites an ad, whatever its age.
     *
     * @throws UnknownAd
     * @throws InvalidAd
     * @throws InvalidListing
     * @throws ForbiddenTransition
     */
    public function editByTeam(ListingId $id, AdContent $content): Ad
    {
        $details = $this->rules->details($content, $this->clock->now());

        return $this->changes->change($id, function (Ad $ad, DateTimeImmutable $now) use ($content, $details): array {
            $from = $ad->status();
            $ad->rewrite($ad->listing()->at($now)->edit($this->policy, $content->title, $details->criteria(), $content->location, $this->rules->minimumAge($content)), $details, $now);

            return $this->changes->moved($from, $ad);
        });
    }

    /**
     * Whether to show the author the button that edits their ad.
     */
    public function isEditable(Ad $ad): bool
    {
        $now = $this->clock->now();

        return $ad->listing()->at($now)->isEditableByAuthorAt($this->policy, $now);
    }

    /**
     * The author gives their ad more time, counted from its expiry.
     *
     * @throws UnknownAd
     * @throws ForbiddenTransition
     */
    public function extend(ListingId $id, MemberId $author): Ad
    {
        return $this->changes->changeOwn($id, $author, function (Ad $ad, DateTimeImmutable $now): array {
            $listing = $ad->listing()->at($now);
            $ad->follow($listing->extend($this->policy, $now), $now);

            return $this->changes->moved($listing->status, $ad);
        });
    }

    /**
     * The author publishes their ad anew: it comes first in the searches, lasts a whole lifetime, and may be edited
     * again. It counts as an extension.
     *
     * @throws UnknownAd
     * @throws ForbiddenTransition
     */
    public function relaunch(ListingId $id, MemberId $author): Ad
    {
        return $this->changes->changeOwn($id, $author, function (Ad $ad, DateTimeImmutable $now) use ($id, $author): array {
            $ad->follow($ad->listing()->at($now)->relaunch($this->policy, $now), $now);

            return [new AdPublished($id, $author)];
        });
    }

    /**
     * How many members wait for an answer that closing the ad would decline: to tell the author before they close it.
     *
     * @throws UnknownAd
     */
    public function waiting(ListingId $id, MemberId $author): int
    {
        $ad = $this->ads->get($id);

        return $ad instanceof Ad && $ad->author === $author->value ? $this->responses->countPending($id) : throw UnknownAd::withId($id);
    }

    /**
     * The author closes their ad. The responses still waiting are declined at once; those accepted stay so.
     *
     * @throws UnknownAd
     * @throws ForbiddenTransition
     */
    public function close(ListingId $id, MemberId $author, Outcome $outcome): Ad
    {
        return $this->changes->changeOwn($id, $author, function (Ad $ad, DateTimeImmutable $now) use ($id, $author, $outcome): array {
            $closed = $ad->listing()->at($now)->close($this->policy);
            $declined = $this->declineWaiting($id, $now);
            $ad->close($closed, $outcome, $this->closedDays, $now);

            return [new AdClosed($id, $author, $outcome), ...$declined];
        });
    }

    /**
     * A member reports a visible ad; enough reports hide it until a moderator decides.
     *
     * @throws UnknownAd           for an ad members do not see
     * @throws ForbiddenTransition when the author reports their own
     */
    public function report(ListingId $id, MemberId $reporter): Ad
    {
        return $this->changes->change($id, function (Ad $ad, DateTimeImmutable $now) use ($id, $reporter): array {
            if (!$ad->isVisibleAt($now)) {
                throw UnknownAd::withId($id);
            }

            $from = $ad->status();
            $ad->follow($ad->listing()->report($this->policy, $reporter, $now), $now);

            return $this->changes->moved($from, $ad);
        });
    }

    /**
     * A moderator publishes a pending ad, or restores a hidden one.
     *
     * @param int $revision {@see Ad::revision()} as the moderator read it
     *
     * @throws UnknownAd
     * @throws ConcurrentChange    when the author changed the ad since
     * @throws ForbiddenTransition
     */
    public function approve(ListingId $id, int $revision): Ad
    {
        return $this->changes->change($id, function (Ad $ad, DateTimeImmutable $now) use ($revision): array {
            if ($ad->revision() !== $revision) {
                throw ConcurrentChange::meanwhile();
            }

            $from = $ad->status();
            $ad->follow($ad->listing()->approve($this->policy, $now), $now);

            return $this->changes->moved($from, $ad);
        });
    }

    /**
     * A moderator turns a pending ad down; its author may edit it and submit it again.
     *
     * @throws UnknownAd
     * @throws ForbiddenTransition
     */
    public function reject(ListingId $id, ModerationReason $reason): Ad
    {
        return $this->changes->change($id, function (Ad $ad, DateTimeImmutable $now) use ($id, $reason): array {
            $ad->follow($ad->listing()->reject($this->policy, $reason), $now);

            return [new AdRejected($id, MemberId::of($ad->author), $reason, false)];
        });
    }

    /**
     * A moderator removes an ad for good; the responses still waiting are declined.
     *
     * @throws UnknownAd
     * @throws ForbiddenTransition
     */
    public function remove(ListingId $id, ModerationReason $reason): Ad
    {
        return $this->changes->change($id, function (Ad $ad, DateTimeImmutable $now) use ($id, $reason): array {
            $removed = $ad->listing()->at($now)->remove($this->policy, $reason);
            $declined = $this->declineWaiting($id, $now);
            $ad->follow($removed, $now);

            return [new AdRejected($id, MemberId::of($ad->author), $reason, true), ...$declined];
        });
    }

    /**
     * @return list<ResponseDeclined>
     */
    private function declineWaiting(ListingId $id, DateTimeImmutable $now): array
    {
        $declined = [];

        foreach ($this->responses->pending($id) as $response) {
            $response->declineWithAd($now);
            $declined[] = new ResponseDeclined($id, ResponseId::of($response->id), MemberId::of($response->respondent), DeclineReason::AdClosed);
        }

        return $declined;
    }
}
