# Receipts, line notes, QR codes and discount labels

## A note on a line

The cashier writes a free note on a line of the cart — "gift wrap", "for Marie" — and the receipt prints it under
the line. A note is one line of at most 64 characters, two lines of the narrowest roll; it prices nothing, unlike the
options the catalogue declares, which the core prices.

```php
$lineNotes->write($order, SellableReference::of('product', 'GAME'), 'Gift wrap');
$lineNotes->write($order, SellableReference::of('product', 'GAME'), '');   // removes it
$lineNotes->of($order);   // ['product:GAME' => 'Gift wrap'], the notes of the lines the cart still holds
```

A note is written on a cart only, on a line it holds; a line removed since keeps its note off the receipt.

## Payment by QR code

At a convention, the terminal may have no network: the customer pays on their phone, through an online gateway of the
core. The register starts the payment and shows its page as a QR code; the processor's notification settles it,
through the core's webhook, and the session counts it once captured.

```php
$qr = $qrPayments->present($order, $session, 'stripe_checkout', $clock->now());   // all that is left to pay, or a part
// Show $qr->url as a QR code: phil/qr-code draws one.

// Polled by the till, or on the core's event:
if ($qrPayments->settle($qr->payment, $session, $clock->now())) {
    // counted in the session, with the processor's reference as its approval
}
```

Only the methods of `qr_payment_methods` are shown, none by default. A gateway that gives no page to open, only a
secret for a script in the page, sees its payment given up at once and `present()` throws `PosRefused`. `settle()`
answers false while the processor has not captured the payment, and counts it once: asked again, it counts nothing
more. A payment the customer gave up is the core's to abandon, like any other.

## Discount labels

A label stuck on an item — a damaged box, a last copy — carries a barcode that applies a known discount when the
scanner reads it. The application declares its labels by barcode, each with an amount off, in minor units of the
order's currency, or a share, in basis points, and a reason:

```yaml
phil_commerce_pos:
    discount_labels:
        DMG-20: { share: 2000, reason: 'Damaged box' }
        LAST-5: { amount: 500, reason: 'Last copy' }
```

The scanner types the code, which the till hands over:

```php
$label = $discountLabels->apply($order, $scanned, 'cashier-7', $lastItemScanned);   // null when it is no label
```

A label is the core's manual discount, granted by the cashier who scanned it with the label's reason, on the line
given — the item the label is stuck on — or on the whole cart. A code that is no label applies nothing and comes back
`null`, for the till to look it up as a product. The same label read twice on one line is refused; on another line it
applies again. The Enter a keyboard scanner sends after the code is ignored. The core needs its
`ManualDiscountProcessor` among its order processors.

## The thermal receipt

`ThermalReceipt` prints a register sale as plain text for a thermal printer: 32 characters a line on a 58 mm roll,
48 on an 80 mm one.

```php
$text = $thermalReceipt->text($order, $sale, ReceiptWidth::Narrow, ['Gnome Games', '2026-12-12 10:00'], $tender);
```

```text
          Gnome Games
        2026-12-12 10:00
Order A-1
--------------------------------
Les aventuriers du rail — 124.95
édition anniversaire
Product GAME               84.00
  2 x 42.00
  Damaged box             -16.80
  * Gift wrap
--------------------------------
Subtotal                  192.15
Tip                         5.00
GST                         9.61
QST                        19.16
Total CAD                 225.92
--------------------------------
cash                      225.92
Rounding                   -0.02
Tendered                  300.00
Change                     74.10
```

- **An amount is never cut**: a long description wraps on the lines below it, and the amount stays on its first line,
  on either width. A word wider than the room left is cut.
- **Each item** shows its subtotal, the quantity and unit price beyond one, its options and discounts, and its note.
- **The order** shows the subtotal, what is added on no line — the tip, shipping —, the taxes added, summed by label,
  the total, and the taxes the prices include after it.
- **The payments** are those the session counted for the order; given the `CashTender` of the cash taken, the
  receipt adds the cash rounding, what was handed over and the change. A receipt printed again has no tender.
- **"You save"** closes it when the sale saved on prices struck through.

The header lines are the application's — the store's name, its address, the date in its time zone —, centred. The
words and the decimal separator are `receipt`'s, in the store's language. The text is Unicode: the application
encodes it for its printer's code page, ESC/POS or another, sends it, and checks the accents on each model with a
test receipt — "Échange", "reçu", "Noël". Every control character of a text, a product name or a label, is
printed as a space: an ESC or a GS would otherwise reach the printer as a command, to open the cash drawer or cut the
roll.
