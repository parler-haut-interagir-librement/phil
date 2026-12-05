<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

use InvalidArgumentException;
use Phil\IdentityProviderAppleBundle\Domain\Notification\NotificationType;

/**
 * What the receiver of Apple's notifications accepts and does: the audiences a notification may be meant for — the
 * primary App ID the endpoint is registered on, as Apple's documentation shows it —, how old it may be, and whether
 * the Apple ID is unlinked from its account when the person revokes their consent, or deletes their Apple ID.
 */
final readonly class NotificationSettings
{
    /**
     * @param non-empty-list<string> $audiences
     */
    public function __construct(
        public array $audiences,
        public int $maxAge = 86_400,
        public bool $unlinkOnConsentRevoked = false,
        public bool $unlinkOnAccountDeleted = true,
        public int $clockSkew = 60,
    ) {
        foreach ($audiences as $audience) {
            if (1 !== preg_match('/^[\x21-\x7e]{1,255}$/D', $audience)) {
                throw new InvalidArgumentException('An audience is 1 to 255 printable ASCII characters.');
            }
        }

        if ($maxAge < 60 || $maxAge > 2_592_000) {
            throw new InvalidArgumentException('A notification may be 60 seconds to 30 days old.');
        }

        if ($clockSkew < 0 || $clockSkew > 300) {
            throw new InvalidArgumentException('The clock skew is 0 to 300 seconds.');
        }
    }

    /**
     * Whether a notification of this type unlinks the Apple ID from its account.
     */
    public function unlinks(?NotificationType $type): bool
    {
        return match ($type) {
            NotificationType::ConsentRevoked => $this->unlinkOnConsentRevoked,
            NotificationType::AccountDeleted => $this->unlinkOnAccountDeleted,
            default => false,
        };
    }
}
