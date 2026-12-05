<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector;

use Phil\DuplicateDetector\Exception\InvalidConfiguration;

/**
 * One level of agreement of a rule, as Fellegi and Sunter weigh it: from a similarity of `$atLeast`, the chance `$m`
 * that two records of the same thing agree this much, and the chance `$u` that two records of different things do.
 * Its weight is log2(m / u) bits: positive when such agreement is more usual between duplicates, negative otherwise.
 */
final readonly class Level
{
    public function __construct(
        public float $atLeast,
        public float $m,
        public float $u,
    ) {
        if (!($atLeast >= 0.0) || !($atLeast <= 1.0)) {
            throw InvalidConfiguration::because(\sprintf('a level starts at a similarity from 0 to 1; got %s', InvalidConfiguration::number($atLeast)));
        }

        foreach (['m' => $m, 'u' => $u] as $name => $probability) {
            if (!($probability > 0.0) || !($probability < 1.0)) {
                throw InvalidConfiguration::because(\sprintf('the probability %s of a level is above 0 and below 1; got %s', $name, InvalidConfiguration::number($probability)));
            }
        }
    }

    /**
     * The weight of this level, in bits.
     */
    public function weight(): float
    {
        return log($this->m / $this->u, 2);
    }
}
