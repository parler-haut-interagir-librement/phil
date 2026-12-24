<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application\Contract;

use DateTimeImmutable;
use SensitiveParameter;

/**
 * The one-time links that attach a guest's order to an account afterwards. `Infrastructure\AccessLinks\AccessLinksClaimLinks`
 * keeps them with `phil/access-links`: only the hash of a token is stored.
 */
interface ClaimLinks
{
    /**
     * Issues a link for the order, or `null` when one was issued already.
     *
     * @return string|null the absolute address to send, holding the token
     */
    public function issue(string $orderNumber, DateTimeImmutable $expiresAt): ?string;

    /**
     * The order a link names until it expires, used or not, without using it: a mail client's preview spends nothing,
     * and a customer may finish a claim that was interrupted. `GuestClaims` refuses an order claimed by another.
     */
    public function orderOf(#[SensitiveParameter] string $token): ?string;

    /**
     * Uses the link for the customer and returns the order it names, or `null` when it opens nothing or was used.
     */
    public function consume(#[SensitiveParameter] string $token, string $customer): ?string;
}
