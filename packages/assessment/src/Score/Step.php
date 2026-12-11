<?php

declare(strict_types=1);

namespace Phil\Assessment\Score;

/**
 * One line of the explanation of a mark: a code a screen translates, such as `choice.right`, with its parameters —
 * counts, shares, points —, never the text of an answer.
 */
final readonly class Step
{
    /**
     * @param array<string, string|int> $parameters
     */
    public function __construct(
        public string $code,
        public array $parameters = [],
    ) {
    }

    /**
     * @return array{code: string, parameters: array<string, string|int>}
     */
    public function toArray(): array
    {
        return ['code' => $this->code, 'parameters' => $this->parameters];
    }
}
