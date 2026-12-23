<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Tests\Unit;

use Closure;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanRefused;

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
        } catch (PaymentPlanRefused $paymentPlanRefused) {
            self::assertStringContainsString($message, $paymentPlanRefused->getMessage());

            return;
        }

        self::fail(\sprintf('Nothing was refused; "%s" was expected.', $message));
    }
}
