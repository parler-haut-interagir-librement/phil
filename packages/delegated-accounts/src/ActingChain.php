<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts;

/**
 * The accounts a session acts for, in the order they were taken: the account the signed-in account acts for first,
 * the account the session is about last. Empty when the person acts for themself.
 */
final readonly class ActingChain
{
    /**
     * @param list<string> $accounts
     */
    public function __construct(
        public string $sessionId,
        public string $signedInAccountId,
        public array $accounts,
    ) {
    }

    /**
     * The account the session acts as: the last one taken, or the signed-in account.
     */
    public function current(): string
    {
        return [] === $this->accounts ? $this->signedInAccountId : $this->accounts[\count($this->accounts) - 1];
    }

    /**
     * Each link of the chain, actor first: the signed-in account for the first account, then each for the next.
     *
     * @return list<array{string, string}>
     */
    public function links(): array
    {
        $links = [];
        $actor = $this->signedInAccountId;

        foreach ($this->accounts as $subject) {
            $links[] = [$actor, $subject];
            $actor = $subject;
        }

        return $links;
    }
}
