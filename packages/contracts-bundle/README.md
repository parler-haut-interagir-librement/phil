# phil/contracts-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/contracts-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/contracts-bundle)

**Contracts for Symfony: versioned templates, signers in order or all at once, signatures bound to the document's
SHA-256, a journal, reminders, expiry, termination, renewal and a certificate of completion.**

phil/contracts-bundle drafts a contract from a template — a service agreement, a lease, a volunteer's agreement, a
licence —, its fields filled from the application's data and escaped for the template's format, so a value never adds
markup. The document is fixed with its SHA-256 the moment it is drafted, along with the template's version: a template
corrected later never changes a contract already drafted.

The contract is sent to its signers by a link each, one after the other in the order of the template's roles, or all at
once. A link holds a random token of 256 bits whose hash only is stored; it opens the document, and signs it with the
signer's typed name, the hash of the document their page showed, and the address and browser it came from. Signers who
wait are sent a new link every few days, which replaces the previous one; past the deadline, every link closes. A
signer may decline, which closes the contract.

Every step is written in the contract's journal, never changed. Once every signer signed, the contract is in force for
its term, renewed from its end, or terminated; it is told once per end that it ends soon. Its certificate of completion
gathers the document's hash, each signature and the journal, to keep with the document.

It records what happened on the site that keeps it. It is neither a qualified electronic signature nor legal advice: the
value of a contract signed this way depends on the law that governs it.

It is a Symfony bundle; with DoctrineBundle, contracts, signers and journals are mapped on their domain models and
stored.

## Status

| Part | State |
|---|---|
| Templates: code, version, title, format, fields escaped for text, Markdown or HTML, roles, order, deadline, term | Implemented and tested |
| Drafts rendered once, fixed with their SHA-256 and the template's version | Implemented and tested |
| Signing by link, in order or all at once; the token's hash only stored; a link signs once | Implemented and tested |
| Signatures bound to the document's hash, with the typed name, the IP address and the browser | Implemented and tested |
| Refusal, reminders with a new link, expiry at the deadline, withdrawal and termination | Implemented and tested |
| Term, renewal from the end, and an ending told once per end | Implemented and tested |
| Journal of every step, and the certificate of completion as data or text | Implemented and tested |
| Events for the application's mail and processes; the daily command | Implemented and tested |
| The contracts and signatures in an access request of phil/privacy-bundle | Implemented and tested |
| Storage on Doctrine | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables, the daily command. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Contracts](doc/contracts.md) | Templates, statuses, signing links, the journal, reminders, renewal, the certificate. |
| [Extension points](doc/extension-points.md) | The services to replace, the events to listen to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and how to run them. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\ContractsBundle\PhilContractsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_contracts.yaml
phil_contracts:
    templates:
        service-agreement:
            version: 2
            title: Service agreement
            format: html
            signers: [client, provider]
            term_months: 12
            body: |
                <p>{{ client }} hires {{ provider }} for {{ fee }} a month.</p>
```

```php
$contract = $contracts->draft('service-agreement', 'customer-42', ['client' => 'Ada', 'provider' => 'Acme', 'fee' => '500 $'], [
    'client' => new SignerDetails('Ada Lovelace', 'ada@example.com', 'user-42'),
    'provider' => new SignerDetails('Bob Babbage', 'bob@acme.example'),
], $now);
$contracts->send($contract->id, $now);   // SignatureRequested carries the client's link
```

## Requirements

PHP 8.5 or later and Symfony 8.2 or later; Doctrine ORM 3.8 or later for the storage.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
