# Rotating

## The inventory

`SecretDefinition` declares one secret:

| Argument | Meaning | Default |
|---|---|---|
| `name` | 1 to 64 lower-case letters, digits, dots, dashes and underscores; also the name of its file. | — |
| `retirement` | When its previous keys leave the ring: see [Retirement](#retirement). | — |
| `maxAge` | The age past which a rotation is due; null rotates on demand or on compromise only. | null |
| `propagation` | How long a staged key takes to reach every instance before one signs with it. | none |
| `generator` | How the material is made: `RandomBytes` (32 bytes) or `RandomText` (43 base64url characters). | `RandomBytes` |
| `impact` | What a rotation breaks, for the person who runs it, 1 000 characters at most. | empty |
| `placement` | Whether a created key waits for a person to place it — with a provider, in a vault — before it is staged. | false |
| `testers` | The `KeyTesterInterface` checks run before a staged key signs. | none |
| `rewrap` | The `RewrapProgressInterface` that `afterRewrap()` reads. | null |

`Inventory` holds 256 secrets at most, each declared once: a list rather than a count.

## The key ring

A `KeyRing` holds the keys of one secret in a fixed order:

1. the **current** key, which signs; there is exactly one;
2. the **staged** key, placed everywhere, which verifies;
3. the **previous** keys, from the newest to the oldest, which verify until they are retired, unless they were
   compromised;
4. the **pending** key, created but not placed yet, which neither signs nor verifies.

One rotation is in flight at most — a staged or a pending key — and a ring holds 32 keys at most. No rotation starts in
a ring of 24 keys or more: the last places are for compromises, which a rotation must not be able to block. Each `Key`
has a version, never given twice in a ring, and the moments it was created, staged, promoted, demoted and compromised.
`verifying()` gives the keys a signature is checked against, `materials()` their materials in that order, and
`lookupKeys()` every key but the pending one, compromised keys included, for a keyed lookup.

A ring is immutable. Each step gives a new ring, one revision further, and a store saves it only over the revision it was
read at: a second process that applies the same step meets `StaleKeyRing`, reads the ring again and finds the step done.

## The four steps

| Step | What it does | When it has nothing to do |
|---|---|---|
| `create()` | Adds a pending key, the time to place it. Refused on a ring of 24 keys or more. | A rotation is in flight. |
| `stage()` | The pending key verifies everywhere. | No key is pending. |
| `test()` | Asks the secret's testers about the staged key; changes nothing. | Refused: no key is staged. |
| `promote()` | The staged key signs; the current one becomes previous. Refused before `stagedAt + propagation`, on a pending key, and when a tester refuses. | No rotation is in flight. |
| `retire()` | The previous keys whose policy says so leave the ring. | None is due. |

A step that has nothing to do gives the ring back unchanged, so that a message replayed by a queue does no harm. Each
step dispatches its event — `KeyCreated`, `KeyStaged`, `KeyPromoted`, `KeyRetired` —, which names the secret and the
versions, never a material.

## Retirement

| Policy | A previous key leaves the ring |
|---|---|
| `RetirementPolicy::immediately()` | As soon as it is replaced. |
| `RetirementPolicy::after($window)` | Once the window has passed since it was replaced: at least the life of the longest token it signed, 90 days for a remember-me cookie not renewed on use. |
| `RetirementPolicy::afterRewrap($window)` | Once the window has passed and `RewrapProgressInterface::remaining()` says nothing remains encrypted under it, such as TOTP seeds. |
| `RetirementPolicy::forever()` | Never: a keyed lookup list — deleted addresses, burned pseudonyms — is searched under every key it held. |

A compromised key is never retired.

A window much longer than the maximal age fills the ring, and the rotations stop at 24 keys: `P90D` with a maximal age
of two days holds more than forty previous keys. `SecretDefinition::outrunsRetirement()` tells such a definition.

## Advancing

`advance()` takes every step that is due, in order, and says which in an `Advance`:

1. the ring initialized when the store holds none (`Step::Initialized`);
2. the previous keys retired when their policy says so (`Step::Retired`);
3. a pending key staged, unless the secret waits for a person to place it (`Step::Waiting`);
4. a staged key promoted once its propagation delay has passed (`Step::Waiting` before) and its testers agree
   (`Step::Refused` with their reasons otherwise);
5. a rotation created once the current key is older than `maxAge` (`Step::Created`).

Run it every day for every secret of the inventory, from a scheduler or a cron job. A secret that needs no placement and
no propagation delay rotates in one run: created, staged, promoted and, with `immediately()`, its old key retired.

## Compromise

`compromise($secret)` replaces the current key at once, with no propagation delay: by the staged key when one already
verifies everywhere, else by a new key, current at once; a pending key is dropped. The compromised key stays in the ring
for good, a previous key with its `compromisedAt`, which never signs nor verifies again.

`compromise($secret, wholeRing: true)` takes every key of the ring as known: all are compromised, and a new key signs.
Each dispatches `SecretCompromised`, with the versions compromised and the version that now signs.

`compromiseEach($secrets, $wholeRing)` takes several secrets, each on its own: a ring that does not read, a store that
cannot write or a full ring stops none of the others. It gives one `Compromise` per secret: with its ring, the leaked
keys no longer verify; without one, they **still do**, and `$failure` says why. A secret another process moved past is
tried once more. When that process replaced the current key, the leaked key is now a previous one: the secret is a
failure, to compromise again with its whole ring. A listener that throws leaves the ring compromised, with its failure.

`compromiseInventory()` does that for every initialized secret of the inventory, its whole ring, for the compromise of
the operator. `compromiseAll()` does the same, then throws the first failure once every secret was tried.

An exception that is not of the package — a tester's, a store's, a listener's — becomes a `ForeignFailure`, which keeps
its class and place and drops its message, where a client may have written a key.

What a compromise breaks is the secret's `impact`: every session, link or message signed under the compromised key is
refused from then on.

## Status

`status($secret)` gives a `SecretStatus`: whether the ring is initialized, the current version and since when, its age
in seconds, when a rotation is due and whether it is **due**, whether it is **overdue** — seven days past its due moment
and its propagation delay —, the rotation in flight and since when, the next retirement, and the compromised keys kept.
`report()` gives the status of every secret of the inventory, for an alert on a secret too old.
