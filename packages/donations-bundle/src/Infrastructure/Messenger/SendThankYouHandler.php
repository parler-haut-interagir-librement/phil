<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Messenger;

use Phil\DonationsBundle\Application\Donor;
use Phil\DonationsBundle\Application\Goals;
use Phil\DonationsBundle\Application\Message\SendThankYou;
use Phil\DonationsBundle\Application\Port\DonorDirectory;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Contract\FundRepository;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\DonationsBundle\Infrastructure\Mailer\DonationMail;
use Psr\Clock\ClockInterface;
use Symfony\Component\Mailer\MailerInterface;

/**
 * Thanks the donor of a gift, with the goal of its fund recalled. A gift refunded in full since, or a donor without an
 * address, is skipped.
 */
final readonly class SendThankYouHandler
{
    public function __construct(
        private DonationRepository $donations,
        private FundRepository $funds,
        private DonorDirectory $donors,
        private Goals $goals,
        private DonationMail $mail,
        private MailerInterface $mailer,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SendThankYou $message): void
    {
        $donation = $this->donations->find($message->donation);

        if (!$donation instanceof Donation) {
            // The payment may not be committed yet: Messenger tries again.
            throw DonationRefused::because(\sprintf('The donation %s is not stored yet.', $message->donation));
        }

        if (!$donation->net()->isPositive()) {
            return;
        }

        $donor = $this->donors->donorOf($donation);

        if (!$donor instanceof Donor || null === $donor->email) {
            return;
        }

        $this->mailer->send($this->mail->thankYou($donation, $donor, $donor->email, $this->funds->find($donation->fund), $this->goals->standing($donation->fund, $this->clock->now())));
    }
}
