# {{context}}

The bounded context {{context}}: what it models, in a few sentences, and the words it uses.

| Layer | Namespace | Holds |
|---|---|---|
| `Domain` | `{{namespace}}\Domain` | Value objects, identifiers, entities of the model, domain events and ports: plain PHP, never services |
| `Application` | `{{namespace}}\Application` | Commands, queries and their handlers, on the buses of `phil/ddd-bundle` |
| `Infrastructure` | `{{namespace}}\Infrastructure` | Controllers, adapters of the ports, Doctrine entities and types, and `translations/` |

The context uses its own layers and those of `Shared`, never another context.

## Translations

The messages this context shows to people are in `Infrastructure/translations/`, in the `{{domain}}` translation
domain: `{{domain}}.en.yaml`, `{{domain}}.fr.xlf`… `phil/ddd-bundle` adds the folder to the translator paths.

The domain and the application carry codes and keys, never a sentence for people. The infrastructure — a
controller, a template, a form — translates them, in the `{{domain}}` domain.
