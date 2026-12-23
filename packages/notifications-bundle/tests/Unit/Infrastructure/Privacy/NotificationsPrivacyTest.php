<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Phil\NotificationsBundle\Application\Preferences\DigestFrequency;
use Phil\NotificationsBundle\Application\Preferences\QuietHours;
use Phil\NotificationsBundle\Application\Preferences\RecipientSettings;
use Phil\NotificationsBundle\Domain\Model\Notification;
use Phil\NotificationsBundle\Domain\ValueObject\NotificationData;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use Phil\NotificationsBundle\Infrastructure\Doctrine\DbalNotificationRepository;
use Phil\NotificationsBundle\Infrastructure\Doctrine\DbalPreferences;
use Phil\NotificationsBundle\Infrastructure\Doctrine\DbalPushSubscriptions;
use Phil\NotificationsBundle\Infrastructure\Doctrine\NotificationTables;
use Phil\NotificationsBundle\Infrastructure\Memory\InMemoryNotificationRepository;
use Phil\NotificationsBundle\Infrastructure\Privacy\NotificationsPrivacy;
use Phil\NotificationsBundle\Tests\Unit\Fixture\Browser;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(NotificationsPrivacy::class)]
final class NotificationsPrivacyTest extends TestCase
{
    use AssertsRawErasure;

    private Connection $connection;

    private DbalNotificationRepository $notifications;

    private DbalPreferences $preferences;

    private DbalPushSubscriptions $pushSubscriptions;

    private NotificationsPrivacy $privacy;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach ($this->connection->getDatabasePlatform()->getCreateTablesSQL(NotificationTables::configure(Schema::editor()->create(), pushSubscriptions: true)->getTables()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->notifications = new DbalNotificationRepository($this->connection);
        $this->preferences = new DbalPreferences($this->connection, new RecipientSettings(DigestFrequency::Weekly));
        $this->pushSubscriptions = new DbalPushSubscriptions($this->connection, new MockClock('2026-11-08 10:00 UTC'));
        $this->privacy = new NotificationsPrivacy($this->notifications, $this->preferences, $this->pushSubscriptions);
    }

    public function testTheMembersRecordsAreExported(): void
    {
        $ada = DataSubject::fromString('ada-member');
        self::assertSame('notifications', $this->privacy->module()->value);
        self::assertSame([], $this->privacy->export($ada), 'the defaults of the site are no choice of the member');

        $this->notifications->record($this->notification('n1', 'ada-member', new SubjectReference('comment', '9'), 'zed-member', ['event' => 7], 'events'), false);
        $this->notifications->record($this->notification('n2', 'ada-member'), false);
        $this->notifications->markRead('ada-member', 'n1', new DateTimeImmutable('2026-11-08 11:00 UTC'));
        $this->notifications->archive('ada-member', 'n2');
        $this->notifications->record($this->notification('n3', 'zed-member', actor: 'ada-member'), false);

        $this->preferences->save('ada-member', new RecipientSettings(DigestFrequency::Daily, QuietHours::of('22:00', '07:00', 'America/Toronto'), ['*:web_push'], 'fr'));
        $this->pushSubscriptions->subscribe('ada-member', Browser::subscription());

        self::assertSame([
            'notifications' => [
                ['type' => 'comment.replied', 'subject' => 'comment:9', 'actor' => 'zed-member', 'data' => ['event' => 7], 'origin' => 'events', 'state' => 'read', 'count' => 1, 'created_at' => '2026-11-08T10:00:00+00:00', 'updated_at' => '2026-11-08T10:00:00+00:00', 'read_at' => '2026-11-08T11:00:00+00:00'],
                ['type' => 'comment.replied', 'subject' => null, 'actor' => null, 'data' => [], 'origin' => null, 'state' => 'archived', 'count' => 1, 'created_at' => '2026-11-08T10:00:00+00:00', 'updated_at' => '2026-11-08T10:00:00+00:00', 'read_at' => null],
            ],
            'push_subscriptions' => [['push_service' => 'fcm.googleapis.com']],
            'preferences' => ['digest' => 'daily', 'quiet_hours' => ['start' => '22:00', 'end' => '07:00', 'timezone' => 'America/Toronto'], 'opt_outs' => ['*:web_push'], 'locale' => 'fr'],
        ], $this->privacy->export($ada));

        $this->preferences->save('zed-member', new RecipientSettings());
        self::assertSame(['digest' => 'never', 'quiet_hours' => null, 'opt_outs' => [], 'locale' => null], $this->privacy->export(DataSubject::fromString('zed-member'))['preferences'] ?? null);
    }

    /**
     * Read in the raw rows: the member's identifier is left in no table; what the others received stays.
     */
    public function testTheErasureLeavesTheMemberInNoRawRow(): void
    {
        $this->notifications->record($this->notification('received', 'ada-member', actor: 'zed-member'), false);
        $this->notifications->record($this->notification('about', 'zed-member', new SubjectReference('member', 'ada-member')), false);
        $this->notifications->record($this->notification('caused', 'zed-member', new SubjectReference('comment', '9'), 'ada-member'), false);

        $this->preferences->save('ada-member', new RecipientSettings(DigestFrequency::Daily));
        $this->preferences->save('zed-member', new RecipientSettings(DigestFrequency::Daily));

        $this->pushSubscriptions->subscribe('ada-member', Browser::subscription());
        $this->pushSubscriptions->subscribe('zed-member', Browser::subscription('https://fcm.googleapis.com/fcm/send/zed'));

        $report = self::assertErasureLeavesNoPersonalValue(
            $this->connection,
            $this->privacy,
            DataSubject::fromString('ada-member'),
            PersonalColumns::named(NotificationTables::NOTIFICATIONS, NotificationTables::NOTIFICATIONS, ['recipient'], ['recipient' => 'ada-member']),
            PersonalColumns::named(NotificationTables::NOTIFICATIONS, NotificationTables::NOTIFICATIONS, ['subject_id', 'group_key'], ['subject_id' => 'ada-member']),
            PersonalColumns::named(NotificationTables::NOTIFICATIONS, NotificationTables::NOTIFICATIONS, ['actor'], ['actor' => 'ada-member']),
            PersonalColumns::named(NotificationTables::PREFERENCES, NotificationTables::PREFERENCES, ['recipient'], ['recipient' => 'ada-member']),
            PersonalColumns::named(NotificationTables::PUSH_SUBSCRIPTIONS, NotificationTables::PUSH_SUBSCRIPTIONS, ['recipient', 'endpoint'], ['recipient' => 'ada-member']),
        );

        self::assertSame([
            NotificationTables::NOTIFICATIONS => ErasureEffect::Redacted,
            NotificationTables::PREFERENCES => ErasureEffect::Deleted,
            NotificationTables::PUSH_SUBSCRIPTIONS => ErasureEffect::Deleted,
        ], $report->effects);
        self::assertSame(['caused'], $this->connection->fetchFirstColumn('SELECT id FROM phil_notifications'));
        self::assertSame(['zed-member'], $this->connection->fetchFirstColumn('SELECT recipient FROM phil_notification_preferences'));
        self::assertCount(1, $this->pushSubscriptions->of('zed-member'));
        self::assertEquals($report, $this->privacy->erase(DataSubject::fromString('ada-member')));
    }

    public function testOnlyTheStoresTurnedOnAreReportedAndTheMemberTypeIsTheApplications(): void
    {
        $repository = new InMemoryNotificationRepository();
        $repository->record($this->notification('about', '43', new SubjectReference('user', '42')), false);
        $repository->record($this->notification('other', '43', new SubjectReference('member', '42')), false);

        $privacy = new NotificationsPrivacy($repository, memberType: 'user');

        self::assertSame(['notifications'], array_keys($privacy->export(DataSubject::fromString('43'))));

        $report = $privacy->erase(DataSubject::fromString('42'));

        self::assertSame([NotificationTables::NOTIFICATIONS => ErasureEffect::Redacted], $report->effects);
        self::assertSame(['other'], array_map(static fn (Notification $n): string => $n->id, $repository->everyNotificationOf('43')));
    }

    public function testASubjectThatCannotBeARecipientHasNothingHere(): void
    {
        $address = DataSubject::fromString('ada@example.org');

        self::assertSame([], $this->privacy->export($address));
        self::assertCount(3, $this->privacy->erase($address)->effects);
    }

    /**
     * @param array<string, int|string> $data
     */
    private function notification(string $id, string $recipient, ?SubjectReference $subject = null, ?string $actor = null, array $data = [], ?string $origin = null): Notification
    {
        return new Notification($id, 'comment.replied', $recipient, $subject, new DateTimeImmutable('2026-11-08 10:00 UTC'), $actor, NotificationData::from($data), $origin);
    }
}
