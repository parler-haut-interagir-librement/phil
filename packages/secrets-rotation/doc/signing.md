# Signing and storing

## KeyRingHmac

`KeyRingHmac` signs and verifies over a ring:

```php
use Phil\SecretsRotation\KeyRingHmac;

$hmac = new KeyRingHmac($ring, 'sha256', $observer);

$signature = $hmac->sign($message);       // under the current key, in hexadecimal
$hmac->verify($message, $signature);      // under the current, staged or previous keys
$hmac->lookupHashes($pseudonym);          // one hash per key, the current first
```

`verify()` computes and compares the signature under every verifying key, without stopping at the first that agrees, so
that its time does not tell which key signed. A compromised key never verifies. When the key that agreed is a previous
one, the `VerificationObserverInterface` is told: what still arrives under an old key during a rotation, before it is
retired.

`lookupHashes()` gives the hashes of a value under every key but the pending one, compromised keys included, for
`WHERE hash IN (…)`; store a new value under `sign()`. The algorithms are `sha256`, `sha384`, `sha512`, `sha512/256`,
`sha3-256`, `sha3-384` and `sha3-512`; MD5 and SHA-1 are refused.

## Handing the materials to a framework

`KeyRing::materials()` is the list a framework's secret and its fallbacks read, the first signing: the secret of a URI
signer, of remember-me cookies, the signing secret of a message bus. Read the ring when the application boots, and
rebuild the services that hold a secret after each promotion, or let the workers stop and start again: a staged key
verifies before it signs, so that an instance still on the old list accepts what a new one signs.

## The stores

| Store | Where the rings are |
|---|---|
| `Store\InMemoryKeyRingStore` | In memory, for tests and for a process that rebuilds them itself. |
| `Store\FileKeyRingStore` | One file per secret, `<secret>.json`, mode 0600, in one directory. |

`FileKeyRingStore` takes an exclusive lock on `<secret>.lock` to save, compares the stored revision with the one the ring
was read at, writes a temporary file beside the ring and renames it over: a reader sees the old ring or the new one,
never half of one.

## The document

`KeyRingDocument` writes a ring as JSON — its format, secret, revision, next version and keys, each material in base64
and each moment to the microsecond — and reads it back strictly: 256 KiB at most, four levels deep, no unknown field, no
wrong type, every rule of a ring checked. A document that does not read is refused with `InvalidKeyRing`.

## Safe by default

- A key's material is hidden from `var_dump()` and `print_r()`, and a key or a ring refuses PHP serialization.
- Events and exceptions name the secret and the versions, never a material.
- A material holds 16 to 1 024 bytes from a cryptographically secure source.
