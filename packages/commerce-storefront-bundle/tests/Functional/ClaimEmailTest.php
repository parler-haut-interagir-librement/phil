<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional;

use Phil\CommerceStorefrontBundle\Application\Contract\ClaimLinkSender;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Infrastructure\Mailer\MailerClaimLinkSender;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;

#[CoversClass(MailerClaimLinkSender::class)]
final class ClaimEmailTest extends StorefrontTestCase
{
    private const string URL = 'https://shop.example/claim?token=abc&order=1';

    #[DataProvider('locales')]
    public function testTheEmailIsWrittenInTheLocaleOfTheBuyer(?string $locale, string $subject, string $text): void
    {
        $sender = self::getContainer()->get(ClaimLinkSender::class);
        self::assertInstanceOf(MailerClaimLinkSender::class, $sender);

        $sender->send(EmailAddress::of('buyer@example.com'), self::URL, 'A-42', $locale);

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame($subject, $email->getSubject());
        self::assertSame($text, trim((string) $email->getTextBody()));
    }

    /**
     * @return iterable<string, array{?string, string, string}>
     */
    public static function locales(): iterable
    {
        $english = [
            'Attach order A-42 to your account',
            "You asked to attach order A-42 to a customer account. Open this link while signed in, before it expires:\n\n".self::URL."\n\nIf you did not ask for it, ignore this message: nothing changes.",
        ];

        yield 'English' => ['en', ...$english];
        yield 'the default locale' => [null, ...$english];
        yield 'French' => [
            'fr',
            'Rattacher la commande A-42 à votre compte',
            "Vous avez demandé de rattacher la commande A-42 à un compte client. Ouvrez ce lien en étant connecté, avant qu’il expire :\n\n".self::URL."\n\nSi vous ne l’avez pas demandé, ignorez ce message : rien ne change.",
        ];
    }
}
