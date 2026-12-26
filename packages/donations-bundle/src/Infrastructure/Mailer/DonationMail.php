<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Mailer;

use NumberFormatter;
use Phil\DonationsBundle\Application\Donor;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Donation\Tribute;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\DonationsBundle\Domain\Fund\Fund;
use Phil\DonationsBundle\Domain\Fund\GoalStanding;
use Phil\Money\Money;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The mails that follow a gift, in plain text and in the donor's language, their words in the translation domain
 * `phil_donations`: the thank-you, and the notice of a gift made in someone's name.
 */
final readonly class DonationMail
{
    public const string DOMAIN = 'phil_donations';

    /**
     * @param Address|null $from the sender; the headers of the Mailer when null
     */
    public function __construct(
        private TranslatorInterface $translator,
        private ?Address $from = null,
        private string $defaultLocale = 'en',
    ) {
    }

    public function thankYou(Donation $donation, Donor $donor, string $to, ?Fund $fund, ?GoalStanding $goal): Email
    {
        $locale = $donor->locale ?? $this->defaultLocale;
        $words = ['%fund%' => $fund->title ?? $donation->fund, '%amount%' => $this->amount($donation->net(), $locale), '%name%' => $donor->name ?? ''];

        $paragraphs = [
            $this->say(null === $donor->name ? 'mail.thank_you.hello' : 'mail.thank_you.hello_name', $words, $locale),
            $this->say(Frequency::Monthly === $donation->frequency ? 'mail.thank_you.monthly' : 'mail.thank_you.one_time', $words, $locale),
        ];

        if ($donation->tribute instanceof Tribute) {
            $paragraphs[] = $this->say('mail.thank_you.'.$donation->tribute->kind->value, ['%tribute%' => $donation->tribute->name], $locale);
        }

        if ($goal instanceof GoalStanding) {
            $paragraphs[] = $this->say($goal->isReached() ? 'mail.thank_you.goal_reached' : 'mail.thank_you.goal', [
                '%raised%' => $this->amount($goal->raised, $locale),
                '%target%' => $this->amount($goal->target, $locale),
                '%percent%' => \sprintf('%d', $goal->percent),
            ], $locale);
        }

        return $this->mail(new Address($to, $donor->name ?? ''), $this->say('mail.thank_you.subject', $words, $locale), $paragraphs);
    }

    /**
     * The notice never states the amount, nor the message, which is the organization's; it names the donor unless they
     * stay anonymous.
     */
    public function tributeNotice(Donation $donation, Tribute $tribute, string $to, ?Donor $donor, ?Fund $fund): Email
    {
        $locale = $donor->locale ?? $this->defaultLocale;
        $name = $donation->anonymous ? null : $donor?->name;
        // The notice goes to a third party: a donor named by a web address is not named.
        $name = null === $name || Tribute::holdsWebAddress($name) ? null : $name;

        $words = ['%fund%' => $fund->title ?? $donation->fund, '%tribute%' => $tribute->name, '%donor%' => $name ?? ''];
        $kind = $tribute->kind->value;

        return $this->mail(new Address($to), $this->say('mail.tribute.subject_'.$kind, $words, $locale), [
            $this->say('mail.tribute.hello', [], $locale),
            $this->say('mail.tribute.'.$kind.(null === $name ? '_anonymous' : ''), $words, $locale),
            $this->say('mail.tribute.why', [], $locale),
        ]);
    }

    /**
     * @param non-empty-list<string> $paragraphs
     */
    private function mail(Address $to, string $subject, array $paragraphs): Email
    {
        $email = new Email()->to($to)->subject($subject)->text(implode("\n\n", $paragraphs)."\n");
        // Keeps the answering machines quiet.
        $email->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated');

        return $this->from instanceof Address ? $email->from($this->from) : $email;
    }

    /**
     * @param array<string, string> $words
     */
    private function say(string $message, array $words, string $locale): string
    {
        return $this->translator->trans($message, $words, self::DOMAIN, $locale);
    }

    private function amount(Money $amount, string $locale): string
    {
        $written = new NumberFormatter($locale, NumberFormatter::CURRENCY)->formatCurrency((float) $amount->toDecimal(), $amount->currency->code);

        return false === $written ? \sprintf('%s %s', $amount->toDecimal(), $amount->currency->code) : $written;
    }
}
