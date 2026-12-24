<?php

declare(strict_types=1);

namespace Phil\AccessLinks\Contract;

use DateTimeImmutable;
use Phil\AccessLinks\Invitation;

/**
 * A store whose invitations can be read and deleted, for an access request, an erasure or a retention: apart from
 * `InvitationStore`, which the stores of applications implement.
 *
 * Every method stays within the campaigns whose name starts with `$campaignPrefix`, compared byte by byte, so that a
 * package never touches the invitations another keeps in the same tables; an empty prefix covers them all. An
 * invitation is deleted with its links, which open nothing any more.
 */
interface ErasableInvitations
{
    /**
     * The invitations of a recipient, the oldest first, whether answered, revoked or expired.
     *
     * @return list<Invitation>
     */
    public function ofRecipient(string $recipient, string $campaignPrefix): array;

    /**
     * @return int how many invitations were deleted
     */
    public function removeRecipient(string $recipient, string $campaignPrefix): int;

    /**
     * Deletes the invitations whose answer is one of these: those whose answer names a record the application deletes.
     *
     * @param list<string> $answers
     *
     * @return int how many invitations were deleted
     */
    public function removeAnswered(array $answers, string $campaignPrefix): int;

    /**
     * Deletes the invitations whose link expired at `$now`, the oldest expiry first.
     *
     * @return int how many invitations were deleted
     */
    public function removeExpired(DateTimeImmutable $now, int $limit, string $campaignPrefix): int;
}
