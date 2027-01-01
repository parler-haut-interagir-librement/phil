# Quick order

`QuickOrder` fills a cart from many lines at once. Every operation comes in two steps: a preview, which writes
nothing, then an apply, which looks everything up again and changes the cart through the core's `OrderModifier`. The
application commits the cart afterwards.

Each operation refuses an order that is no longer a cart, with `QuickOrderRefused`.

## Pasting

A paste holds one line per sellable: `code` or `code quantity`.

- The code and the quantity are separated by a **tab**, a **semicolon**, a **comma** or **spaces**, looked for in that
  order on each line, so that the columns of a spreadsheet win over the spaces a cell may hold.
- A code is 1 to 128 visible ASCII characters; a code alone asks for **one unit**, as a scan does.
- A quantity is a whole number of units from 1 to 9 999; leading zeros and a plus sign are read.
- Trailing empty cells are dropped; blank lines are skipped but keep the numbering, and a byte order mark at the start
  is ignored.
- A paste longer than `max_bytes`, or with more non-blank lines than `max_lines`, is refused whole before anything is
  read.

```php
$preview = $quickOrder->preview($cart, "DICE-D20\t3\n9780306406157\nsku;quantity", PasteMode::SetTo);
```

## The preview

Each `QuickOrderLine` keeps the line's number in the text, its code, the quantity asked for, and one status:

| Status | What it means |
|---|---|
| `Resolved` | One sellable answers, the cart's channel sells it, and the cart can hold the units. |
| `Ambiguous` | Several items answer: `candidates` lists them, for the buyer to choose one. |
| `Unknown` | Nothing answers to the code, the catalogue no longer sells it, or its sale is reserved to others. |
| `Unavailable` | The sellable exists but the cart's channel does not sell it now. |
| `QuantityRefused` | The quantity is not 1 to 9 999 units, or the cart would hold more than 9 999, or more than an order may hold of that sellable, or a quantity a rule of the store refuses. |
| `Unreadable` | The line is neither `code` nor `code quantity`; its text is not kept, only its number. |
| `NeedsOptions` | The sellable takes option values: the buyer adds it from its page. |

A resolved line also gives the sellable's `description`, the units the cart holds (`inCart`) and those it would hold
(`resulting`). **Lines of the same sellable count together**: a code and the barcode of the same product on two lines
show the total the cart would hold.

A sellable sold in certain quantities only, by a rule of `phil/commerce-wholesale-bundle` or of the application, gives
them on each of its lines, resolved or refused: `minimum`, `maximum` and `step`, the units between two quantities allowed,
counted from the minimum. Each is `null` when it limits nothing. `maximum` is also the most units an order may hold of
the sellable, when that is lower. A line that would leave another quantity in the cart is `QuantityRefused` from the
preview on, so the page can say "from 6 to 60, by 6" before anything is added.

An application whose own `UnitPriceResolver` refuses quantities tells them by implementing the core's
`AllowedQuantities`, or `SmallestQuantity` for a minimum alone.

`PasteMode` says what a quantity does to the line in the cart:

- `SetTo`: the cart holds the quantity asked for. Pasting the same list twice leaves the cart as the first paste did.
- `Add`: the quantity is added to what the cart holds.

## Applying

```php
$applied = $quickOrder->apply($cart, $pasted, PasteMode::SetTo, $now, [$line->key => 'product:GAME-EN']);
```

The paste is read and looked up again: the preview is never sent back by the buyer. `$choices` gives the value of the
candidate chosen for an ambiguous code, by the `$key` its `QuickOrderLine` had in the preview; a value that is not one
of the line's candidates leaves it ambiguous.

The key follows the code and the quantity of the line, not its number: name the field of the form after it, and a paste
the buyer edits after choosing keeps the choices of the lines that did not change. A line edited, or one whose twin was
added or taken away, is ambiguous again.

Each `AppliedLine` gives the line's outcome — `Added`, `Changed`, `Unchanged` or `Refused` —, its status, the sellable
and the units the cart holds of it now. The prices are those the core's resolvers give: a paste names what to buy and
how many, never what it costs. A sellable withdrawn or no longer sold between the preview and the apply, or one that
needs option values, is refused with its status, and the other lines go through.

A quantity the preview refuses is refused here too, with the same `minimum`, `maximum` and `step`. A rule that no service
told the preview is found when the line is applied: its status is then `QuantityRefused` too, and `messages` holds what
the rule says, translated. A refused line keeps the units asked for in `asked`, to fill the form again with what the
buyer typed.

## Scanning

```php
$line = $quickOrder->scan($cart, $readCode, $now);
```

A scan adds one unit of what answers to one code, as a barcode reader types it at the till or in the stockroom. The
text read is trimmed; a text holding a space, a tab or more than 128 characters is `Unreadable`.

## Codes

The catalogue lookup, `CatalogCodeLookup`, tries in this order:

1. the code as a product's SKU, as typed, then in capitals;
2. the code as a GTIN (8, 12, 13 or 14 digits, spaces and hyphens ignored) or an ISBN-10 or ISBN-13, through the
   `GtinIndex`: the catalogue's `DbalGtinIndex`, or the application's own.

A SKU wins over a GTIN, so that a SKU made of digits is never read as a barcode. A GTIN printed on several products is
ambiguous. An application that sells other things gives its own `CodeLookup`.

## Reserved products

A product whose sale is reserved to others — its own audience, its family's or its sub-family's — is answered exactly as
an unknown code: the same status, no candidate, no description. Neither a paste, a scan, a shopping list nor a past
order tells that it exists. It is passed over in the search too: its SKU never hides the product another reading of the
code finds, and of several products printed with a GTIN only the others are candidates.

The buyer is the cart's: its customer and its customer group, as when the catalogue reviews the cart. Give the cart both
before the first preview, with `Order::assignCustomer()` and `OrderModifier::changeAudience()`; a cart without them is a
guest's. A product announced to everyone but sold to a few is `Unknown` to the others as well: its page says more.

## Buying a past order again

```php
$preview = $quickOrder->previewReorder($pastOrder, $customerId, $cart, PasteMode::Add);
$applied = $quickOrder->reorder($pastOrder, $customerId, $cart, PasteMode::Add, $now);
```

The order must be placed or cancelled, and its customer must be the one asking; otherwise `QuickOrderRefused` says
the same thing whatever the reason, so that a guessed order number tells nothing. Each line is checked against the
catalogue as it is now, at today's price; a line with option values is `NeedsOptions`, since its options may have
changed. To keep the order for later, make it a [shopping list](shopping-lists.md).
