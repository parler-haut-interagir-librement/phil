<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Application;

use Override;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceLogisticsBundle\Application\Contract\DeliveryEligibility;
use Phil\CommerceLogisticsBundle\Domain\Model\DeliveryMethod;

/**
 * Excludes a method from a line once one of the `DeliveryEligibility` does, the first yes ending the search; with
 * none, no line excludes any method.
 */
final readonly class AnyDeliveryEligibility implements DeliveryEligibility
{
    /**
     * @param iterable<DeliveryEligibility> $eligibilities
     */
    public function __construct(
        private iterable $eligibilities = [],
    ) {
    }

    #[Override]
    public function excludes(DeliveryMethod $method, OrderLine $line): bool
    {
        foreach ($this->eligibilities as $eligibility) {
            if ($eligibility->excludes($method, $line)) {
                return true;
            }
        }

        return false;
    }
}
