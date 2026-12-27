# Security notes

## What the bundle defends against

- **Email addresses in identifiers.** Every identifier is 1 to 128 ASCII letters, digits, `_`, `.` or `-`; one with
  `@` is refused, so that no address reaches a table, a log or an event by way of a member identifier.
- **Privilege escalation through grants.** A member grants, changes or removes only roles whose permissions they hold
  themselves, on members whose roles are within their own; an admin cannot name, demote or remove an owner. An
  invitation is refused when its creator may no longer invite and grant its roles.
- **Orphaned organizations.** The last owner can never leave, be removed or lose the owner role. Each change locks the
  organization's row — `SELECT … FOR UPDATE` on PostgreSQL, MySQL and MariaDB; SQLite writes one transaction at a time
  —, so that two concurrent changes cannot both remove an owner.
- **Decisions on a stale state.** The lock is taken before anything is read, so that a change that waited for another
  sees what it did: someone removed meanwhile joins no team or unit. Permissions in a team and roles in a unit require
  a membership of the organization all the same.
- **Rights left behind.** With `phil/access-bundle`, a member's tuples go in the transaction that removes them, or the
  removal is refused; an erasure takes them away in every tenant.
- **Coming back after a removal.** Every invitation, even one made since, and the verified domain are refused to
  someone removed, until a member who manages members lifts the removal or adds them.
- **Stolen tables.** An invitation's token is kept only as its HMAC-SHA-256 under the application's key, under keys
  that rotate; the token appears in no event, log or table. Hashes are looked up by a unique index, and a keyed hash
  says nothing of a token by its timing.
- **Double use.** Each use of an invitation is one conditional `UPDATE` whose row count is checked: an invitation is
  never used more times than it allows, nor after it expired or was revoked.
- **Enumeration.** A refused invitation throws the same message whatever the cause; the cause is a property for the
  application, not for the visitor.
- **Case confusion.** Every identifier and key column compares byte for byte — `ascii_bin` on MySQL and MariaDB, the
  `C` collation on PostgreSQL —, so that `Acme` is never `acme`.
- **Cycles and runaway trees.** A unit never moves under itself or a unit below it; moves of one organization run one
  after the other under the lock of its row, so that two moves cannot make a cycle together. A tree is sixteen levels
  deep and ten thousand units wide at most, so that every question of the tree stays one bounded query.
- **Unit roles escaping their unit.** A unit role holds in its unit and below, never above, beside, or in the
  organization; a unit manager grants only unit roles whose permissions they hold there, and runs the units below their
  own, not their own. The relations of the units in the access model of `phil/access-bundle` follow the same tree: a
  move rewrites the unit's parent, so that the roles held above its old place stop reaching it in the same write.
- **Forged forms.** The forms of the pages of the units carry Symfony's stateless CSRF token and are refused when the
  browser says they come from another site.
- **Phantom events.** Events are dispatched once the transaction is committed, never for a change rolled back.
- **Personal data in events.** Events carry identifiers and role names only — a unit's name is not in its events —; a
  verified address given to join by a domain is read for its domain and never kept, logged or dispatched.
- **Workers.** No service keeps state between requests; the context of `OnBehalf` and the store in memory are reset
  between them.

## What the application does

- On MySQL and MariaDB, call the bundle outside a transaction of its own: see [Units](units.md#transactions).
- Close the account of someone removed whose personal data it erases, or keep the refusal itself: the erasure deletes
  the trace of the removal. See
  [Members and roles](members-and-roles.md#someone-who-comes-back).
- Authenticate members and give the bundle their stable subject identifier, never an email address.
- Verify an email domain before recording it, and a member's address before joining by the domain.
- Send invitation links over a channel it trusts, and keep `ORGANIZATIONS_INVITATION_KEY` in the secrets vault.
- Check the permissions of its own screens with the voter, and escape names on output like any text a member typed.
- Name a new owner when `OrganizationLeftWithoutOwner` is dispatched, after checking the request out of band.
- Rate-limit the endpoint that accepts invitations, so that guessing tokens costs more than 256 bits already do.
- With `phil/access-bundle`, read whether an organization or a unit is archived before trusting a check of the access
  model: their tuples stay while they are archived, so that a restore brings them back, and only `OrganizationAccess`,
  `UnitAccess` and the voter refuse an archived one.
