# Apple Wallet

## Making a pass

`ApplePass` says what the pass shows, and `PassPackager::package()` gives the bytes of the `.pkpass` file: see the
example of the [README](../README.md#quick-start). A value Wallet would not take throws `PassRefused`.

- **Serial number**: a UUID, never an order number. The list of changed passes shows it to whoever knows the identifier
  of the device.
- **Texts**: a `LocalizedText` holds each language, ten at most. A phone in another language shows the default one.
- **Fields**: `Fields` places them in the header, primary, secondary, auxiliary or back zone. `Field::dateTime()` shows
  the time at the venue, whatever the zone of the phone.
- **Barcodes**: a QR code is required. Since iOS 27, Wallet draws the first barcode it can: the QR code comes first
  unless `qrFirst` is false.
- **Relevant dates**: `relevantFrom` and `relevantUntil` tell when the phone suggests the pass, counted in whole
  seconds.
- **Colors**: the background and the text are given together, with a contrast of 4.5:1 at least.

## Images

PNG files, 1 MiB each at most, under the names Apple gives them, with `@2x` and `@3x` for finer screens. `icon.png` is
required.

| Style | Images besides `icon` and `logo` |
|---|---|
| `EventTicket` | `strip`, or `background` and `thumbnail` |
| `Coupon`, `StoreCard` | `strip` |
| `Generic` | `thumbnail` |

The file is 5 MiB at most, texts and signature included.

## Keeping a pass up to date

A pass with an `UpdateAddress` tells the phone where to ask for its next version, and with which token. Every version
must hold the **same** token. `AuthenticationTokens` makes it again from a secret whose name you keep beside the pass:

```php
use Phil\WalletPasses\Apple\AuthenticationTokens;
use Phil\WalletPasses\Apple\UpdateAddress;

$tokens = new AuthenticationTokens(['k2027' => $currentSecret, 'k2026' => $formerSecret]);
$updates = new UpdateAddress('https://example.org/wallet', $tokens->tokenFor('pass.org.example.ticket', $serial, $keyKeptWithThePass));
```

A new pass gets `$tokens->currentKey()`. Keep a former secret as long as its passes are used. A secret that leaked is
removed: its passes stop updating, and new ones are to be given.

The application implements two interfaces: `PassRegistry`, its tables of passes and devices, and `CurrentPasses`, which
builds a pass as it is now. `UpdateService` answers Apple Wallet with them. [In a Symfony application](symfony.md) and
[A registry in a database](registry.md) give both, ready to copy.

## The routes

The application declares them under the address of the pass, and each calls one method of `UpdateService`:

| Method | Path | `UpdateService` |
|---|---|---|
| `POST` | `/v1/devices/{device}/registrations/{passType}/{serial}` | `register()` |
| `DELETE` | `/v1/devices/{device}/registrations/{passType}/{serial}` | `unregister()` |
| `GET` | `/v1/devices/{device}/registrations/{passType}` | `changed()` |
| `GET` | `/v1/passes/{passType}/{serial}` | `pass()` |
| `POST` | `/v1/log` | `log()` |

They need no session, no CSRF token and no signed-in person: the token of the pass protects them. **Limit the rate** of
all five. An unknown pass and a wrong token get the same `401`.

## Telling the phones

Record the change first, then notify. `UpdateNotifier` tells each device, and forgets those Apple no longer knows:

```php
use Phil\WalletPasses\Apple\PushSender;
use Phil\WalletPasses\Apple\UpdateNotifier;

$sender = PushSender::withIdentity($identity, $logger);
$result = new UpdateNotifier($registry, $sender)->notify('pass.org.example.ticket', $serial);
```

`$result->toRetry` holds the push tokens to send to again later. `$result->refused` above 0 means a wrong setting most
of the time, a certificate of another pass type say: the devices are kept, and the reason is in the log.

A field with a change message shows it on the locked screen when its value changes: keep it for what matters, a new time
or a new gate.

## Cancelling a pass

Give a new version with `voided: true`, and notify. The pass stays on the phone, shown as no longer valid.
