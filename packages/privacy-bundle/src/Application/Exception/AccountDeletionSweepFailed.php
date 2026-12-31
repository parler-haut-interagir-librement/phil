<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Application\Exception;

use Phil\PrivacyBundle\Domain\Exception\PrivacyError;
use RuntimeException;

/**
 * Some of the account deletions that were due could not be sent or run, or the expired exports could not be deleted; the
 * rest was done.
 *
 * It names the requests and the classes of the failures, never their messages, and chains no previous exception:
 * Messenger would copy them to the failure transport, as `AccountErasureIncomplete` tells.
 */
final class AccountDeletionSweepFailed extends RuntimeException implements PrivacyError
{
    /**
     * @param array<string, string> $failures the class of the failure, by identifier of request
     * @param string|null           $purge    the class of the failure of the purge of the expired exports, if it failed
     */
    public function __construct(
        public readonly array $failures,
        public readonly ?string $purge = null,
    ) {
        $reasons = array_map(static fn (int|string $id, string $class): string => $id.' with '.$class, array_keys($failures), $failures);

        if (null !== $purge) {
            $reasons[] = 'the purge of the expired exports with '.$purge;
        }

        parent::__construct(\sprintf('%d account deletion(s) failed: %s; the next sweep comes back to them.', \count($failures), implode(', ', $reasons)));
    }
}
