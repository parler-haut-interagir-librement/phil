# Reference

Every public type of the package, with its role. The namespaces are under `Phil\CommerceStorefrontBundle`.

## Domain

| Type | Role |
|---|---|
| `Domain\Model\Cart` | A browser's cart: the SHA-256 of its token, its order's number, its channel, its moments. Table `phil_storefront_cart`. |
| `Domain\Model\Checkout` | What a buyer gave at checkout, beside the order: addresses, request for an account, idempotency key, placement, claim and its link, forgetting. Table `phil_storefront_checkout`. |
| `Domain\Repository\CartRepository`, `Domain\Repository\CheckoutRepository` | Their persistence contracts. |
| `Domain\ValueObject\ShippingAddress` | A shipping address, trimmed and bounded, with its subdivision (`CA-QC`). |
| `Domain\ValueObject\EmailAddress` | An email address, at most 254 characters. |
| `Domain\ValueObject\CatalogueFilter` | The filters of the list, read from and written to a query string. |
| `Domain\ValueObject\DeliveryOption` | A delivery method offered at checkout and its cost. |
| `Domain\Exception\ReviewOutdated` | The order is not the one the buyer reviewed: nothing is placed. |
| `Domain\Exception\StorefrontRefused` | A step refused, by a rule that names no value. |

## Application

| Type | Role |
|---|---|
| `Application\Catalogue`, `Application\CataloguePage` | The list of a channel, page by page, filtered. |
| `Application\ProductDetails`, `Application\ProductView`, `Application\VariantView` | A product's page. |
| `Application\DisplayPrices` | The unit price a page shows, from the core's resolvers, and the smallest quantity it is asked for. |
| `Application\Carts`, `Application\ActiveCart` | The carts: open, find, add, change, remove. |
| `Application\CheckoutFlow`, `Application\Placement` | Checkout: details, delivery and whether one is left to choose, the methods the core accepts now, new prices accepted, placement and payment. |
| `Application\PaymentRetries` | Paying again an order whose payment failed or was given up, through the core's payment links. |
| `Application\ReviewFingerprint` | The SHA-256 of what the review shows of an order. |
| `Application\GuestClaims`, `Application\ClaimLink` | The claim of a guest's order, and a link of it with its identifier. |
| `Application\Message\SendClaimLink`, `Application\Handler\SendClaimLinkHandler` | The request for a claim link, which holds the order's number and the locale only, and its handler, which reads the order and sends the link. |
| `Application\ImmediateClaimLinkRequests` | Sends the claim link during the request, when `claims.bus` is null. |
| `Application\CustomerOrderList` | A customer's orders, and who may see one. |
| `Application\CartSweeper`, `Application\GuestDetailsRetention` | The daily housekeeping. |
| `Application\RandomOrderNumbers`, `Application\UserIdentifierAccounts`, `Application\ConfiguredTaxZones`, `Application\NoCustomerGroups`, `Application\NoDeliveryOptions` | The defaults of the ports. |
| `Application\Contract\*` | The ports, listed in [Extension points](extension-points.md). |

## Infrastructure

| Type | Role |
|---|---|
| `Infrastructure\Http\CatalogueController`, `CartController`, `CheckoutController`, `PaymentRetryController`, `ClaimController`, `AccountController` | The pages. |
| `Infrastructure\Http\CartCookie` | The cart's cookie. |
| `Infrastructure\Http\StorefrontGuard` | The stateless CSRF check, token `phil_commerce_storefront`. |
| `Infrastructure\Http\StorefrontContext` | The channel, the customer and the shopper of a request. |
| `Infrastructure\Http\Pages` | Renders the templates and the redirects. |
| `Infrastructure\Http\PrivatePages` | The headers of the private pages. |
| `Infrastructure\Twig\Components\CartComponent` | The Live Component `PhilStorefrontCart`. |
| `Infrastructure\Security\OrderVoter` | The attribute `phil_commerce_storefront.view_order`. |
| `Infrastructure\Doctrine\DoctrineCartRepository`, `DoctrineCheckoutRepository`, `DoctrineCustomerOrders`, `DoctrineUnitOfWork` | The Doctrine adapters. |
| `Infrastructure\Doctrine\BinaryKeysListener` | The binary collation of the order numbers and the customers on MySQL and MariaDB. |
| `Infrastructure\AccessLinks\AccessLinksClaimLinks` | The claim links on `phil/access-links`, campaign `phil_storefront_claim`. |
| `Infrastructure\Mailer\MailerClaimLinkSender` | The claim email, through Symfony Mailer's transports. |
| `Infrastructure\Messenger\MessengerClaimLinkRequests` | Dispatches `SendClaimLink` to the bus `claims.bus` names. |
| `Infrastructure\Logistics\LogisticsDeliveryOptions` | The delivery methods of `phil/commerce-logistics-bundle`. |
| `Infrastructure\Logistics\LogisticsOrderStock` | The stock of `phil/commerce-logistics-bundle`, reserved as an order is placed. |
| `Infrastructure\Console\SweepCartsCommand` | `phil:storefront:sweep`. |
| `PhilCommerceStorefrontBundle` | The bundle: its configuration `phil_commerce_storefront` and its services. |

## Routes

| Route | Path | Methods |
|---|---|---|
| `phil_commerce_storefront_catalogue` | `/` | GET |
| `phil_commerce_storefront_product` | `/products/{sku}` | GET |
| `phil_commerce_storefront_cart` | `/cart` | GET |
| `phil_commerce_storefront_cart_add` | `/cart/add` | POST |
| `phil_commerce_storefront_cart_update` | `/cart/update` | POST |
| `phil_commerce_storefront_checkout` | `/checkout` | GET, POST |
| `phil_commerce_storefront_checkout_delivery` | `/checkout/delivery` | GET, POST |
| `phil_commerce_storefront_checkout_review` | `/checkout/review` | GET |
| `phil_commerce_storefront_checkout_place` | `/checkout/place` | POST |
| `phil_commerce_storefront_checkout_complete` | `/checkout/complete` | GET |
| `phil_commerce_storefront_checkout_claim` | `/checkout/claim` | POST |
| `phil_commerce_storefront_checkout_acknowledge` | `/checkout/acknowledge` | POST |
| `phil_commerce_storefront_checkout_pay_again` | `/checkout/pay-again` | POST |
| `phil_commerce_storefront_pay_again` | `/pay?token=…` | GET, POST |
| `phil_commerce_storefront_claim` | `/claim` | GET, POST |
| `phil_commerce_storefront_account_orders` | `/account/orders` | GET |
| `phil_commerce_storefront_account_order` | `/account/orders/{number}` | GET |
| `phil_commerce_storefront_account_order_pay_again` | `/account/orders/{number}/pay-again` | POST |
