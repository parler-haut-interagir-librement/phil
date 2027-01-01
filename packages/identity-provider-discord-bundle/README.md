# phil/identity-provider-discord-bundle

**Let people sign in with Discord to an application running phil/identity-provider-bundle, and link their Discord
account to the account they already have, never merged on an address.**

phil/identity-provider-discord-bundle is Discord as a federated provider of phil/identity-provider-bundle. It plugs
into the bundle's module `external`: `/login/with/discord` sends the person to Discord, and the bundle's callback
reads them back through this package, then signs in, links or creates the account by the bundle's own rules.

Discord signs people in with OAuth 2.0: the package runs the authorization code flow, then reads who the person is
from Discord's own API. It brings:

- the **authorization request**: a state and a PKCE challenge (S256) kept in the session, several tabs at a time, each
  answer accepted once;
- **minimal data**: the identifier and the address, the name when the configuration asks for it, and no token kept
  once the profile is read;
- **safe linking**: the address is always handed over as unverified, so the bundle never links a Discord account to an
  existing account on it.

Every request to Discord goes through phil/safe-http: addresses checked, private networks refused, no redirect, time
and size bounded.

## Status

| Part | State |
|---|---|
| `DiscordProvider` and `DiscordSignIn`: the authorization code flow | Implemented and tested against a local Discord; not yet against Discord itself |
| `DiscordProfile`: subject, address and name | Implemented, tested and fuzzed |
| `SafeDiscordApi`: the two calls to Discord over phil/safe-http | Implemented and tested |
| Configuration and Flex recipe | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, the application at Discord, the bundle and the firewall. |
| [Configuration](doc/configuration.md) | Every option, with its default. |
| [Linking accounts](doc/linking.md) | The sign-in, the identity handed over, linking and unlinking. |
| [Extension points](doc/extension-points.md) | What an application replaces, and what stays closed. |
| [Testing](doc/testing.md) | The tests, the local Discord and the fuzz target. |
| [Reference](doc/reference.md) | Every public type and service. |

## Quick start

```sh
composer require phil/identity-provider-discord-bundle
php bin/console secrets:set DISCORD_CLIENT_SECRET
```

```yaml
# config/packages/phil_identity_provider.yaml
phil_identity_provider:
    modules:
        external: true

# config/packages/phil_identity_provider_discord.yaml
phil_identity_provider_discord:
    client_id: '%env(DISCORD_CLIENT_ID)%'
    client_secret: '%env(DISCORD_CLIENT_SECRET)%'
```

A "Link with Discord" button then appears on the bundle's page of linked identities, and `/login/with/discord` signs a
person in.

## Requirements

PHP 8.5 or later with `ext-mbstring` and `ext-sodium`, Symfony 8.2.2, and phil/identity-provider-bundle with its
module `external`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the [code of
conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md) explains, never
in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
