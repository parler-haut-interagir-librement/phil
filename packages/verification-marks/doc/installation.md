# Installation

```sh
composer require phil/verification-marks
```

The package needs PHP 8.5 or later with `ext-dom`, `ext-filter`, `ext-libxml`, `ext-mbstring`, `ext-sodium` and
`ext-uri`, and installs `psr/clock`, `psr/event-dispatcher` and `symfony/uid`.

## Building the service

`VerificationMarks` takes a store, a PSR-20 clock and, optionally, a PSR-14 event dispatcher, a verifier policy and the
name of the domain proof:

```php
use Phil\VerificationMarks\NamedVerifiers;
use Phil\VerificationMarks\VerificationMarks;
use Symfony\Component\Clock\NativeClock;

$marks = new VerificationMarks(
    $store,                 // an implementation of Contract\VerificationMarksStoreInterface
    new NativeClock(),
    $eventDispatcher,       // optional: receives MarkIssued and MarkRevoked
    new NamedVerifiers(     // optional: nobody grants or recognizes without it
        ['editor-1', 'editor-2'],
        ['organization:city' => ['press-officer']],
    ),
    'verification-mark',    // optional: the name of the TXT record and of the well-known file
);
```

- **The store** keeps the marks and the pending domain challenges. `InMemoryVerificationMarksStore` serves tests and
  scripts; an application keeps them in its database by implementing `Contract\VerificationMarksStoreInterface`, as
  [Extension points](extension-points.md) describes.
- **The clock** gives the moments a mark is issued, checked and revoked, and when a challenge expires: a frozen one in
  tests.
- **The dispatcher** receives an event after each mark issued or revoked, with identifiers only.
- **The policy** says who may grant a mark, declare an account automated, speak for an organization, and revoke such
  marks; see [Marks](marks.md#who-gives-and-who-revokes).
- **The name** of the domain proof is 1 to 40 lowercase letters, digits or `-`, starting with a letter. Changing it
  later makes the domains proven under the old name fail their next recheck.

The service holds no state between calls: one instance serves every request of a worker.
