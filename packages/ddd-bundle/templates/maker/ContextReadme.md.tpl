# {{context}}

The bounded context {{context}}: what it models, in a few sentences, and the words it uses.

| Layer | Namespace | Holds |
|---|---|---|
| `Domain` | `{{namespace}}\Domain` | Identifiers, domain events and ports: plain PHP, never services |
| `Domain\Model` | `{{namespace}}\Domain\Model` | The entities of the model, `final` but not `readonly`, mapped by Doctrine attributes |
| `Domain\ValueObject` | `{{namespace}}\Domain\ValueObject` | The values of the model, `final readonly`, compared by what they hold |
| `Domain\Repository` | `{{namespace}}\Domain\Repository` | The ports of the repositories, interfaces named `*RepositoryInterface`; their adapters are in `Infrastructure` |
| `Application` | `{{namespace}}\Application` | What the context does for its callers, one use case per handler |
| `Application\Command` | `{{namespace}}\Application\Command` | The commands, sent through the command bus of `phil/ddd-bundle` |
| `Application\Query` | `{{namespace}}\Application\Query` | The queries, which read and change nothing |
| `Application\Handler` | `{{namespace}}\Application\Handler` | The handler of each command and of each query, exactly one per message |
| `Application\EventHandler` | `{{namespace}}\Application\EventHandler` | What reacts to an event, none or several per event; create it with the first one |
| `Infrastructure` | `{{namespace}}\Infrastructure` | Controllers, adapters of the ports, repositories, DBAL types in `Doctrine/Type`, and `translations/` |

The context uses its own layers and those of `Shared`. Of another context, it reaches only the interfaces marked
`#[SharedContract]` and the events marked `#[IntegrationEvent]`, both from `Phil\Ddd\Attribute`.

## Doctrine mapping

The entities of `Domain/Model` carry their mapping as `Doctrine\ORM\Mapping` attributes, the only Doctrine the domain
admits: no Doctrine interface, no `EntityManager`, no `Collection`. An attribute is metadata the ORM reads by
reflection, so the domain runs no Doctrine code and its tests run without it. A DBAL type of the context lives in
`Infrastructure/Doctrine/Type` and a column names it by its string, never by its class. The identifiers name no type:
`phil/ddd-bundle` maps them.

`config/packages/doctrine.yaml` maps `src/{{context}}/Domain/Model`, with `type: attribute`.

## Translations

The messages this context shows to people are in `Infrastructure/translations/`, in the `{{domain}}` translation
domain: `{{domain}}.en.yaml`, `{{domain}}.fr.xlf`… `phil/ddd-bundle` adds the folder to the translator paths.

The domain and the application carry codes and keys, never a sentence for people. The infrastructure — a
controller, a template, a form — translates them, in the `{{domain}}` domain.
