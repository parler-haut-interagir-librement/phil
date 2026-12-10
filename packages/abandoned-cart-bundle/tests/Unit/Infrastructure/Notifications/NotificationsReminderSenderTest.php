<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Infrastructure\Notifications;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\AbandonedCartBundle\Domain\CustomerLanguage;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\Exception\ReminderNotSent;
use Phil\AbandonedCartBundle\Domain\Reminder;
use Phil\AbandonedCartBundle\Domain\SenderIdentity;
use Phil\AbandonedCartBundle\Infrastructure\Notifications\NotificationsReminderSender;
use Phil\NotificationsBundle\Application\Contract\ChannelSender;
use Phil\NotificationsBundle\Application\Delivery\ChannelOutcome;
use Phil\NotificationsBundle\Application\Delivery\DeliveryMode;
use Phil\NotificationsBundle\Application\NotificationType;
use Phil\NotificationsBundle\Application\RenderedNotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Notifier\Recipient\EmailRecipientInterface;
use Symfony\Component\Notifier\Recipient\RecipientInterface;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Uid\Uuid;

#[CoversClass(NotificationsReminderSender::class)]
final class NotificationsReminderSenderTest extends TestCase
{
    private const string TOKEN_REOPEN = 'reopen-token_0123456789abcdefghi';

    private const string TOKEN_UNSUBSCRIBE = 'unsub-token_0123456789abcdefghijk';

    /** @var list<array{string, RenderedNotification, NotificationType, ?RecipientInterface}> */
    private array $sent = [];

    private ChannelOutcome $outcome = ChannelOutcome::Accepted;

    public function testTheReminderGoesByTheEmailChannelWithItsLinksAndItsSender(): void
    {
        $this->sender('en')->send($this->reminder());

        self::assertCount(1, $this->sent);
        [$channel, $rendered, $type, $contact] = $this->sent[0];

        self::assertSame('email', $channel);
        self::assertInstanceOf(EmailRecipientInterface::class, $contact);
        self::assertSame('Ann@example.org', $contact->getEmail());
        self::assertSame('Your cart is waiting for you at Dice Shop', $rendered->title);
        self::assertSame(<<<'TEXT'
            You left items in your cart (order C-1). To pick up where you left off, follow this link, which works until 2026-12-10 20:00 UTC:
            https://shop.example/cart/reopen/reopen-token_0123456789abcdefghi

            You receive this one reminder because you asked for it. To receive no more, unsubscribe here:
            https://shop.example/cart/unsubscribe/unsub-token_0123456789abcdefghijk

            Dice Shop
            1 Main Street, Montréal QC H2X 1Y4
            https://shop.example/contact
            TEXT, $rendered->body);
        self::assertNull($rendered->url);
        self::assertSame('https://shop.example/cart/unsubscribe/unsub-token_0123456789abcdefghijk', $rendered->unsubscribeUrl);
        self::assertSame('abandoned_cart.reminder', $rendered->notification->type);
        self::assertSame('abandoned-cart', $rendered->notification->recipient);
        self::assertNull($rendered->notification->subject);
        self::assertEquals(new DateTimeImmutable('2026-12-08T20:00:00Z'), $rendered->notification->createdAt);
        self::assertTrue(Uuid::isValid($rendered->notification->id));
        self::assertSame('abandoned_cart.reminder', $type->key);
        self::assertSame(['email'], $type->channels);
        self::assertFalse($type->digest);
        self::assertFalse($type->toast);
        self::assertSame('low', $type->importance);
        self::assertSame(DeliveryMode::FirstSuccess, $type->delivery);
        self::assertSame(0, $type->dedupeTtl);
    }

    public function testTheLocaleAndTheTransportCanBeChosen(): void
    {
        $this->sender('en', 'fr', 'email/marketing')->send($this->reminder());

        [$channel, $rendered] = $this->sent[0];

        self::assertSame('email/marketing', $channel);
        self::assertSame('Votre panier vous attend chez Dice Shop', $rendered->title);
        self::assertStringContainsString("valide jusqu'au 2026-12-10 20:00 UTC :\nhttps://shop.example/cart/reopen/", $rendered->body);
    }

    public function testTheLanguageKeptWithTheCartWinsOverTheConfiguredOne(): void
    {
        $this->sender('en', 'en')->send($this->reminder(CustomerLanguage::fromString('fr')));

        self::assertSame('Votre panier vous attend chez Dice Shop', $this->sent[0][1]->title);
    }

    public function testASiteServedOverHttpKeepsTheUnsubscribeLinkInTheBodyAlone(): void
    {
        $this->sender('en', scheme: 'http')->send($this->reminder());

        [, $rendered] = $this->sent[0];

        self::assertNull($rendered->unsubscribeUrl);
        self::assertStringContainsString('http://shop.example/cart/unsubscribe/unsub-token_0123456789abcdefghijk', $rendered->body);
    }

    public function testTwoRemindersAreTwoNotifications(): void
    {
        $sender = $this->sender('en');
        $sender->send($this->reminder());
        $sender->send($this->reminder());

        self::assertNotSame($this->sent[0][1]->notification->id, $this->sent[1][1]->notification->id);
    }

    #[TestWith([ChannelOutcome::Refused, 'Refused'])]
    #[TestWith([ChannelOutcome::Unreachable, 'Unreachable'])]
    public function testAReminderTheChannelDidNotAcceptIsNotSent(ChannelOutcome $outcome, string $name): void
    {
        $this->outcome = $outcome;

        $this->expectException(ReminderNotSent::class);
        $this->expectExceptionMessageIs(\sprintf('The email channel answered %s for the reminder of cart C-1.', $name));

        $this->sender('en')->send($this->reminder());
    }

    private function reminder(?CustomerLanguage $language = null): Reminder
    {
        return new Reminder(
            'C-1',
            EmailAddress::fromString('Ann@example.org'),
            self::TOKEN_REOPEN,
            new DateTimeImmutable('2026-12-10 15:00', new DateTimeZone('America/Toronto')),
            self::TOKEN_UNSUBSCRIBE,
            new DateTimeImmutable('2027-03-08T20:00:00Z'),
            new SenderIdentity('Dice Shop', '1 Main Street, Montréal QC H2X 1Y4', 'https://shop.example/contact'),
            $language,
        );
    }

    private function sender(string $defaultLocale, ?string $locale = null, string $channel = 'email', string $scheme = 'https'): NotificationsReminderSender
    {
        $translator = new Translator($defaultLocale);
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', \dirname(__DIR__, 4).'/translations/phil_abandoned_cart.'.$language.'.php', $language, NotificationsReminderSender::DOMAIN);
        }

        $routes = new RouteCollection();
        $routes->add('shop_cart_reopen', new Route('/cart/reopen/{token}'));
        $routes->add('shop_cart_unsubscribe', new Route('/cart/unsubscribe/{token}'));

        $email = new readonly class($this) implements ChannelSender {
            public function __construct(private NotificationsReminderSenderTest $test)
            {
            }

            #[Override]
            public function supports(string $channel): bool
            {
                return true;
            }

            #[Override]
            public function send(string $channel, RenderedNotification $notification, NotificationType $type, ?RecipientInterface $contact): ChannelOutcome
            {
                return $this->test->record($channel, $notification, $type, $contact);
            }
        };

        return new NotificationsReminderSender(
            $email,
            $translator,
            new UrlGenerator($routes, new RequestContext(host: 'shop.example', scheme: $scheme)),
            new MockClock('2026-12-08T20:00:00Z'),
            'shop_cart_reopen',
            'shop_cart_unsubscribe',
            $channel,
            $locale,
        );
    }

    /**
     * @internal for the channel of the test
     */
    public function record(string $channel, RenderedNotification $notification, NotificationType $type, ?RecipientInterface $contact): ChannelOutcome
    {
        $this->sent[] = [$channel, $notification, $type, $contact];

        return $this->outcome;
    }
}
