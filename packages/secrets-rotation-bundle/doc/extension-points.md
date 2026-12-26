# Extension points

## Signing with a key ring

A service that signs reads the materials of its secret from `KeyRings` when it needs them, rather
than once in its constructor: a running worker then sees a rotation without a restart.

```php
use Phil\SecretsRotationBundle\Application\KeyRings;

final readonly class SignedLinks
{
    public function __construct(private KeyRings $keyRings)
    {
    }

    public function sign(string $path): string
    {
        return hash_hmac('sha256', $path, $this->keyRings->current('signed-links'));
    }

    public function verify(string $path, string $signature): bool
    {
        foreach ($this->keyRings->materials('signed-links') as $material) {
            if (hash_equals(hash_hmac('sha256', $path, $material), $signature)) {
                return true;
            }
        }

        return false;
    }
}
```

`materials()` gives the current key first, then the staged and the previous ones that were not compromised. A secret
that is not declared, or whose ring is not initialized yet, throws `UnknownSecret`; a store that cannot be read throws
`StorageFailure` or `InvalidKeyRing`. All three are runtime exceptions: a bundle with a fallback — the last keys it
read — catches `RuntimeException`. `KeyRingHmac` of the library signs and verifies over a ring in constant time.

## Reading what an old key wrote

`materials()` leaves the compromised keys out: with it, a compromise makes everything they encrypted unreadable, and a
lookup list forgets everything they hashed. A service that decrypts, or searches a keyed lookup list, takes
`readingMaterials()`: the current key first, then every other key that ever wrote, compromised ones included.

```php
$hashes = array_map(static fn (string $material): string => hash_hmac('sha256', $address, $material), $this->keyRings->readingMaterials('deleted-addresses'));
```

**Never check a signature, a token or a link with `readingMaterials()`**: whoever holds the leaked key would sign one. A
value read under a compromised key has the same limit: decrypt it with authentication, and encrypt it again under
`current()`.

## Webhooks

`phil/standard-webhooks-bundle` reads its signing keys this way with `signing_key_ring: <secret>`.

## The store

`store` names a service of the application that implements `Phil\SecretsRotation\Contract\KeyRingStoreInterface`, for
rings kept in a database or a secrets manager rather than in files. A save compares the revision the ring was read at
with the stored one and throws `StaleKeyRing` when another process moved past it: see the library's documentation.

## Testers and rewrap

`testers` names `KeyTesterInterface` services, asked before a staged key signs: a provider that must accept it, a
signature checked by a peer. `rewrap` names the `RewrapProgressInterface` service that tells what remains encrypted under
a previous key, for `retirement: after_rewrap`. A tester that throws stops its own
secret only: the promotion waits for the next advance, and the exception is logged by its class and place, without its
message, where the client of a provider may have written a key. To see a reason in the log, return
`TestResult::failed()` with one of your own. Both are services of the application, found in a locator of the ids the
configuration names; a service of another type is refused when the inventory is built.
