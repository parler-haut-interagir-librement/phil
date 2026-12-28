<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Infrastructure\Sms;

use Override;
use Phil\NotificationsBundle\Application\Channels;
use Phil\NotificationsBundle\Application\Contract\ChannelConsent;
use Phil\Phone\Exception\InvalidPhoneNumber;
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Application\Consents;
use Psr\Log\LoggerInterface;
use Symfony\Component\Notifier\Recipient\RecipientInterface;
use Symfony\Component\Notifier\Recipient\SmsRecipientInterface;

/**
 * The withdrawals phil/sms-bundle keeps: a number that answered STOP gets no text until it answers START. A number that
 * does not read, such as one without its country code when no region is configured, cannot be compared with them: it gets
 * no text either, and the log says so without the number.
 */
final readonly class SmsChannelConsent implements ChannelConsent
{
    /**
     * @param ?string $region the ISO 3166-1 alpha-2 country of the numbers written without their country code
     */
    public function __construct(
        private Consents $consents,
        private ?string $region = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    #[Override]
    public function allows(string $channel, RecipientInterface $contact): bool
    {
        if (Channels::SMS !== Channels::base($channel)) {
            return true;
        }

        try {
            $phone = PhoneNumber::parse($contact instanceof SmsRecipientInterface ? $contact->getPhone() : '', $this->region);
        } catch (InvalidPhoneNumber) {
            $this->logger?->warning('A text was not sent on "{channel}": the phone number of the recipient does not read, so it cannot be compared with the withdrawn consents. Write it with its country code, or set "phil_sms.default_region".', ['channel' => $channel]);

            return false;
        }

        return !$this->consents->isOptedOut($phone);
    }
}
