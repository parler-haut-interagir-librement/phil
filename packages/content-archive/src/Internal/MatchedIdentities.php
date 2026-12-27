<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use Override;
use Phil\ContentArchive\Matches;
use Phil\ContentTransfer\Contract\IdentityMapInterface;
use Phil\ContentTransfer\ItemRef;

/**
 * The identities the target site remembers, under the matches a person just chose. The import records a match as it does
 * any item attached, so that the next archive finds it alone.
 *
 * @internal
 */
final readonly class MatchedIdentities implements IdentityMapInterface
{
    public function __construct(
        private IdentityMapInterface $identities,
        private Matches $matches,
    ) {
    }

    #[Override]
    public function targetOf(string $origin, ItemRef $ref): ?string
    {
        return $this->matches->targetOf($ref) ?? $this->identities->targetOf($origin, $ref);
    }

    #[Override]
    public function remember(string $origin, ItemRef $ref, string $targetId): void
    {
        $this->identities->remember($origin, $ref, $targetId);
    }

    #[Override]
    public function forget(string $origin, ItemRef $ref): void
    {
        $this->identities->forget($origin, $ref);
    }
}
