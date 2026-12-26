# Upgrading

## From 0.1 to 0.2

- **Signing in elsewhere.** An adapter of phil/identity-provider-bundle's `Delegations` port written in the application
  answers `allows()` with `may($actorId, $subjectId, DelegatedAccounts::SIGN_IN_RIGHT, $at)`, as [Usage](usage.md) shows;
  `phil/delegated-accounts-bundle` 0.2 does it. The delegations already granted, those of guardians included, do not name
  this right: grant again, with `identity.sign-in` and without a context, those that must sign in elsewhere. Until then,
  their holders get `access_denied`, and the tokens already issued under them stop being valid.
- **The withheld rights.** An application that passes its own `withheldRights` adds `identity.sign-in` to it; otherwise
  a default grant hands it over.
- **A delegation without a right.** `grant()` refuses it, and those already kept no longer hold. Name a right, even one
  that only says why the person switches, such as `account.switch`.
- **Two revocations.** The earlier one wins. The library reads no clock: `revoke()` with a moment before a past
  revocation replaces it, so give the current moment.
