<?php

declare(strict_types=1);

namespace Phil\FraudSignals;

use Phil\FraudSignals\Exception\InvalidConfiguration;

/**
 * The checks of the numbers a signal or a policy is built with. Internal.
 *
 * @internal
 */
final class Weight
{
    private function __construct()
    {
    }

    /**
     * @throws InvalidConfiguration when the number is out of its bounds
     */
    public static function check(int $value, int $min, int $max, string $what): int
    {
        if ($value < $min || $value > $max) {
            throw new InvalidConfiguration(\sprintf('The %s is %d to %d.', $what, $min, $max));
        }

        return $value;
    }
}
