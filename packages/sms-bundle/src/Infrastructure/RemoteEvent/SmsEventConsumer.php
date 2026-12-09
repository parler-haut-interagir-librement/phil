<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Infrastructure\RemoteEvent;

use Override;
use Phil\Phone\Exception\InvalidPhoneNumber;
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Application\Consents;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Domain\DeliveryStatus;
use Phil\SmsBundle\Domain\Event\DeliveryReported;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\RemoteEvent\Consumer\ConsumerInterface;
use Symfony\Component\RemoteEvent\Event\Sms\SmsEvent;
use Symfony\Component\RemoteEvent\RemoteEvent;

/**
 * Reads the reports a provider posts to a webhook of symfony/webhook: `SmsEvent::UNSUBSCRIBED` withdraws the
 * recipient's consent, the identifier of the report kept as proof; a delivery, a failure or a click leaves as
 * `DeliveryReported`. Any other event, and a report naming no number of a plan, is left alone: the provider would
 * only post it again.
 */
final readonly class SmsEventConsumer implements ConsumerInterface
{
    /**
     * @param ?string $region the country of the numbers a provider writes without their country code
     */
    public function __construct(
        private Consents $consents,
        private ?EventDispatcherInterface $events = null,
        private ?string $region = null,
    ) {
    }

    #[Override]
    public function consume(RemoteEvent $event): void
    {
        if (!$event instanceof SmsEvent) {
            return;
        }

        try {
            $phone = PhoneNumber::parse($event->getRecipientPhone(), $this->region);
        } catch (InvalidPhoneNumber) {
            return;
        }

        $status = DeliveryStatus::tryFrom($event->getName());

        if (null !== $status) {
            $this->events?->dispatch(new DeliveryReported(Consents::key($phone), $status, $event->getId()));
        } elseif (SmsEvent::UNSUBSCRIBED === $event->getName()) {
            $this->consents->optOut($phone, ConsentSource::ProviderReport, 'remote-event:'.$event->getId());
        }
    }
}
