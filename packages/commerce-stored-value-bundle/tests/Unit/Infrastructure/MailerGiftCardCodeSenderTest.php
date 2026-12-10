<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Tests\Unit\Infrastructure;

use ArrayObject;
use DateTimeImmutable;
use Override;
use Phil\CommerceStoredValueBundle\Application\GiftCardRecipient;
use Phil\CommerceStoredValueBundle\Application\IssuedGiftCard;
use Phil\CommerceStoredValueBundle\Domain\Instrument\GiftCardOrigin;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Domain\ValueObject\GiftCardCode;
use Phil\CommerceStoredValueBundle\Infrastructure\Mailer\GiftCardCodeSeal;
use Phil\CommerceStoredValueBundle\Infrastructure\Mailer\GiftCardCodeUnsealer;
use Phil\CommerceStoredValueBundle\Infrastructure\Mailer\MailerGiftCardCodeSender;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use UnexpectedValueException;

#[CoversClass(MailerGiftCardCodeSender::class)]
#[CoversClass(GiftCardCodeUnsealer::class)]
final class MailerGiftCardCodeSenderTest extends TestCase
{
    /** @var ArrayObject<int, RawMessage> */
    private ArrayObject $sent;

    private MailerGiftCardCodeSender $sender;

    private GiftCardCodeSeal $seal;

    protected function setUp(): void
    {
        $this->sent = new ArrayObject();
        $this->seal = new GiftCardCodeSeal('test-secret');
        $this->sender = new MailerGiftCardCodeSender($this->mailer(), $this->seal, 'shop@example.com', 'Le Gnome', 'Le Gnome archiviste');
    }

    /**
     * What Mailer queues in Messenger holds the code sealed for its recipient, in its parts and in a header.
     */
    public function testTheQueuedEmailHoldsTheCodeSealedOnly(): void
    {
        $this->sender->send($this->issued(), GiftCardRecipient::buyer('ada@example.com', 'Ada'), 'en');

        $queued = $this->sent[0] instanceof Email ? $this->sent[0] : self::fail();
        $sealed = $queued->getHeaders()->get(GiftCardCodeUnsealer::HEADER)?->getBodyAsString() ?? self::fail();
        self::assertStringStartsWith(GiftCardCodeSeal::PREFIX, $sealed);
        self::assertSame('7KQ2-M9XA-3TFD-W8HC', $this->seal->open($sealed, 'ada@example.com')->toString());

        foreach ([$queued->getTextBody(), $queued->getHtmlBody(), serialize($queued)] as $queuedForm) {
            self::assertIsString($queuedForm);
            self::assertStringNotContainsString('7KQ2', $queuedForm);
            self::assertStringNotContainsString('7KQ2M9XA3TFDW8HC', $queuedForm);
        }

        self::assertStringContainsString('Code: '.$sealed."\n", (string) $queued->getTextBody());
        self::assertStringContainsString('Code: '.$sealed.'</p>', (string) $queued->getHtmlBody());
    }

    /**
     * The transport sends the code in clear, without the header; the email still queued keeps it sealed, for a retry.
     */
    public function testTheTransportSendsTheCodeInClear(): void
    {
        $this->sender->send($this->issued(), GiftCardRecipient::buyer('ada@example.com', 'Ada'), 'en');

        $queued = $this->sent[0] instanceof Email ? $this->sent[0] : self::fail();
        $sent = $this->email();
        self::assertFalse($sent->getHeaders()->has(GiftCardCodeUnsealer::HEADER));
        self::assertTrue($queued->getHeaders()->has(GiftCardCodeUnsealer::HEADER));
        self::assertStringNotContainsString('7KQ2', (string) $queued->getTextBody());
    }

    /**
     * Queued, the email is left sealed: Mailer dispatches that event on a copy, before handing the email to Messenger.
     */
    public function testAQueuedEventLeavesTheCodeSealed(): void
    {
        $this->sender->send($this->issued(), GiftCardRecipient::buyer('ada@example.com'), 'en');
        $queued = $this->sent[0] instanceof Email ? clone $this->sent[0] : self::fail();
        $text = $queued->getTextBody();

        new GiftCardCodeUnsealer($this->seal)(new MessageEvent($queued, Envelope::create($queued), 'smtp', true));

        self::assertTrue($queued->getHeaders()->has(GiftCardCodeUnsealer::HEADER));
        self::assertSame($text, $queued->getTextBody());
    }

    /**
     * Another email, or a message that is not one, goes through untouched.
     */
    public function testAnotherEmailGoesThroughUntouched(): void
    {
        $email = new Email()->from('shop@example.com')->to('ada@example.com')->subject('Hello')->text('Code: pcsv.v1.xchacha20poly1305.AAAA')->html('<p>Hi</p>');
        $raw = new RawMessage('Subject: Hello');
        $unsealer = new GiftCardCodeUnsealer($this->seal);

        $unsealer(new MessageEvent($email, Envelope::create($email), 'smtp'));
        $unsealer(new MessageEvent($raw, new Envelope(new Address('shop@example.com'), [new Address('ada@example.com')]), 'smtp'));

        self::assertSame('Code: pcsv.v1.xchacha20poly1305.AAAA', $email->getTextBody());
        self::assertSame('<p>Hi</p>', $email->getHtmlBody());
        self::assertSame('Subject: Hello', $raw->toString());
    }

    /**
     * A sealed code moved to an email for someone else, or one with no recipient, does not open: the send fails.
     *
     * @return iterable<string, array{list<string>}>
     */
    public static function otherRecipients(): iterable
    {
        yield 'someone else' => [['mallory@example.com']];
        yield 'nobody' => [[]];
    }

    /**
     * @param list<string> $recipients
     */
    #[DataProvider('otherRecipients')]
    public function testACodeSealedForSomeoneElseDoesNotOpen(array $recipients): void
    {
        $this->sender->send($this->issued(), GiftCardRecipient::buyer('ada@example.com'), 'en');
        $moved = $this->sent[0] instanceof Email ? clone $this->sent[0] : self::fail();
        $moved->to(...$recipients);

        $this->expectException(UnexpectedValueException::class);

        new GiftCardCodeUnsealer($this->seal)(new MessageEvent($moved, new Envelope(new Address('shop@example.com'), [new Address('mallory@example.com')]), 'smtp'));
    }

    public function testTheBuyerReceivesTheCodeInEnglish(): void
    {
        $this->sender->send($this->issued(), GiftCardRecipient::buyer('ada@example.com', 'Ada'), 'en_CA');

        $email = $this->email();
        self::assertSame('Your gift card from Le Gnome', $email->getSubject());
        self::assertSame([['shop@example.com', 'Le Gnome archiviste']], $this->addresses($email->getFrom()));
        self::assertSame([['ada@example.com', 'Ada']], $this->addresses($email->getTo()));
        self::assertSame("Hello Ada,\n\nHere is the code of the gift card you bought from Le Gnome.\n\nValue: CAD 50.00\nCode: 7KQ2-M9XA-3TFD-W8HC\n\nWhoever has this code can spend the card: keep it as you would cash.\n", $email->getTextBody());
        self::assertSame('<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"></head><body><p>Hello Ada,</p><p>Here is the code of the gift card you bought from Le Gnome.</p><p>Value: CAD 50.00<br>Code: 7KQ2-M9XA-3TFD-W8HC</p><p>Whoever has this code can spend the card: keep it as you would cash.</p></body></html>', $email->getHtmlBody());
    }

    /**
     * The person the card is for reads who sends it and their message, escaped in the HTML part, and its expiry.
     */
    public function testTheGifteeReadsWhoSendsItAndTheirMessageInFrench(): void
    {
        $this->sender->send($this->issued(expiresAt: '2027-03-31'), GiftCardRecipient::giftee('grace@example.com', 'Grace', 'Ada <3', "Bonne fête!\nÀ bientôt & merci, \"l'ami\""), 'fr');

        $email = $this->email();
        self::assertSame('Ada <3 vous offre une carte-cadeau de Le Gnome', $email->getSubject());
        self::assertSame([['grace@example.com', 'Grace']], $this->addresses($email->getTo()));
        self::assertSame("Bonjour Grace,\n\nAda <3 vous offre une carte-cadeau de Le Gnome.\n\nMessage de Ada <3 :\nBonne fête!\nÀ bientôt & merci, \"l'ami\"\n\nValeur : 50,00 CAD\nCode : 7KQ2-M9XA-3TFD-W8HC\nExpire le : 2027-03-31\n\nQuiconque a ce code peut dépenser la carte : gardez-le comme de l’argent comptant.\n", $email->getTextBody());
        self::assertSame('<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"></head><body><p>Bonjour Grace,</p><p>Ada &lt;3 vous offre une carte-cadeau de Le Gnome.</p><p>Message de Ada &lt;3 :<br>Bonne fête!<br>'."\n".'À bientôt &amp; merci, &quot;l&apos;ami&quot;</p><p>Valeur : 50,00 CAD<br>Code : 7KQ2-M9XA-3TFD-W8HC<br>Expire le : 2027-03-31</p><p>Quiconque a ce code peut dépenser la carte : gardez-le comme de l’argent comptant.</p></body></html>', $email->getHtmlBody());
    }

    /**
     * Without a name nor a sender, the email greets and introduces the card plainly; any language but French is English.
     */
    public function testAnAnonymousGiftIsIntroducedPlainly(): void
    {
        $sender = new MailerGiftCardCodeSender($this->mailer(), $this->seal, 'shop@example.com', 'Le Gnome');
        $sender->send($this->issued(), GiftCardRecipient::giftee('grace@example.com', null, null, 'Enjoy'), 'de');
        $sender->send($this->issued(), GiftCardRecipient::giftee('grace@example.com'), 'FR-ca');

        [$english, $french] = array_map($this->delivered(...), $this->sent->getArrayCopy());
        self::assertSame('A gift card from Le Gnome for you', $english->getSubject());
        self::assertSame([['shop@example.com', '']], $this->addresses($english->getFrom()));
        self::assertSame([['grace@example.com', '']], $this->addresses($english->getTo()));
        self::assertStringStartsWith("Hello,\n\nHere is a gift card from Le Gnome for you.\n\nMessage:\nEnjoy\n\nValue: CAD 50.00\n", (string) $english->getTextBody());
        self::assertSame('Une carte-cadeau de Le Gnome pour vous', $french->getSubject());
        self::assertStringStartsWith("Bonjour,\n\nVoici une carte-cadeau de Le Gnome pour vous.\n\nValeur : 50,00 CAD\n", (string) $french->getTextBody());
    }

    public function testTheBuyerReadsInFrenchToo(): void
    {
        $this->sender->send($this->issued(), GiftCardRecipient::buyer('ada@example.com'), 'fr_CA');

        self::assertSame('Votre carte-cadeau de Le Gnome', $this->email()->getSubject());
        self::assertStringStartsWith("Bonjour,\n\nVoici le code de la carte-cadeau que vous avez achetée chez Le Gnome.\n", (string) $this->email()->getTextBody());
    }

    private function mailer(): MailerInterface
    {
        return new readonly class($this->sent) implements MailerInterface {
            /** @param ArrayObject<int, RawMessage> $sent */
            public function __construct(private ArrayObject $sent)
            {
            }

            #[Override]
            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->sent->append($message);
            }
        };
    }

    /**
     * The one email sent, as the transport sends it.
     */
    private function email(): Email
    {
        self::assertCount(1, $this->sent);

        return $this->delivered($this->sent[0] ?? self::fail());
    }

    /**
     * What the transport sends: a copy of the queued email, opened by the listener of its `MessageEvent`.
     */
    private function delivered(RawMessage $queued): Email
    {
        $email = $queued instanceof Email ? clone $queued : self::fail();
        new GiftCardCodeUnsealer($this->seal)(new MessageEvent($email, Envelope::create($email), 'smtp'));

        return $email;
    }

    /**
     * @param array<Address> $addresses
     *
     * @return list<array{string, string}>
     */
    private function addresses(array $addresses): array
    {
        return array_values(array_map(static fn (Address $address): array => [$address->getAddress(), $address->getName()], $addresses));
    }

    private function issued(?string $expiresAt = null): IssuedGiftCard
    {
        $code = GiftCardCode::fromString('7KQ2-M9XA-3TFD-W8HC');
        $at = new DateTimeImmutable('2026-12-09 10:00 UTC');
        [$card] = Instrument::giftCard($code, Money::of(5_000, Currency::of('CAD')), $at, null === $expiresAt ? null : new DateTimeImmutable($expiresAt.' UTC'), null, null === $expiresAt ? GiftCardOrigin::Paid : GiftCardOrigin::Given);

        return new IssuedGiftCard($card, $code);
    }
}
