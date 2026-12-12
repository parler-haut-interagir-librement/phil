# Scope

The register for the core of commerce.

| Part | Content | State |
|---|---|---|
| Registers | Code, name, currency, cash increment, location, channel, main or mobile | Implemented and tested ([register.md](register.md), [devices.md](devices.md)) |
| Sessions | Float, cash sales and refunds, paid in, paid out, drops, count, over or short; a blind count, a count note by note, a difference approved beyond a threshold, a drawer closed from another register | Implemented and tested ([register.md](register.md#closing-the-drawer)) |
| End-of-day report | The drawer, the payments by method, tips, sales | Implemented and tested |
| Cash-difference report | The sessions closed over a period, over and short, a threshold that flags | Implemented and tested ([counter.md](counter.md)) |
| Cash | Rounding to the increment in the drawer, change | Implemented and tested |
| Recorded methods | A terminal that is not connected, a cheque, with the approval | Implemented and tested |
| Connected terminals | Driven by the server through an adapter per processor, PIN terminals at the main register, a status the adapter does not know set aside for review, the fake adapter | Implemented and tested ([terminals.md](terminals.md)); the adapters of real processors are the application's |
| Held sales, tips | Parking a cart, a tip amount or share; a seller's sale finished at the main register | Implemented and tested |
| Line notes | A free note on a line of the cart, printed under it on the receipt | Implemented and tested ([receipts.md](receipts.md)) |
| Payment by QR code | A payment by an online method of the core, its page shown as a QR code, counted once captured | Implemented and tested ([receipts.md](receipts.md#payment-by-qr-code)); drawing the code is the application's |
| Discount labels | A barcode read by the scanner that grants a known manual discount of the core, on an item or the cart | Implemented and tested ([receipts.md](receipts.md#discount-labels)) |
| Thermal receipt | Plain text, 32 or 48 columns, every amount whole | Implemented and tested ([receipts.md](receipts.md#the-thermal-receipt)); the encoding for the printer is the application's |
| "You save" | What the prices struck through took off, kept with the sale for the receipt | Implemented and tested ([register.md](register.md#you-save)); the receipt's layout is the application's |
| Layaways | Deposit, instalments, completion, cancellation, due dates | Implemented and tested ([layaways.md](layaways.md)) |
| Sale presets | A channel and a customer group over the core's, the customer identified | Implemented and tested ([counter.md](counter.md)) |
| Customer display | What the screen turned to the customer shows, nothing about the person | Implemented and tested; the screen is the application's |
| Draws at the counter | The form a drawer's package provides, entered once the order is paid | Implemented and tested |
| Tickets | A sellable of the core, sold like any other | Implemented and tested |
| Offline sales | The main register's IndexedDB queue, the import, re-pricing, discrepancies | Implemented and tested ([offline.md](offline.md)) |
| Cashier switch by PIN | A PIN per application user, hashed, attempts limited; off by default | Implemented and tested ([devices.md](devices.md)) |
| Peripherals | Cash drawer, sending to the receipt printer, the scanner's input | Not started: the application's screen |
| Staff permissions | Who may open, refund, pay out | The application's, through Symfony's security |

## The ports of the core it implements

- `PaymentGateway`: `RegisterGateway`, for `cash` and the recorded methods; `TerminalGateway`, for the connected
  terminals.

## Changes it brought to the core

- `AdjustmentType::Tip`, an adjustment on no line, so not taxed.
