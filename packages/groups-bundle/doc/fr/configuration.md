<!-- phil-dev source-sha256=09976c4dab03cde5532e168ec0841ad6835aa86ac6326ef891172a5fe021fbbe -->
# Configuration

La configuration du bundle se trouve sous `phil_groups` :

```yaml
# config/packages/phil_groups.yaml
phil_groups:
    store: doctrine
    entity_manager: default
    spaces: Phil\Spaces\Spaces
    creation:
        policy: ~
        privilege: create_group
        trust_levels: Phil\TrustLevels\TrustLevels
    default_modules: [meetings]
    pages:
        enabled: true
        layout: '@PhilGroups/layout.html.twig'
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où sont gardés les groupes, les adhésions, les rencontres et les présences : `doctrine`, ou `memory` pour les tests. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine des tables. |
| `spaces` | `Phil\Spaces\Spaces` | Le service `Spaces` qui détient les modules de chaque groupe. |
| `creation.policy` | `null` | Un service qui implémente `GroupCreationPolicyInterface` et décide qui crée un groupe ; il remplace les deux options suivantes. |
| `creation.privilege` | `create_group` | Le privilège de l'échelle de confiance qui ouvre la création d'un groupe ; `null` laisse tous les membres créer des groupes. |
| `creation.trust_levels` | `Phil\TrustLevels\TrustLevels` | Le service `TrustLevels` à qui on demande le privilège. |
| `pages.enabled` | `true` | Sert les [pages](pages.md) quand TwigBundle et SecurityBundle sont enregistrés ; `false` n'en sert aucune. |
| `pages.layout` | `@PhilGroups/layout.html.twig` | La mise en page Twig que les pages étendent ; elle définit les blocs `title` et `content`. |
| `default_modules` | `[]` | Les modules du registre des espaces que chaque nouveau groupe active, dans cet ordre. Chacun doit être dans le registre et s'appliquer au genre `group`. |

Un privilège et un module sont une lettre minuscule suivie d'au plus 63 lettres minuscules, chiffres ou `_`.

Les événements vont au service `event_dispatcher` quand l'application en a un, et nulle part sinon.
