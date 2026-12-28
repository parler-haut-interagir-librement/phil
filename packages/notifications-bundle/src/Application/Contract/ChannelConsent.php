<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Application\Contract;

use Symfony\Component\Notifier\Recipient\RecipientInterface;

/**
 * Whether a recipient still accepts to be written to at the address of a channel, whatever their preferences say: a
 * person who answers STOP to a text withdraws their consent outside the site.
 *
 * Asked before each delivery on the channel `sms`, whatever its transport, in both delivery modes. With
 * phil/sms-bundle, the bundle answers from the withdrawals it keeps; a service named in
 * `phil_notifications.delivery.consent` answers instead.
 */
interface ChannelConsent
{
    /**
     * @param string $channel such as "sms" or "sms/twilio"
     *
     * @return bool false to skip the channel, for good
     */
    public function allows(string $channel, RecipientInterface $contact): bool;
}
