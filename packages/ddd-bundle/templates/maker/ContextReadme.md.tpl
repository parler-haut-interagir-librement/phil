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
{{queries}}| `Application\Handler` | `{{namespace}}\Application\Handler` | The handlers, exactly one per message |
| `Application\EventHandler` | `{{namespace}}\Application\EventHandler` | What reacts to an event, none or several per event; create it with the first one |
| `Infrastructure` | `{{namespace}}\Infrastructure` | Controllers, adapters of the ports, repositories, DBAL types in `Doctrine/Type`, and what the context displays: `translations/`, `assets/` and `templates/` |

The context uses its own layers and those of `Shared`. Of another context, it reaches only the interfaces marked
`#[SharedContract]` and the events marked `#[IntegrationEvent]`, both from `Phil\Ddd\Attribute`.

## Doctrine mapping

The entities of `Domain/Model` carry their mapping as `Doctrine\ORM\Mapping` attributes, the only Doctrine the domain
admits: no Doctrine interface, no `EntityManager`, no `Collection`. An attribute is metadata the ORM reads by
reflection, so the domain runs no Doctrine code and its tests run without it. A DBAL type of the context lives in
`Infrastructure/Doctrine/Type` and a column names it by its string, never by its class. The identifiers name no type:
`phil/ddd-bundle` maps them.

`phil/ddd-bundle` maps `src/{{context}}/Domain/` under the name `{{context}}`: there is nothing to add to
`config/packages/doctrine.yaml`.

## Translations

The messages this context shows to people are in `Infrastructure/translations/`, in the `{{domain}}` translation
domain: `{{domain}}.en.yaml`, `{{domain}}.fr.xlf`… `phil/ddd-bundle` adds the folder to the translator paths.

The domain and the application carry codes and keys, never a sentence for people. The infrastructure — a
controller, a template, a form — translates them, in the `{{domain}}` domain.

## Assets and templates

`phil/ddd-bundle` adds these folders to Twig, AssetMapper and Stimulus, under names that carry the context:

| Folder of `Infrastructure/` | Holds | Named |
|---|---|---|
| `templates/` | The Twig templates of the context | `show.html.twig` is `@{{context}}/show.html.twig` |
| `assets/` | Its styles, images and scripts, all public | `images/logo.svg` is `asset('{{domain}}/images/logo.svg')` |
| `assets/controllers/{{domain}}/` | Its Stimulus controllers | `{{domain}}/preview_controller.js` is `{{identifier}}--preview` |

Keep the `{{domain}}/` folder: Stimulus names a controller after its path below `controllers/`, and two contexts may
each have a `preview_controller.js`. What several contexts display lives in `Shared`.
