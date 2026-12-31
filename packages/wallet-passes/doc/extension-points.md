# Extension points

The package is at `0.x`: its API is stable only from its 1.0 release. Until then, a minor version may change it, and its
CHANGELOG says how.

| To | Do |
|---|---|
| Keep the passes and the devices in your tables | Implement `PassRegistry` |
| Build the current version of a pass | Implement `CurrentPasses` |
| Send the notifications another way | Give `PushSender` your own `SafeHttpClient` |
| Write the temporary files elsewhere | Give `PassPackager` a directory |

## A registry in a database

[A registry in a database](registry.md) gives a whole one, for MySQL, MariaDB and PostgreSQL. Verify yours with
`Phil\WalletPasses\Test\PassRegistryContract`, on each database you support. What it needs:

- **Comparison of identifiers byte by byte**: a collation that ignores the case mixes up two devices. With MySQL or
  MariaDB, use `utf8mb4_bin`.
- **A counter that only grows**, taken under a lock, for the tag of the changes. A date is not enough: two changes may
  share one, and a clock may go back.
- **Registration twice at once**: insert, and on a violation of the unique key, read again and update the push token.
- **The name of the secret** of the token, beside each pass. Neither the token nor its hash is kept.
