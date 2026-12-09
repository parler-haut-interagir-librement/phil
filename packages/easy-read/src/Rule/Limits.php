<?php

declare(strict_types=1);

namespace Phil\EasyRead\Rule;

use Phil\EasyRead\Level;
use ValueError;

/**
 * The limit a measuring rule holds at each level: one for plain language, a lower or equal one for easy read.
 */
final readonly class Limits
{
    public function __construct(
        public int $plainLanguage,
        public int $easyRead,
    ) {
        if ($plainLanguage < 1 || $easyRead < 1) {
            throw new ValueError('A limit is a positive whole number.');
        }
    }

    public function at(Level $level): int
    {
        return Level::EasyRead === $level ? $this->easyRead : $this->plainLanguage;
    }
}
