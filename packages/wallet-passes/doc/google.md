# Google Wallet

## Classes and objects

A class holds what the passes share, an object is one pass. Google keeps both, and updates the phones itself.

```php
use Phil\SafeHttp\SafeHttpClient;
use Phil\WalletPasses\Google\EventTicketClass;
use Phil\WalletPasses\Google\EventTicketObject;
use Phil\WalletPasses\Google\ServiceAccount;
use Phil\WalletPasses\Google\WalletApi;

$account = ServiceAccount::fromJson($json);
$api = new WalletApi(new SafeHttpClient(limits: WalletApi::limits()), $account, $clock);

$api->putClass(new EventTicketClass('3388000000012345678.'.$eventAndDate, 'Example Hall', $eventName, $venueName, $venueAddress, $startsAt));
$api->putObject(new EventTicketObject('3388000000012345678.'.$ticket, '3388000000012345678.'.$eventAndDate, $barcode));
```

- **Identifiers** start with the number of the issuer account and a dot. Make one class per event **and date**, from an
  identifier: two events may have the same name.
- **`putClass()` and `putObject()`** create, or replace the whole. What is no longer given is removed at Google.
- **Dates** are written in whole seconds, with the offset you give: a window that starts and ends within one second is
  refused.
- **`GenericClass` and `GenericObject`** are for what is not an event ticket: a card, a registration.
- **`Unreachable`** means the same call may succeed later: send it from a queue. **`ServiceRefused`** means it will not,
  and gives the status and the code of Google.

## The link

`SaveLinks` signs the link of the button, for an object that exists already:

```php
use Phil\WalletPasses\Google\SaveLinks;

$link = new SaveLinks($account, ['https://example.org'], $clock)->linkTo($object);
```

The link holds identifiers, never a name nor the message of the barcode. Whoever has it can save the pass, though: show
it to the holder only, and send it as you would the ticket.

## The name of the holder

It is **not** sent unless the application passes `holderName` to `EventTicketObject`. All that is on an object stays on
Google's servers: tell the person before, beside the button.

## Updating and cancelling

Call `putObject()` or `putClass()` again. With `notify: true`, Google tells the person: keep it for a new date, time or
gate, since Google limits the number of notifications.

`setState()` changes the state alone, to cancel with `ObjectState::Inactive` say. Google has no way to delete an object:
see [Privacy and limits](privacy.md#erasing) to erase a person's data.
