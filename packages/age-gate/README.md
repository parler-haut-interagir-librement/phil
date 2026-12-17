# phil/age-gate

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/age-gate/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/age-gate)

**Ask a visitor for an age bracket, never a date of birth, and open content by its minimum age.**

phil/age-gate is a plain PHP library.

Some content is not for everyone: an adult game table, a mature listing. This library asks the visitor which age
bracket they are in — under 14, 14 to 17, 18 and over — and decides from that bracket alone whether a content item
opens. It never asks for a date of birth, keeps nothing beyond the visit, and links the answer to neither the
visitor's account nor their activity, as the age assurance framework of ISO/IEC 27566-1 and the guidance of the
Office of the Privacy Commissioner of Canada recommend.

The form stays neutral: the same brackets are offered whatever the content asks, so the screen never tells which
answer opens it, and the first answer stands for the visit, so going back to answer again does not undo a refusal. A
bracket obtained elsewhere — a platform's declared age range, a proof of age — replaces a declaration when its method
is stronger, without changing the gates.

## Status

| Part | State |
|---|---|
| `AgeBracket` and `AgeBrackets`: contiguous brackets cut at the site's thresholds, Quebec's by default | Implemented |
| `AgeGate` and `AgeDecision`: allowed, refused, a signal needed, or undetermined | Implemented |
| `AgeDeclarations`: the first answer stands, only a stronger method replaces it | Implemented |
| `AgeSignal` and `AgeSignalStore`: a bracket, its method and its moment, read back from an untrusted store | Implemented |
| A Symfony bundle: the form, a session store and a voter | In phil/age-gate-bundle |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | Brackets, gates, the visitor's declaration and signals from elsewhere. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/age-gate
```

```php
use Phil\AgeGate\{AgeBrackets, AgeDeclarations, AgeGate};

$brackets = AgeBrackets::quebec();                                  // 0-13, 14-17, 18+
$declarations = new AgeDeclarations($brackets, $sessionStore, $clock);
$gate = new AgeGate(18, $brackets);

$declarations->declare($request->get('age_bracket'));               // "14-17"
$gate->decide($declarations->current());                            // AgeDecision::Refused
$declarations->declare('18+');                                      // the first answer stands
```

## Requirements

PHP 8.5 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
