<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Infrastructure\Payment;

use InvalidArgumentException;
use Phil\Url\Exception\UrlException;
use Phil\Url\Url;

/**
 * Where PayPal sends the buyer back once they approved the payment or gave up, what PayPal's page says they pay for,
 * and the name of the shop it shows. `{order}` in an address or the description is the order's number, encoded for an
 * address; PayPal adds its own `token` and `PayerID` to the return address.
 */
final readonly class ReturnPages
{
    public function __construct(
        public string $returnUrl,
        public string $cancelUrl,
        public string $description = 'Order {order}',
        public ?string $brandName = null,
    ) {
        $this->check($returnUrl);
        $this->check($cancelUrl);

        // PayPal keeps 127 characters of both; the order number makes the description longer, and is cut to fit.
        if (1 !== preg_match('/^[^\x00-\x1F\x7F]{1,127}$/Du', $description) || (null !== $brandName && 1 !== preg_match('/^[^\x00-\x1F\x7F]{1,127}$/Du', $brandName))) {
            throw new InvalidArgumentException('The description and the brand name PayPal shows are 1 to 127 printable characters.');
        }
    }

    public function returnUrlFor(string $orderNumber): string
    {
        return strtr($this->returnUrl, ['{order}' => rawurlencode($orderNumber)]);
    }

    public function cancelUrlFor(string $orderNumber): string
    {
        return strtr($this->cancelUrl, ['{order}' => rawurlencode($orderNumber)]);
    }

    public function descriptionFor(string $orderNumber): string
    {
        return mb_substr(strtr($this->description, ['{order}' => $orderNumber]), 0, 127);
    }

    private function check(string $template): void
    {
        try {
            $url = Url::fromString($template);
        } catch (UrlException) {
            throw new InvalidArgumentException('PayPal sends the buyer back to an absolute https address.');
        }

        if ('https' !== $url->scheme || 1 === preg_match('/[\x00-\x20\x7F]/', $template)) {
            throw new InvalidArgumentException('PayPal sends the buyer back to an absolute https address.');
        }
    }
}
