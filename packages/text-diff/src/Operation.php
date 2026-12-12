<?php

declare(strict_types=1);

namespace Phil\TextDiff;

/**
 * A run of tokens that one difference keeps, deletes or inserts.
 *
 * `$tokens` are written as the old text writes them, except in an insertion; `$newTokens` as the new text writes them.
 * They differ only in a kept run of a comparison by key, where two spellings with the same key were matched.
 */
final readonly class Operation
{
    /** @var non-empty-list<string> */
    public array $newTokens;

    /**
     * @param non-empty-list<string> $tokens
     * @param list<string>|null      $newTokens the same as `$tokens` when not given, or empty
     */
    public function __construct(
        public OperationKind $kind,
        public array $tokens,
        ?array $newTokens = null,
    ) {
        $this->newTokens = null === $newTokens || [] === $newTokens ? $tokens : $newTokens;
    }

    /**
     * The tokens put end to end.
     */
    public function text(): string
    {
        return implode('', $this->tokens);
    }

    /**
     * The tokens as the new text writes them, put end to end.
     */
    public function newText(): string
    {
        return implode('', $this->newTokens);
    }
}
