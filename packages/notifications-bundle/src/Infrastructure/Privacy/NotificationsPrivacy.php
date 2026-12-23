<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\NotificationsBundle\Application\Contract\PushSubscriptions;
use Phil\NotificationsBundle\Application\Preferences\QuietHours;
use Phil\NotificationsBundle\Application\Preferences\RecipientSettings;
use Phil\NotificationsBundle\Application\WebPush\PushSubscription;
use Phil\NotificationsBundle\Domain\Contract\MemberNotifications;
use Phil\NotificationsBundle\Domain\Exception\InvalidNotification;
use Phil\NotificationsBundle\Domain\Model\Notification;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use Phil\NotificationsBundle\Infrastructure\Doctrine\DbalPreferences;
use Phil\NotificationsBundle\Infrastructure\Doctrine\NotificationTables;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The notifications' part of an access or erasure request, the data subject being the member they are sent to: the
 * export gives their notifications, the archived ones included, what they chose and the browsers they subscribed,
 * without the endpoint and the keys of each, which are secrets of the browser. The erasure deletes all of it, with the
 * notifications of the others about the member, and takes the member out of those they caused, which the others keep:
 * hence `Redacted`. A subject that cannot be a recipient has nothing here. Run twice, it reports the same.
 *
 * The preferences of a service of the application are its own to export and erase.
 */
final readonly class NotificationsPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'notifications';

    public function __construct(
        private MemberNotifications $notifications,
        private ?DbalPreferences $preferences = null,
        private ?PushSubscriptions $pushSubscriptions = null,
        private string $memberType = 'member',
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $member = $subject->value;
        $settings = $this->preferences?->chosenBy($member);
        $data = array_filter([
            'notifications' => array_map($this->notification(...), $this->notifications->everyNotificationOf($member)),
            'push_subscriptions' => array_map(static fn (PushSubscription $subscription): array => ['push_service' => $subscription->host], $this->pushSubscriptions?->of($member) ?? []),
        ], static fn (array $entries): bool => [] !== $entries);

        return $settings instanceof RecipientSettings ? [...$data, 'preferences' => $this->settings($settings)] : $data;
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        try {
            $this->notifications->eraseMember($subject->value, new SubjectReference($this->memberType, $subject->value));
        } catch (InvalidNotification) {
            // Not an identifier: the bundle never kept anything under it.
        }

        $effects = [NotificationTables::NOTIFICATIONS => ErasureEffect::Redacted];

        if ($this->preferences instanceof DbalPreferences) {
            $this->preferences->forget($subject->value);
            $effects[NotificationTables::PREFERENCES] = ErasureEffect::Deleted;
        }

        if ($this->pushSubscriptions instanceof PushSubscriptions) {
            $this->pushSubscriptions->forgetRecipient($subject->value);
            $effects[NotificationTables::PUSH_SUBSCRIPTIONS] = ErasureEffect::Deleted;
        }

        return ErasureReport::of(self::MODULE, $effects);
    }

    /**
     * @return array{type: string, subject: ?string, actor: ?string, data: array<string, int|string>, origin: ?string, state: string, count: int, created_at: string, updated_at: string, read_at: ?string}
     */
    private function notification(Notification $notification): array
    {
        return [
            'type' => $notification->type,
            'subject' => $notification->subject?->key(),
            'actor' => $notification->actor,
            'data' => $notification->data->values,
            'origin' => $notification->origin,
            'state' => $notification->state->value,
            'count' => $notification->count,
            'created_at' => $notification->createdAt->format(DateTimeInterface::ATOM),
            'updated_at' => $notification->updatedAt->format(DateTimeInterface::ATOM),
            'read_at' => $notification->readAt?->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array{digest: string, quiet_hours: ?array{start: string, end: string, timezone: string}, opt_outs: list<string>, locale: ?string}
     */
    private function settings(RecipientSettings $settings): array
    {
        $quiet = $settings->quietHours;

        return [
            'digest' => $settings->digest->value,
            'quiet_hours' => $quiet instanceof QuietHours ? ['start' => $quiet->start, 'end' => $quiet->end, 'timezone' => $quiet->timezone->getName()] : null,
            'opt_outs' => $settings->optOuts,
            'locale' => $settings->locale,
        ];
    }
}
