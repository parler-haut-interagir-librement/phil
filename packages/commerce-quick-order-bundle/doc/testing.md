# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network, the DBAL store on SQLite in memory: reading a
paste — separators, quantities, blank lines, limits —, the preview and its statuses, applying in "set to" and "add",
the choice of an ambiguous code, a catalogue that changes between the preview and the apply, scanning, buying a past
order again, loading a list, every operation of `ShoppingLists` and its limits, copying between lists, the catalogue
lookup by SKU, GTIN and ISBN, the bundle's configuration and services, the schema listener, and the two stores against
the same contract tests. In the monorepo, Infection holds the package at 100 % of covered mutants.

The fuzz target `quick-order-paste`, under `tests/Fuzz`, takes any bytes as a paste: it is read or refused whole by the
package's exception, each line read keeps its number, in order, and holds a valid code and quantity or says why not,
and applying it twice in "set to" leaves the cart as the first apply did. The benchmark `QuickOrderBench` previews and
applies a paste of 500 lines.

## Testing code that orders quickly

Put `store: memory` in the test environment, or build the services on stores in memory and a code lookup of the
test's own:

```php
$codes = new class implements CodeLookup {
    public function candidatesFor(string $code, Order $cart): array
    {
        return [SellableReference::of('product', $code)];
    }
};
$quickOrder = new QuickOrder($codes, $orderModifier, [$catalogue]);
$lists = new ShoppingLists(new InMemoryShoppingLists(), [$catalogue]);

$applied = $quickOrder->apply($cart, "DICE;5", PasteMode::SetTo, $now);

self::assertSame(LineOutcome::Added, $applied[0]->outcome);
```
