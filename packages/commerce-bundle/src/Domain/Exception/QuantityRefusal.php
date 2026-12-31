<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\Exception;

use Phil\Ddd\Exception\DomainError;

/**
 * A quantity a line may not hold, whichever rule refuses it: the core's own, or that of a `UnitPriceResolver`, of the
 * wholesale module or of the application. What changes quantities catches this, and never has to know the module.
 */
interface QuantityRefusal extends DomainError
{
    /** @var list<string> what to show the buyer, already translated; empty when the rule has nothing to add */
    public array $messages { get; }
}
