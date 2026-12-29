<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit\Application;

use ArrayObject;
use DateTimeImmutable;
use LogicException;
use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceStorefrontBundle\Application\ClaimLink;
use Phil\CommerceStorefrontBundle\Application\Contract\ClaimLinks;
use Phil\CommerceStorefrontBundle\Application\Contract\ClaimLinkSender;
use Phil\CommerceStorefrontBundle\Application\Contract\UnitOfWork;
use Phil\CommerceStorefrontBundle\Application\GuestClaims;
use Phil\CommerceStorefrontBundle\Application\Handler\SendClaimLinkHandler;
use Phil\CommerceStorefrontBundle\Application\ImmediateClaimLinkRequests;
use Phil\CommerceStorefrontBundle\Application\Message\SendClaimLink;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;
use Phil\CommerceStorefrontBundle\Domain\Repository\CheckoutRepository;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Infrastructure\Messenger\MessengerClaimLinkRequests;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;

/**
 * Where a request for a claim link goes: to the handler during the request, or to a bus as a message that holds the
 * order's number and the locale only, which the handler turns into the link once a worker receives it.
 */
#[CoversClass(SendClaimLink::class)]
#[CoversClass(SendClaimLinkHandler::class)]
#[CoversClass(ImmediateClaimLinkRequests::class)]
#[CoversClass(MessengerClaimLinkRequests::class)]
final class ClaimLinkRequestsTest extends TestCase
{
    /** @var ArrayObject<int, string> the orders the claims looked up */
    private ArrayObject $lookedUp;

    #[Override]
    protected function setUp(): void
    {
        $this->lookedUp = new ArrayObject();
    }

    public function testTheBusReceivesAMessageOfIdentifiersOnly(): void
    {
        $bus = new class implements MessageBusInterface {
            /** @var list<object> */
            public array $dispatched = [];

            #[Override]
            public function dispatch(object $message, array $stamps = []): Envelope
            {
                $this->dispatched[] = $message;

                return Envelope::wrap($message, $stamps);
            }
        };

        new MessengerClaimLinkRequests($bus)->request('W-0042', 'fr');

        self::assertCount(1, $bus->dispatched);
        $message = $bus->dispatched[0];
        self::assertInstanceOf(SendClaimLink::class, $message);
        self::assertSame('W-0042', $message->orderNumber);
        self::assertSame('fr', $message->locale);
        self::assertSame(['orderNumber' => 'W-0042', 'locale' => 'fr'], get_object_vars($message));

        $body = new PhpSerializer()->encode(Envelope::wrap($message))['body'];
        self::assertStringNotContainsString('@', $body, 'No address waits in the queue.');
        self::assertStringNotContainsString('token', $body, 'No link waits in the queue.');
    }

    public function testAMessageHasNoLocaleUnlessOneIsGiven(): void
    {
        self::assertNull(new SendClaimLink('W-1')->locale);
    }

    public function testTheHandlerAsksTheClaimsForTheOrderTheMessageNames(): void
    {
        new SendClaimLinkHandler($this->claims())(new SendClaimLink('W-7', 'en'));

        self::assertSame(['W-7'], $this->lookedUp->getArrayCopy());
    }

    public function testAnImmediateRequestRunsTheHandlerAtOnce(): void
    {
        new ImmediateClaimLinkRequests(new SendClaimLinkHandler($this->claims()))->request('W-8', null);

        self::assertSame(['W-8'], $this->lookedUp->getArrayCopy());
    }

    /**
     * Claims whose store holds no order: each lookup is recorded, and nothing is ever sent.
     */
    private function claims(): GuestClaims
    {
        $orders = new readonly class($this->lookedUp) implements OrderRepository {
            /**
             * @param ArrayObject<int, string> $lookedUp
             */
            public function __construct(private ArrayObject $lookedUp)
            {
            }

            #[Override]
            public function find(string $number): ?Order
            {
                $this->lookedUp->append($number);

                return null;
            }

            #[Override]
            public function add(Order $order): void
            {
            }
        };
        $checkouts = new class implements CheckoutRepository {
            #[Override]
            public function find(string $orderNumber): ?Checkout
            {
                return null;
            }

            #[Override]
            public function add(Checkout $checkout): void
            {
            }

            #[Override]
            public function placedBefore(DateTimeImmutable $before, int $limit): array
            {
                return [];
            }
        };
        $links = new class implements ClaimLinks {
            #[Override]
            public function issue(string $orderNumber, DateTimeImmutable $expiresAt): ClaimLink
            {
                throw new LogicException('No link is issued for an order the store does not hold.');
            }

            #[Override]
            public function reissue(string $id): ?ClaimLink
            {
                return null;
            }

            #[Override]
            public function orderOf(string $token): ?string
            {
                return null;
            }

            #[Override]
            public function consume(string $token, string $customer): ?string
            {
                return null;
            }
        };
        $sender = new class implements ClaimLinkSender {
            #[Override]
            public function send(EmailAddress $to, string $url, string $orderNumber, ?string $locale): void
            {
                throw new LogicException('Nothing is sent for an order the store does not hold.');
            }
        };
        $work = new class implements UnitOfWork {
            #[Override]
            public function commit(): void
            {
            }

            #[Override]
            public function transactional(callable $work): mixed
            {
                return $work();
            }
        };

        return new GuestClaims($links, $sender, $checkouts, $orders, $work, new MockClock());
    }
}
