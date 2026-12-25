<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Application;

use DateTimeImmutable;
use Phil\Listings\Contract\BlockList;
use Phil\Listings\Contract\MemberAges;
use Phil\Listings\Criteria;
use Phil\Listings\Exception\ForbiddenTransition;
use Phil\Listings\Exception\InvalidListing;
use Phil\Listings\Exception\ResponseRefused;
use Phil\Listings\Exception\UnknownKind;
use Phil\Listings\KindPolicy;
use Phil\Listings\Listing;
use Phil\Listings\ListingId;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\Responder;
use Phil\Listings\Response;
use Phil\Listings\ResponseId;
use Phil\Listings\ResponseStatus;
use Phil\Listings\Title;
use Phil\MatchmakingBundle\Domain\AcceptanceMode;
use Phil\MatchmakingBundle\Domain\Attendance;
use Phil\MatchmakingBundle\Domain\Contract\Participation;
use Phil\MatchmakingBundle\Domain\Contract\PartnerListings;
use Phil\MatchmakingBundle\Domain\Contract\ResponseRecords;
use Phil\MatchmakingBundle\Domain\Contract\ResponseTimeOptIns;
use Phil\MatchmakingBundle\Domain\DeclineReason;
use Phil\MatchmakingBundle\Domain\Event\IntroductionEnded;
use Phil\MatchmakingBundle\Domain\Event\ListingExpiresSoon;
use Phil\MatchmakingBundle\Domain\Event\PartnersIntroduced;
use Phil\MatchmakingBundle\Domain\Event\ResponseDeclined;
use Phil\MatchmakingBundle\Domain\Exception\IdentifierTaken;
use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;
use Phil\MatchmakingBundle\Domain\Exception\ParticipationRefused;
use Phil\MatchmakingBundle\Domain\Exception\UnknownListing;
use Phil\MatchmakingBundle\Domain\Exception\UnknownResponse;
use Phil\MatchmakingBundle\Domain\Introduction;
use Phil\MatchmakingBundle\Domain\MatchmakingTerms;
use Phil\MatchmakingBundle\Domain\PartnerMatch;
use Phil\MatchmakingBundle\Domain\PartnerQuery;
use Phil\MatchmakingBundle\Domain\ResponseRecord;
use Phil\MatchmakingBundle\Domain\ResponseTime;
use Phil\MatchmakingBundle\Domain\WidenedMatch;
use Phil\MatchmakingBundle\Domain\WideningSearch;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Searches for partners as one kind of listing: posting one, finding the ones a member may answer, and introducing two
 * members once both consented.
 *
 * Every step first asks {@see Participation} whether the member may take part — a minor only with their guardian's
 * consent —, then leaves the rules of a listing to phil/listings. Which member may call which step — the author to
 * edit or accept, a respondent to withdraw — is the application's authorization. It keeps no state between calls and
 * is safe in a long-running worker.
 *
 * A search takes its responses at once or as applications, as its author chose or else as the site's terms say. An
 * application waits for its author until its deadline, then lapses; the reason it was declined is the candidate's
 * alone to read, and whether an introduced partner came is the author's alone. Without opt-ins the site shows no
 * response time.
 */
final readonly class Matchmaking
{
    /** The most visible listings one search reads, so that its cost stays bounded however many are posted. */
    public const int MAX_SCANNED = 1_000;

    public const int MAX_SWEEP = 1_000;

    private ResponseRecords $records;

    /**
     * @param ?ResponseRecords $records where the records of the responses live; without one, the listings' store
     *                                  when it keeps them too, as the in-memory store does
     *
     * @throws InvalidQuery when no store keeps the records of the responses
     */
    public function __construct(
        private PartnerListings $listings,
        private KindPolicy $policy,
        private Responder $responder,
        private Participation $participation,
        private BlockList $blocks,
        private MemberAges $ages,
        private EventDispatcherInterface $events,
        private ClockInterface $clock,
        private MatchmakingTerms $terms = new MatchmakingTerms(),
        private ?ResponseTimeOptIns $responseTimeOptIns = null,
        ?ResponseRecords $records = null,
    ) {
        $this->records = $records ?? ($listings instanceof ResponseRecords ? $listings : throw InvalidQuery::because('Matchmaking needs a store of ResponseRecords.'));
    }

    /**
     * A new search for partners, seen by its author only until it is submitted; without an acceptance mode, it takes
     * the site's.
     *
     * @throws ParticipationRefused
     * @throws InvalidListing
     * @throws IdentifierTaken      when a listing already has the identifier, the author's own included
     */
    public function draft(ListingId $id, MemberId $author, Title $title, Criteria $criteria, Location $location, ?int $minimumAge = null, ?AcceptanceMode $acceptance = null): Listing
    {
        $this->expectParticipant($author);
        $listing = Listing::draft($id, $this->policy, $author, $title, $criteria, $location, $minimumAge, $this->clock->now());

        if (!$this->listings->add($listing)) {
            throw IdentifierTaken::for($id->value);
        }

        $this->saveAcceptance($listing->id, $acceptance);

        return $listing;
    }

    /**
     * Sends a draft on: to the moderators, or straight to publication, as the kind is moderated.
     *
     * @throws UnknownListing
     * @throws ParticipationRefused
     * @throws ForbiddenTransition
     */
    public function submit(ListingId $id): Listing
    {
        $listing = $this->listing($id);
        $this->expectParticipant($listing->author);

        return $this->saved($listing->submit($this->policy, $this->clock->now()));
    }

    /**
     * @throws UnknownListing
     * @throws ParticipationRefused
     * @throws ForbiddenTransition
     * @throws InvalidListing
     */
    public function edit(ListingId $id, Title $title, Criteria $criteria, Location $location, ?int $minimumAge = null, ?AcceptanceMode $acceptance = null): Listing
    {
        $listing = $this->listing($id);
        $this->expectParticipant($listing->author);
        $edited = $this->saved($listing->edit($this->policy, $title, $criteria, $location, $minimumAge));
        $this->saveAcceptance($edited->id, $acceptance);

        return $edited;
    }

    /**
     * How the search takes its responses: as its author chose, or as the site's terms say.
     *
     * @throws UnknownListing
     */
    public function acceptanceOf(ListingId $id): AcceptanceMode
    {
        return $this->acceptance($this->listing($id));
    }

    /**
     * @throws UnknownListing
     * @throws ParticipationRefused
     * @throws ForbiddenTransition
     */
    public function extend(ListingId $id): Listing
    {
        $listing = $this->listing($id);
        $this->expectParticipant($listing->author);

        return $this->saved($listing->extend($this->policy, $this->clock->now()));
    }

    /**
     * The author closes the search: partners found, or no longer wanted. A member may always close their own, consent
     * or not.
     *
     * @throws UnknownListing
     * @throws ForbiddenTransition
     */
    public function close(ListingId $id): Listing
    {
        return $this->saved($this->listing($id)->close($this->policy));
    }

    /**
     * The visible searches the member may answer, whose criteria meet the wanted ones and whose place the searcher
     * admits, newest first: never their own, never one whose author and the searcher blocked each other, never one
     * whose minimum age the searcher does not meet.
     *
     * @return list<PartnerMatch>
     *
     * @throws ParticipationRefused
     */
    public function search(MemberId $searcher, PartnerQuery $query): array
    {
        $this->expectParticipant($searcher);
        $now = $this->clock->now();

        return $this->found($searcher, $query, $now, new LazyAge($this->ages, $searcher, $now));
    }

    /**
     * The partners each step of the search finds once its wait has passed, narrowest step first, every listing once:
     * the narrower steps fill the results before the wider ones add theirs.
     *
     * @return list<WidenedMatch>
     *
     * @throws ParticipationRefused
     */
    public function searchWidening(MemberId $searcher, WideningSearch $search): array
    {
        $this->expectParticipant($searcher);
        $now = $this->clock->now();
        $age = new LazyAge($this->ages, $searcher, $now);
        $matches = [];

        foreach ($search->stepsAt($now) as $step => $wideningStep) {
            foreach ($this->found($searcher, $wideningStep->query, $now, $age) as $match) {
                $matches[$match->listing->value] ??= new WidenedMatch($step, $match);

                if (\count($matches) === $search->limit) {
                    return array_values($matches);
                }
            }
        }

        return array_values($matches);
    }

    /**
     * The member answers a search: their consent to be put in touch. A search taken at once introduces them on the
     * spot, and the response comes back accepted; otherwise it is an application, pending until the author decides
     * or its deadline passes.
     *
     * @throws UnknownListing
     * @throws ParticipationRefused
     * @throws ResponseRefused
     * @throws UnknownKind
     * @throws ForbiddenTransition
     */
    public function respond(ListingId $id, ResponseId $response, MemberId $respondent): Response
    {
        $listing = $this->listing($id);
        $this->expectParticipant($respondent);

        if (AcceptanceMode::Instant === $this->acceptance($listing)) {
            // Checked before the response is sent, so that a refusal leaves no response pending without a deadline.
            $this->expectParticipant($listing->author);

            return $this->introduce($listing, $this->responder->respond($listing, $response, $respondent));
        }

        $sent = $this->responder->respond($listing, $response, $respondent);
        $this->records->saveRecord(ResponseRecord::of($sent, $listing->author, $sent->sentAt->modify(\sprintf('+%d days', $this->terms->answerDays))));

        return $sent;
    }

    /**
     * The author accepts a response, and so introduces the two members. Both must still be allowed to take part: a
     * guardian may have withdrawn a consent since the response was sent.
     *
     * @throws UnknownListing
     * @throws ParticipationRefused
     * @throws ResponseRefused
     * @throws ForbiddenTransition
     */
    public function accept(ListingId $id, Response $response): Introduction
    {
        $listing = $this->listing($id);
        $accepted = $this->introduce($listing, $response);

        return new Introduction($listing->id, $accepted->id, $listing->author, $accepted->respondent);
    }

    /**
     * The author declines an application, with a reason from {@see DeclineReason::choosable()} or none; only the
     * candidate reads it.
     *
     * @throws UnknownListing
     * @throws ResponseRefused
     * @throws ForbiddenTransition
     * @throws InvalidQuery        when the reason is one only the sweep gives
     */
    public function decline(ListingId $id, Response $response, ?DeclineReason $reason = null): Response
    {
        if (DeclineReason::NoAnswer === $reason) {
            throw InvalidQuery::because('An author declines with a reason of their own; "no answer" is the sweep\'s.');
        }

        $listing = $this->listing($id);
        $declined = $this->responder->decline($listing, $response);
        $this->declined($this->recordOf($listing, $response)->following($declined, $reason));

        return $declined;
    }

    /**
     * Why the application was declined, for its candidate only: anyone else, the author included, reads null.
     *
     * @throws UnknownResponse
     */
    public function declineReason(ResponseId $response, MemberId $viewer): ?DeclineReason
    {
        $record = $this->record($response);

        return $record->respondent->equals($viewer) ? $record->declineReason : null;
    }

    /**
     * The author notes whether the introduced partner came to the meeting; a later note replaces it.
     *
     * @throws UnknownResponse
     * @throws ForbiddenTransition when the partner was not introduced
     */
    public function noteAttendance(ResponseId $response, Attendance $attendance): ResponseRecord
    {
        $record = $this->record($response)->attended($attendance);
        $this->records->saveRecord($record);

        return $record;
    }

    /**
     * Whether the introduced partner came, for the author only: anyone else, the partner included, reads null.
     *
     * @throws UnknownResponse
     */
    public function attendance(ResponseId $response, MemberId $viewer): ?Attendance
    {
        $record = $this->record($response);

        return $record->author->equals($viewer) ? $record->attendance : null;
    }

    /**
     * How long the search's author usually takes to answer an application, when the site shows response times, the
     * author turned it on, and they decided enough applications for a median to mean something.
     *
     * @throws UnknownListing
     */
    public function responseTimeOf(ListingId $id): ?ResponseTime
    {
        if (!$this->responseTimeOptIns instanceof ResponseTimeOptIns) {
            return null;
        }

        $author = $this->listing($id)->author;

        if (!$this->responseTimeOptIns->showsResponseTime($author)) {
            return null;
        }

        $seconds = [];

        foreach ($this->records->decisionsFor($author, ResponseTime::SAMPLE) as $record) {
            $decision = $record->author->equals($author) ? $record->decisionSeconds() : null;

            if (null !== $decision) {
                $seconds[] = $decision;
            }

            if (ResponseTime::SAMPLE === \count($seconds)) {
                break;
            }
        }

        return ResponseTime::of($seconds);
    }

    /**
     * The respondent takes their response back; an introduction it made ends with it.
     *
     * @throws UnknownListing
     * @throws ForbiddenTransition
     */
    public function withdraw(Response $response): Response
    {
        $listing = $this->listing($response->listing);
        $withdrawn = $this->responder->withdraw($response);
        $this->records->saveRecord($this->recordOf($listing, $response)->following($withdrawn));

        if (ResponseStatus::Accepted === $response->status) {
            $this->events->dispatch(new IntroductionEnded($listing->id->value, $response->id->value, $listing->author->value, $response->respondent->value));
        }

        return $withdrawn;
    }

    /**
     * Expires the searches whose expiry has come, reminds once the author of each one near its expiry that may still
     * be extended, and lets lapse the applications past their deadline. A scheduler runs it; each run reads at most
     * `$limit` listings and `$limit` applications.
     *
     * @throws InvalidQuery        when the limit is out of bounds
     * @throws ForbiddenTransition
     */
    public function sweep(int $limit = 100): SweepResult
    {
        if ($limit < 1 || $limit > self::MAX_SWEEP) {
            throw InvalidQuery::because(\sprintf('A sweep reads 1 to %d listings; %d is out of bounds.', self::MAX_SWEEP, $limit));
        }

        $now = $this->clock->now();
        $expired = 0;
        $reminded = 0;

        foreach ($this->listings->expiringBy($this->policy->kind, $now->modify(\sprintf('+%d days', $this->policy->reminderDays)), $limit) as $listing) {
            $current = $listing->at($now);

            if ($current !== $listing) {
                $this->listings->save($current);
                ++$expired;
            } elseif ($listing->expiresAt instanceof DateTimeImmutable && $listing->needsReminderAt($this->policy, $now)) {
                $this->listings->save($listing->markReminded($now));
                $this->events->dispatch(new ListingExpiresSoon($listing->id->value, $listing->author->value, $listing->expiresAt));
                ++$reminded;
            }
        }

        return new SweepResult($expired, $reminded, $this->lapse($now, $limit));
    }

    private function lapse(DateTimeImmutable $now, int $limit): int
    {
        $lapsed = 0;

        foreach ($this->records->overdue($now, $limit) as $record) {
            if (!$record->isOverdueAt($now)) {
                continue;
            }

            $listing = $this->listings->get($record->listing);
            $response = $record->toResponse();
            // A listing the application deleted takes its responses with it; the record still lapses.
            $declined = $listing instanceof Listing ? $this->responder->decline($listing, $response) : $response->decline($now);
            $this->declined($record->following($declined, DeclineReason::NoAnswer));
            ++$lapsed;
        }

        return $lapsed;
    }

    /**
     * @throws ParticipationRefused
     * @throws ResponseRefused
     * @throws ForbiddenTransition
     */
    private function introduce(Listing $listing, Response $response): Response
    {
        $this->expectParticipant($listing->author);
        $this->expectParticipant($response->respondent);
        $accepted = $this->responder->accept($listing, $response);
        $this->records->saveRecord($this->recordOf($listing, $response)->following($accepted));
        $this->events->dispatch(new PartnersIntroduced($listing->id->value, $accepted->id->value, $listing->author->value, $accepted->respondent->value));

        return $accepted;
    }

    private function declined(ResponseRecord $record): void
    {
        $this->records->saveRecord($record);
        $this->events->dispatch(new ResponseDeclined($record->listing->value, $record->response->value, $record->respondent->value));
    }

    /**
     * @return list<PartnerMatch>
     */
    private function found(MemberId $searcher, PartnerQuery $query, DateTimeImmutable $now, LazyAge $age): array
    {
        $matches = [];
        $scanned = 0;

        foreach ($this->listings->visible($this->policy->kind, $query->place, $now) as $listing) {
            if ($this->isFoundBy($listing, $searcher, $query, $now, $age)) {
                $matches[] = PartnerMatch::of($listing, $searcher);

                if (\count($matches) === $query->limit) {
                    break;
                }
            }

            if (self::MAX_SCANNED === ++$scanned) {
                break;
            }
        }

        return $matches;
    }

    private function isFoundBy(Listing $listing, MemberId $searcher, PartnerQuery $query, DateTimeImmutable $now, LazyAge $age): bool
    {
        return $listing->kind->equals($this->policy->kind)
            && $listing->isVisibleAt($now)
            && $query->place->admits($listing->location)
            && $listing->criteria->meets($query->wanted)
            && !$listing->author->equals($searcher)
            && ($listing->admitsAge(null) || $listing->admitsAge($age->get()))
            && !$this->blocks->isBlocked($listing->author, $searcher);
    }

    private function listing(ListingId $id): Listing
    {
        $listing = $this->listings->get($id);

        if (!$listing instanceof Listing || !$listing->kind->equals($this->policy->kind)) {
            throw UnknownListing::for($id);
        }

        return $listing;
    }

    private function acceptance(Listing $listing): AcceptanceMode
    {
        return $this->listings->acceptanceOf($listing->id) ?? $this->terms->defaultAcceptance;
    }

    private function saveAcceptance(ListingId $listing, ?AcceptanceMode $acceptance): void
    {
        if ($acceptance instanceof AcceptanceMode) {
            $this->listings->saveAcceptance($listing, $acceptance);
        }
    }

    /**
     * The record of a response, or a fresh one without deadline for a response sent before matchmaking kept records.
     */
    private function recordOf(Listing $listing, Response $response): ResponseRecord
    {
        return $this->records->record($response->id) ?? ResponseRecord::of($response, $listing->author, null);
    }

    private function record(ResponseId $response): ResponseRecord
    {
        return $this->records->record($response) ?? throw UnknownResponse::for($response);
    }

    private function saved(Listing $listing): Listing
    {
        $this->listings->save($listing);

        return $listing;
    }

    private function expectParticipant(MemberId $member): void
    {
        if (!$this->participation->allows($member)) {
            throw ParticipationRefused::for($member);
        }
    }
}
