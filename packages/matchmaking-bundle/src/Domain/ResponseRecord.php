<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain;

use DateTimeImmutable;
use Phil\Listings\Exception\ForbiddenTransition;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\Response;
use Phil\Listings\ResponseId;
use Phil\Listings\ResponseStatus;

/**
 * What matchmaking keeps of one response beyond phil/listings: the author it went to, the deadline of an
 * application, the reason it was declined, and whether the introduced partner came.
 *
 * Its status follows the response's, so that the response can be rebuilt from it.
 */
final readonly class ResponseRecord
{
    private function __construct(
        public ResponseId $response,
        public ListingId $listing,
        public MemberId $author,
        public MemberId $respondent,
        public ResponseStatus $status,
        public DateTimeImmutable $sentAt,
        public ?DateTimeImmutable $answerBy,
        public ?DateTimeImmutable $decidedAt,
        public ?DeclineReason $declineReason,
        public ?Attendance $attendance,
    ) {
    }

    /**
     * The record of a response as phil/listings holds it; `$answerBy` is the deadline of an application, null for a
     * response taken at once.
     */
    public static function of(Response $response, MemberId $author, ?DateTimeImmutable $answerBy): self
    {
        return new self($response->id, $response->listing, $author, $response->respondent, $response->status, $response->sentAt, $answerBy, $response->decidedAt, null, null);
    }

    /**
     * Rebuilds a stored record.
     */
    public static function restore(
        ResponseId $response,
        ListingId $listing,
        MemberId $author,
        MemberId $respondent,
        ResponseStatus $status,
        DateTimeImmutable $sentAt,
        ?DateTimeImmutable $answerBy,
        ?DateTimeImmutable $decidedAt,
        ?DeclineReason $declineReason,
        ?Attendance $attendance,
    ): self {
        return new self($response, $listing, $author, $respondent, $status, $sentAt, $answerBy, $decidedAt, $declineReason, $attendance);
    }

    /**
     * The record once its response changed; a declined one keeps the reason.
     */
    public function following(Response $response, ?DeclineReason $declineReason = null): self
    {
        return new self($this->response, $this->listing, $this->author, $this->respondent, $response->status, $this->sentAt, $this->answerBy, $response->decidedAt, $declineReason, $this->attendance);
    }

    /**
     * @throws ForbiddenTransition when the partner was not introduced
     */
    public function attended(Attendance $attendance): self
    {
        if (ResponseStatus::Accepted !== $this->status) {
            throw ForbiddenTransition::because(\sprintf('Only an introduced partner has an attendance; this response is %s.', $this->status->value));
        }

        return new self($this->response, $this->listing, $this->author, $this->respondent, $this->status, $this->sentAt, $this->answerBy, $this->decidedAt, $this->declineReason, $attendance);
    }

    /**
     * The response as phil/listings knows it.
     */
    public function toResponse(): Response
    {
        return Response::restore($this->response, $this->listing, $this->respondent, $this->status, $this->sentAt, $this->decidedAt);
    }

    /**
     * Whether an application still waits for its author past its deadline.
     */
    public function isOverdueAt(DateTimeImmutable $at): bool
    {
        return ResponseStatus::Pending === $this->status && $this->answerBy instanceof DateTimeImmutable && $this->answerBy <= $at;
    }

    /**
     * How long the author took to decide an application, in seconds; null for a response taken at once, or one the
     * author has not decided — a withdrawn one included. A lapsed application counts until its deadline, however late
     * the sweep found it.
     */
    public function decisionSeconds(): ?int
    {
        if (!$this->answerBy instanceof DateTimeImmutable || !$this->decidedAt instanceof DateTimeImmutable) {
            return null;
        }

        if (ResponseStatus::Accepted !== $this->status && ResponseStatus::Declined !== $this->status) {
            return null;
        }

        $decidedAt = DeclineReason::NoAnswer === $this->declineReason ? $this->answerBy : $this->decidedAt;

        return $decidedAt->getTimestamp() - $this->sentAt->getTimestamp();
    }
}
