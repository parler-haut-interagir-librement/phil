<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit;

use Closure;
use Phil\DonationsBundle\Domain\Exception\DonationRefused;

/**
 * Asserts a refusal and the part of its message that names the rule broken.
 */
trait AssertsRefusal
{
    /**
     * @param Closure(): (mixed|void) $attempt
     */
    private static function assertRefused(Closure $attempt, string $message): void
    {
        try {
            $attempt();
        } catch (DonationRefused $donationRefused) {
            self::assertStringContainsString($message, $donationRefused->getMessage());

            return;
        }

        self::fail(\sprintf('Nothing was refused; "%s" was expected.', $message));
    }
}
