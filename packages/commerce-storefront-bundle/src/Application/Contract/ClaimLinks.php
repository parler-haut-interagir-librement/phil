<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application\Contract;

use DateTimeImmutable;
use Phil\CommerceStorefrontBundle\Application\ClaimLink;
use SensitiveParameter;

/**
 * The one-time links that attach a guest's order to an account afterwards. `Infrastructure\AccessLinks\AccessLinksClaimLinks`
 * keeps them with `phil/access-links`: only the hash of a token is stored.
 */
interface ClaimLinks
{
    /**
     * Issues the first link of the order, or `null` when it has one already.
     */
    public function issue(string $orderNumber, DateTimeImmutable $expiresAt): ?ClaimLink;

    /**
     * Another link of the same claim, for one that could not be sent, or `null` when the claim is used, expired or
     * unknown. The links already sent keep opening, until the moment the first one was given.
     *
     * @param string $id the identifier of the link `issue()` returned
     */
    public function reissue(string $id): ?ClaimLink;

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
