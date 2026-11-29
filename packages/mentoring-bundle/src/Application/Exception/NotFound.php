<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Application\Exception;

use RuntimeException;

/**
 * A program, a profile or a mentorship that does not exist.
 */
final class NotFound extends RuntimeException
{
    public static function program(string $id): self
    {
        return new self(\sprintf('No program "%s".', mb_substr($id, 0, 64)));
    }

    public static function profile(string $id): self
    {
        return new self(\sprintf('No profile "%s".', mb_substr($id, 0, 64)));
    }

    public static function mentorship(string $id): self
    {
        return new self(\sprintf('No mentorship "%s".', mb_substr($id, 0, 64)));
    }
}
