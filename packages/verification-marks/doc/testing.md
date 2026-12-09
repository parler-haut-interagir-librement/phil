# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the identifiers, accounts,
statements and reasons, the web addresses and domains and their normal forms, the `rel="me"` reader and its bounds, the
domain proofs and challenges, each kind of mark and who may give it, the limit of standing marks, revocation and its
trace, the rechecks of links and domains, the reads and their bounds, the export of a member's data, forgetting an
account or a member, the events, the default policy, and the in-memory store. In the monorepo, Infection holds the
package at 100 % of covered mutants.

The fuzz target `verification-rel-me`, under `tests/Fuzz`, gives the link-back reader any page: it answers without
throwing, and never finds a link back in a page that holds neither `me` nor the profile. The fuzz target
`verification-domain-proof` reads the first line of its input as a domain and the rest as TXT records and as a file: a
domain is read or refused with `InvalidMark`, a domain read is lowercase ASCII within its bounds and reads back the
same, and a proof is found exactly where its value stands alone on a line. The benchmark `VerificationMarksBench`
measures the marks of an account among a thousand, whether it is automated, the list of robots, and a page of two
hundred links searched for its link back.

## Testing code that reads marks

Build `VerificationMarks` on an `InMemoryVerificationMarksStore` with Symfony's `MockClock`:

```php
$marks = new VerificationMarks(new InMemoryVerificationMarksStore(), new MockClock('2026-12-05 10:00:00'), null, new NamedVerifiers(['editor']));

$author = new SubjectRef('author', '42');
$marks->grant('editor', $author, 'Author of the book');

self::assertTrue($marks->has($author, Kind::Granted));
```
