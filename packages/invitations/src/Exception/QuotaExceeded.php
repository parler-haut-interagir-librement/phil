<?php

declare(strict_types=1);

namespace Phil\Invitations\Exception;

use RuntimeException;

/**
 * The inviter reached one of the policy's limits: too many invitations still pending, or too many sent in the window.
 */
final class QuotaExceeded extends RuntimeException implements InvitationsExceptionInterface
{
    public static function pending(int $limit): self
    {
        return new self(\sprintf('An inviter holds at most %d pending invitations: wait for answers or revoke some.', $limit));
    }

    public static function window(int $limit, string $window): self
    {
        return new self(\sprintf('An inviter sends at most %d invitations per %s.', $limit, $window));
    }

    public static function resends(int $limit): self
    {
        return new self(\sprintf('An invitation is sent again %d times at the most.', $limit));
    }
}
