<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application\Oidc;

use DateTimeImmutable;
use Phil\IdentityProviderBundle\Application\Contract\Delegations;

/**
 * Who acts for whom in a grant: the account its tokens are about, and its actors, the nearest first — the account
 * that acts for it, then the one acting for that actor, down to the signed-in person. A chain holds while it is no
 * longer than the limit, names no account twice, and the application allows each link at that moment.
 */
final readonly class Actors
{
    public function __construct(
        private ?Delegations $delegations,
        private int $limit,
    ) {
    }

    /**
     * @return array{string, list<string>} the account the tokens are about, and its actors, the nearest first
     */
    public function of(string $accountId, ?string $sessionId): array
    {
        $people = [$accountId, ...($this->delegations?->actingFor($accountId, $sessionId) ?? [])];
        $subject = array_pop($people);

        return [$subject, array_reverse($people)];
    }

    /**
     * @param list<string> $actors the nearest first
     */
    public function hold(string $subjectId, array $actors, DateTimeImmutable $at): bool
    {
        if ([] === $actors) {
            return true;
        }

        if (!$this->delegations instanceof Delegations || \count($actors) > $this->limit || \count(array_unique([$subjectId, ...$actors])) !== \count($actors) + 1) {
            return false;
        }

        $for = $subjectId;

        foreach ($actors as $actor) {
            if (!$this->delegations->allows($actor, $for, $at)) {
                return false;
            }

            $for = $actor;
        }

        return true;
    }

    /**
     * The `act` claim (RFC 8693, section 4.1): the nearest actor, each earlier one nested in the one it acts through.
     *
     * @param list<string> $subjects the `sub` of each actor, the nearest first
     *
     * @return array<string, mixed>|null null without actors
     */
    public static function claim(array $subjects): ?array
    {
        $claim = null;

        foreach (array_reverse($subjects) as $subject) {
            $claim = array_filter(['sub' => $subject, 'act' => $claim], static fn (mixed $value): bool => null !== $value);
        }

        return $claim;
    }
}
