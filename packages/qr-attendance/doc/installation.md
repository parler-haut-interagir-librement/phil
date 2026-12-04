# Installation

```sh
composer require phil/qr-attendance
```

The package needs PHP 8.5 or later, the sodium extension, which PHP bundles, phil/checkin, whose desk, ledger and
admission policy it extends, and the PSR-20 clock interface. It calls no service.

## Keys

Signed tickets need an Ed25519 key pair, and room codes a secret of 32 to 64 bytes. Draw them once and keep them in a
secret vault or the environment, never in the repository:

```php
use Phil\QrAttendance\Room\RoomKey;
use Phil\QrAttendance\Ticket\SigningKey;

$ticketKey = SigningKey::generate('k2026');
$ticketKey->toBase64();                    // the secret key, for the vault of the server that issues tickets
$ticketKey->verifyingKey()->toBase64();    // the public key, for every device that checks them

RoomKey::generate('r2026')->toBase64();    // the room secret, for the servers that show and read room codes
```

A key's name — 1 to 16 lowercase letters or digits — is written in every code it signs, so that a new key replaces an
old one without a gap: see [key rotation](signed-tickets.md#key-rotation).

## Drawing the codes

The package writes the text of the codes; drawing them is the application's. phil/qr-code, which the package
suggests, draws them as SVG or PNG:

```php
use Phil\QrCode\QrCode;
use Phil\QrCode\SvgWriter;

$svg = new SvgWriter()->write(QrCode::encode($code->value), 'Your ticket');
```
