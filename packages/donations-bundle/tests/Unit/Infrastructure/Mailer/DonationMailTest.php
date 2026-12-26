<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure\Mailer;

use Phil\DonationsBundle\Application\Donor;
use Phil\DonationsBundle\Domain\Donation\Tribute;
use Phil\DonationsBundle\Domain\Donation\TributeKind;
use Phil\DonationsBundle\Domain\Fund\Fund;
use Phil\DonationsBundle\Domain\Fund\FundingGoal;
use Phil\DonationsBundle\Domain\Fund\GoalBasis;
use Phil\DonationsBundle\Domain\Fund\GoalStanding;
use Phil\DonationsBundle\Infrastructure\Mailer\DonationMail;
use Phil\DonationsBundle\Tests\Unit\Fixture\Gifts;
use Phil\DonationsBundle\Tests\Unit\Infrastructure\Catalogues;
use Phil\DonationsBundle\Tests\Unit\Infrastructure\CommerceFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

#[CoversClass(DonationMail::class)]
final class DonationMailTest extends TestCase
{
    public function testTheThankYou(): void
    {
        $email = $this->mail()->thankYou(Gifts::gift(), new Donor('ada@example.org', 'Ada'), 'ada@example.org', $this->fund(), null);

        self::assertSame("Hello Ada,\n\nWe received your donation of CA\$25.00 to General fund. Thank you!\n", str_replace("\u{a0}", ' ', $this->text($email)));
        self::assertSame('Thank you for your donation to General fund', $email->getSubject());
        self::assertEquals([new Address('ada@example.org', 'Ada')], $email->getTo());
        self::assertEquals([new Address('dons@example.org')], $email->getFrom());
        self::assertSame('auto-generated', $email->getHeaders()->get('Auto-Submitted')?->getBodyAsString());
    }

    public function testInTheDonorsLanguageWithATributeAndTheGoal(): void
    {
        $gift = Gifts::gift(tribute: new Tribute(TributeKind::Memory, 'Jeanne'), monthly: true);
        $gift->refund(Gifts::money(500));

        $text = $this->text($this->mail()->thankYou($gift, new Donor('ada@example.org', locale: 'fr-CA'), 'ada@example.org', $this->fund(), $this->standing(3_000)));

        self::assertSame("Bonjour,\n\nNous avons reçu votre don mensuel de 20,00 $ (General fund). Merci de donner chaque mois!\n\nVous l’avez fait à la mémoire de Jeanne.\n\nJusqu’ici, 30,00 $ ont été recueillis sur notre objectif de 100,00 $ (30 %).\n", str_replace(["\u{a0}", "\u{202f}"], ' ', $text));
    }

    public function testTheGoalReachedAndTheDefaultLanguage(): void
    {
        $mail = new DonationMail(Catalogues::translator(), defaultLocale: 'fr');
        $email = $mail->thankYou(Gifts::gift(tribute: new Tribute(TributeKind::Honour, 'Jeanne')), new Donor('ada@example.org'), 'ada@example.org', null, $this->standing(12_000));

        self::assertStringContainsString('en hommage à Jeanne', $this->text($email));
        self::assertStringContainsString('est atteint', $this->text($email));
        self::assertSame("Merci de votre don\u{a0}: general", $email->getSubject(), 'A fund no longer configured keeps its identifier.');
        self::assertSame([], $email->getFrom(), 'The headers of the Mailer say from whom.');
        self::assertStringStartsWith('Hello', $this->text(new DonationMail(Catalogues::translator('fr'))->thankYou(Gifts::gift(), new Donor(), 'ada@example.org', null, null)));
    }

    public function testAnAmountInYen(): void
    {
        self::assertStringContainsString('¥2,500 to', $this->text($this->mail()->thankYou(Gifts::gift(currency: 'JPY'), new Donor(), 'ada@example.org', null, null)));
    }

    #[DataProvider('notices')]
    public function testTheNotice(TributeKind $kind, bool $anonymous, ?string $name, string $subject, string $said): void
    {
        $tribute = new Tribute($kind, 'Jeanne %donor%', 'famille@example.org');
        $email = $this->mail()->tributeNotice(Gifts::gift(tribute: $tribute, anonymous: $anonymous, message: 'Un secret'), $tribute, 'famille@example.org', null === $name ? null : new Donor('ada@example.org', $name), $this->fund());

        self::assertSame($subject, $email->getSubject());
        self::assertStringContainsString("Hello,\n\n".$said."\n\n", $this->text($email));
        self::assertStringEndsWith("gave asked us to tell you.\n", $this->text($email));
        self::assertEquals([new Address('famille@example.org')], $email->getTo());
        self::assertDoesNotMatchRegularExpression('/25|secret|ada@/', $this->text($email), 'Neither the amount, the message nor the address of the donor.');
    }

    /**
     * @return iterable<string, array{TributeKind, bool, ?string, string, string}>
     */
    public static function notices(): iterable
    {
        $honour = 'A donation in honour of Jeanne %donor%';
        $memory = 'A donation in memory of Jeanne %donor%';

        yield 'in honour' => [TributeKind::Honour, false, 'Ada 100 %fund%', $honour, 'Ada 100 %fund% made a donation to General fund in honour of Jeanne %donor%.'];
        yield 'in memory' => [TributeKind::Memory, false, 'Ada', $memory, 'Ada made a donation to General fund in memory of Jeanne %donor%.'];
        yield 'in honour, anonymous' => [TributeKind::Honour, true, 'Ada', $honour, 'Someone who prefers to stay anonymous made a donation to General fund in honour of Jeanne %donor%.'];
        yield 'in memory, of a donor unknown' => [TributeKind::Memory, false, null, $memory, 'Someone who prefers to stay anonymous made a donation to General fund in memory of Jeanne %donor%.'];
        yield 'of a donor named by a web address' => [TributeKind::Honour, false, 'gagnez.example', $honour, 'Someone who prefers to stay anonymous made a donation to General fund in honour of Jeanne %donor%.'];
    }

    public function testTheNoticeInTheDonorsLanguage(): void
    {
        $tribute = new Tribute(TributeKind::Memory, 'Jeanne', 'famille@example.org');

        self::assertSame('Un don à la mémoire de Jeanne', $this->mail()->tributeNotice(Gifts::gift(tribute: $tribute), $tribute, 'famille@example.org', new Donor(locale: 'fr'), null)->getSubject());
        self::assertStringContainsString('general', $this->text($this->mail()->tributeNotice(Gifts::gift(tribute: $tribute), $tribute, 'famille@example.org', null, null)));
    }

    private function mail(): DonationMail
    {
        return new DonationMail(Catalogues::translator(), new Address('dons@example.org'));
    }

    private function fund(): ?Fund
    {
        return new CommerceFixture()->funds->find('general');
    }

    private function standing(int $raised): GoalStanding
    {
        return new FundingGoal('general', GoalBasis::Balance, Gifts::money(0), ['all' => Gifts::money(10_000)])->standing(Gifts::money($raised));
    }

    private function text(Email $email): string
    {
        $text = $email->getTextBody();
        self::assertIsString($text);

        return $text;
    }
}
