# Extension points

## Signing with a key ring

A service that signs, hashes or encrypts reads the materials of its secret from `KeyRings` when it needs them, rather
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

`phil/standard-webhooks-bundle` reads its signing keys this way with `signing_key_ring: <secret>`.

## The store

`store` names a service of the application that implements `Phil\SecretsRotation\Contract\KeyRingStoreInterface`, for
rings kept in a database or a secrets manager rather than in files. A save compares the revision the ring was read at
with the stored one and throws `StaleKeyRing` when another process moved past it: see the library's documentation.

## Testers and rewrap

`testers` names `KeyTesterInterface` services, asked before a staged key signs: a provider that must accept it, a
signature checked by a peer. `rewrap` names the `RewrapProgressInterface` service that tells what remains encrypted under
a previous key, for `retirement: after_rewrap`. Both are services of the application, found in a locator of the ids the
configuration names; a service of another type is refused when the inventory is built.
