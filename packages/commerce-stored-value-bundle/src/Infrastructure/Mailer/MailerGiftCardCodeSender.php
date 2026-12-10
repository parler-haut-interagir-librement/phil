<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Infrastructure\Mailer;

use DateTimeImmutable;
use Override;
use Phil\CommerceStoredValueBundle\Application\Contract\GiftCardCodeSender;
use Phil\CommerceStoredValueBundle\Application\GiftCardRecipient;
use Phil\CommerceStoredValueBundle\Application\IssuedGiftCard;
use Phil\Money\Money;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Sends the code of a gift card through Symfony Mailer, in English or in French: a plain-text part and an HTML part
 * that say the same, without image, link or tracking.
 *
 * The email leaves this class with the code sealed, in its parts and in a header: queued in a Messenger transport, or
 * kept in its failure transport, it gives no code away. {@see GiftCardCodeUnsealer} opens it in the transport that
 * sends it.
 */
final readonly class MailerGiftCardCodeSender implements GiftCardCodeSender
{
    private const array TEXTS = [
        'en' => [
            'subject_buyer' => 'Your gift card from %shop%',
            'subject_giftee' => '%from% sent you a gift card from %shop%',
            'subject_anonymous' => 'A gift card from %shop% for you',
            'hello' => 'Hello %name%,',
            'hello_anonymous' => 'Hello,',
            'intro_buyer' => 'Here is the code of the gift card you bought from %shop%.',
            'intro_giftee' => '%from% sent you a gift card from %shop%.',
            'intro_anonymous' => 'Here is a gift card from %shop% for you.',
            'message' => 'Message from %from%:',
            'message_anonymous' => 'Message:',
            'value' => 'Value: %value%',
            'code' => 'Code: %code%',
            'expires' => 'Expires on: %date%',
            'warning' => 'Whoever has this code can spend the card: keep it as you would cash.',
        ],
        'fr' => [
            'subject_buyer' => 'Votre carte-cadeau de %shop%',
            'subject_giftee' => '%from% vous offre une carte-cadeau de %shop%',
            'subject_anonymous' => 'Une carte-cadeau de %shop% pour vous',
            'hello' => 'Bonjour %name%,',
            'hello_anonymous' => 'Bonjour,',
            'intro_buyer' => 'Voici le code de la carte-cadeau que vous avez achetée chez %shop%.',
            'intro_giftee' => '%from% vous offre une carte-cadeau de %shop%.',
            'intro_anonymous' => 'Voici une carte-cadeau de %shop% pour vous.',
            'message' => 'Message de %from% :',
            'message_anonymous' => 'Message :',
            'value' => 'Valeur : %value%',
            'code' => 'Code : %code%',
            'expires' => 'Expire le : %date%',
            'warning' => 'Quiconque a ce code peut dépenser la carte : gardez-le comme de l’argent comptant.',
        ],
    ];

    public function __construct(
        private MailerInterface $mailer,
        private GiftCardCodeSeal $seal,
        private string $from,
        private string $shop,
        private ?string $fromName = null,
    ) {
    }

    #[Override]
    public function send(IssuedGiftCard $card, GiftCardRecipient $recipient, string $locale): void
    {
        $language = str_starts_with(strtolower($locale), 'fr') ? 'fr' : 'en';
        $who = match (true) {
            $recipient->isBuyer => 'buyer',
            null !== $recipient->from => 'giftee',
            default => 'anonymous',
        };
        $words = ['%shop%' => $this->shop, '%from%' => $recipient->from ?? '', '%name%' => $recipient->name ?? ''];
        $paragraphs = [
            [$this->text($language, null === $recipient->name ? 'hello_anonymous' : 'hello', $words)],
            [$this->text($language, 'intro_'.$who, $words)],
        ];

        if (null !== $recipient->message) {
            $paragraphs[] = [$this->text($language, null === $recipient->from ? 'message_anonymous' : 'message', $words), $recipient->message];
        }

        $sealed = $this->seal->seal($card->code, $recipient->email);
        $details = [
            $this->text($language, 'value', ['%value%' => $this->amount($card->card->balance, $language)]),
            $this->text($language, 'code', ['%code%' => $sealed]),
        ];

        if ($card->card->expiresAt instanceof DateTimeImmutable) {
            $details[] = $this->text($language, 'expires', ['%date%' => $card->card->expiresAt->format('Y-m-d')]);
        }

        $paragraphs[] = $details;
        $paragraphs[] = [$this->text($language, 'warning', $words)];

        $email = new Email()
            ->from(new Address($this->from, $this->fromName ?? ''))
            ->to(new Address($recipient->email, $recipient->name ?? ''))
            ->subject($this->text($language, 'subject_'.$who, $words))
            ->text(implode("\n\n", array_map(static fn (array $lines): string => implode("\n", $lines), $paragraphs))."\n")
            ->html($this->html($paragraphs, $language));
        $email->getHeaders()->addTextHeader(GiftCardCodeUnsealer::HEADER, $sealed);
        $this->mailer->send($email);
    }

    /**
     * @param array<string, string> $words
     */
    private function text(string $language, string $key, array $words): string
    {
        return strtr(self::TEXTS[$language][$key], $words);
    }

    /**
     * @param list<list<string>> $paragraphs
     */
    private function html(array $paragraphs, string $language): string
    {
        $body = implode('', array_map(
            static fn (array $lines): string => '<p>'.implode('<br>', array_map(static fn (string $line): string => nl2br(htmlspecialchars($line, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8'), false), $lines)).'</p>',
            $paragraphs,
        ));

        return '<!DOCTYPE html><html lang="'.$language.'"><head><meta charset="utf-8"></head><body>'.$body.'</body></html>';
    }

    /**
     * The value as each language writes it: `CAD 50.00`, `50,00 CAD`.
     */
    private function amount(Money $amount, string $language): string
    {
        return 'fr' === $language
            ? str_replace('.', ',', $amount->toDecimal()).' '.$amount->currency->code
            : $amount->currency->code.' '.$amount->toDecimal();
    }
}
