<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\AccessLinks;

use DateTimeImmutable;
use Override;
use Phil\AccessLinks\AccessLinks;
use Phil\AccessLinks\Exception\AccessLinksException;
use Phil\AccessLinks\InvitationAccess;
use Phil\CommerceStorefrontBundle\Application\Contract\ClaimLinks;
use SensitiveParameter;

/**
 * `ClaimLinks` with `phil/access-links`: one invitation per order in the campaign `phil_storefront_claim`, the order's
 * number as its recipient, the link answered once when it is used. The store keeps the keyed hash of each token, and
 * nothing about the customer: the answer is the word `claimed`.
 */
final readonly class AccessLinksClaimLinks implements ClaimLinks
{
    public const string CAMPAIGN = 'phil_storefront_claim';

    private const string ANSWER = 'claimed';

    public function __construct(
        private AccessLinks $links,
    ) {
    }

    #[Override]
    public function issue(string $orderNumber, DateTimeImmutable $expiresAt): ?string
    {
        try {
            return $this->links->invite(self::CAMPAIGN, $orderNumber, $expiresAt)->url->toString();
        } catch (AccessLinksException) {
            return null;
        }
    }

    #[Override]
    public function orderOf(#[SensitiveParameter] string $token): ?string
    {
        return $this->open($token)?->invitation->recipient;
    }

    #[Override]
    public function consume(#[SensitiveParameter] string $token, string $customer): ?string
    {
        $access = $this->open($token);

        if (!$access instanceof InvitationAccess || $access->invitation->hasResponded()) {
            return null;
        }

        try {
            $this->links->respond($token, self::ANSWER);
        } catch (AccessLinksException) {
            return null;
        }

        return $access->invitation->recipient;
    }

    /**
     * What the link opens in the storefront's campaign until it expires, used or not.
     */
    private function open(string $token): ?InvitationAccess
    {
        $access = $this->links->open($token);

        return $access instanceof InvitationAccess && self::CAMPAIGN === $access->invitation->campaign && $access->editable ? $access : null;
    }
}
