# Extension points

The library has three ports, interfaces of `Phil\Checkin\Contract`. Their adapters belong to the application or to
the packages that extend the core.

## `CredentialResolver`

Finds the credential a code stands for:

```php
interface CredentialResolver
{
    public function resolve(CredentialCode $code): ?Credential;
}
```

A resolver answers null for a code it does not know. `CredentialResolvers` asks several in their order and stops at
the first that knows the code, so that tickets, registrations and membership cards each bring their own. A resolver
can read a table, call a service, or verify a code that carries its credential signed inside it; whatever it does, it
compares codes in constant time when it compares them itself, and never logs them.

```php
use Phil\Checkin\Contract\CredentialResolver;
use Phil\Checkin\CheckpointId;
use Phil\Checkin\Credential;
use Phil\Checkin\CredentialCode;
use Phil\Checkin\CredentialStatus;

final readonly class TicketResolver implements CredentialResolver
{
    public function __construct(
        private TicketRepository $tickets,
    ) {
    }

    public function resolve(CredentialCode $code): ?Credential
    {
        $ticket = $this->tickets->findOneByCodeHash(hash('sha256', $code->value));

        return null === $ticket ? null : Credential::of(
            'ticket-'.$ticket->id,
            $ticket->holderName,
            [CheckpointId::of($ticket->door)],
            $ticket->event->doorsOpenAt,
            $ticket->event->endsAt,
            maxEntries: 1,
            status: $ticket->refunded ? CredentialStatus::Revoked : CredentialStatus::Active,
        );
    }
}
```

## `CheckInLedger`

Where the check-ins are kept, shared by every device and process:

```php
interface CheckInLedger
{
    public function attendance(string $credentialId): Attendance;

    /** @param list<string> $credentialIds @return array<string, Attendance> */
    public function attendances(array $credentialIds): array;

    public function find(ScanId $id): ?CheckIn;

    public function append(CheckIn $checkIn): bool;
}
```

- `attendance()` folds the admissions and check-outs of a credential: their count is the version, the admissions are
  the entries, the last of them says whether the holder is inside. `Attendance::restore()` rebuilds it from the
  stored values, and `Attendance::none()` is a credential never scanned. Give it the last four arguments too — the
  latest exit, the latest entry refused as `AlreadyAdmitted`, whether the last check-in was made offline, the latest exit
  refused as `Revoked` or `WrongCheckpoint` —: without them, `toVerify` stays false, and a holder whose exit is
  synchronised after their return leaves the safety list.
- `attendances()` answers one entry per identifier asked, for the manifests; it is never called with an empty list.
- `append()` is atomic. It returns false, and records nothing, when the scan identifier is already recorded, or when
  the check-in carries a sequence that is already taken for its credential. A table with a primary key on the scan
  identifier and a unique key on the credential and the sequence does both: refusals carry no sequence, and
  the unique key ignores them.
- `CheckIn::restore()` rebuilds a stored check-in; the scan's code is never stored.

`InMemoryCheckInLedger` is the reference behaviour, for tests. `phil/checkin-bundle` ships a ledger over a Doctrine
connection.

A ledger that keeps its check-ins implements `Contract\AdmissionHistory` beside it, so that a report reads them back:

```php
interface AdmissionHistory
{
    /** @param list<string> $credentialIds @return list<CheckIn> */
    public function admissionsOf(array $credentialIds): array;
}
```

`admissionsOf()` answers the admissions of the credentials asked, in the order they were scanned, then of their scan
identifiers, without refusals nor check-outs; nothing for an empty list.

## `CredentialCatalog`

The credentials an application can list, for offline devices:

```php
interface CredentialCatalog
{
    /** @return iterable<CatalogEntry> */
    public function forCheckpoint(CheckpointId $checkpoint): iterable;

    public function find(string $credentialId): ?Credential;
}
```

- `forCheckpoint()` yields a `CatalogEntry` — a code and its credential — per code of the credentials that may be
  scanned at the checkpoint; a generator keeps memory flat. The issuer keeps those that open the checkpoint and stops
  past its limit.
- `find()` gives a credential by its identifier, to decide again a scan made offline; null rejects the scan.

Without a catalog, devices only check in online.
