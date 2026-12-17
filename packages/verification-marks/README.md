# phil/verification-marks

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/verification-marks/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/verification-marks)

**Marks that tell readers what is known of an account: a site that links back, a proven domain, a trusted verifier's
statement, an organization's member, or a robot.**

phil/verification-marks gives an author, a publisher, an organization or any account of the application **marks**,
each with its own proof, and each saying what is proven rather than "verified" alone:

- **Link**: a site the account names links back to its profile with `rel="me"`, as on Mastodon. The library reads the
  page the application fetched and finds the link; nobody grants it.
- **Domain**: the account holds a domain, proven by a DNS TXT record or by a file the domain serves, as GitHub proves
  the domain of an organization. The library gives the challenge and checks it.
- **Granted**: a verifier the application trusts confirmed a statement, such as "author of the book" or "press officer
  of the city", and the mark shows the verifier's name, as Bluesky shows who verified an account.
- **Membership**: an organization recognized the account as one of its members, through a member who speaks for it.
- **Automated**: the account is a robot, shown beside its name and filterable, as on Lemmy and Mbin.

Every mark shows who gave it and when. A mark is **revoked, never deleted**: the history of an account keeps who
revoked it, when and why. Links and domains are **checked again** over time, and a proof no longer found revokes its
mark. No mark is sold.

It is a plain PHP library on `psr/clock`, `psr/event-dispatcher` and `symfony/uid`, with the DOM and URI extensions of
PHP to read a page. The marks live in a store behind one interface, in memory for tests and scripts. It holds no state
between calls and runs in a worker. Fetching a page, resolving a TXT record, the pages and the database tables belong
to the application or to a bundle.

## Status

| Part | State |
|---|---|
| Link marks: a `rel="me"` link back found in a page, relative links resolved, bounded reading, with a fuzz target | Implemented and tested |
| Domain marks: a challenge of seven days, a TXT record or a well-known file, international domains, with a fuzz target | Implemented and tested |
| Granted marks under the verifier's name, statements that say what was checked | Implemented and tested |
| Memberships recognized by those who speak for an organization | Implemented and tested |
| Automated accounts, declared by the application or a verifier, and the list of them | Implemented and tested |
| Revocation with its trace; the history of an account; fifty standing marks per account | Implemented and tested |
| Links and domains checked again, a lost proof revoking its mark | Implemented and tested |
| The verifier policy and its default, named verifiers and spokespeople | Implemented and tested |
| Events with identifiers only; the export of a member's data; forgetting an account or a member | Implemented and tested |
| In-memory store | Implemented and tested |
| A Symfony bundle: Doctrine store, HTTP client and resolver, scheduled rechecks, marks in Twig | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, building the service. |
| [Marks](doc/marks.md) | Each kind of mark, its proof, who gives and revokes it, and its bounds. |
| [Integrating a feature](doc/integrating.md) | Confirming a site or a domain, granting, robots, rechecks, showing a mark, and a member's data. |
| [Extension points](doc/extension-points.md) | The ports, events and arguments an application chooses or replaces. |
| [Testing](doc/testing.md) | The package's tests, fuzz targets and benchmark, and how to test code that reads marks. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/verification-marks
```

```php
use Phil\VerificationMarks\InMemoryVerificationMarksStore;
use Phil\VerificationMarks\NamedVerifiers;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarks\VerificationMarks;
use Symfony\Component\Clock\NativeClock;

$marks = new VerificationMarks(new InMemoryVerificationMarksStore(), new NativeClock(), null, new NamedVerifiers(['editor-1']));
$author = new SubjectRef('author', '42');

// $html: the page the application fetched at the site the author names.
$marks->confirmLink($author, 'https://example.com/authors/42', 'https://ana.example/', $html);
$marks->grant('editor-1', $author, 'Author of the book');

$marks->marksOf($author);       // the link and the statement, each with who gave it and when
$marks->isAutomated($author);   // false
```

## Requirements

PHP 8.5 or later with `ext-dom`, `ext-filter`, `ext-libxml`, `ext-mbstring`, `ext-sodium` and `ext-uri`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
