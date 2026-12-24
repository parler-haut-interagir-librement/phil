<?php

declare(strict_types=1);

namespace Phil\TranslationBundle\Application;

use Phil\TranslationMemory\Fingerprint;
use Phil\TranslationMemory\Segment;

/**
 * The source and the target of a segment a person had before their eyes when they approved it, by their fingerprints: a
 * form carries them, and an approval compares them with what is stored.
 */
final readonly class ShownSegment
{
    public function __construct(
        public string $source,
        public string $target,
    ) {
    }

    /**
     * The target is taken as a `textarea` gives it back: a browser drops the line break it starts with.
     */
    public static function of(Segment $segment): self
    {
        $target = str_replace(["\r\n", "\r"], "\n", $segment->target ?? '');

        return new self($segment->fingerprint->value, Fingerprint::exact(str_starts_with($target, "\n") ? substr($target, 1) : $target)->value);
    }

    /**
     * Whether a text sent by the form is the target it showed.
     */
    public function isTarget(string $text): bool
    {
        return Fingerprint::exact($text)->value === $this->target;
    }
}
