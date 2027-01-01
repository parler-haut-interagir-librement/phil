# phil/identity-provider-microsoft-bundle

**Let people sign in with Microsoft — work, school or personal accounts — to an application running
phil/identity-provider-bundle, and link their Microsoft account to the account they already have, never merged on an
address Microsoft does not vouch for.**

phil/identity-provider-microsoft-bundle is Microsoft as a federated provider of phil/identity-provider-bundle. It
plugs into the bundle's module `external`: `/login/with/microsoft` sends the person to Microsoft, and the bundle's
callback reads them back through this package, then signs in, links or creates the account by the bundle's own rules.

The OpenID Connect protocol is Symfony Security's: its discovery, its client for the token endpoint, its check of the
ID token's signature and of its claims. The package adds:

- the **authorization request**: a state, a nonce and a PKCE challenge (S256) kept in the session, several tabs at a
  time, each answer accepted once;
- the **tenant**: one application serves every organization, so the ID token's issuer is checked against its own
  tenant (`tid`), and the key that signed it against the issuer Microsoft gives that key;
- **whose accounts**: anyone, work and school accounts, personal accounts, or one tenant;
- **safe linking**: the identity is the tenant and the object of the account, `tid:oid`, which never change; the
  address is always handed over as unverified.

Every request to Microsoft goes through phil/safe-http: addresses checked, private networks refused, no redirect, time
and size bounded.

## Status

| Part | State |
|---|---|
| `MicrosoftProvider` and `MicrosoftSignIn`: the authorization code flow | Implemented and tested against a local Microsoft; not yet against Microsoft itself |
| `MicrosoftSettings`, `MicrosoftClaims`: accepted tenants, subject, address and name | Implemented, tested and fuzzed |
| `MicrosoftSigningKeys`: each key signs for its own issuer only | Implemented and tested |
| Configuration and Flex recipe | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, the application at Microsoft, the bundle and the firewall. |
| [Configuration](doc/configuration.md) | Every option, with its default. |
| [Linking accounts](doc/linking.md) | The sign-in, the identity handed over, linking and unlinking. |
| [Extension points](doc/extension-points.md) | What an application replaces, and what stays closed. |
| [Testing](doc/testing.md) | The tests, the local Microsoft and the fuzz target. |
| [Reference](doc/reference.md) | Every public type and service. |

## Quick start

```sh
composer require phil/identity-provider-microsoft-bundle
php bin/console secrets:set MICROSOFT_CLIENT_SECRET
```

```yaml
# config/packages/phil_identity_provider.yaml
phil_identity_provider:
    modules:
        external: true

# config/packages/phil_identity_provider_microsoft.yaml
phil_identity_provider_microsoft:
    client_id: '%env(MICROSOFT_CLIENT_ID)%'
    client_secret: '%env(MICROSOFT_CLIENT_SECRET)%'
```

A "Link with Microsoft" button then appears on the bundle's page of linked identities, and `/login/with/microsoft`
signs a person in.

## Requirements

PHP 8.5 or later with `ext-mbstring`, `ext-openssl` and `ext-sodium`, Symfony 8.2.2, and phil/identity-provider-bundle
with its module `external`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the [code of
conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md) explains, never
in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
