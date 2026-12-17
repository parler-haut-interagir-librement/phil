<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\CommerceStorefrontBundle\Domain\Exception\StorefrontRefused;

/**
 * The link between a browser and its order in the cart state: the SHA-256 of the random token its cookie holds — never
 * the token —, the order's number, the channel, and when it was opened, last touched and taken to checkout. It holds
 * nothing about the person: until checkout starts, a cart is a list of products and a token.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_storefront_cart')]
#[ORM\Index(name: 'phil_storefront_cart_touched', columns: ['touched_at'])]
final class Cart
{
    #[ORM\Column(name: 'touched_at')]
    private DateTimeImmutable $touchedAt;

    #[ORM\Column(name: 'checkout_started_at', nullable: true)]
    private ?DateTimeImmutable $checkoutStartedAt = null;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'token_hash', length: 64, options: ['fixed' => true])]
        public readonly string $tokenHash,
        #[ORM\Column(name: 'order_number', length: 64)]
        public readonly string $orderNumber,
        #[ORM\Column(name: 'channel', length: 64)]
        public readonly string $channel,
        #[ORM\Column(name: 'created_at')]
        public readonly DateTimeImmutable $createdAt,
    ) {
        $this->touchedAt = $createdAt;
    }

    /**
     * @throws StorefrontRefused when the hash is not 64 lowercase hexadecimal digits
     */
    public static function open(string $tokenHash, string $orderNumber, string $channel, DateTimeImmutable $at): self
    {
        if (1 !== preg_match('/^[0-9a-f]{64}$/D', $tokenHash)) {
            throw StorefrontRefused::because('A cart is found by the SHA-256 of its token, 64 hexadecimal digits.');
        }

        return new self($tokenHash, $orderNumber, $channel, $at);
    }

    public function touch(DateTimeImmutable $at): void
    {
        if ($at > $this->touchedAt) {
            $this->touchedAt = $at;
        }
    }

    public function touchedAt(): DateTimeImmutable
    {
        return $this->touchedAt;
    }

    /**
     * Marks the moment the buyer started to give their details: from then on, the sweep of idle carts leaves it alone.
     */
    public function startCheckout(DateTimeImmutable $at): void
    {
        $this->checkoutStartedAt ??= $at;
        $this->touch($at);
    }

    public function checkoutStartedAt(): ?DateTimeImmutable
    {
        return $this->checkoutStartedAt;
    }
}
