# Signed tickets

A signed ticket's QR code carries its credential, signed with Ed25519: whoever holds the public key checks it without
asking the server and without a list of tickets. The check-in desk admits it online like any other code, and a desk
of phil/checkin that runs where the network does not reach — a PHP process on the site, given the verifying keys and a
copy of the revocation list — admits it from the moment it is issued, without a manifest entry.

The browser desk of phil/checkin-bundle does not verify signed codes yet: offline, a signed code its manifest does not
hold is unknown, and refused. A listener of its `phil-checkin:lookup` event that verifies them in the browser is left to
a future bundle of this package.

## The code

`SignedTicketIssuer` writes the code of a credential:

```php
use Phil\Checkin\CheckpointId;
use Phil\Checkin\Credential;
use Phil\QrAttendance\Ticket\SignedTicketIssuer;

$issuer = new SignedTicketIssuer($signingKey);
$code = $issuer->issue(Credential::of(
    'R-1042',
    'Élise Tremblay',                        // not signed: stays on the server
    [CheckpointId::of('hall'), CheckpointId::of('workshop.3')],
    new DateTimeImmutable('2027-03-14T08:00:00-04:00'),
    new DateTimeImmutable('2027-03-14T18:00:00-04:00'),
    maxEntries: null,
));
$code->value;   // T1~k2026~AQZSLTEwNDIC…~3hWc…
```

The code is `T1~<key>~<payload>~<signature>`: the name of the signing key, then the payload and its signature in
URL-safe base64 without padding, which a QR code, a link and a form field carry unchanged. The payload holds what the
check-in decides on, and nothing else:

| Field | Written as |
|---|---|
| Version | One byte, `1` |
| Identifier | One length byte, then the 1 to 128 bytes of the credential's identifier |
| Checkpoints | One count byte, 0 to 16, then each checkpoint: one length byte and its 1 to 64 bytes; none opens them all |
| Opening, closing | Two unsigned 64-bit big-endian counts of seconds since 1970, 0 for none |
| Entries allowed | One unsigned 32-bit big-endian number, 0 for any number |

The signature covers `phil/qr-attendance ticket v1`, a NUL byte, the key's name, a NUL byte and the payload: a
signature the same key made for anything else never passes for a ticket.

The credential's label is never written. A ticket's QR code is printed, photographed and forwarded; the holder's name
stays on the server, and a device that checks offline holds no name at all. When the desk is online and the staff
should see the name, place a resolver of the application before `SignedTicketResolver`, which finds the label by the
credential's identifier.

`issue()` refuses with `InvalidQrAttendance` a revoked credential, more than 16 checkpoints, an opening or closing
before 1970-01-01T00:00:01Z or after 9999-12-31T23:59:59Z, and a code longer than the 512 bytes of a credential code;
an identifier of 128 bytes and 16 checkpoints of 64 bytes do not fit, a few checkpoints of short names do.

## At the desk

`SignedTicketResolver` is a `CredentialResolver` of phil/checkin: give it to the desk, alone or among the
application's own resolvers.

```php
use Phil\Checkin\CheckInDesk;
use Phil\Checkin\CredentialResolvers;
use Phil\QrAttendance\Ticket\SignedTicketResolver;

$resolver = new SignedTicketResolver([$verifyingKey], $revocations);
$desk = new CheckInDesk(new CredentialResolvers([$applicationTickets, $resolver]), $ledger, $clock);
```

It reads a code only when it starts with `T1~`, names a key it holds, and its signature holds over the payload; the
payload is read after the signature, never before. Anything else — the application's own codes, a code signed by
another key, a code altered by one byte — is answered with `null`, so the next resolver is asked, and the desk answers
`ScanOutcome::Unknown` when none knows it. A code costs one Ed25519 verification, about 60 microseconds on a laptop.

The desk then decides as for any credential: a ticket not yet open or closed is refused, an entry beyond those allowed
is refused, anti-passback holds, and each check-in is recorded once in the ledger.

## Revocation

A signature stays valid until the ticket closes. A ticket refunded, transferred or reported stolen is refused by a
revocation list: the resolver gives back its credential with the status `CredentialStatus::Revoked`, and the desk
records the scan as `ScanOutcome::Revoked`, so the staff sees why.

`RevocationList` holds the identifiers the application read, looked up in constant time; implement
`RevocationListInterface` to read them elsewhere. Copy the list to every desk that checks offline before the network
goes, and refresh it with the manifest: a desk that has not received a revocation admits the ticket until it
synchronises, and the ledger records the conflict then. A list the resolver cannot read — an implementation that asks a
server out of reach — throws, and the scan admits nobody: build an offline desk on a `RevocationList` copy, never on a
list read over the network.

## Key rotation

The first key's name is written in every code it signs. To replace a key, issue with the new one and give the resolver
both, until the last ticket of the old one closes:

```php
$resolver = new SignedTicketResolver([$key2027->verifyingKey(), $key2026->verifyingKey()], $revocations);
```

The resolver holds 1 to 16 keys, each name once. A key that leaked is removed from the list at once: its tickets are
refused, and their holders get new ones signed by the new key.

## Security

- The secret key signs a ticket for anyone: keep it on the server that issues tickets. `SigningKey` keeps it out of
  dumps, and its parameters out of stack traces.
- The public key lets nobody sign: print it in a device's configuration as `VerifyingKey::toBase64()` writes it.
- A signed ticket is a bearer code: whoever shows it first gets in, as with any ticket. The ledger records each entry
  once, and anti-passback refuses a code passed back over the fence.
