<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional;

use Override;
use Phil\AccessLinks\Dbal\DbalInvitationStore;
use Phil\CommerceStorefrontBundle\Application\GuestClaims;
use Phil\CommerceStorefrontBundle\Application\Handler\SendClaimLinkHandler;
use Phil\CommerceStorefrontBundle\Application\Message\SendClaimLink;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CheckoutController;
use Phil\CommerceStorefrontBundle\Infrastructure\Mailer\MailerClaimLinkSender;
use Phil\CommerceStorefrontBundle\Infrastructure\Messenger\MessengerClaimLinkRequests;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestDelivery;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\EventDispatcher\Debug\TraceableEventDispatcher;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\Mime\Email;

/**
 * The claim link sent from a worker: with the claims on a bus whose messages, and every email, are routed to a queue,
 * the request leaves one message there, which holds the order's number and the locale only — no address, no name, no
 * link —, and the worker that handles it reads the order and sends the email itself, without queueing it.
 */
#[CoversClass(CheckoutController::class)]
#[CoversClass(MessengerClaimLinkRequests::class)]
#[CoversClass(SendClaimLinkHandler::class)]
#[CoversClass(MailerClaimLinkSender::class)]
#[CoversClass(GuestClaims::class)]
final class ClaimQueueTest extends StorefrontTestCase
{
    #[Override]
    protected static function kernelOptions(): array
    {
        return ['environment' => TestKernel::ASYNC];
    }

    public function testTheQueueHoldsTheOrderNumberAndNothingPersonal(): void
    {
        $number = $this->placeOrder();
        $page = $this->client->request('GET', '/shop/checkout/complete');
        $this->client->submit($page->filter('form[action="/shop/checkout/claim"]')->form());
        self::assertResponseRedirects('/shop/checkout/complete?sent=1', 303);

        $queue = self::getContainer()->get('messenger.transport.queue');
        self::assertInstanceOf(InMemoryTransport::class, $queue);
        $sent = $queue->getSent();
        self::assertCount(1, $sent, 'One message, and no email, waits in the queue.');
        $message = $sent[0]->getMessage();
        self::assertInstanceOf(SendClaimLink::class, $message);
        self::assertSame($number, $message->orderNumber);
        self::assertSame('en', $message->locale);
        self::assertSame([], $this->invited(), 'The link is issued by the worker.');
        self::assertEmailCount(0);

        $body = new PhpSerializer()->encode(Envelope::wrap($message))['body'];
        self::assertStringContainsString($number, $body);

        foreach (['buyer@example.com', '@', 'Ada', 'Lovelace', '1 Main Street', 'Montreal', 'H2X 1Y4', 'token', 'http'] as $personal) {
            self::assertStringNotContainsString($personal, $body);
        }

        $handler = self::getContainer()->get(SendClaimLinkHandler::class);
        self::assertInstanceOf(SendClaimLinkHandler::class, $handler);
        $decoded = new PhpSerializer()->decode(['body' => $body])->getMessage();
        self::assertInstanceOf(SendClaimLink::class, $decoded);
        $handler($decoded);

        self::assertSame([$number], $this->invited());
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('buyer@example.com', $email->getTo()[0]->getAddress());
        self::assertStringContainsString($number, (string) $email->getSubject());
        self::assertCount(1, $queue->getSent(), 'The worker sends the email through the transport, not through the queue.');
    }

    public function testAnEmailTheTransportRefusedLeavesWithTheRetryOfTheMessage(): void
    {
        $number = $this->placeOrder();
        $failures = 0;
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(TraceableEventDispatcher::class, $dispatcher);
        $dispatcher->addListener(MessageEvent::class, static function () use (&$failures): void {
            if (1 === ++$failures) {
                throw new TransportException('The mail server is out of reach.');
            }
        });
        $handler = self::getContainer()->get(SendClaimLinkHandler::class);
        self::assertInstanceOf(SendClaimLinkHandler::class, $handler);
        $message = new SendClaimLink($number, 'en');

        try {
            $handler($message);
            self::fail('The refusal is thrown, for Messenger to try again.');
        } catch (TransportException) {
            self::assertEmailCount(0);
        }

        $this->entityManager()->clear();
        $handler($message);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(1, preg_match('#token=(\S+)#', (string) $email->getTextBody(), $match));
        self::assertSame($number, $this->service(GuestClaims::class)->orderOf($match[1]));

        $this->entityManager()->clear();
        $handler($message);
        self::assertEmailCount(1);
        self::assertSame([$number], $this->invited());
    }

    /**
     * @return list<string> the orders a claim link was issued for
     */
    private function invited(): array
    {
        /** @var list<string> */
        return $this->entityManager()->getConnection()->fetchFirstColumn('SELECT recipient FROM '.DbalInvitationStore::INVITATION_TABLE);
    }

    private function placeOrder(): string
    {
        TestDelivery::$enabled = false;
        $this->addToCart('MAP');
        $this->giveDetails();
        $page = $this->client->request('GET', '/shop/checkout/review');
        $this->client->request('POST', '/shop/checkout/place', $this->placement($page, 'offline'));
        self::assertResponseRedirects('/shop/checkout/complete', 303);
        $this->entityManager()->clear();
        $cart = $this->entityManager()->find(Cart::class, hash('sha256', (string) $this->client->getCookieJar()->get('phil_cart')?->getValue()));
        self::assertInstanceOf(Cart::class, $cart);

        return $cart->orderNumber;
    }
}
