# Upgrade

[Français](UPGRADE.fr.md)

What changes from one minor version of `phil/commerce-storefront-bundle` to the next, and what an application does about
it. The [changelog](CHANGELOG.md) lists every change.

## From 0.3 to 0.4

### A reserved product opens to its audience only

The page of a product reserved with `Product::reserveFor()` now answers 404 to a shopper its audience does not admit,
and the cart refuses it to them. A customer named by the audience needs nothing: they are the customer
`CustomerAccounts` gives. For an audience that names a **group**, tell the storefront the groups of who looks, or no
page of these products opens:

```php
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerGroups;

final readonly class ShopGroups implements CustomerGroups
{
    public function __construct(private Members $members)
    {
    }

    public function groupsOf(?string $customer): array
    {
        return null === $customer ? [] : $this->members->groupsOf($customer);
    }
}
```

```yaml
services:
    Phil\CommerceStorefrontBundle\Application\Contract\CustomerGroups: '@App\Shop\ShopGroups'
```

The order is still placed for the group it holds: keep calling `OrderModifier::changeAudience()` on the cart, as before.

### The order numbers and the customers compare byte by byte

On MySQL and MariaDB, `order_number` takes the `utf8mb4_bin` collation in `phil_storefront_checkout` and
`phil_storefront_cart`, and so does `claimed_by` in `phil_storefront_checkout`, as the order numbers and the customers
of `phil/commerce-bundle` 0.8 do. `doctrine:migrations:diff` writes one migration for both packages; run it with
`doctrine:migrations:migrate`. Every row is kept. On PostgreSQL and SQLite, it only adds
an index of `phil/commerce-bundle`.

The old collation took `a-1` for `A-1`: a checkout or a cart written under another case than its order's was found
with it, and no longer is after the migration. List them **before** the migration, and write the order's exact number
in those that are its own:

```sql
SELECT 'checkout' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_storefront_checkout x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'cart' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_storefront_cart x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY);
```

An order whose checkout was refused because its number differs from another's by case only has none: its buyer starts
the checkout again.

The old collation also took `ann` for `Ann`: the account page of one listed the orders of the other. Each customer now
sees their own only. When the application wrote one person in two ways, their orders are split: list these customers
**before** the migration, and write the identifier the application uses today in `customer` and `claimed_by` of those
who are one person. Two people need nothing.

```sql
SELECT p.customer, GROUP_CONCAT(DISTINCT CONVERT(p.customer USING utf8mb4) COLLATE utf8mb4_bin) AS spellings FROM (
    SELECT customer FROM phil_commerce_order WHERE customer IS NOT NULL
    UNION ALL SELECT claimed_by FROM phil_storefront_checkout WHERE claimed_by IS NOT NULL
) p GROUP BY p.customer HAVING COUNT(DISTINCT CONVERT(p.customer USING utf8mb4) COLLATE utf8mb4_bin) > 1;
```

`utf8mb4_bin` ignores trailing spaces, so the list of a customer's orders compares the lengths too. An application's own
query on `claimed_by` does the same when its identifiers may end with a space.
### The stock of an order is reserved

With `phil/commerce-logistics-bundle` 0.7 or later in the kernel, an order placed reserves its units, and gives them back
when it is cancelled or expires. There is nothing to configure, but three things to check:

- **An application that reserved the stock itself** may remove that code; left in place, it reserves nothing twice.
- **An order nobody pays holds its units until it expires**, 24 hours by default: call the core's
  `OrderExpiry::sweep()` on a schedule.
- **Orders placed before the update hold nothing.** Reserve those still to ship, once each, with
  `Stock::reserve($order, $now)`; one that throws `StockRefused` was sold beyond the stock.

An application that keeps its stock elsewhere declares its own `Application\Contract\OrderStock`.

### `UnitOfWork::transactional()`

An application with its own `UnitOfWork` adds the method: it runs the callable in a transaction, commits what it changed
and gives back what it returned.

## From 0.2 to 0.3

### Two columns on the checkout

`phil_storefront_checkout` keeps the identifier of the claim link issued for an order and the moment its email left.
Create them with a migration (`doctrine:migrations:diff`); on MySQL:

```sql
ALTER TABLE phil_storefront_checkout ADD claim_link VARCHAR(255) DEFAULT NULL, ADD claim_sent_at DATETIME DEFAULT NULL;
```

An order whose claim email was refused before 0.3 has an invitation and no identifier: it still gets no other link.
Where the tables of `phil/access-links` are on the same connection, this optional step lets its buyer ask again. A buyer
who did receive a link may then receive a second one, which opens the same claim:

```sql
UPDATE phil_storefront_checkout SET claim_link = (
    SELECT i.id FROM phil_access_link_invitation i
    WHERE i.campaign = 'phil_storefront_claim' AND i.recipient = phil_storefront_checkout.order_number
) WHERE claimed_by IS NULL;
```

### The review page posts what it showed

An application that overrides `checkout/review.html.twig` adds the field to the form that places the order. **Without
it, no order is placed**: the buyer comes back to the review every time.

```twig
<input type="hidden" name="reviewed" value="{{ reviewed }}">
```

The template also receives `changed`, true when the order changed since it was reviewed. A review page open while the new
version is deployed is shown once more.

Code that calls `CheckoutFlow::place()` passes `CheckoutFlow::fingerprint()`, read when the buyer reviews the order, as
the fourth argument; the customer is now the fifth. A customer left in fourth place is read as the fingerprint, and
the order is refused with `ReviewOutdated`.

### The delivery step may have nothing to offer

`checkout/delivery.html.twig` receives `withdrawn`, true when the method chosen is no longer offered, and is also shown
with an empty `options`: an application that overrides it says so instead of drawing an empty form.

A `DeliveryOptionSource` of the application that returns an empty list while a method stays chosen now stops the order at
that step. When nothing is left to deliver, clear the method with `OrderModifier::chooseDeliveryMethod($order, null)`.

### The cart names its lines

An application that overrides `components/Cart.html.twig` replaces the position by the reference of the line:

- `data-live-index-param="{{ index }}"` becomes `data-live-line-param="{{ line.reference.value }}"`;
- `quantities[{{ index }}]` in `data-model` becomes `quantities[{{ this.lineKey(line) }}]`, and the value is read by the
  same key. The `name` attributes of the plain form do not change.

A cart page open while the new version is deployed is reloaded before its buttons work again.

### Claim links of your own

An adapter of `ClaimLinks` returns a `ClaimLink` from `issue()`, with an identifier of at most 255 characters, and
implements `reissue()`: another link of the same claim, or `null` once the claim is used or expired. Code that builds
`AccessLinksClaimLinks` itself passes a PSR-20 clock.
