<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Infrastructure\Payment;

use InvalidArgumentException;
use Phil\Url\Exception\UrlException;
use Phil\Url\Url;

/**
 * Where a hosted Stripe Checkout page sends the buyer back, and the name of what it shows them. `{order}` in an address
 * or the name is the order's number, encoded for an address; `{CHECKOUT_SESSION_ID}` in an address is left to Stripe,
 * which writes the session's id there.
 */
final readonly class CheckoutPages
{
    private const array PLACEHOLDERS = ['{order}' => 'order', '{CHECKOUT_SESSION_ID}' => 'session'];

    public function __construct(
        public string $successUrl,
        public string $cancelUrl,
        public string $productName = 'Order {order}',
    ) {
        $this->check($successUrl);
        $this->check($cancelUrl);

        if (1 !== preg_match('/^[^\x00-\x1F\x7F]{1,200}$/Du', $productName)) {
            throw new InvalidArgumentException('The name a Checkout page shows is 1 to 200 printable characters.');
        }
    }

    public function successUrlFor(string $orderNumber): string
    {
        return strtr($this->successUrl, ['{order}' => rawurlencode($orderNumber)]);
    }

    public function cancelUrlFor(string $orderNumber): string
    {
        return strtr($this->cancelUrl, ['{order}' => rawurlencode($orderNumber)]);
    }

    public function productNameFor(string $orderNumber): string
    {
        return strtr($this->productName, ['{order}' => $orderNumber]);
    }

    private function check(string $template): void
    {
        try {
            $url = Url::fromString(strtr($template, self::PLACEHOLDERS));
        } catch (UrlException) {
            throw new InvalidArgumentException('A page of Stripe Checkout sends the buyer back to an absolute https address.');
        }

        if ('https' !== $url->scheme || 1 === preg_match('/[\x00-\x20\x7F]/', $template)) {
            throw new InvalidArgumentException('A page of Stripe Checkout sends the buyer back to an absolute https address.');
        }
    }
}
