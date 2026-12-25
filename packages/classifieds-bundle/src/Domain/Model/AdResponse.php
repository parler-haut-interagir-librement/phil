<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\ClassifiedsBundle\Domain\DeclineReason;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\Response;
use Phil\Listings\ResponseId;
use Phil\Listings\ResponseStatus;

/**
 * A member's answer to an ad: the response of phil/listings, without message. The members write to each other only once
 * the author has accepted it.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_classifieds_response_open', columns: ['ad_id', 'open_respondent'])]
#[ORM\Index(name: 'phil_classifieds_response_ad', columns: ['ad_id', 'status', 'sent_at'])]
#[ORM\Index(name: 'phil_classifieds_response_respondent', columns: ['respondent', 'sent_at'])]
#[ORM\Index(name: 'phil_classifieds_response_author', columns: ['author', 'accepted_at'])]
final class AdResponse
{
    public const string TABLE = 'phil_classifieds_response';

    #[ORM\Column(name: 'status', length: 16, enumType: ResponseStatus::class)]
    private ResponseStatus $status = ResponseStatus::Pending;

    #[ORM\Column(name: 'decided_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $decidedAt = null;

    /** Kept once the response is withdrawn: the members did write to each other. */
    #[ORM\Column(name: 'accepted_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $acceptedAt = null;

    #[ORM\Column(name: 'decline_reason', length: 16, nullable: true, enumType: DeclineReason::class)]
    private ?DeclineReason $declineReason = null;

    /** The respondent while the response is open, else null: the database keeps one open response by member and ad. */
    #[ORM\Column(name: 'open_respondent', length: MemberId::MAX_LENGTH, nullable: true)]
    private ?string $openRespondent;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: ResponseId::MAX_LENGTH)]
        public readonly string $id,
        #[ORM\ManyToOne(targetEntity: Ad::class)]
        #[ORM\JoinColumn(name: 'ad_id', nullable: false, onDelete: 'CASCADE')]
        public readonly Ad $ad,
        #[ORM\Column(name: 'author', length: MemberId::MAX_LENGTH)]
        public readonly string $author,
        #[ORM\Column(name: 'respondent', length: MemberId::MAX_LENGTH)]
        public readonly string $respondent,
        // Not readonly: reading the row again under a lock gives another object for the same instant, which the ORM refuses.
        #[ORM\Column(name: 'sent_at', type: 'datetime_utc_immutable')]
        public private(set) DateTimeImmutable $sentAt,
    ) {
        $this->openRespondent = $respondent;
    }

    public static function send(ResponseId $id, Ad $ad, MemberId $respondent, DateTimeImmutable $at): self
    {
        return new self($id->value, $ad, $ad->author, $respondent->value, $at);
    }

    public function response(): Response
    {
        return Response::restore(ResponseId::of($this->id), ListingId::of($this->ad->id), MemberId::of($this->respondent), $this->status, $this->sentAt, $this->decidedAt);
    }

    /**
     * Takes the response after one of its transitions.
     */
    public function follow(Response $response): void
    {
        $this->status = $response->status;
        $this->decidedAt = $response->decidedAt;
        $this->openRespondent = $response->isOpen() ? $this->respondent : null;

        if (ResponseStatus::Accepted === $response->status) {
            $this->acceptedAt = $response->decidedAt;
        }

        if (ResponseStatus::Declined === $response->status) {
            $this->declineReason ??= DeclineReason::Author;
        }
    }

    /**
     * Declines a response still waiting when its ad ended.
     */
    public function declineWithAd(DateTimeImmutable $at): void
    {
        $declined = $this->response()->decline($at);
        $this->declineReason = DeclineReason::AdClosed;
        $this->follow($declined);
    }

    public function status(): ResponseStatus
    {
        return $this->status;
    }

    public function declineReason(): ?DeclineReason
    {
        return $this->declineReason;
    }

    public function decidedAt(): ?DateTimeImmutable
    {
        return $this->decidedAt;
    }

    /**
     * Whether both members consent to be put in touch.
     */
    public function permitsContact(): bool
    {
        return ResponseStatus::Accepted === $this->status;
    }
}
