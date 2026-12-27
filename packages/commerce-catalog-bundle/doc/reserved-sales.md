# Reserved sales and withdrawn products

A sale reserved to some people — a presale for the subscribers of a newsletter, a price for a club, a design for those
an invitation link reached —, and the page of a product withdrawn for good, sent to what replaces it or answering
`410 Gone`.

## An audience

A product's sale is reserved to an `Audience`: customer groups, named the way the application names them, and
customers named one by one, by the stable identifier an order keeps (`Order::customer()`).

```php
use Phil\CommerceCatalogBundle\Domain\ValueObject\Audience;

$dice->reserveFor(Audience::of(groups: ['newsletter']));                       // hidden from the others
$mug->reserveFor(Audience::of(groups: ['club'], customers: ['c-42'], announced: true)); // shown to the others, not sold to them
$dice->reserveFor(null);                                                       // open to all again
```

| Rule | Why |
|---|---|
| An audience names one group or one customer at least | A sale reserved to nobody sells nothing: it is refused rather than kept as a product nobody can buy |
| 50 groups and 500 customers at most | Beyond, a group says it better |
| A group is 1 to 64 visible ASCII characters, as the core's customer group | The order's group is compared as it is |
| A customer is a stable identifier, never an email address | The core's `Identifier` rule |
| A variant is reserved by its own audience, by its family's and by its sub-family's | A shopper buys it only when all of them admit them |

A stored audience no longer readable keeps the sale reserved to nobody rather than opening it.

## What a shopper is offered

A `Shopper` is who looks: the customer, `null` for a guest, and their customer groups.

| Shopper | Not reserved | Reserved, the shopper admitted | Reserved, not admitted | Reserved and announced, not admitted |
|---|---|---|---|---|
| Its page | The channel's offer | The channel's offer | 404 | Shown, without the button to buy |
| The lists | Listed | Listed | Absent | Listed, not orderable |
| The cart's review and its placing | Sold | Sold | A `CartIssue` of kind `Unavailable` | A `CartIssue` of kind `Unavailable` |
| The product feeds | Published | Absent | Absent | Absent |

```php
use Phil\CommerceCatalogBundle\Application\ProductAccess;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Shopper;

$shopper = Shopper::of($user?->id(), $user?->groups() ?? []);
$offer = $access->offerTo($product, 'web', $shopper);

if (!$offer->isReachable()) {
    throw $this->createNotFoundException();
}

$response = $this->render('product.html.twig', ['product' => $product, 'offer' => $offer]);

if ($access->isReserved($product)) {
    $response->setPrivate(); // never kept by a shared cache, nor shown to the next visitor
}
```

The lists of one shopper come from `ShopperListing::pageFor()`, which takes the same arguments as
`ProductListing::page()` after the shopper; `page()` lists as a guest sees. Such a page varies by shopper: keep it out
of a shared cache too.

The core's selection port, `SellableAvailability`, knows the channel, not the buyer. The cart is checked by
`ReservedSales`, a `SellableStock` of the core: `OrderModifier::review()`, and `place()` which reviews first, keep an
`Unavailable` issue on a reserved line whose audience admits neither the order's customer nor its customer group, until
it is removed. A page that shows the button only when `$offer->orderable` keeps a buyer from adding it in the first
place.

## An invitation link

A group is opened by an invitation link of `phil/invitations`: a shared link whose grant names the group of the
audience. Once accepted, the application gives the person the group — on their account, or for the visit — and the
order the same group, with `OrderModifier::changeAudience()`, which prices the cart for it as well: a price book of that
group gives the club's price.

```php
$link = $invitations->share('shop', $owner->id(), new Grant(groups: ['club']), maxUses: 200);

// On the page the link opens, once the person accepts:
$accepted = $invitations->accept($token, $acceptor);
$shopper = $shopper->joining($accepted->grant()->groups);
$modifier->changeAudience($cart, 'web', 'club', PricingContext::of(1, $clock->now()));
```

## A product withdrawn for good

A product is withdrawn rather than deleted. Withdrawn for good, it names its `Successor`, where its former page sends:

```php
use Phil\CommerceCatalogBundle\Domain\ValueObject\Successor;

$old->withdraw(Successor::product('DICE-2'));        // 301 to the page of the product that replaces it
$box->withdraw(Successor::path('/categories/dice')); // 301 to another page of the site: a category
$retired->withdraw(Successor::gone());               // 410 Gone
$paused->withdraw();                                 // 404, as for a product withdrawn for a while
$old->restore();                                     // its page its own again, its successor forgotten
```

A product never replaces itself. A path is one of the site: one `/` first, without a host, spaces, control characters
or `\`, 255 characters at most.

With `phil/redirects-bundle` registered, `WithdrawnProductRedirects` gives its table the redirect of each product
withdrawn for good, from the path of its page:

```yaml
phil_commerce_catalog:
    redirects:
        product_path: '/products/{sku}'

phil_redirects:
    providers:
        - phil_redirects.provider.stored
        - Phil\CommerceCatalogBundle\Infrastructure\Redirects\WithdrawnProductRedirects
```

| Successor | Answer |
|---|---|
| A product still sold | `301` to its page |
| A product withdrawn in turn | Its own successor, followed ten times at most, so that a visitor is sent once |
| A path | `301` to it |
| None (`Successor::gone()`) | `410 Gone` |
| A product withdrawn without a successor, unknown, or a loop | No redirect: the page answers 404 |

The redirects bundle tries its table only when no page answered: the product page answers 404 for a withdrawn product,
as for a hidden one. Its stored redirects, listed first, override those of the catalogue. `WithdrawalListener` drops the
table each time the ORM withdraws, restores or removes a product, or changes a successor, so the next request reads it
again.

## Storage

Two nullable columns of `phil_commerce_catalog_product`, null for the existing rows: generate the migration with
`doctrine:migrations:diff`.

| Column | Type | Holds |
|---|---|---|
| `audience` | JSON, nullable | `{"groups": […], "customers": […], "announced": bool}`; `null` for a sale open to all |
| `successor` | `VARCHAR(300)`, nullable | `product:<sku>`, `path:/<path>` or `gone`; `null` while sold, or withdrawn without one |
