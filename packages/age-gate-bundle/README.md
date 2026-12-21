# phil/age-gate-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/age-gate-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/age-gate-bundle)

**Open content by its minimum age in Symfony: a neutral form that asks for an age bracket, the answer kept in the
session for the visit, a voter for `is_granted()`.**

phil/age-gate-bundle brings `phil/age-gate` into a Symfony application. A content item that is not for everyone — an
adult game table, a mature listing — names its minimum age, and a page asks `{{ phil_age_gate(table) }}` or
`is_granted('PHIL_AGE_GATE', table)` whether the visitor may see it.

A visitor who has not answered sees `{{ phil_age_gate_form() }}`: the site's age brackets, the same whatever the page
asks and none checked in advance, so the screen never tells which answer opens it. The bracket chosen is kept in the
visitor's session, for the visit only, and the first answer stands: going back to answer again undoes no refusal. No
date of birth is asked, and the answer is tied to neither an account nor an activity, as ISO/IEC 27566-1 and the
guidance of the Office of the Privacy Commissioner of Canada recommend.

Every service holds no state between requests and runs in a worker.

## Status

| Part | State |
|---|---|
| `PhilAgeGateBundle` and its configuration `phil_age_gate`: the site's thresholds, the store, the form | Implemented and tested |
| The neutral form: `phil_age_gate_form()` and its answer behind a CSRF token | Implemented and tested |
| The visitor's signal in the Symfony session, or in the application's store | Implemented and tested |
| The voter `PHIL_AGE_GATE` and the Twig function `phil_age_gate()` | Implemented and tested |
| The Flex recipe: the bundle, its configuration, its route | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing and the route. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Usage](doc/usage.md) | The gated content, the voter, the Twig functions, the form and its answer. |
| [Extension points](doc/extension-points.md) | The services to replace, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and testing an application. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```sh
composer require phil/age-gate-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_age_gate.yaml` and mounts the answer to the form
under `/age`. The brackets are cut at 14 and 18 until the site sets its own thresholds:

```yaml
# config/packages/phil_age_gate.yaml
phil_age_gate:
    thresholds: [13, 14, 16, 18]
```

Then, in a template:

```twig
{% set decision = phil_age_gate(table) %}
{% if decision == 'allowed' %}
    {{ include('table/_seats.html.twig') }}
{% elseif decision == 'refused' %}
    {{ include('table/_refused.html.twig') }}
{% else %}
    {{ phil_age_gate_form() }}
{% endif %}
```

## Requirements

PHP 8.5 or later, Symfony 8.2.2 or later and Twig 3.32.1 or later. The session of FrameworkBundle keeps the answer, its
translator words the form and its CSRF protection guards the answer. symfony/security-bundle is optional: it asks the
voter.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
