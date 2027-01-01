# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/identity-provider-x-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2027-01-01

### Added

- `XProvider`, X as a federated provider of phil/identity-provider-bundle, over `XSignIn`: the authorization code flow
  with a state and PKCE (S256), each answer accepted once, and no token kept.
- `XProfile`: the identifier of the user as the subject, the address always handed over as unverified, the name with
  `profile`; the fuzz target `x-profile`.
- `SafeXApi`, the calls to X over phil/safe-http, without a redirect and within 64 KiB.
- The configuration `phil_identity_provider_x` and its Flex recipe.
