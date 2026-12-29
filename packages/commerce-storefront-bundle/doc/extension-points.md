# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

## Ports

Alias the port to your own service, or name it in the configuration where an option says so.

| Port | Default | Implement it to |
|---|---|---|
| `Application\Contract\CustomerAccounts` | `UserIdentifierAccounts`: the user identifier is the customer, no record is made | Map your users to your customers, and make a customer record when a buyer asks for one (option `customer_accounts`). |
| `Application\Contract\CustomerGroups` | `NoCustomerGroups`: no group | Give the customer groups of who looks, from their account or an invitation link accepted during the visit, so that the sales reserved to a group open to its members. The order is placed for the group it holds: call `OrderModifier::changeAudience()` on the cart too. |
| `Application\Contract\DeliveryOptionSource` | `LogisticsDeliveryOptions` with `phil/commerce-logistics-bundle`, `NoDeliveryOptions` otherwise | Offer your own delivery methods (option `delivery_options`); an order processor of yours charges the one chosen. A method chosen that the source no longer gives stops the order at the delivery step, even when the list is empty: when nothing is left to deliver, clear it with `OrderModifier::chooseDeliveryMethod($order, null)`. |
| `Application\Contract\OrderStock` | `LogisticsOrderStock` with `phil/commerce-logistics-bundle`, none otherwise | Reserve the units of an order placed from a stock kept elsewhere: declare a service of this name. `lock()` runs before the last review, `reserve()` after the placement, both in its transaction. |
| `Application\Contract\TaxZones` | `ConfiguredTaxZones`, from `tax_zones` | Find the tax zone of an address another way. |
| `Application\Contract\OrderNumbers` | `RandomOrderNumbers`, a prefix and 80 random bits | Number the orders from your own sequence. |
| `Application\Contract\CustomerOrders` | `DoctrineCustomerOrders` | Read a customer's orders from elsewhere. |
| `Application\Contract\ClaimLinks` | `AccessLinksClaimLinks`, with `claims.enabled` | Keep the claim links elsewhere; `issue()` gives the first link of an order and `reissue()` another one of the same claim, by its identifier, for an email that did not leave; `orderOf()` names the order until the link expires, even once used. |
| `Application\Contract\ClaimLinkSender` | `MailerClaimLinkSender`, with `claims.enabled` | Send the claim link another way; it runs where `SendClaimLink` is handled, so send at once rather than queue the address. |
| `Application\Contract\ClaimLinkRequests` | `ImmediateClaimLinkRequests`, or `MessengerClaimLinkRequests` with `claims.bus` | Hand the request for a claim link to something else than the request or a Messenger bus. |
| `Application\Contract\UnitOfWork` | `DoctrineUnitOfWork` | Commit the steps another way. |

The payment goes through the core's `PaymentGateway` services: the storefront depends on no processor.

## Templates

Every template is `@PhilCommerceStorefront/…`; override one by writing a file of the same path under
`templates/bundles/PhilCommerceStorefrontBundle/`.

| Template | Page |
|---|---|
| `layout.html.twig` | The page every other one extends, unless `layout` names yours. |
| `catalogue/index.html.twig` | The list and its filters. |
| `product/show.html.twig` | A product's page and its JSON-LD. |
| `cart/show.html.twig` | The cart page, which renders the component. |
| `components/Cart.html.twig` | The component `PhilStorefrontCart`. |
| `checkout/details.html.twig`, `checkout/delivery.html.twig`, `checkout/review.html.twig` | The steps of checkout. |
| `checkout/pay.html.twig` | A payment that goes on in the page: override it to load your processor's script. |
| `checkout/complete.html.twig` | The confirmation. |
| `claim/show.html.twig` | The page a claim link opens. |
| `account/orders.html.twig`, `account/order.html.twig` | The customer's orders. |
| `email/claim.txt.twig` | The claim email. |
| `refused.html.twig` | A form refused. |
| `_lines.html.twig`, `_totals.html.twig`, `_money.html.twig` | The lines, the totals and an amount. |

The texts are in the translation domain `phil_commerce_storefront`, in English and French.

## The payment page

When the core's `PaymentGateway` answers a payment that goes on in the page — a `PaymentStart` with a client secret
and no page to redirect to —, the place step renders `checkout/pay.html.twig` instead of redirecting to the
confirmation. The storefront loads no third-party script, so its own template only says that the payment is waiting:
an application whose processor finishes the payment in the page replaces it with
`templates/bundles/PhilCommerceStorefrontBundle/checkout/pay.html.twig`.

| Variable | What it holds |
|---|---|
| `order` | The core's `Order` just placed: its `number`, its lines and totals. |
| `payment` | The core's `PaymentStart`: `externalReference`, the processor's reference of the payment, and `clientSecret`, which the processor's script reads. |

```twig
{# templates/bundles/PhilCommerceStorefrontBundle/checkout/pay.html.twig #}
{% extends storefront_layout %}
{% trans_default_domain 'phil_commerce_storefront' %}
{% block title %}{{ 'storefront.checkout.title'|trans }}{% endblock %}
{% block storefront %}
<h1>{{ 'storefront.checkout.pay'|trans }}</h1>
<div {{ stimulus_controller('payment', {
    secret: payment.clientSecret,
    returnUrl: url('phil_commerce_storefront_checkout_complete'),
}) }}></div>
{% endblock %}
```

- Keep the page private: the storefront already sends it with `Cache-Control: no-store, private`, and the secret
  must not reach a shared cache, a log or a URL. Give it to the script through a data attribute, as above, rather
  than in a query string.
- Load the processor's script from a Stimulus controller of the application, and allow its origin in the page's
  Content Security Policy.
- Send the buyer to `phil_commerce_storefront_checkout_complete` once the processor has answered; the order is paid
  when the processor's notification reaches its gateway, not when the page says so.
