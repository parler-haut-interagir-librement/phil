<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

/**
 * How a member sees a piece of content, and why, for their eyes only: the measure or the filter that hides it, or the
 * titles of the filters that warn about it.
 */
final readonly class Verdict
{
    /**
     * @param list<string> $filters the titles of the keyword filters that warn about the content, or the one that hides it
     */
    private function __construct(
        public Visibility $visibility,
        public ?HiddenBecause $because = null,
        public array $filters = [],
    ) {
    }

    public static function show(): self
    {
        return new self(Visibility::Show);
    }

    /**
     * @param non-empty-list<string> $filters
     */
    public static function warn(array $filters): self
    {
        return new self(Visibility::Warn, filters: $filters);
    }

    public static function hide(HiddenBecause $because, ?string $filter = null): self
    {
        return new self(Visibility::Hide, $because, null === $filter ? [] : [$filter]);
    }

    public function isShown(): bool
    {
        return Visibility::Show === $this->visibility;
    }

    public function isHidden(): bool
    {
        return Visibility::Hide === $this->visibility;
    }
}
