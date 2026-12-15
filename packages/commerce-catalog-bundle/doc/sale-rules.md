# Sale rules

A price book, a payment method or a delivery method may be narrowed by a stored condition of
[`phil/rules`](../../rules/README.md): a tree of `all`, `any`, `not` and typed comparisons, read strictly, with a
trace of why it passed or failed. The same facts carry the same names everywhere, so a promotion of
`phil/commerce-promotions-bundle` reads the rules a price book does.

## The facts of a sale

`SaleFacts` builds the facts a rule reads. A fact the sale does not know is left out: `fact.present` tells a guest
from a customer, and any other condition on it fails with the reason `fact.missing`.

| Fact | Constant | Value |
|---|---|---|
| `moment` | `SaleFacts::MOMENT` | The moment of the sale, for `date.compare` |
| `customer_group` | `CUSTOMER_GROUP` | The customer group the sale is priced for |
| `channel` | `CHANNEL` | A site, a point of sale |
| `customer` | `CUSTOMER` | The customer's stable identifier; absent for a guest |
| `groups` | `GROUPS` | Every group of the `Shopper`, for `fact.contains` |
| `quantity` | `QUANTITY` | The quantity of the line priced, or of the cart |
| `subtotal`, `currency` | `SUBTOTAL`, `CURRENCY` | The cart's subtotal in minor units, and its ISO 4217 code |
| `country` | `COUNTRY` | The delivery country, ISO 3166-1 alpha-2, upper case |

```php
use Phil\CommerceCatalogBundle\Application\Rules\SaleFacts;

$line = SaleFacts::ofPricing($pricingContext, $shopper);           // what a price book reads
$cart = SaleFacts::of($now, 'retail', 'web', $shopper, quantity: 3, subtotal: $subtotal, country: 'CA',
    extra: ['loyalty_points' => static fn (): int => $points->of($customer)]);   // computed only if a rule reads it
```

An application's own facts go in `extra`, under other names: a sale fact given there is overwritten.

**A subtotal is compared with its currency.** A rule on `subtotal` names the currency too —
`{"all": [{"type": "fact.equals", "operands": {"fact": "currency", "value": "CAD"}}, {"type": "fact.compare", …}]}`
— or 5000 cents and 5000 yen would pass alike.

## Reading the conditions

`SaleConditions` reads and writes the conditions, with the built-in types of `phil/rules` or the `ConditionTypes` an
application passes, within its `Limits`. A stored condition is read once until `reset()`, and the cache starts over
past 1 000 conditions.

| Member | Rule |
|---|---|
| `read(json)` | The `Rule`; an unknown type, a misspelt operand or a limit passed throws a `RulesException` |
| `canonical(json)` | Checks a submitted condition and gives it back canonical, ready to store |
| `write(rule)` | The canonical JSON: the same rule always writes the same bytes |

## Price books

`PriceBook::restrictTo(json)` stores a condition, `restrictTo(null)` removes it, `rule()` reads it. A book applies
when its group, channel and period do **and** its rule passes on `SaleFacts::ofPricing()` of the line. A book whose
rule fails is passed over: the next book in order prices the line.

```php
$bulk = PriceBook::create('bulk', 'Bulk', Currency::of('CAD'));
$bulk->restrictTo($conditions->canonical('{"version": 1, "condition":
    {"type": "fact.compare", "operands": {"fact": "quantity", "operator": "gte", "value": 10}}}'));
```

Store what `canonical()` gives: a condition is checked when it is saved, never found wrong while a cart is priced.

## Preview before and after

`PriceRulePreview::compare(proposed, lines)` shows what a book would change before it is saved: for each line — a
product `Sellable` and the `PricingContext` it is priced for —, the unit price now and with the book as proposed. The
proposed book replaces the book of its code, or joins the others; withdrawn, it leaves them.

```php
$rows = $preview->compare($editedBook, [[$dice, PricingContext::of(1, $now, 'retail', 'web')], [$dice, PricingContext::of(12, $now)]]);
// [['sku' => 'DICE', 'quantity' => 1, 'before' => 9.00 CAD, 'after' => 10.00 CAD, 'changed' => true], …]
```

Both prices go through `PriceBookPrices::withBook()`, the order of the books and their rules included, so the
preview never differs from what the cart then charges. A line no book prices shows the base price the sellable
carries. Nothing is written; one preview compares 500 lines at most.

**Propose a book apart.** The books priced are the entities Doctrine manages: a book changed in place before the
preview already prices as changed, before and after alike. Build the proposal as a new `PriceBook` of the same code.

## Payment and delivery methods

`rules.payment_methods` and `rules.delivery_methods` give a condition to a method, by its code
([Configuration](configuration.md)). The services `PhilCommerceCatalogBundle::PAYMENT_CHOICES` and
`DELIVERY_CHOICES` are `RuledChoices`:

| Member | Rule |
|---|---|
| `eligible(codes, facts)` | The methods among these the sale may choose, in the order given |
| `allows(code, facts)` | A method without a condition is always offered |
| `why(code, facts)` | The `Result` of the method's condition, with the leaves that decided; `null` without one |

The conditions are read when the service is built: a misspelt one throws there, never offers or hides a method by
mistake.

## Storage

A book's condition is the nullable `TEXT` column `sale_rule` of `phil_commerce_catalog_price_book`; an application's
Doctrine migration adds it (`doctrine:migrations:diff`), and the books without it keep their behaviour.
