# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/identity-provider-microsoft-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2027-01-01

### Added

- `MicrosoftProvider`, Microsoft as a federated provider of phil/identity-provider-bundle, over `MicrosoftSignIn`: the
  authorization code flow with a state, a nonce and PKCE (S256), each answer accepted once, and no token kept.
- `MicrosoftClaims`: the tenant and the object of the account as the subject, the address always handed over as
  unverified, the name with `profile`; the fuzz target `microsoft-claims`.
- The option `tenant`, and the checks one application for every tenant needs: the issuer of the token's own tenant,
  and `MicrosoftSigningKeys`, by which a key signs only for the issuer Microsoft gives it.
- The configuration `phil_identity_provider_microsoft` and its Flex recipe.
