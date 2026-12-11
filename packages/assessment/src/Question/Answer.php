<?php

declare(strict_types=1);

namespace Phil\Assessment\Question;

/**
 * An answer as its question read it: a text, a list of identifiers, or identifiers or texts by key. Only the question
 * that read it makes one, so its shape is always the one that question expects.
 */
final readonly class Answer
{
    /**
     * @param string|list<string>|array<string, string> $value
     */
    public function __construct(
        public string|array $value,
    ) {
    }

    public function text(): string
    {
        return \is_string($this->value) ? $this->value : '';
    }

    /**
     * @return list<string>
     */
    public function list(): array
    {
        return \is_array($this->value) ? array_values($this->value) : [];
    }

    /**
     * @return array<string, string>
     */
    public function map(): array
    {
        $map = [];

        if (\is_array($this->value)) {
            foreach ($this->value as $key => $text) {
                $map[(string) $key] = $text;
            }
        }

        return $map;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
