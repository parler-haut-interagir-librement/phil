# Upgrading

## From 0.1 to 0.2

- **Signing in elsewhere.** With phil/identity-provider-bundle, a delegation gives a token only when it names the right
  `identity.sign-in` and no context. The delegations already granted, those of guardians included, do not: grant again
  those that must sign in elsewhere. Until then, their holders get `access_denied`, and the tokens already issued under
  them stop being valid. `sign_in_right` names the right otherwise.
- **The withheld rights.** A configuration that lists its own `withheld_rights` adds `identity.sign-in` to it.
- **On MySQL and MariaDB**, `doctrine:migrations:diff` gives the identifiers of `phil_delegation` the `utf8mb4_bin`
  collation. Two accounts whose identifiers differ only by case or accent are already told apart without it.
- `phil/delegated-accounts` 0.2 is required: read its own
  [upgrade guide](https://github.com/ph-il/delegated-accounts/blob/main/doc/upgrading.md).
