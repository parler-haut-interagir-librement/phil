<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Fixture\Identifier;

use Phil\Ddd\Identifier\Identifier;

/**
 * A second subclass, only to check that `equals()` refuses to compare two identifiers of different types.
 * Without this case, nothing stops a `UserId` from being "equal" to a `SessionId` carrying the same UUID.
 */
final readonly class OtherId extends Identifier
{
}
