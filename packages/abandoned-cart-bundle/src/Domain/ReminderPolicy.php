<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Domain;

use Phil\AbandonedCartBundle\Domain\Exception\InvalidAbandonedCart;

/**
 * The delays of the one reminder a cart may get.
 */
final readonly class ReminderPolicy
{
    /**
     * CASL (s. 11(3)) keeps an unsubscribe mechanism valid for 60 days after the message is sent: a reminded cart is
     * never purged before.
     */
    public const int MIN_RETENTION_DAYS = 60;

    /**
     * The proof of consent falls on the sender (CASL, s. 13) for as long as a proceeding may be brought: three years, the
     * prescription of CASL's violations (s. 23) and of the Civil Code of Québec's personal actions (art. 2925).
     */
    public const int MIN_CONSENT_PROOF_YEARS = 3;

    /**
     * @param int $delayMinutes      how long a cart is left untouched before it is reminded of: 30 minutes to 7 days
     * @param int $windowDays        past how many days untouched a cart is never reminded of: 1 to 30, longer than the delay
     * @param int $reopenHours       how long the link of a reminder reopens the cart: 1 hour to 7 days
     * @param int $retentionDays     how many days a reminded cart is kept, its unsubscribe link working: 60 to 3 650
     * @param int $consentProofYears how many years the consent history of an address is kept after its withdrawal: 3 to 10
     */
    public function __construct(
        public int $delayMinutes = 600,
        public int $windowDays = 7,
        public int $reopenHours = 48,
        public int $retentionDays = 90,
        public int $consentProofYears = self::MIN_CONSENT_PROOF_YEARS,
    ) {
        if ($delayMinutes < 30 || $delayMinutes > 10_080) {
            throw InvalidAbandonedCart::because('The delay before a reminder is 30 to 10 080 minutes.');
        }

        if ($windowDays < 1 || $windowDays > 30 || $windowDays * 1_440 <= $delayMinutes) {
            throw InvalidAbandonedCart::because('The window of a reminder is 1 to 30 days, longer than its delay.');
        }

        if ($reopenHours < 1 || $reopenHours > 168) {
            throw InvalidAbandonedCart::because('The link of a reminder reopens the cart for 1 to 168 hours.');
        }

        if ($retentionDays < self::MIN_RETENTION_DAYS || $retentionDays > 3_650) {
            throw InvalidAbandonedCart::because(\sprintf('A reminded cart is kept %d to 3 650 days.', self::MIN_RETENTION_DAYS));
        }

        if ($consentProofYears < self::MIN_CONSENT_PROOF_YEARS || $consentProofYears > 10) {
            throw InvalidAbandonedCart::because(\sprintf('The consent history of an address is kept %d to 10 years after its withdrawal.', self::MIN_CONSENT_PROOF_YEARS));
        }
    }
}
