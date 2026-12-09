<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Functional;

use DateTimeImmutable;
use Override;
use Phil\PrivacyBundle\Application\Contract\GuestLinkSender;
use Phil\PrivacyBundle\Application\Contract\RectificationInbox;
use Phil\PrivacyBundle\Domain\GuestRequest\GuestRectification;
use Phil\PrivacyBundle\Domain\GuestRequest\GuestRequest;
use Phil\PrivacyBundle\Domain\GuestRequest\GuestRequestKind;
use Phil\PrivacyBundle\Infrastructure\DependencyInjection\GlobalSenderPass;
use Phil\PrivacyBundle\Infrastructure\DependencyInjection\GuestRequestServices;
use Phil\PrivacyBundle\Infrastructure\Mailer\MailerGuestLinkSender;
use Phil\PrivacyBundle\Infrastructure\Mailer\MailerRectificationInbox;
use Phil\PrivacyBundle\Tests\Functional\App\RecordingGuestLinks;
use Phil\PrivacyBundle\Tests\Functional\App\RightsKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * One sender for the whole site: without `guest_requests.from`, the link of a request without an account takes the
 * Mailer's global `From` header, `framework.mailer.headers.From`, whether the application names one DSN or several
 * transports.
 */
#[CoversClass(GlobalSenderPass::class)]
#[CoversClass(MailerGuestLinkSender::class)]
#[CoversClass(MailerRectificationInbox::class)]
#[CoversClass(GuestRequestServices::class)]
final class GlobalSenderTest extends KernelTestCase
{
    use MailerAssertionsTrait;

    private const string GLOBAL_FROM = 'Site <site@example.org>';

    /** @var array<string, mixed> */
    private static array $configuration = [];

    /** @var array<string, mixed> */
    private static array $mailer = [];

    #[Override]
    protected function setUp(): void
    {
        FunctionalTestCase::skipWithoutEventDispatcher();
    }

    #[Override]
    protected static function getKernelClass(): string
    {
        return RightsKernel::class;
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new RightsKernel([...RightsKernel::CONFIGURATION, ...self::$configuration], self::$mailer);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>, string}>
     */
    public static function mailers(): iterable
    {
        yield 'a sender of the bundle' => [['from' => 'privacy@example.org'], ['dsn' => 'null://null'], 'privacy@example.org'];
        yield 'the global From, one DSN' => [[], ['dsn' => 'null://null', 'headers' => ['From' => self::GLOBAL_FROM]], 'site@example.org'];
        yield 'the global From, named transports' => [[], ['transports' => ['main' => 'null://null', 'backup' => 'null://null'], 'headers' => ['From' => self::GLOBAL_FROM]], 'site@example.org'];
    }

    /**
     * @param array<string, mixed> $guests
     * @param array<string, mixed> $mailer
     */
    #[DataProvider('mailers')]
    public function testTheLinkIsSentFromTheSender(array $guests, array $mailer, string $from): void
    {
        self::$configuration = ['guest_requests' => ['enabled' => true, ...$guests]];
        self::$mailer = $mailer;
        self::bootKernel();

        $sender = self::getContainer()->get(GuestLinkSender::class);
        self::assertInstanceOf(MailerGuestLinkSender::class, $sender);
        $now = new DateTimeImmutable('2026-11-10T12:00:00Z');
        $sender->send(new GuestRequest(str_repeat('a', 32), GuestRequestKind::Access, 'eloise@example.org', hash('sha256', 'x'), $now, $now->modify('+1 hour')), 'the-token');

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame([$from], array_map(static fn (Address $address): string => $address->getAddress(), $email->getFrom()));
        self::assertSame('eloise@example.org', $email->getTo()[0]->getAddress());
    }

    public function testWithoutAnySenderTheKernelDoesNotBoot(): void
    {
        self::$configuration = ['guest_requests' => ['enabled' => true]];
        self::$mailer = ['dsn' => 'null://null'];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_privacy.guest_requests.from is not set and the Mailer adds no "From" header');

        self::bootKernel();
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>, string}>
     */
    public static function mailboxes(): iterable
    {
        yield 'a sender of the bundle' => [['from' => 'privacy@example.org'], ['dsn' => 'null://null'], 'privacy@example.org'];
        yield 'the global From' => [[], ['dsn' => 'null://null', 'headers' => ['From' => self::GLOBAL_FROM]], 'site@example.org'];
    }

    /**
     * @param array<string, mixed> $guests
     * @param array<string, mixed> $mailer
     */
    #[DataProvider('mailboxes')]
    public function testARectificationGoesToTheMailboxAndItsAnswerToThePerson(array $guests, array $mailer, string $from): void
    {
        self::$configuration = ['guest_requests' => ['enabled' => true, 'sender' => RecordingGuestLinks::class, 'rectification' => ['to' => 'Privacy <answers@example.org>'], ...$guests]];
        self::$mailer = $mailer;
        self::bootKernel();

        $inbox = self::getContainer()->get(RectificationInbox::class);
        self::assertInstanceOf(MailerRectificationInbox::class, $inbox);
        $now = new DateTimeImmutable('2026-12-09T12:00:00Z');
        $inbox->receive(new GuestRectification(str_repeat('a', 32), 'eloise@example.org', 'My name is Éloïse.', $now, $now));

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame([$from], array_map(static fn (Address $address): string => $address->getAddress(), $email->getFrom()));
        self::assertSame('answers@example.org', $email->getTo()[0]->getAddress());
        self::assertSame('eloise@example.org', $email->getReplyTo()[0]->getAddress());
        self::assertSame('Rectification asked without an account ('.str_repeat('a', 32).')', $email->getSubject());
        self::assertStringContainsString('My name is Éloïse.', (string) $email->getTextBody());
        self::assertStringContainsString('by 2027-01-08 at the latest', (string) $email->getTextBody());
    }

    public function testARectificationMailboxWithoutAnySenderDoesNotBoot(): void
    {
        self::$configuration = ['guest_requests' => ['enabled' => true, 'sender' => RecordingGuestLinks::class, 'rectification' => ['to' => 'answers@example.org']]];
        self::$mailer = ['dsn' => 'null://null'];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_privacy.guest_requests.from is not set and the Mailer adds no "From" header');

        self::bootKernel();
    }

    public function testAMailboxThatIsNoAddressDoesNotBoot(): void
    {
        self::$configuration = ['guest_requests' => ['enabled' => true, 'from' => 'privacy@example.org', 'rectification' => ['to' => 'not an address']]];
        self::$mailer = ['dsn' => 'null://null'];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_privacy.guest_requests.rectification.to: "not an address" is not an email address.');

        self::bootKernel();
    }

    public function testAnInboxOfTheApplicationTakesTheRectificationsWithoutAMailbox(): void
    {
        self::$configuration = ['guest_requests' => ['enabled' => true, 'sender' => RecordingGuestLinks::class, 'rectification' => ['to' => 'answers@example.org', 'inbox' => RecordingGuestLinks::class]]];
        self::$mailer = ['dsn' => 'null://null'];
        self::bootKernel();

        self::assertInstanceOf(RecordingGuestLinks::class, self::getContainer()->get(RectificationInbox::class));
        self::assertFalse(self::getContainer()->has(MailerRectificationInbox::class));
    }
}
