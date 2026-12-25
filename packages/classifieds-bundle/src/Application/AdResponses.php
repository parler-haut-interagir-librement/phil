<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Application;

use Phil\ClassifiedsBundle\Application\Contract\SuspendedMembers;
use Phil\ClassifiedsBundle\Domain\Contract\AdResponseRepository;
use Phil\ClassifiedsBundle\Domain\DeclineReason;
use Phil\ClassifiedsBundle\Domain\Event\ResponseAccepted;
use Phil\ClassifiedsBundle\Domain\Event\ResponseDeclined;
use Phil\ClassifiedsBundle\Domain\Event\ResponseReceived;
use Phil\ClassifiedsBundle\Domain\Event\ResponseWithdrawn;
use Phil\ClassifiedsBundle\Domain\Exception\ConcurrentChange;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidQuery;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownAd;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownResponse;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Model\AdResponse;
use Phil\Listings\Exception\ForbiddenTransition;
use Phil\Listings\Exception\ResponseRefused;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\Refusal;
use Phil\Listings\Responder;
use Phil\Listings\ResponseId;

/**
 * The answers to the ads. An answer carries no message and gives no address: the author accepts it first, and only then
 * does the application put the two members in touch.
 */
final readonly class AdResponses
{
    public const int MAX_RESULTS = 100;

    public function __construct(
        private AdResponseRepository $responses,
        private AdBoard $board,
        private AdChanges $changes,
        private Responder $responder,
        private ?SuspendedMembers $suspended = null,
    ) {
    }

    /**
     * Why the member may not answer the ad, or null when they may: to show the button, or say why there is none.
     */
    public function refusal(Ad $ad, MemberId $respondent): ?Refusal
    {
        $listing = $ad->listing();

        return $this->isEitherSuspended($listing->author, $respondent)
            ? Refusal::NotOpen
            : $this->responder->refusal($listing, $respondent);
    }

    /**
     * @throws UnknownAd
     * @throws ResponseRefused
     * @throws ConcurrentChange when a response to another ad took the identifier at the same instant
     */
    public function respond(ListingId $ad, ResponseId $id, MemberId $respondent): AdResponse
    {
        $this->board->show($ad, $respondent);
        $this->changes->change($ad, function (Ad $current) use ($ad, $id, $respondent): array {
            $this->expectActive(MemberId::of($current->author), $respondent);
            $this->responder->respond($current->listing(), $id, $respondent);

            return [new ResponseReceived($ad, $id, MemberId::of($current->author))];
        });

        return $this->get($id);
    }

    /**
     * The author accepts a waiting response: both consent to be put in touch.
     *
     * @throws UnknownResponse
     * @throws ResponseRefused
     * @throws ForbiddenTransition
     */
    public function accept(ResponseId $id, MemberId $author): AdResponse
    {
        $response = $this->received($id, $author);
        $this->changes->changeOwn(ListingId::of($response->ad->id), $author, function (Ad $ad) use ($id, $author): array {
            $current = $this->current($id);
            $respondent = MemberId::of($current->respondent);
            $firsts = [!$this->responses->hasMadeContact($author), !$this->responses->hasMadeContact($respondent)];

            $this->expectActive($author, $respondent);
            $this->responder->accept($ad->listing(), $current->response());

            return [new ResponseAccepted(ListingId::of($ad->id), $id, $author, $respondent, ...$firsts)];
        });

        return $response;
    }

    /**
     * @throws UnknownResponse
     * @throws ForbiddenTransition
     */
    public function decline(ResponseId $id, MemberId $author): AdResponse
    {
        $response = $this->received($id, $author);
        $this->changes->changeOwn(ListingId::of($response->ad->id), $author, function (Ad $ad) use ($id): array {
            $current = $this->current($id);
            $this->responder->decline($ad->listing(), $current->response());

            return [new ResponseDeclined(ListingId::of($ad->id), $id, MemberId::of($current->respondent), DeclineReason::Author)];
        });

        return $response;
    }

    /**
     * The member takes their response back, waiting or accepted: their consent ends with it.
     *
     * @throws UnknownResponse
     * @throws ForbiddenTransition
     */
    public function withdraw(ResponseId $id, MemberId $respondent): AdResponse
    {
        $response = $this->get($id);

        if ($response->respondent !== $respondent->value) {
            throw UnknownResponse::withId($id);
        }

        $this->changes->change(ListingId::of($response->ad->id), function (Ad $ad) use ($id): array {
            $this->responder->withdraw($this->current($id)->response());

            return [new ResponseWithdrawn(ListingId::of($ad->id), $id, MemberId::of($ad->author))];
        });

        return $response;
    }

    /**
     * The responses to the ad of the author, newest first.
     *
     * @return list<AdResponse>
     *
     * @throws UnknownAd
     * @throws InvalidQuery
     */
    public function ofAd(ListingId $ad, MemberId $author, int $limit = 50, int $offset = 0): array
    {
        $this->expectPage($limit, $offset);
        $this->board->own($ad, $author);

        return $this->responses->ofAd($ad, $limit, $offset);
    }

    /**
     * The responses the member sent, newest first.
     *
     * @return list<AdResponse>
     *
     * @throws InvalidQuery
     */
    public function ofRespondent(MemberId $respondent, int $limit = 50, int $offset = 0): array
    {
        $this->expectPage($limit, $offset);

        return $this->responses->ofRespondent($respondent, $limit, $offset);
    }

    private function isEitherSuspended(MemberId $author, MemberId $respondent): bool
    {
        return true === $this->suspended?->isSuspended($author) || true === $this->suspended?->isSuspended($respondent);
    }

    /**
     * @throws ResponseRefused
     */
    private function expectActive(MemberId $author, MemberId $respondent): void
    {
        if ($this->isEitherSuspended($author, $respondent)) {
            throw ResponseRefused::for(Refusal::NotOpen);
        }
    }

    private function received(ResponseId $id, MemberId $author): AdResponse
    {
        $response = $this->get($id);

        return $response->author === $author->value ? $response : throw UnknownResponse::withId($id);
    }

    private function get(ResponseId $id): AdResponse
    {
        return $this->responses->get($id) ?? throw UnknownResponse::withId($id);
    }

    private function current(ResponseId $id): AdResponse
    {
        return $this->responses->current($id) ?? throw UnknownResponse::withId($id);
    }

    private function expectPage(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > self::MAX_RESULTS || $offset < 0) {
            throw InvalidQuery::because(\sprintf('A page holds 1 to %d responses, and starts at the first or after.', self::MAX_RESULTS));
        }
    }
}
