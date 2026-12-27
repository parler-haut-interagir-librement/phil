# Upgrading

## From 0.3 to 0.4

`StoredCredential` takes its five arguments, in the same order: the identifier, the public key, the signature counter,
the user handle and the backup eligibility. PHP throws an `ArgumentCountError` where one is missing.

```php
new StoredCredential(
    $passkey->credentialId,
    PublicKey::fromCose($passkey->publicKey),
    $passkey->signCount,         // 0 when the application keeps none
    $passkey->userHandle,        // null when unknown
    $passkey->backupEligible,    // null when unknown
);
```

Add a nullable column for the backup eligibility, and fill it at each registration with the flag BE: the bit `0x08` of
the byte at offset 32 of the authenticator data.

### A passkey registered without it

- **The application kept the attestation object, or its authenticator data**: read the flag BE there and fill the column.
- **It kept neither**: leave the column null and give null. The passkey still confirms actions, but a change of its
  eligibility is not noticed. Never guess: `false` given for a synced passkey, or `true` for one bound to its device,
  refuses it each time.
- **To have the check for that passkey too**: ask the person to register it again, then delete the old one.
