<?php

declare(strict_types=1);

namespace Phil\Credits;

/**
 * What a contributor did: a role of the MARC vocabulary, whose words `Terms` holds, or a role with its own words, such
 * as « Playtester », which the vocabulary lacks.
 */
final readonly class Role
{
    private function __construct(
        public ?Relator $relator,
        public ?LocalizedText $label,
    ) {
    }

    public static function of(Relator $relator): self
    {
        return new self($relator, null);
    }

    /**
     * @param Relator|null $nearest the MARC role an EPUB, the author of a PDF and schema.org go by; none is better than a wrong one
     */
    public static function named(LocalizedText $label, ?Relator $nearest = null): self
    {
        return new self($nearest, $label);
    }

    public function text(Terms $terms): string
    {
        if ($this->label instanceof LocalizedText) {
            return $this->label->in($terms->language);
        }

        return $this->relator instanceof Relator ? $terms->role($this->relator) : '';
    }

    public function equals(self $other): bool
    {
        if ($this->relator !== $other->relator) {
            return false;
        }

        return $this->label instanceof LocalizedText && $other->label instanceof LocalizedText
            ? $this->label->equals($other->label)
            : $this->label === $other->label;
    }
}
