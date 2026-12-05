<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

use Phil\IdentityProviderAppleBundle\Application\Event\AppleNotificationReceived;
use Phil\IdentityProviderAppleBundle\Application\Exception\KeysUnavailable;
use Phil\IdentityProviderAppleBundle\Application\Exception\StateNotKept;
use Phil\IdentityProviderAppleBundle\Domain\Exception\InvalidNotification;
use Phil\IdentityProviderAppleBundle\Domain\Notification\NotificationType;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

/**
 * Acts on the server-to-server notifications Apple posts about an Apple ID that signed in to the application:
 *
 * - `consent-revoked`: the sessions of the account the Apple ID is linked to are closed, and the link removed when
 *   configured so (off by default);
 * - `account-deleted`: the sessions are closed, and the link removed (on by default): the Apple ID will never sign in
 *   again;
 * - `email-disabled`, `email-enabled`: nothing but the event, for the application to stop or resume its mail;
 * - a type this package does not know, or an Apple ID linked to no account: nothing more than the acknowledgement.
 *
 * Each known notification is then dispatched as `AppleNotificationReceived`. A notification is reserved before it is
 * acted on, and marked once it was: one received before, or being acted on by another delivery, is acknowledged and
 * left alone. Any failure halfway — a listener that throws, a mark not saved — gives it back and is thrown, so that
 * Apple sends it again.
 */
final readonly class NotificationReceiver
{
    public function __construct(
        private NotificationReader $reader,
        private ReplayGuard $replays,
        private LinkedSessions $sessions,
        private NotificationSettings $settings,
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    /**
     * @throws InvalidNotification when the notification is refused
     * @throws KeysUnavailable     when Apple's keys cannot be read
     * @throws StateNotKept        when the notification could not be reserved or marked
     */
    public function receive(string $body): NotificationReceipt
    {
        $notification = $this->reader->read($body);

        if (!$this->replays->reserve($notification->id)) {
            return new NotificationReceipt(true);
        }

        try {
            $receipt = $notification->type instanceof NotificationType ? $this->act($notification->type, $notification->subject, ReplayGuard::notificationId($notification->id)) : new NotificationReceipt(false);
            $this->replays->complete($notification->id);
        } catch (Throwable $throwable) {
            $this->replays->release($notification->id);

            throw $throwable;
        }

        return $receipt;
    }

    private function act(NotificationType $type, string $subject, string $notificationId): NotificationReceipt
    {
        $accountId = $this->sessions->accountOf($subject);
        $closed = null !== $accountId && $type->closesSessions() ? $this->sessions->close($accountId) : 0;
        $unlinked = null !== $accountId && $this->settings->unlinks($type) && $this->sessions->unlink($subject);

        $this->dispatcher?->dispatch(new AppleNotificationReceived($type, $accountId, $closed, $unlinked, $notificationId));

        return new NotificationReceipt(false, $closed, $unlinked);
    }
}
