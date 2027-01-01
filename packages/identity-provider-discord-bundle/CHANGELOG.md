# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/identity-provider-discord-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2027-01-01

### Added

- `DiscordProvider`, Discord as a federated provider of phil/identity-provider-bundle, over `DiscordSignIn`: the
  authorization code flow with a state and PKCE (S256), the `iss` of each answer checked (RFC 9207), each accepted once, and no token kept.
- `DiscordProfile`: the identifier of the user as the subject, the address always handed over as unverified, the name
  with `profile`; the fuzz target `discord-profile`.
- `SafeDiscordApi`, the calls to Discord over phil/safe-http, without a redirect and within 64 KiB.
- The configuration `phil_identity_provider_discord` and its Flex recipe.
