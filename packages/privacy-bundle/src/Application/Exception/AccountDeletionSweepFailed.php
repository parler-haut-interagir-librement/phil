<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Application\Exception;

use Phil\PrivacyBundle\Domain\Exception\PrivacyError;
use RuntimeException;

/**
 * Some of the account deletions that were due could not be sent or run; the others were.
 *
 * It names the requests and the classes of the failures, never their messages, and chains no previous exception:
 * Messenger would copy them to the failure transport, as `AccountErasureIncomplete` tells.
 */
final class AccountDeletionSweepFailed extends RuntimeException implements PrivacyError
{
    /**
     * @param non-empty-array<string, string> $failures the class of the failure, by identifier of request
     */
    public function __construct(
        public readonly array $failures,
    ) {
        parent::__construct(\sprintf('%d account deletion(s) failed: %s; the next sweep comes back to them.', \count($failures), implode(', ', array_map(static fn (int|string $id, string $class): string => $id.' with '.$class, array_keys($failures), $failures))));
    }
}
