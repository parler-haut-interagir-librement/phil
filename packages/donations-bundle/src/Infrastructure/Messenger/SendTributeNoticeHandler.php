<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Messenger;

use Phil\DonationsBundle\Application\Message\SendTributeNotice;
use Phil\DonationsBundle\Application\Port\DonorDirectory;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Contract\FundRepository;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Donation\Tribute;
use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\DonationsBundle\Infrastructure\Mailer\DonationMail;
use Symfony\Component\Mailer\MailerInterface;

/**
 * Tells the person the donor named of a gift, once, then drops their address, which serves nothing else. The gift is held
 * while the mail leaves: a mail refused keeps the address, for Messenger to try again.
 */
final readonly class SendTributeNoticeHandler
{
    public function __construct(
        private DonationRepository $donations,
        private FundRepository $funds,
        private DonationMail $mail,
        private MailerInterface $mailer,
        private ?DonorDirectory $donors = null,
    ) {
    }

    public function __invoke(SendTributeNotice $message): void
    {
        $changed = $this->donations->change($message->donation, function (Donation $donation): void {
            $tribute = $donation->tribute;

            if (!$tribute instanceof Tribute || null === $tribute->notify) {
                return;
            }

            if ($donation->net()->isPositive()) {
                $this->mailer->send($this->mail->tributeNotice($donation, $tribute, $tribute->notify, $this->donors?->donorOf($donation), $this->funds->find($donation->fund)));
            }

            $donation->forgetTributeAddress();
        });

        if (!$changed instanceof Donation) {
            // The payment may not be committed yet: Messenger tries again.
            throw DonationRefused::because(\sprintf('The donation %s is not stored yet.', $message->donation));
        }
    }
}
