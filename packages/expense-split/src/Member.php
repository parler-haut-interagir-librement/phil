<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit;

use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\Internal\Rules;

/**
 * A person who shares the group's expenses. The id is the application's, an account or a name given to someone
 * without one; the group knows nothing else of them.
 */
final readonly class Member
{
    public const int MAX_NAME = 100;

    private function __construct(
        public string $id,
        public string $name,
    ) {
    }

    /**
     * @throws InvalidGroup when the id or the name breaks a rule
     */
    public static function of(string $id, string $name): self
    {
        return new self(Rules::id($id, 'a member'), Rules::text($name, 'the name of a member', self::MAX_NAME));
    }
}
