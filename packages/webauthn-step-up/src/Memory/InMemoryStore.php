<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Memory;

use Override;
use Phil\WebauthnStepUp\Confirmation;
use Phil\WebauthnStepUp\Contract\ChallengeStore;
use Phil\WebauthnStepUp\Contract\ConfirmationStore;

/**
 * Challenges and confirmations kept in memory, for tests and for a process that serves one person, such as a
 * command. It keeps the last 32 challenges, the oldest forgotten first.
 */
final class InMemoryStore implements ChallengeStore, ConfirmationStore
{
    public const int MAX_CHALLENGES = 32;

    /** @var array<string, string> */
    private array $challenges = [];

    /** @var array<string, array<string, Confirmation>> by person, then by digest of the action */
    private array $confirmations = [];

    #[Override]
    public function put(string $key, string $value): void
    {
        unset($this->challenges[$key]);
        $this->challenges[$key] = $value;
        $this->challenges = \array_slice($this->challenges, -self::MAX_CHALLENGES, null, true);
    }

    #[Override]
    public function take(string $key): ?string
    {
        $value = $this->challenges[$key] ?? null;
        unset($this->challenges[$key]);

        return $value;
    }

    #[Override]
    public function save(Confirmation $confirmation): void
    {
        $this->confirmations[$confirmation->user][$confirmation->actionDigest] = $confirmation;
    }

    #[Override]
    public function find(string $user, string $actionDigest): ?Confirmation
    {
        return $this->confirmations[$user][$actionDigest] ?? null;
    }

    #[Override]
    public function consume(string $user, string $actionDigest): ?Confirmation
    {
        $confirmation = $this->confirmations[$user][$actionDigest] ?? null;
        unset($this->confirmations[$user][$actionDigest]);

        return $confirmation;
    }
}
