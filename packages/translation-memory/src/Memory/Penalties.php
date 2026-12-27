<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Memory;

use Phil\TranslationMemory\Exception\InvalidConfiguration;

/**
 * What the score of a match loses when its translation comes from a less reliable source, from 0 to 1. A reviewed unit
 * loses nothing, nor does one whose reliability is unknown.
 */
final readonly class Penalties
{
    /**
     * @throws InvalidConfiguration when a penalty is not from 0 to 1
     */
    public function __construct(
        public float $unreviewed = 0.05,
        public float $imported = 0.1,
    ) {
        foreach ([$unreviewed, $imported] as $penalty) {
            if (!($penalty >= 0.0) || !($penalty <= 1.0)) {
                throw InvalidConfiguration::because(\sprintf('A penalty is from 0 to 1; got %g.', $penalty));
            }
        }
    }

    /**
     * Every source scored alike.
     */
    public static function none(): self
    {
        return new self(0.0, 0.0);
    }

    public function of(?Reliability $reliability): float
    {
        return match ($reliability) {
            null, Reliability::Reviewed => 0.0,
            Reliability::Unreviewed => $this->unreviewed,
            Reliability::Imported => $this->imported,
        };
    }
}
