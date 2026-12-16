# With the returns module

`phil/commerce-returns-bundle` takes a customer's goods back: it requests, authorizes and receives a return, then
settles it. When it receives a return, every service tagged `phil_commerce_returns.restocking` puts the resellable
units back on the shelf. With both modules registered, the bundle registers `ReturnsRestocking` under that tag: the
units go back to their owners in the ledger, then on the shelf.

## What a received return does

For each line received resellable, `ReturnsRestocking` calls `ConsignmentStock::takeBack()` with the return's order,
the line's SKU and its quantity:

1. The units the ledger sold under the order go back to the layers they left, the units sold last first, at the price
   they sold at: a consigned copy is the consignor's again, and the commission of its sale is taken back. See
   [The ownership ledger](ledger.md#returns).
2. Every unit then goes back on the shelf, through `Stock::returnFromCustomer()` under the order's number: the
   logistics module's journal writes it as `returned`.

Units the ledger never sold under the order — shipped before the ledger was installed — only go back on the shelf:
they are the shop's, and the ledger does not hold them until an adoption (see
[Receiving goods](receiving.md#stock-already-on-hand)).

A line that is no product puts nothing back, nor does a SKU the order never reserved: the stock does not track it.

## Where the units go

Without a location, each SKU goes back where the order's units left from: the first of its reservations with units
still out. A returns area takes every return instead:

```yaml
phil_commerce_consignment:
    returns_restocking:
        location: returns
```

## One restocking only

The returns module has its own restocking, `logistics_restocking`, which moves the stock and leaves the ledger behind.
Both on would put each unit back twice: the container stops with a message that says which to turn off. Keep the
bundle's, with the location the returns module had:

```yaml
phil_commerce_returns:
    logistics_restocking: false

phil_commerce_consignment:
    returns_restocking:
        location: returns
```

`returns_restocking: false` keeps the ledger out of returns: the application then calls `ConsignmentStock::takeBack()`
or `returnSold()` itself.

## In the transaction of the return

The returns module calls the restocking in the unit of work that records the return; nothing is committed until the
application flushes. A refusal of the ledger or of the stock leaves the return unreceived: do not flush.
