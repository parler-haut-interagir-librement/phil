<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceReturnsBundle\Application\Contract\GuestContacts;
use Phil\CommerceReturnsBundle\Domain\Exception\ReturnRefused;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnRequest;
use Phil\CommerceReturnsBundle\Domain\Repository\ReturnRepository;
use Phil\CommerceReturnsBundle\Domain\Rma\ReturnReason;
use SensitiveParameter;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Returns asked without an account: the order number and the email address given at checkout open a signed link,
 * which the application sends to that address; the link then shows the order's returns and asks for one.
 *
 * Only an order bought as a guest opens: one bought with an account goes through the account. An order unknown, one
 * bought with an account, one with no address and an address that does not match get the same refusal, after the same
 * work, so that the refusal tells nothing of which it was. Each order number is held to the rate limiter, when one is
 * given, before anything is read: guessing addresses for one order stops there.
 */
final readonly class GuestReturns
{
    /**
     * @param int $linkMinutes how long a link opens the order's returns
     */
    public function __construct(
        private OrderRepository $orders,
        private ReturnRepository $returns,
        private Returns $service,
        private GuestContacts $contacts,
        private GuestReturnLinks $links,
        private int $linkMinutes = 1_440,
        private ?RateLimiterFactoryInterface $limiter = null,
    ) {
    }

    /**
     * The token of the link that opens the order's returns until it expires, for the application to send to the
     * address on file — never to show: whoever knows a number and an address does not hold the mailbox.
     *
     * @throws ReturnRefused the same for an unknown order, an order bought with an account and an address that does not match
     */
    public function open(string $orderNumber, #[SensitiveParameter] string $email, DateTimeImmutable $at): string
    {
        if ($this->limiter instanceof RateLimiterFactoryInterface && !$this->limiter->create('guest:'.$orderNumber)->consume()->isAccepted()) {
            throw ReturnRefused::tooManyRequests();
        }

        $order = $this->orders->find($orderNumber);
        $onFile = $order instanceof Order && null === $order->customer() ? $this->contacts->emailOf($orderNumber) : null;

        // Compared whatever happened above, digests of one length in constant time: the refusal takes the same work.
        $matches = hash_equals($this->digest($onFile ?? ''), $this->digest($email));

        if (null === $onFile || !$matches) {
            throw ReturnRefused::guestNotFound();
        }

        return $this->links->sign($orderNumber, $at->modify(\sprintf('+%d minutes', $this->linkMinutes)));
    }

    /**
     * The order the link opens.
     *
     * @throws ReturnRefused when the link is wrong or expired, or its order is no longer there
     */
    public function order(#[SensitiveParameter] string $token, DateTimeImmutable $at): Order
    {
        $number = $this->links->verify($token, $at);
        $order = null === $number ? null : $this->orders->find($number);

        return $order instanceof Order && null === $order->customer() ? $order : throw ReturnRefused::guestLinkInvalid();
    }

    /**
     * The returns already asked for the order the link opens, to take a return back up from the receipt.
     *
     * @return list<ReturnRequest>
     */
    public function returns(#[SensitiveParameter] string $token, DateTimeImmutable $at): array
    {
        return $this->returns->returnsOf($this->order($token, $at)->number);
    }

    /**
     * Asks for a return of some lines of the order the link opens, as `Returns::request()` does; the requester held to
     * its rate limiter is the order, `guest:` and its number.
     *
     * @param list<array{line: string, quantity: int, reason?: ReturnReason, shop_reason?: string}> $lines the order lines as `type:id`
     */
    public function request(#[SensitiveParameter] string $token, array $lines, DateTimeImmutable $at): ReturnRequest
    {
        $order = $this->order($token, $at);

        return $this->service->request($order, $lines, $at, 'guest:'.$order->number);
    }

    /**
     * An address as it is compared: trimmed, in lower case, hashed to one length.
     */
    private function digest(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)), true);
    }
}
