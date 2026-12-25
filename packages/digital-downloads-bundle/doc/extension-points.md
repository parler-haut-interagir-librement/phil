# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Describe the products on sale | Implement `Phil\DigitalDownloads\Contract\Catalog` and name your service in `catalog` |
| Give the address of the buyer of an order | Implement `Application\Port\Recipients` and name your service in `commerce.recipients` |
| Keep the rights elsewhere | Implement `Phil\DigitalDownloads\Contract\EntitlementStore` and alias it to your service |
| Keep the requests for free products elsewhere | Implement `Phil\DigitalDownloads\Contract\ClaimStore` and alias it to your service |
| Read the files from an object store | Implement `Phil\DigitalDownloads\Contract\FileReader` and name your service in `pages.reader` |
| Change the pages or the emails | Override the templates in `templates/bundles/PhilDigitalDownloadsBundle/`, or name your layout in `pages.layout` |
| Give a product for free, or sell it | Set `free` on the `Product` your catalogue returns |
| Stamp a product's PDF, or not, against the default | Set `watermark` on the `Product`: free products are stamped by default, sold ones are not |
| Grant, revoke, issue a page, sign a link or deliver | Call the public service `Phil\DigitalDownloads\Downloads` |
| Give the files back after a refund that failed | Call `Downloads::restoreOrder()` |
| Revoke on a partial refund | Listen to `OrderRefunded` yourself and call `Downloads::revokeOrder()` |

## The bridge with the commerce

`CommercePurchases` listens to three events of `phil/commerce-bundle`:

| Event | What it does |
|---|---|
| `OrderPurchased` | Grants each product of the order's download lines to the address `Recipients` gives, once whatever its quantity. A payment notified twice grants once. |
| `OrderRefunded` | Revokes every right of the order once its refunds give back all its payments captured, a dispute lost counting as the whole payment. A partial refund revokes nothing. |
| `OrderCancelled` | Revokes every right of the order; an order cancelled unpaid holds none. |

A refund is announced once executed, sometimes before the processor's notification raises the refunded amount of the
payment: the bridge counts the executed refunds of a payment, or its refunded amount when that is larger. The files are
therefore taken back before the processor confirms the refund. When it fails, or is reversed, call
`Downloads::restoreOrder($orderNumber)`: the rights come back, and the page the buyer has shows them again.

The bridge runs while the payment is applied. A line whose product the catalogue lacks, or an address that is not
one, is logged as an error through the `logger` service and the other lines are granted: an exception would undo the
payment. A name that cannot be stamped, empty, too long beside the order or holding an invisible character, is left out
and logged: the PDF carry the address. An order without an address grants nothing, and is logged too. No log line holds
the buyer's name or address.

```php
use Phil\DigitalDownloadsBundle\Application\Port\Recipients;
use Phil\DigitalDownloadsBundle\Application\Recipient;

final readonly class OrderRecipients implements Recipients
{
    public function __construct(private Checkouts $checkouts)
    {
    }

    public function of(string $order, ?string $customer): ?Recipient
    {
        $checkout = $this->checkouts->ofOrder($order);

        return null === $checkout ? null : new Recipient($checkout->email, $checkout->fullName);
    }
}
```
