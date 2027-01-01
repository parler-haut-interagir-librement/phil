<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\NotificationsBundle\Domain\Contract\MemberNotifications;
use Phil\NotificationsBundle\Domain\Contract\NotificationRepository;
use Phil\NotificationsBundle\Domain\Model\Notification;
use Phil\NotificationsBundle\Domain\Status\NotificationState;
use Phil\NotificationsBundle\Domain\ValueObject\NotificationData;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use PHPUnit\Framework\TestCase;

/**
 * What every repository does, whatever keeps it.
 */
abstract class RepositoryTestCase extends TestCase
{
    abstract protected function repository(): MemberNotifications&NotificationRepository;

    public function testANotificationIsKeptAndFoundByItsRecipientOnly(): void
    {
        $repository = $this->repository();
        $kept = $repository->record($this->notification('n1', '42', '2026-11-08 10:00:00', subject: new SubjectReference('comment', '9'), actor: '17', data: ['event' => 7], origin: 'events'), true);
        $found = $repository->find('42', 'n1');

        self::assertSame('n1', $kept->id);
        self::assertInstanceOf(Notification::class, $found);
        self::assertSame('comment.replied', $found->type);
        self::assertSame('comment:9', $found->subject?->key());
        self::assertSame('17', $found->actor);
        self::assertSame(['event' => 7], $found->data->values);
        self::assertSame('events', $found->origin);
        self::assertSame(NotificationState::Unread, $found->state);
        self::assertSame(1, $found->count);
        self::assertSame('2026-11-08 10:00:00', $found->createdAt->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-08 10:00:00', $found->updatedAt->format('Y-m-d H:i:s'));
        self::assertNull($found->readAt);
        self::assertNull($repository->find('43', 'n1'));
        self::assertNull($repository->find('42', 'n2'));
    }

    public function testAnotherNotificationWithoutSubjectNorActor(): void
    {
        $repository = $this->repository();
        $repository->record($this->notification('n1', '42', '2026-11-08 10:00:00'), false);

        $found = $repository->find('42', 'n1');

        self::assertNull($found?->subject);
        self::assertNull($found?->actor);
        self::assertNull($found?->origin);
        self::assertSame([], $found?->data->values);
    }

    public function testASimilarUnreadNotificationCollapses(): void
    {
        $repository = $this->repository();
        $repository->record($this->notification('n1', '42', '2026-11-08 10:00:00', actor: '17', data: ['event' => 1]), true);
        $repository->record($this->notification('other-recipient', '43', '2026-11-08 10:30:00'), true);
        $repository->record($this->notification('other-subject', '42', '2026-11-08 10:30:00', subject: new SubjectReference('comment', '8')), true);

        $kept = $repository->record($this->notification('n2', '42', '2026-11-08 11:00:00', actor: '18', data: ['event' => 2]), true);
        $found = $repository->find('42', 'n1');

        self::assertSame('n1', $kept->id);
        self::assertSame(2, $kept->count);
        self::assertSame(2, $found?->count);
        self::assertSame('18', $found->actor);
        self::assertSame(['event' => 2], $found->data->values);
        self::assertSame('2026-11-08 11:00:00', $found->updatedAt->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-08 10:00:00', $found->createdAt->format('Y-m-d H:i:s'));
        self::assertNull($repository->find('42', 'n2'));
        self::assertSame(2, $repository->unreadCount('42'));
        self::assertSame(1, $repository->find('43', 'other-recipient')?->count);
        self::assertNull($repository->find('43', 'other-recipient')->actor);
    }

    /**
     * Two workers cross: the notification of 10:30 is recorded after the one of 11:00.
     */
    public function testANotificationCollapsedLateCountsWithoutTakingTheGroupBackInTime(): void
    {
        $repository = $this->repository();
        $repository->record($this->notification('n1', '42', '2026-11-08 10:00:00', data: ['event' => 1]), true);
        $repository->record($this->notification('n3', '42', '2026-11-08 11:00:00', actor: '18', data: ['event' => 3]), true);

        $kept = $repository->record($this->notification('n2', '42', '2026-11-08 10:30:00', data: ['event' => 2]), true);

        self::assertSame([3, '18', ['event' => 3], '2026-11-08 11:00:00'], [$kept->count, $kept->actor, $kept->data->values, $kept->updatedAt->format('Y-m-d H:i:s')]);
        self::assertSame(['n1'], $this->ids($repository->undigested('42', new DateTimeImmutable('2026-11-08 10:45:00 UTC'), 10)));

        $same = $repository->record($this->notification('n4', '42', '2026-11-08 11:00:00', data: ['event' => 4]), true);
        self::assertSame([4, null, ['event' => 4]], [$same->count, $same->actor, $same->data->values], 'At the same moment, the last one recorded.');
    }

    public function testAReadNotificationDoesNotCollapse(): void
    {
        $repository = $this->repository();
        $repository->record($this->notification('n1', '42', '2026-11-08 10:00:00'), true);
        $repository->markRead('42', 'n1', new DateTimeImmutable('2026-11-08 10:30:00 UTC'));
        $repository->record($this->notification('n2', '42', '2026-11-08 11:00:00'), true);
        $repository->record($this->notification('n3', '42', '2026-11-08 12:00:00'), false);

        self::assertSame(2, $repository->unreadCount('42'));
        self::assertSame(1, $repository->find('42', 'n2')?->count);
    }

    public function testACollapsedNotificationComesBackToTheDigest(): void
    {
        $repository = $this->repository();
        $since = new DateTimeImmutable('2026-11-08 00:00:00 UTC');
        $repository->record($this->notification('n1', '42', '2026-11-08 10:00:00'), true);
        $repository->markDigested('42', $this->read('n1'), new DateTimeImmutable('2026-11-08 10:30:00 UTC'));
        self::assertSame([], $repository->undigested('42', $since, 10));

        $repository->record($this->notification('n2', '42', '2026-11-08 11:00:00'), true);

        self::assertSame(['n1'], $this->ids($repository->undigested('42', $since, 10)));
    }

    public function testADigestMarksOnlyTheNotificationsNoDigestHolds(): void
    {
        $repository = $this->repository();
        $since = new DateTimeImmutable('2026-11-08 00:00:00 UTC');
        $at = new DateTimeImmutable('2026-11-08 10:30:00 UTC');
        $repository->record($this->notification('n1', '42', '2026-11-08 10:00:00'), false);
        $repository->record($this->notification('n2', '42', '2026-11-08 10:05:00'), false);
        $repository->record($this->notification('n3', '43', '2026-11-08 10:05:00'), false);

        self::assertSame(['n1'], $repository->markDigested('42', $this->read('n1'), $at));
        self::assertSame(['n2'], $repository->markDigested('42', $this->read('n1', 'n2', 'n3', 'unknown'), $at));
        self::assertSame([], $repository->markDigested('42', [], $at));
        self::assertSame(['n3'], $repository->markDigested('43', $this->read('n3'), $at));
        self::assertSame([], $repository->undigested('42', $since, 10));

        $repository->unmarkDigested('42', ['n2', 'n3']);
        $repository->unmarkDigested('42', []);

        self::assertSame(['n2'], $this->ids($repository->undigested('42', $since, 10)));
        self::assertSame([], $repository->undigested('43', $since, 10));
        self::assertSame(['n2'], $repository->markDigested('42', $this->read('n2'), $at));

        $repository->unmarkDigested('42', ['n1', 'n2']);

        self::assertSame(['n2', 'n1'], $repository->markDigested('42', $this->read('n2', 'n1'), $at));
    }

    public function testTheCentreListsTheLatestChangeFirstWithoutTheArchived(): void
    {
        $repository = $this->repository();
        $repository->record($this->notification('a', '42', '2026-11-08 10:00:00'), false);
        $repository->record($this->notification('c', '42', '2026-11-08 11:00:00'), false);
        $repository->record($this->notification('b', '42', '2026-11-08 11:00:00'), false);
        $repository->record($this->notification('d', '42', '2026-11-08 12:00:00'), false);
        $repository->record($this->notification('e', '43', '2026-11-08 13:00:00'), false);
        $repository->markRead('42', 'a', new DateTimeImmutable('2026-11-08 12:30:00 UTC'));
        $repository->archive('42', 'd');

        self::assertSame(['c', 'b', 'a'], $this->ids($repository->latest('42', 10)));
        self::assertSame(['c', 'b'], $this->ids($repository->latest('42', 2)));
        self::assertSame(NotificationState::Read, $repository->latest('42', 10)[2]->state);
    }

    public function testTiesAreListedByIdentifier(): void
    {
        $repository = $this->repository();

        foreach (['b', 'd', 'a', 'c'] as $id) {
            $repository->record($this->notification($id, '42', '2026-11-08 10:00:00'), false);
        }

        self::assertSame(['d', 'c', 'b', 'a'], $this->ids($repository->latest('42', 10)));
        self::assertSame(['a', 'b', 'c', 'd'], $this->ids($repository->undigested('42', new DateTimeImmutable('2026-11-08 00:00:00 UTC'), 10)));
    }

    public function testTheUnreadAreCountedAndMarkedRead(): void
    {
        $repository = $this->repository();
        $repository->record($this->notification('a', '42', '2026-11-08 10:00:00'), false);
        $repository->record($this->notification('b', '42', '2026-11-08 10:00:00'), false);
        $repository->record($this->notification('c', '42', '2026-11-08 10:00:00'), false);
        $repository->record($this->notification('d', '43', '2026-11-08 10:00:00'), false);

        $at = new DateTimeImmutable('2026-11-08 11:00:00 UTC');

        self::assertSame(3, $repository->unreadCount('42'));
        self::assertTrue($repository->markRead('42', 'a', $at));
        self::assertFalse($repository->markRead('42', 'a', $at));
        self::assertFalse($repository->markRead('43', 'b', $at));
        self::assertFalse($repository->markRead('42', 'missing', $at));
        self::assertSame('2026-11-08 11:00:00', $repository->find('42', 'a')?->readAt?->format('Y-m-d H:i:s'));
        self::assertSame(2, $repository->unreadCount('42'));
        self::assertSame(2, $repository->markAllRead('42', $at));
        self::assertSame(0, $repository->markAllRead('42', $at));
        self::assertSame(0, $repository->unreadCount('42'));
        self::assertSame(1, $repository->unreadCount('43'));
        self::assertSame(0, $repository->unreadCount('44'));
    }

    public function testANotificationIsArchivedOnce(): void
    {
        $repository = $this->repository();
        $repository->record($this->notification('a', '42', '2026-11-08 10:00:00'), false);

        self::assertFalse($repository->archive('43', 'a'));
        self::assertTrue($repository->archive('42', 'a'));
        self::assertFalse($repository->archive('42', 'a'));
        self::assertFalse($repository->archive('42', 'missing'));
        self::assertSame(NotificationState::Archived, $repository->find('42', 'a')?->state);
        self::assertSame(0, $repository->unreadCount('42'));
    }

    public function testANotificationIsDeletedByItsRecipientOnly(): void
    {
        $repository = $this->repository();
        $at = new DateTimeImmutable('2026-11-08 12:00:00');

        foreach (['unread', 'read', 'archived', 'kept'] as $id) {
            $repository->record($this->notification($id, '42', '2026-11-08 10:00:00'), false);
        }

        $repository->markRead('42', 'read', $at);
        $repository->archive('42', 'archived');

        self::assertFalse($repository->delete('43', 'unread'));
        self::assertNotNull($repository->find('42', 'unread'));
        self::assertFalse($repository->delete('42', 'missing'));

        foreach (['unread', 'read', 'archived'] as $id) {
            self::assertTrue($repository->delete('42', $id));
            self::assertNull($repository->find('42', $id));
            self::assertFalse($repository->delete('42', $id));
        }

        self::assertSame(1, $repository->unreadCount('42'));
        self::assertSame(1, $repository->undigestedCount('42', new DateTimeImmutable('2026-11-08 00:00:00')));
        self::assertNotNull($repository->find('42', 'kept'));
    }

    public function testADeletedNotificationLeavesNoDigestMark(): void
    {
        $repository = $this->repository();
        $since = new DateTimeImmutable('2026-11-08 00:00:00');
        $repository->record($this->notification('a', '42', '2026-11-08 10:00:00'), false);
        $repository->markDigested('42', $repository->undigested('42', $since, 5), $since);
        $repository->delete('42', 'a');
        $repository->record($this->notification('a', '42', '2026-11-08 11:00:00'), false);

        self::assertSame(1, $repository->undigestedCount('42', $since));
    }

    public function testTheDigestTakesTheUnreadOfTheWindowOldestFirst(): void
    {
        $repository = $this->repository();
        $repository->record($this->notification('old', '42', '2026-11-07 09:00:00'), false);
        $repository->record($this->notification('b', '42', '2026-11-07 12:00:00'), false);
        $repository->record($this->notification('a', '42', '2026-11-07 12:00:00'), false);
        $repository->record($this->notification('c', '42', '2026-11-08 08:00:00'), false);
        $repository->record($this->notification('read', '42', '2026-11-08 08:00:00'), false);
        $repository->record($this->notification('other', '43', '2026-11-08 08:00:00'), false);
        $repository->markRead('42', 'read', new DateTimeImmutable('2026-11-08 09:00:00 UTC'));

        $since = new DateTimeImmutable('2026-11-07 12:00:00 UTC');

        self::assertSame(['a', 'b', 'c'], $this->ids($repository->undigested('42', $since, 10)));
        self::assertSame(['a'], $this->ids($repository->undigested('42', $since, 1)));
        self::assertSame(3, $repository->undigestedCount('42', $since));
        self::assertSame(3, $repository->undigestedCount('42', $since, ['comment.liked', 'comment.replied']));
        self::assertSame(0, $repository->undigestedCount('42', $since, ['comment.liked']));
        self::assertSame(1, $repository->undigestedCount('43', $since));
        self::assertSame([], $repository->undigested('42', $since, 10, []));
        self::assertSame([], $repository->undigested('42', $since, 10, ['comment.liked']));
        self::assertSame(['a', 'b', 'c'], $this->ids($repository->undigested('42', $since, 10, ['comment.liked', 'comment.replied'])));

        $repository->markDigested('42', $this->read('a', 'other', 'missing'), new DateTimeImmutable('2026-11-08 09:00:00 UTC'));
        $repository->markDigested('42', [], new DateTimeImmutable('2026-11-08 09:00:00 UTC'));

        self::assertSame(['b', 'c'], $this->ids($repository->undigested('42', $since, 10)));
        self::assertSame(['other'], $this->ids($repository->undigested('43', $since, 10)));
    }

    public function testTheRecipientsAwaitingADigestComeAPageAtATime(): void
    {
        $repository = $this->repository();
        $repository->record($this->notification('a', '42', '2026-11-08 08:00:00'), false);
        $repository->record($this->notification('b', '42', '2026-11-08 09:00:00'), false);
        $repository->record($this->notification('c', '44', '2026-11-08 08:00:00'), false);
        $repository->record($this->notification('d', '43', '2026-11-08 08:00:00'), false);
        $repository->record($this->notification('e', '45', '2026-11-06 08:00:00'), false);
        $repository->record($this->notification('f', '46', '2026-11-08 08:00:00'), false);
        $repository->markRead('46', 'f', new DateTimeImmutable('2026-11-08 09:00:00 UTC'));
        $repository->record($this->notification('g', '47', '2026-11-08 08:00:00'), false);
        $repository->markDigested('47', $this->read('g'), new DateTimeImmutable('2026-11-08 09:00:00 UTC'));

        $since = new DateTimeImmutable('2026-11-07 12:00:00 UTC');

        self::assertSame(['42', '43', '44'], $repository->awaitingDigest($since, null, 10));
        self::assertSame(['42', '43'], $repository->awaitingDigest($since, null, 2));
        self::assertSame(['44'], $repository->awaitingDigest($since, '43', 2));
        self::assertSame([], $repository->awaitingDigest($since, '44', 2));
    }

    public function testThePurgeDeletesWhatOutlivedItsRetention(): void
    {
        $repository = $this->repository();
        $repository->record($this->notification('unread-old', '42', '2026-01-01 00:00:00'), false);
        $repository->record($this->notification('unread-new', '42', '2026-06-01 00:00:00'), false);
        $repository->record($this->notification('read-old', '42', '2026-08-01 00:00:00'), false);
        $repository->record($this->notification('read-new', '42', '2026-10-01 00:00:00'), false);
        $repository->record($this->notification('archived-old', '42', '2026-08-01 00:00:00'), false);
        $repository->markRead('42', 'read-old', new DateTimeImmutable());
        $repository->markRead('42', 'read-new', new DateTimeImmutable());
        $repository->archive('42', 'archived-old');

        $readBefore = new DateTimeImmutable('2026-09-01 00:00:00 UTC');
        $unreadBefore = new DateTimeImmutable('2026-03-01 00:00:00 UTC');

        self::assertSame(2, $repository->purge($readBefore, $unreadBefore, 2));
        self::assertSame(1, $repository->purge($readBefore, $unreadBefore, 2));
        self::assertSame(0, $repository->purge($readBefore, $unreadBefore, 2));
        self::assertNull($repository->find('42', 'unread-old'));
        self::assertNull($repository->find('42', 'read-old'));
        self::assertNull($repository->find('42', 'archived-old'));
        self::assertNotNull($repository->find('42', 'unread-new'));
        self::assertNotNull($repository->find('42', 'read-new'));
    }

    public function testThePurgeKeepsWhatIsExactlyAtTheLimit(): void
    {
        $repository = $this->repository();
        $repository->record($this->notification('a', '42', '2026-03-01 00:00:00'), false);

        self::assertSame(0, $repository->purge(new DateTimeImmutable('2026-03-01 00:00:00 UTC'), new DateTimeImmutable('2026-03-01 00:00:00 UTC'), 10));
        self::assertSame(1, $repository->purge(new DateTimeImmutable('2026-03-01 00:00:01 UTC'), new DateTimeImmutable('2026-03-01 00:00:01 UTC'), 10));
    }

    public function testEveryNotificationOfAMemberIsReadTheArchivedOnesIncluded(): void
    {
        $repository = $this->repository();
        $repository->record($this->notification('n2', '42', '2026-11-08 10:00:00'), false);
        $repository->record($this->notification('n1', '42', '2026-11-08 11:00:00'), false);
        $repository->record($this->notification('n3', '43', '2026-11-08 10:00:00'), false);
        $repository->archive('42', 'n2');

        self::assertSame(['n1', 'n2'], $this->ids($repository->everyNotificationOf('42')));
        self::assertSame([], $repository->everyNotificationOf('44'));
    }

    public function testAnErasedMemberLeavesNoNotificationAndIsNamedInNone(): void
    {
        $repository = $this->repository();
        $repository->record($this->notification('received', '42', '2026-11-08 10:00:00', actor: '17'), false);
        $repository->record($this->notification('about', '43', '2026-11-08 10:00:00', subject: new SubjectReference('member', '42'), actor: '17'), false);
        $repository->record($this->notification('same-number', '43', '2026-11-08 10:00:00', subject: new SubjectReference('comment', '42'), actor: '17'), false);
        $repository->record($this->notification('caused', '43', '2026-11-08 10:00:00', subject: new SubjectReference('member', '17'), actor: '42'), false);
        $repository->record($this->notification('without-subject', '43', '2026-11-08 09:00:00'), false);

        foreach ([1, 2] as $run) {
            $repository->eraseMember('42', new SubjectReference('member', '42'));

            self::assertSame([], $repository->everyNotificationOf('42'), 'run '.$run);
            self::assertSame(['caused', 'same-number', 'without-subject'], $this->ids($repository->everyNotificationOf('43')), 'run '.$run);
            self::assertInstanceOf(Notification::class, $repository->find('43', 'caused'));
            self::assertNull($repository->find('43', 'caused')->actor, 'run '.$run);
            self::assertSame('17', $repository->find('43', 'same-number')?->actor, 'run '.$run);
        }
    }

    public function testTheNotificationsOfTwoSitesStayApart(): void
    {
        $repository = $this->repository();

        foreach (['here' => null, 'forum' => 'forum', 'shop' => 'shop'] as $id => $origin) {
            $repository->record($this->notification($id, '42', '2026-11-08 10:00:00', data: ['site' => $id], origin: $origin), true);
        }

        self::assertSame('forum', $repository->record($this->notification('n4', '42', '2026-11-08 11:00:00', origin: 'forum'), true)->id);
        self::assertSame('here', $repository->record($this->notification('n5', '42', '2026-11-08 11:00:00'), true)->id);
        self::assertSame(3, $repository->unreadCount('42'));
        self::assertSame(['site' => 'shop'], $repository->find('42', 'shop')?->data->values);
        self::assertSame([2, 2, 1], [$repository->find('42', 'here')?->count, $repository->find('42', 'forum')?->count, $repository->find('42', 'shop')->count]);
    }

    public function testADigestDoesNotMarkWhatChangedSinceItWasRead(): void
    {
        $repository = $this->repository();
        $since = new DateTimeImmutable('2026-11-08 00:00:00 UTC');
        $at = new DateTimeImmutable('2026-11-08 10:30:00 UTC');

        foreach (['read', 'archived', 'collapsed', 'same'] as $id) {
            $repository->record($this->notification($id, '42', '2026-11-08 10:00:00', subject: new SubjectReference('comment', $id)), true);
        }

        $repository->markRead('42', 'read', $at);
        $repository->archive('42', 'archived');
        $repository->record($this->notification('later', '42', '2026-11-08 10:10:00', subject: new SubjectReference('comment', 'collapsed')), true);

        self::assertSame(['same'], $repository->markDigested('42', $this->read('read', 'archived', 'collapsed', 'same'), $at));

        $left = $repository->undigested('42', $since, 10);
        self::assertSame(['collapsed'], $this->ids($left));
        self::assertSame(2, $left[0]->count);
        self::assertSame(['collapsed'], $repository->markDigested('42', $left, $at));
    }

    /**
     * @return list<Notification> notifications as a digest reads them just after they were first recorded
     */
    protected function read(string ...$ids): array
    {
        return array_map(fn (string $id): Notification => $this->notification($id, '42', '2026-11-08 10:00:00'), array_values($ids));
    }

    /**
     * @param array<string, int|string> $data
     */
    protected function notification(string $id, string $recipient, string $at, ?SubjectReference $subject = null, ?string $actor = null, array $data = [], ?string $origin = null): Notification
    {
        return new Notification($id, 'comment.replied', $recipient, $subject, new DateTimeImmutable($at.' UTC'), $actor, NotificationData::from($data), $origin);
    }

    /**
     * @param list<Notification> $notifications
     *
     * @return list<string>
     */
    private function ids(array $notifications): array
    {
        return array_map(static fn (Notification $n): string => $n->id, $notifications);
    }
}
