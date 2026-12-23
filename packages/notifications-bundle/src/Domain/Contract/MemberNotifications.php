<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Domain\Contract;

use Phil\NotificationsBundle\Domain\Model\Notification;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;

/**
 * What a member's privacy rights ask of the notifications kept: all of theirs for an access request, and their
 * erasure. Both stores of the bundle implement it beside `NotificationRepository`.
 */
interface MemberNotifications
{
    /**
     * Every notification of the member, the archived ones included, by identifier.
     *
     * @return list<Notification>
     */
    public function everyNotificationOf(string $member): array;

    /**
     * Deletes the notifications the member received and those of the others about the member, and takes the member out
     * of those of the others they caused. Run twice, it changes nothing more.
     *
     * @param SubjectReference $asSubject the member, as the subject of a notification
     */
    public function eraseMember(string $member, SubjectReference $asSubject): void;
}
