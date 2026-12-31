# Certificates and accounts

The certificate and the account belong to the organization that gives the passes, not to whoever installs the package.

## Apple

1. Join the Apple Developer Program, which has a yearly fee.
2. Declare a pass type identifier, `pass.` followed by a reverse domain name, such as `pass.org.example.ticket`.
3. Create its certificate from a signing request made on your side: Apple never sees the private key.
4. Download the Worldwide Developer Relations (WWDR) intermediate certificate from Apple's certificate authority page.
   Apple has several, by generation: take the one that issued your certificate. Convert it to PEM:

```sh
openssl x509 -inform der -in intermediate.cer -out wwdr.pem
```

`SigningIdentity::fromPem()` takes the certificate and its key; `fromPkcs12()` takes the `.p12` file Keychain Access
exports. A `.p12` file with an old encryption is refused by OpenSSL 3 and later: export it again, or convert it.

Both refuse an identity that would not work: a key of another certificate, another pass type, another team, the wrong
intermediate, an expired certificate. `expiresAt()` tells when to renew: past that date, no pass is made or updated, but
those already given still open.

## Google

1. Create an issuer account in the Google Pay and Wallet console. Its number starts every identifier.
2. In Google Cloud, turn on the Google Wallet API, create a service account, and a JSON key for it.
3. In the Google Pay and Wallet console, add the address of the service account as a user.

A new issuer account is in demo mode: only its test accounts can save its passes. Ask Google for publishing access
before you open the sale.

## Keeping the secrets

The certificate's key and its password, the service account key and the secrets of `AuthenticationTokens` go where the
application keeps its secrets, such as Symfony's vault: never in the code, nor in a public directory. No object that
holds one can be serialized, and a dump hides it.

A secret for `AuthenticationTokens` has 32 random bytes or more:

```sh
openssl rand -hex 32
```
