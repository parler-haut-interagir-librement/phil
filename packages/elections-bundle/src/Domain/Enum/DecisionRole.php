<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Enum;

/**
 * Who decided: a manager of the election, one of its scrutineers, or its schedule, applied by the cycle.
 */
enum DecisionRole: string
{
    case Manager = 'manager';
    case Scrutineer = 'scrutineer';
    case Schedule = 'schedule';
}
