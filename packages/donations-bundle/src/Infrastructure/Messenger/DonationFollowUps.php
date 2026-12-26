<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Messenger;

use Phil\DonationsBundle\Application\Message\IssueTaxReceipt;
use Phil\DonationsBundle\Application\Message\SendThankYou;
use Phil\DonationsBundle\Application\Message\SendTributeNotice;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Event\DonationReceived;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;

/**
 * Asks a worker for what follows a gift: the thank-you, the notice of a gift made in someone's name, the tax receipt. The
 * event comes while the payment is recorded, before the application commits: nothing is sent from here, and a bus that
 * fails is logged rather than let undo a gift already paid.
 */
final readonly class DonationFollowUps
{
    public function __construct(
        private MessageBusInterface $bus,
        private DonationRepository $donations,
        private bool $thankYou,
        private bool $tributeNotice,
        private bool $taxReceipt,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(DonationReceived $event): void
    {
        if ($this->thankYou) {
            $this->ask(new SendThankYou($event->donation));
        }

        if ($this->tributeNotice) {
            $donation = $this->donations->find($event->donation);

            if (isset($donation->tribute->notify)) {
                $this->ask(new SendTributeNotice($event->donation));
            }
        }

        if ($this->taxReceipt) {
            $this->ask(new IssueTaxReceipt($event->donation));
        }
    }

    private function ask(SendThankYou|SendTributeNotice|IssueTaxReceipt $message): void
    {
        try {
            $this->bus->dispatch($message);
        } catch (Throwable $throwable) {
            $this->logger?->error('What follows a donation could not be asked for.', ['message' => $message::class, 'donation' => $message->donation, 'exception' => $throwable]);
        }
    }
}
