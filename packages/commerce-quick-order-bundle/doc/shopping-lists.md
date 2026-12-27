# Shopping lists

`ShoppingLists` keeps named lists of what to buy, and `QuickOrder` loads them into the cart.

## Owners

A list belongs to an **owner**: the stable identifier of a customer, or of an account its buyers share — never an
email address. Every operation names the list by its identifier **and** its owner: another owner's list answers as a
missing one, with the same message. A list is never picked by its name, which two lists may share.

## Limits

- An owner keeps at most `max_lists` lists, 100 by default.
- A list holds at most 500 lines, of 1 to 9 999 units each.
- A name is 1 to 255 characters on one line.
- A line is a sellable without option values: one that needs them is added from its page.

## Making a list

```php
$list = $lists->create($owner, 'December purchases', $now);
$created = $lists->fromCart($cart, $owner, 'Saved cart', $now);
$created = $lists->fromOrder($pastOrder, $customerId, $owner, 'Order 1042 again', $now);
$created = $lists->fromPreview($preview, $owner, 'Pasted', $now);
```

`CreatedList` gives the list and what it left out: the lines with option values, the lines past the 500th, and for a
preview the codes that did not resolve. A past order must be placed or cancelled and belong to the customer asking. A
line of more than 9 999 units keeps 9 999.

## Changing a list

```php
$lists->rename($id, $owner, 'January purchases', $now);
$lists->set($id, $owner, $reference, 4, $now);
$lists->removeLine($id, $owner, $reference, $now);
$copy = $lists->duplicate($id, $owner, 'January again', $now);
$lists->remove($id, $owner);
```

A line keeps its reference even once the catalogue withdraws it: loading reports it as `Unknown`, so the buyer sees
what to replace.

Each list carries a version. Two buyers of one account saving the same list at once never lose a change silently:
the second save is refused with `QuickOrderRefused`, and the buyer reads the list again.

## Copying lines between lists

```php
$copied = $lists->copy($clubSuggestions, $decemberPurchases, $owner, [$french, $english, $expansion], $cart, $now);
```

Each `CopiedLine` says what became of a line:

| Outcome | What it means |
|---|---|
| `Added` | The line was added to the destination, with the source's units. |
| `AlreadyPresent` | The destination already holds it; its units are left as they are. |
| `NotFound` | The source does not hold it, or the catalogue no longer sells it, or not to this buyer. |
| `ListFull` | The destination already holds 500 lines. |

The source is left as it was, so that the buyer can replace what the catalogue withdrew.

The cart says who is asking, by its customer and its customer group: a product whose sale is [reserved to
others](quick-order.md#reserved-products) is `NotFound`, even when the destination holds it, so that nothing tells it
from one that does not exist. The cart itself is not changed.

## Loading a list into the cart

```php
$preview = $quickOrder->previewList($list, $cart, PasteMode::SetTo);
$applied = $quickOrder->load($list, $cart, PasteMode::SetTo, $now);
```

The preview shows, line by line, the units the cart holds and those it would hold: the collisions with what the cart
already holds are seen before anything changes. The cart's other lines are never touched. Loading checks each line
against the catalogue as it is now, as a [paste](quick-order.md) does.
