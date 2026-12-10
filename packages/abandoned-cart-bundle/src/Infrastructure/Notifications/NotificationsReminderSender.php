<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Infrastructure\Notifications;

use DateTimeZone;
use Override;
use Phil\AbandonedCartBundle\Application\Port\ReminderSender;
use Phil\AbandonedCartBundle\Domain\Exception\ReminderNotSent;
use Phil\AbandonedCartBundle\Domain\Reminder;
use Phil\NotificationsBundle\Application\Channels;
use Phil\NotificationsBundle\Application\Contract\ChannelSender;
use Phil\NotificationsBundle\Application\Delivery\ChannelOutcome;
use Phil\NotificationsBundle\Application\Delivery\DeliveryMode;
use Phil\NotificationsBundle\Application\NotificationType;
use Phil\NotificationsBundle\Application\RenderedNotification;
use Phil\NotificationsBundle\Domain\Model\Notification;
use Psr\Clock\ClockInterface;
use Symfony\Component\Notifier\Recipient\Recipient;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sends a reminder by the email channel of phil/notifications-bundle, at once, through the transports of Symfony
 * Mailer: neither the address nor the tokens of the links go to a Messenger queue or to the notification centre, which
 * keeps notifications of members by identifier. Its title and body are the translations `abandoned_cart.reminder.title`
 * and `.body` of the `phil_abandoned_cart` domain, in the language kept with the cart; the body carries the two links
 * and who sends (CASL, s. 6(2)). An HTTPS unsubscribe link is also the one-click unsubscription of RFC 8058, in
 * `List-Unsubscribe` and `List-Unsubscribe-Post`: its route must take a POST and unsubscribe at once.
 */
final readonly class NotificationsReminderSender implements ReminderSender
{
    public const string DOMAIN = 'phil_abandoned_cart';

    private const string TYPE = 'abandoned_cart.reminder';

    /**
     * @param ChannelSender $email            the email channel of phil/notifications-bundle
     * @param string        $reopenRoute      the route that takes `token` and reopens the cart
     * @param string        $unsubscribeRoute the route that takes `token` and asks to confirm the unsubscription
     * @param string        $channel          "email", or "email/<transport>" for a transport of its own
     * @param string|null   $locale           the language of the reminders of a cart kept without one, the translator's
     *                                        when null
     */
    public function __construct(
        private ChannelSender $email,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
        private ClockInterface $clock,
        private string $reopenRoute,
        private string $unsubscribeRoute,
        private string $channel = Channels::EMAIL,
        private ?string $locale = null,
    ) {
    }

    #[Override]
    public function send(Reminder $reminder): void
    {
        $unsubscribeUrl = $this->urls->generate($this->unsubscribeRoute, ['token' => $reminder->unsubscribeToken], UrlGeneratorInterface::ABSOLUTE_URL);
        $locale = $reminder->language->value ?? $this->locale;
        $parameters = [
            '%order%' => $reminder->orderNumber,
            '%reopen_url%' => $this->urls->generate($this->reopenRoute, ['token' => $reminder->reopenToken], UrlGeneratorInterface::ABSOLUTE_URL),
            '%reopen_until%' => $reminder->reopenUntil->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i').' UTC',
            '%unsubscribe_url%' => $unsubscribeUrl,
            '%sender%' => $reminder->sender->name,
            '%mailing_address%' => $reminder->sender->mailingAddress,
            '%contact%' => $reminder->sender->contact,
        ];
        $type = new NotificationType(self::TYPE, [Channels::EMAIL], digest: false, toast: false, importance: 'low', delivery: DeliveryMode::FirstSuccess, dedupeTtl: 0);
        // Never stored: the notification only carries the rendered text to the channel.
        $notification = new Notification(Uuid::v7()->toRfc4122(), self::TYPE, 'abandoned-cart', null, $this->clock->now());
        $rendered = new RenderedNotification(
            $notification,
            $this->translator->trans(self::TYPE.'.title', $parameters, self::DOMAIN, $locale),
            $this->translator->trans(self::TYPE.'.body', $parameters, self::DOMAIN, $locale),
            // RFC 8058 takes HTTPS only; a site served over plain HTTP keeps the link in the body alone.
            unsubscribeUrl: str_starts_with($unsubscribeUrl, 'https://') ? $unsubscribeUrl : null,
        );

        $outcome = $this->email->send($this->channel, $rendered, $type, new Recipient($reminder->address->value));

        if (ChannelOutcome::Accepted !== $outcome) {
            throw ReminderNotSent::because(\sprintf('The email channel answered %s for the reminder of cart %s.', $outcome->name, $reminder->orderNumber));
        }
    }
}
