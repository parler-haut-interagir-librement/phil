# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

The classes are final and take no service: a test changes what they write through their arguments, not by extending
them.

| To | Do |
|---|---|
| Answer with another relying party, origin, credential, flags or counter | Pass it to `Authenticator::assert()`, or to the constructor of `Device`; `Device::$counter` can also be set between two sign-ins |
| Break an answer in a way no argument covers | Pass `tamper` to `Authenticator::assert()`, or decode the JSON of `Device` and change it |
| Send an attestation statement | Build it in the closure of `Device::registerAttested()`, from the bytes it signs |
| Write CBOR no valid value gives | Concatenate the items of `CborWriter`, with `head()` for a header that lies |
