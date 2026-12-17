<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Application\Subscription;

use DateInterval;
use DateTimeImmutable;
use SensitiveParameter;

/**
 * A reader's subscription to the changes of what a link shares: no account, only an address, which receives nothing
 * but the link of its confirmation until that link is followed (double opt-in).
 *
 * The token of its emails is kept as its keyed hash; `$sealed` holds the token and the address of the link, sealed
 * under a key of the bundle, since the emails give them back and the database keeps no token in clear.
 */
final readonly class Subscription
{
    /**
     * How long the link of a confirmation works.
     */
    public const string CONFIRMATION_LIFETIME = 'P2D';

    /**
     * @param string $emailKey the keyed hash of the lowercase address: one subscription per link and address
     * @param string $locale   the language of its emails, the one of the page it was asked from
     */
    public function __construct(
        public string $id,
        public string $linkId,
        #[SensitiveParameter]
        public string $email,
        public string $emailKey,
        public string $tokenHash,
        #[SensitiveParameter]
        public string $sealed,
        public string $locale,
        public SubscriptionStatus $status,
        public DateTimeImmutable $requestedAt,
        public ?DateTimeImmutable $confirmedAt = null,
    ) {
    }

    public function awaitsConfirmation(DateTimeImmutable $at): bool
    {
        return SubscriptionStatus::Pending === $this->status
            && $at < $this->requestedAt->add(new DateInterval(self::CONFIRMATION_LIFETIME));
    }

    public function confirmed(DateTimeImmutable $at): self
    {
        return new self($this->id, $this->linkId, $this->email, $this->emailKey, $this->tokenHash, $this->sealed, $this->locale, SubscriptionStatus::Confirmed, $this->requestedAt, $at);
    }

    public function stopped(): self
    {
        return new self($this->id, $this->linkId, $this->email, $this->emailKey, $this->tokenHash, $this->sealed, $this->locale, SubscriptionStatus::Stopped, $this->requestedAt, $this->confirmedAt);
    }

    /**
     * Asked for again: a new token, a new confirmation to follow.
     */
    public function requestedAgain(string $tokenHash, #[SensitiveParameter] string $sealed, string $locale, DateTimeImmutable $at): self
    {
        return new self($this->id, $this->linkId, $this->email, $this->emailKey, $tokenHash, $sealed, $locale, SubscriptionStatus::Pending, $at);
    }
}
