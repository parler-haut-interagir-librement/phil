<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Fixture;

use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Contract\ExpiryAccess;

/**
 * Ada may do everything but in the languages refused; a reviewer verifies what they answer for.
 */
final class Rights implements ExpiryAccess
{
    /** @var list<string> */
    public array $refused = [];

    /** @var list<string> each question asked */
    public array $asked = [];

    #[Override]
    public function mayVerify(string $actor, Publication $publication, ?string $reviewer): bool
    {
        $this->asked[] = 'verify '.$publication->locale->value;

        return ('ada' === $actor || $actor === $reviewer) && !\in_array($publication->locale->value, $this->refused, true);
    }

    #[Override]
    public function mayPlan(string $actor, Publication $publication): bool
    {
        $this->asked[] = 'plan '.$publication->locale->value;

        return 'ada' === $actor && !\in_array($publication->locale->value, $this->refused, true);
    }
}
