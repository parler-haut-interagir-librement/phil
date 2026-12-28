# Upgrading

## From 0.4 to 0.5

**The migration of MySQL and MariaDB.** Until 0.5, the column kept the default collation of the connection on MySQL and
MariaDB. `doctrine:migrations:diff` writes the migration that brings it to `utf8mb4_bin`; run it with
`doctrine:migrations:migrate`. It was tried on MySQL 8.4 and MariaDB 11.8. The server rewrites the table and holds the
writes meanwhile: choose a quiet moment for a large one. Every row is kept. On PostgreSQL and SQLite the diff has
nothing to write.

**What the collation had already confused.** The list of the tokens of `ann` also gave those of `Ann`: their names,
their scopes and their last use, never their secrets. Each token kept its own owner, so there is nothing to repair in
the table.

**A template of your own** that does not include `@PhilApiKeys/_tokens.html.twig` is given `unavailable`, true when the
site could not create the token asked for: `api_keys.form.unavailable` is its message. Without it, the page comes back
with no explanation.

## From 0.3 to 0.4

**Members named by an e-mail address or by a name they can change.** `ApiTokens::create()` and `rotate()` refuse a
member whose identifier contains `@`. The tokens already issued still work, and are still listed and revoked. To move:

1. Name a `CurrentMember` service in `current_member`, which returns the stable identifier of the account: see
   [Extension points](extension-points.md#the-current-member).
2. Rename the owners in the table, in the same deployment. The owner is not part of the hash, so the tokens keep
   working:

   ```sql
   UPDATE phil_api_token SET owner = (SELECT m.id FROM member m WHERE m.email = phil_api_token.owner)
   WHERE owner_type = 'user' AND owner IN (SELECT m.email FROM member m);
   ```

   An address that already went to someone else gives them the token of its former holder: revoke, rather than rename,
   the tokens created before the account that holds the address today.
3. Give the API firewall a provider that loads by that identifier.
4. Revoke what is left under an address: `phil:api-keys:revoke --owner=<address>`.

**A store of your own** implements `ApiTokenRepository::active()`: the tokens of an owner neither revoked nor expired at
an instant, in the order of `find()`, the others left out before the limit applies.

**The members' page** refuses a request authenticated by an access token. A template of your own is given `partial`,
true when revoked or expired tokens are left out of the list: `api_keys.list.partial` is its message.

**Rotating** a token whose scope the configuration no longer declares, or no longer allows its owner type, throws
`InvalidTokenValue`.

`ApiTokens::REVOKE_ALL_LIMIT` is gone: `revokeAll()` has no limit.
