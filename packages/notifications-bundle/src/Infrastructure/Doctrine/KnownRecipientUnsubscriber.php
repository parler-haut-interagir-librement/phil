<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Infrastructure\Doctrine;

use Override;
use Phil\NotificationsBundle\Application\Contract\DigestUnsubscriber;
use Phil\NotificationsBundle\Application\Contract\RecipientDirectory;
use Phil\NotificationsBundle\Application\Preferences\RecipientSettings;
use Phil\NotificationsBundle\Domain\Exception\InvalidNotification;
use Symfony\Component\Notifier\Recipient\RecipientInterface;

/**
 * Stops the digest of a recipient who chose settings or whom the directory still reaches, and of no other: the link of
 * a digest lasts a year, longer than the account it was sent to, and would write the erased member's identifier again.
 */
final readonly class KnownRecipientUnsubscriber implements DigestUnsubscriber
{
    public function __construct(
        private DbalPreferences $preferences,
        private RecipientDirectory $directory,
    ) {
    }

    /**
     * @throws InvalidNotification when the stored row is not settings
     */
    #[Override]
    public function unsubscribe(string $recipient): void
    {
        if ($this->preferences->chosenBy($recipient) instanceof RecipientSettings || $this->directory->contact($recipient) instanceof RecipientInterface) {
            $this->preferences->unsubscribe($recipient);
        }
    }
}
