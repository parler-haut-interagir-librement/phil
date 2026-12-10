<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Tests\Functional;

use DateTimeImmutable;
use Override;
use Phil\CommerceStoredValueBundle\Application\GiftCardCodes;
use Phil\CommerceStoredValueBundle\Application\GiftCardRecipient;
use Phil\CommerceStoredValueBundle\Application\IssuedGiftCard;
use Phil\CommerceStoredValueBundle\Domain\Instrument\GiftCardOrigin;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Domain\ValueObject\GiftCardCode;
use Phil\CommerceStoredValueBundle\Infrastructure\Mailer\GiftCardCodeUnsealer;
use Phil\CommerceStoredValueBundle\PhilCommerceStoredValueBundle;
use Phil\CommerceStoredValueBundle\Tests\Functional\App\TestKernel;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Mailer\EventListener\MessageLoggerListener;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\Email;

/**
 * The code of a gift card through Mailer and Messenger as an application wires them: sealed in the queued message,
 * in clear in the email the transport sends.
 */
#[CoversClass(PhilCommerceStoredValueBundle::class)]
final class GiftCardCodeMailTest extends TestCase
{
    private const string CODE = '7KQ2-M9XA-3TFD-W8HC';

    #[Override]
    protected function setUp(): void
    {
        if (!ContainerBuilder::willBeAvailable('symfony/event-dispatcher', EventDispatcher::class, ['symfony/dependency-injection'])) {
            self::markTestSkipped('The event dispatcher is installed for development only: no kernel can boot.');
        }
    }

    public function testTheCodeIsSealedInTheQueueAndInClearInTheEmailSent(): void
    {
        $kernel = new TestKernel('test', true, withMail: true);
        $kernel->boot();

        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        $codes = $container->get(GiftCardCodes::class);
        self::assertInstanceOf(GiftCardCodes::class, $codes);
        self::assertSame(1, $codes->send($this->issued(), GiftCardRecipient::buyer('ada@example.com', 'Ada'), 'fr_CA'));

        $transport = $container->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        [$queued] = $transport->getSent();
        self::assertInstanceOf(SendEmailMessage::class, $queued->getMessage());
        $serialized = serialize($queued);
        self::assertStringNotContainsString('7KQ2', $serialized);
        self::assertStringContainsString(GiftCardCodeUnsealer::HEADER, $serialized);

        $bus = $container->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch($queued->with(new ReceivedStamp('async')));

        $logger = $container->get('mailer.message_logger_listener');
        self::assertInstanceOf(MessageLoggerListener::class, $logger);
        // The logger keeps the queued copy too, with its header; the email sent has none.
        $sent = array_values(array_filter($logger->getEvents()->getMessages(), static fn (object $message): bool => $message instanceof Email && !$message->getHeaders()->has(GiftCardCodeUnsealer::HEADER)));
        self::assertCount(1, $sent);
        [$email] = $sent;
        self::assertInstanceOf(Email::class, $email);
        self::assertStringContainsString('Code : '.self::CODE."\n", (string) $email->getTextBody());
        self::assertStringContainsString('Code : '.self::CODE.'</p>', (string) $email->getHtmlBody());

        $kernel->shutdown();
    }

    private function issued(): IssuedGiftCard
    {
        $code = GiftCardCode::fromString(self::CODE);
        [$card] = Instrument::giftCard($code, Money::of(5_000, Currency::of('CAD')), new DateTimeImmutable('2026-12-09 10:00 UTC'), null, null, GiftCardOrigin::Paid);

        return new IssuedGiftCard($card, $code);
    }
}
