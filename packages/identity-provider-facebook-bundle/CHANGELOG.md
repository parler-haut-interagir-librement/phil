# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/identity-provider-facebook-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2027-01-01

### Added

- `FacebookProvider`, Facebook as a federated provider of phil/identity-provider-bundle, over `FacebookSignIn`: the
  authorization code flow with a state and PKCE (S256), each answer accepted once, and no token kept.
- `FacebookProfile`: the identifier of the user as the subject, the address always handed over as unverified, the name
  with `profile`; the fuzz target `facebook-profile`.
- `SafeFacebookApi`, the calls to Facebook over phil/safe-http, without a redirect and within 64 KiB, by a client of its
  own: the one of the application would log the secret and the token Facebook takes in the address.
- The configuration `phil_identity_provider_facebook` and its Flex recipe.
