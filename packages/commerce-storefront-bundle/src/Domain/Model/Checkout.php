<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\CommerceStorefrontBundle\Domain\Exception\StorefrontRefused;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;

/**
 * What a buyer gives at checkout, kept beside their order and nowhere else: the email address and the shipping
 * address, whether they asked for an account, and the idempotency key of the placement, which makes a second
 * submission of the same page a no-op. A guest's details belong to the order: no customer record is made of them
 * unless the buyer asks for it, and they are forgotten once the retention the application sets is over.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_storefront_checkout')]
#[ORM\UniqueConstraint(name: 'phil_storefront_checkout_idempotency', columns: ['idempotency_key'])]
#[ORM\Index(name: 'phil_storefront_checkout_placed', columns: ['placed_at'])]
#[ORM\Index(name: 'phil_storefront_checkout_claimed', columns: ['claimed_by'])]
final class Checkout
{
    #[ORM\Column(name: 'email', length: 254, nullable: true)]
    private ?string $email = null;

    /** @var array<string, string|null>|null */
    #[ORM\Column(name: 'address', type: 'json', nullable: true)]
    private ?array $address = null;

    #[ORM\Column(name: 'wants_account', options: ['default' => false])]
    private bool $wantsAccount = false;

    #[ORM\Column(name: 'idempotency_key', length: 64, nullable: true)]
    private ?string $idempotencyKey = null;

    #[ORM\Column(name: 'payment_method', length: 64, nullable: true)]
    private ?string $paymentMethod = null;

    #[ORM\Column(name: 'placed_at', nullable: true)]
    private ?DateTimeImmutable $placedAt = null;

    #[ORM\Column(name: 'forgotten_at', nullable: true)]
    private ?DateTimeImmutable $forgottenAt = null;

    #[ORM\Column(name: 'claimed_by', length: 255, nullable: true)]
    private ?string $claimedBy = null;

    #[ORM\Column(name: 'claimed_at', nullable: true)]
    private ?DateTimeImmutable $claimedAt = null;

    #[ORM\Column(name: 'claim_link', length: 255, nullable: true)]
    private ?string $claimLink = null;

    #[ORM\Column(name: 'claim_sent_at', nullable: true)]
    private ?DateTimeImmutable $claimSentAt = null;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'order_number', length: 64)]
        public readonly string $orderNumber,
        #[ORM\Column(name: 'started_at')]
        public readonly DateTimeImmutable $startedAt,
    ) {
    }

    public static function start(string $orderNumber, DateTimeImmutable $at): self
    {
        return new self($orderNumber, $at);
    }

    /**
     * Records the buyer's details, as many times as they change them before placing the order.
     *
     * @throws StorefrontRefused once the order is placed
     */
    public function describe(EmailAddress $email, ShippingAddress $address, bool $wantsAccount): void
    {
        $this->refuseOncePlaced();
        $this->email = $email->value;
        $this->address = $address->toArray();
        $this->wantsAccount = $wantsAccount;
    }

    public function email(): ?EmailAddress
    {
        return null === $this->email ? null : EmailAddress::of($this->email);
    }

    public function address(): ?ShippingAddress
    {
        return null === $this->address ? null : ShippingAddress::fromArray($this->address);
    }

    public function wantsAccount(): bool
    {
        return $this->wantsAccount;
    }

    public function isDescribed(): bool
    {
        return null !== $this->email && null !== $this->address;
    }

    /**
     * Records the placement under its idempotency key.
     *
     * @throws StorefrontRefused when the details are missing, the key is malformed, or the order is placed under another key
     */
    public function place(string $idempotencyKey, string $paymentMethod, DateTimeImmutable $at): void
    {
        self::checkKey($idempotencyKey);

        if ($this->placedAt instanceof DateTimeImmutable) {
            throw StorefrontRefused::because('The order is placed already.');
        }

        if (!$this->isDescribed()) {
            throw StorefrontRefused::because('An order is placed once the buyer gave their details.');
        }

        $this->idempotencyKey = $idempotencyKey;
        $this->paymentMethod = $paymentMethod;
        $this->placedAt = $at;
    }

    public function isPlacedUnder(string $idempotencyKey): bool
    {
        return $this->placedAt instanceof DateTimeImmutable && $this->idempotencyKey === $idempotencyKey;
    }

    public function placedAt(): ?DateTimeImmutable
    {
        return $this->placedAt;
    }

    public function paymentMethod(): ?string
    {
        return $this->paymentMethod;
    }

    /**
     * Attaches a guest's placed order to the customer who confirmed its claim link: the core keeps the customer of a
     * cart only, so the storefront keeps the one who claimed the order afterwards.
     *
     * @throws StorefrontRefused when the order is not placed, or claimed already
     */
    public function claim(string $customer, DateTimeImmutable $at): void
    {
        if (!$this->placedAt instanceof DateTimeImmutable) {
            throw StorefrontRefused::because('Only a placed order is claimed.');
        }

        if (null !== $this->claimedBy) {
            throw StorefrontRefused::because('The order is claimed already.');
        }

        if ('' === $customer || mb_strlen($customer) > 255) {
            throw StorefrontRefused::because('A customer is 1 to 255 characters.');
        }

        $this->claimedBy = $customer;
        $this->claimedAt = $at;
    }

    public function claimedBy(): ?string
    {
        return $this->claimedBy;
    }

    public function claimedAt(): ?DateTimeImmutable
    {
        return $this->claimedAt;
    }

    /**
     * Keeps the identifier of the claim link issued for the order, never the link itself, so that another one is issued
     * when it could not be sent.
     */
    public function keepClaimLink(string $id): void
    {
        $this->claimLink = $id;
    }

    public function claimLink(): ?string
    {
        return $this->claimLink;
    }

    public function claimLinkSent(DateTimeImmutable $at): void
    {
        $this->claimSentAt = $at;
    }

    public function claimSentAt(): ?DateTimeImmutable
    {
        return $this->claimSentAt;
    }

    /**
     * Forgets the email and shipping addresses once the retention is over; the order keeps its lines and totals.
     */
    public function forget(DateTimeImmutable $at): void
    {
        $this->email = null;
        $this->address = null;
        $this->wantsAccount = false;
        $this->forgottenAt ??= $at;
    }

    public function forgottenAt(): ?DateTimeImmutable
    {
        return $this->forgottenAt;
    }

    /**
     * @throws StorefrontRefused when the key is not 16 to 64 letters, digits, `_` or `-`
     */
    public static function checkKey(string $idempotencyKey): void
    {
        if (1 !== preg_match('/^[\w-]{16,64}$/D', $idempotencyKey)) {
            throw StorefrontRefused::because('An idempotency key is 16 to 64 letters, digits, "_" or "-".');
        }
    }

    private function refuseOncePlaced(): void
    {
        if ($this->placedAt instanceof DateTimeImmutable) {
            throw StorefrontRefused::because('The details of a placed order no longer change here.');
        }
    }
}
