<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\NotificationsBundle\Application\Handler\SendNotificationHandler;
use Phil\NotificationsBundle\Application\Message\SendNotification;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\NotificationsBundle\Application\NotificationType;
use Phil\NotificationsBundle\Application\NotificationTypes;
use Phil\TrustLevels\ChangeReason;
use Phil\TrustLevels\Event\TrustLevelChanged;
use Phil\TrustLevels\TrustChange;
use Phil\TrustLevelsBundle\Infrastructure\Notifications\TrustChangeNotifier;
use Phil\TrustLevelsBundle\Tests\Unit\Fixture\RecordingBus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(TrustChangeNotifier::class)]
final class TrustChangeNotifierTest extends TestCase
{
    private RecordingBus $bus;

    private TrustChangeNotifier $notifier;

    #[Override]
    protected function setUp(): void
    {
        $this->bus = new RecordingBus();

        $types = [];

        foreach (TrustChangeNotifier::types() as $key => $type) {
            $types[] = new NotificationType($key, $type['channels'], importance: $type['importance']);
        }

        $handler = new ReflectionClass(SendNotificationHandler::class)->newInstanceWithoutConstructor();
        $this->notifier = new TrustChangeNotifier(new Notifications(new NotificationTypes(...$types), $handler, $this->bus));
    }

    public function testTheTypes(): void
    {
        self::assertSame([
            'trust_levels.raised' => ['channels' => ['site', 'email'], 'importance' => 'medium'],
            'trust_levels.lowered' => ['channels' => ['site', 'email'], 'importance' => 'high'],
        ], TrustChangeNotifier::types());
    }

    public function testARiseTellsTheMemberWhatTheyCanNowDo(): void
    {
        ($this->notifier)(new TrustLevelChanged(new TrustChange('member-1', 'basic', 'member', true, ChangeReason::Promoted, ['post_links', 'hide_content'], [], new DateTimeImmutable('2026-06-01 00:00:00 UTC'))));

        $message = $this->message();
        self::assertSame('trust_levels.raised', $message->type);
        self::assertSame(['member-1'], $message->recipients);
        self::assertSame('trust_level', $message->subjectType);
        self::assertSame('member', $message->subjectId);
        self::assertSame(['from' => 'basic', 'privileges' => 'post_links:hide_content', 'reason' => 'promoted', 'to' => 'member'], $message->data);
        self::assertNull($message->actor);
    }

    public function testAFallTellsTheMemberWhatTheyLostButNeverTheModeratorsReason(): void
    {
        ($this->notifier)(new TrustLevelChanged(new TrustChange('member-1', 'member', 'basic', false, ChangeReason::Restricted, ['flag_posts'], ['post_links'], new DateTimeImmutable('2026-06-01 00:00:00 UTC'), 'Spam on the forum')));

        $message = $this->message();
        self::assertSame('trust_levels.lowered', $message->type);
        self::assertSame('basic', $message->subjectId);
        self::assertSame(['from' => 'member', 'privileges' => 'post_links', 'reason' => 'restricted', 'to' => 'basic'], $message->data);
    }

    public function testAChangeThatOpensNothingCarriesNoPrivileges(): void
    {
        ($this->notifier)(new TrustLevelChanged(new TrustChange('member-1', 'basic', 'member', true, ChangeReason::Granted, [], ['flag_posts'], new DateTimeImmutable('2026-06-01 00:00:00 UTC'))));

        self::assertSame(['from' => 'basic', 'reason' => 'granted', 'to' => 'member'], $this->message()->data);
    }

    public function testThePrivilegesThatDoNotFitAreCounted(): void
    {
        $privileges = [];

        foreach (range(1, 5) as $index) {
            $privileges[] = 'p'.$index.str_repeat('x', 62);
        }

        ($this->notifier)(new TrustLevelChanged(new TrustChange('member-1', 'basic', 'member', true, ChangeReason::Promoted, $privileges, [], new DateTimeImmutable('2026-06-01 00:00:00 UTC'))));

        $data = $this->message()->data;
        self::assertSame($privileges[0].':'.$privileges[1], $data['privileges']);
        self::assertSame(3, $data['more']);
    }

    public function testPrivilegesThatFitExactlyAreAllCarried(): void
    {
        $privileges = [str_repeat('a', 64), str_repeat('b', 64), str_repeat('c', 60)];

        ($this->notifier)(new TrustLevelChanged(new TrustChange('member-1', 'basic', 'member', true, ChangeReason::Promoted, $privileges, [], new DateTimeImmutable('2026-06-01 00:00:00 UTC'))));

        $data = $this->message()->data;
        self::assertSame(190, \strlen((string) $data['privileges']));
        self::assertArrayNotHasKey('more', $data);
    }

    public function testAMemberTheNotificationsCannotNameIsNotTold(): void
    {
        ($this->notifier)(new TrustLevelChanged(new TrustChange('membre-é', 'basic', 'member', true, ChangeReason::Promoted, ['post_links'], [], new DateTimeImmutable('2026-06-01 00:00:00 UTC'))));

        self::assertSame([], $this->bus->messages);
    }

    private function message(): SendNotification
    {
        self::assertCount(1, $this->bus->messages);
        $message = $this->bus->messages[0];
        self::assertInstanceOf(SendNotification::class, $message);

        return $message;
    }
}
