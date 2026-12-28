<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Application;

use ArrayObject;
use Override;
use Phil\NotificationsBundle\Application\Contract\RecipientDirectory;
use Phil\NotificationsBundle\Application\Delivery\ChannelOutcome;
use Phil\NotificationsBundle\Application\Delivery\DeliveryMode;
use Phil\NotificationsBundle\Application\Delivery\DeliveryPolicy;
use Phil\NotificationsBundle\Application\Delivery\DeliveryStatus;
use Phil\NotificationsBundle\Application\Delivery\SkipReason;
use Phil\NotificationsBundle\Application\Message\SendNotification;
use Phil\NotificationsBundle\Application\NotificationDispatcher;
use Phil\NotificationsBundle\Application\NotificationType;
use Phil\NotificationsBundle\Application\Preferences\RecipientSettings;
use Phil\NotificationsBundle\Tests\Unit\Fixture\Consent;
use Phil\NotificationsBundle\Tests\Unit\Fixture\CountingDirectory;
use Phil\NotificationsBundle\Tests\Unit\Fixture\Directory;
use Phil\NotificationsBundle\Tests\Unit\Fixture\RecordingToasts;
use Phil\NotificationsBundle\Tests\Unit\Fixture\ScriptedChannels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Notifier\Recipient\NoRecipient;
use Symfony\Component\Notifier\Recipient\Recipient;

/**
 * A person who withdrew their consent to the texts gets none, in either delivery mode, whatever their preferences say.
 */
#[CoversClass(NotificationDispatcher::class)]
final class ChannelConsentTest extends TestCase
{
    private ScriptedChannels $channels;

    #[Override]
    protected function setUp(): void
    {
        $this->channels = new ScriptedChannels(['sms' => ChannelOutcome::Accepted, 'sms/twilio' => ChannelOutcome::Accepted, 'email' => ChannelOutcome::Accepted]);
    }

    #[TestWith(['sms'])]
    #[TestWith(['sms/twilio'])]
    public function testFanOutLeavesOutTheTextsOfWhoWithdrewTheirConsent(string $sms): void
    {
        $kit = new Kit(new NotificationType('comment.replied', [$sms, 'email']));
        $consent = new Consent(false);
        $result = $this->dispatcher($kit, $consent)->deliver($this->message(), '42');

        self::assertSame(DeliveryStatus::Sent, $result->status);
        self::assertSame(['email'], $result->channels);
        self::assertSame([$sms => SkipReason::OptedOut], $result->skipped);
        self::assertCount(1, $kit->notifier->sent);
        self::assertSame(['email'], $kit->notifier->sent[0][0]->getChannels(new NoRecipient()));
        self::assertEquals([[$sms, new Recipient('ada@example.test', '+15145550142')]], $consent->asked);
    }

    #[TestWith(['sms'])]
    #[TestWith(['sms/twilio'])]
    public function testFirstSuccessGoesOnToTheNextChannel(string $sms): void
    {
        $kit = new Kit(new NotificationType('comment.replied', [$sms, 'email'], delivery: DeliveryMode::FirstSuccess));
        $result = $this->dispatcher($kit, new Consent(false))->deliver($this->message(), '42');

        self::assertSame(['email'], $result->channels);
        self::assertSame([$sms => SkipReason::OptedOut], $result->skipped);
        self::assertSame(['email'], $this->channels->calls);
    }

    #[TestWith([DeliveryMode::FanOut])]
    #[TestWith([DeliveryMode::FirstSuccess])]
    public function testATextAloneIsNeitherSentNorTriedAgain(DeliveryMode $mode): void
    {
        $kit = new Kit(new NotificationType('comment.replied', ['sms'], delivery: $mode));
        $result = $this->dispatcher($kit, new Consent(false))->deliver($this->message(), '42');

        self::assertSame(DeliveryStatus::Sent, $result->status);
        self::assertSame([], $result->channels);
        self::assertFalse($result->isRetryable());
        self::assertSame([], $kit->notifier->sent);
        self::assertSame([], $this->channels->calls);
    }

    public function testWhoStillConsentsGetsTheText(): void
    {
        $kit = new Kit(new NotificationType('comment.replied', ['sms', 'email']));
        $result = $this->dispatcher($kit, new Consent(true))->deliver($this->message(), '42');

        self::assertSame(['sms', 'email'], $result->channels);
        self::assertSame([], $result->skipped);
    }

    public function testOnlyATextThatCouldLeaveIsAskedAbout(): void
    {
        $consent = new Consent(false);

        $kit = new Kit(new NotificationType('comment.replied', ['site', 'email', 'chat/slack']));
        self::assertSame(['site', 'email', 'chat/slack'], $this->dispatcher($kit, $consent)->deliver($this->message(), '42')->channels);

        $kit = new Kit(new NotificationType('comment.replied', ['sms']));
        self::assertSame(['sms' => SkipReason::NoContact], $this->dispatcher($kit, $consent, new Directory())->deliver($this->message(), '42')->skipped);
        self::assertSame(['sms' => SkipReason::NoContact], $this->dispatcher($kit, $consent, new Directory([]))->deliver($this->message(), '42')->skipped);

        $kit->preferences->settings['42'] = new RecipientSettings(optOuts: ['*:sms']);
        self::assertSame(['sms' => SkipReason::OptedOut], $this->dispatcher($kit, $consent)->deliver($this->message(), '42')->skipped);

        self::assertSame([], $consent->asked);
    }

    /**
     * Messenger tries the message again: the centre must not hold it twice.
     */
    public function testAStoreOfConsentsThatIsDownStopsTheDeliveryBeforeTheCentre(): void
    {
        $kit = new Kit(new NotificationType('comment.replied', ['site', 'sms']));
        $consent = new Consent(new RuntimeException('The store is down.'));
        $dispatcher = $this->dispatcher($kit, $consent);

        try {
            $dispatcher->deliver($this->message(), '42');
            self::fail('The failure goes up.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The store is down.', $runtimeException->getMessage());
        }

        self::assertSame(0, $kit->repository->unreadCount('42'));
        self::assertSame([], $kit->notifier->sent);

        $consent->answer = true;
        self::assertSame(['site', 'sms'], $dispatcher->deliver($this->message(), '42')->channels);
        self::assertSame(1, $kit->repository->unreadCount('42'));
    }

    #[TestWith([DeliveryMode::FanOut, ['sms', 'sms/twilio', 'email'], 1])]
    #[TestWith([DeliveryMode::FirstSuccess, ['sms', 'sms/twilio', 'email'], 1])]
    #[TestWith([DeliveryMode::FanOut, ['site'], 0])]
    #[TestWith([DeliveryMode::FirstSuccess, ['site'], 0])]
    public function testTheDirectoryIsAskedOnceAtMost(DeliveryMode $mode, mixed $channels, int $times): void
    {
        self::assertIsList($channels);
        /** @var list<string> $channels */
        $asked = new ArrayObject();
        $kit = new Kit(new NotificationType('comment.replied', $channels, delivery: $mode));
        $this->dispatcher($kit, new Consent(true), new CountingDirectory($asked))->deliver($this->message(), '42');

        self::assertCount($times, $asked);
    }

    private function dispatcher(Kit $kit, Consent $consent, ?RecipientDirectory $directory = null): NotificationDispatcher
    {
        return new NotificationDispatcher(
            $kit->types,
            $kit->repository,
            $kit->preferences,
            $kit->renderer(),
            $directory ?? new Directory(phones: ['42' => '+15145550142']),
            new RecordingToasts(),
            $kit->clock,
            $kit->notifier,
            policy: new DeliveryPolicy([$this->channels], consent: $consent),
        );
    }

    private function message(): SendNotification
    {
        return new SendNotification('comment.replied', ['42'], null, 'comment', '9', ['event' => 7], '17', 'events');
    }
}
