<!-- phil-dev source-sha256=741daaccb993474eff01679783561e499806ea21184bfff6c0ae5dbea67aeb65 -->
# Configuration

La configuration du bundle se trouve sous `phil_trust_levels`. Chaque option a une valeur par défaut ; cet exemple les
fixe toutes :

```yaml
# config/packages/phil_trust_levels.yaml
phil_trust_levels:
    enabled: true
    ladder:
        newcomer_period: P3D
        grace: P30D
        levels:
            - { name: visitor }
            - { name: learner, requires: { member_for: P1D, at_least: { lessons_completed: 1 } } }
            - { name: mentor, requires: { member_for: P30D, at_least: { answers_accepted: 10 } }, keeps: { at_least: { answers_accepted: 8 } } }
            - { name: staff, manual: true }
        privileges:
            post_links: learner
            create_group: learner
            hide_content: mentor
            pseudonym: mentor
    store: doctrine
    connection: default
    table_prefix: phil_trust_
    evaluation:
        activity_source: App\Trust\MemberActivity
        batch: 500
        schedule:
            enabled: true
            every: '1 day'
            time: '03:00'
    lock:
        factory: lock.factory
        ttl: 30
    pseudonyms:
        key: '%env(TRUST_PSEUDONYMS_KEY)%'
        privilege: pseudonym
    moderation:
        enabled: true
        privilege: hide_content
    privacy:
        enabled: true
    notifications:
        enabled: true
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `ladder` | `null` | L'échelle, au format de `TrustLadder::fromArray()` de `phil/trust-levels` : `levels` du niveau d'entrée vers le haut, `privileges`, `newcomer_period`, `grace`. `null` donne `TrustLadder::default()` : newcomer, basic, member, regular, et leader fixé à la main. Une échelle que la bibliothèque refuse arrête la construction du conteneur avec la raison de la bibliothèque. |
| `store` | `doctrine` | Où sont gardés les niveaux et les pseudonymes : `doctrine`, ou `memory` pour les tests, qui les oublie avec le processus. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `table_prefix` | `phil_trust_` | Le préfixe des tables `<prefix>member` et `<prefix>pseudonym` : une lettre minuscule, puis jusqu'à 39 lettres minuscules, chiffres ou `_`. |
| `evaluation.activity_source` | `null` | Le service, un `ActivitySourceInterface`, qui mesure les membres. Sans lui, les évaluations ne changent rien et une levée est refusée. |
| `evaluation.batch` | `500` | Le nombre de membres d'une page de la source d'activité, de 1 à 1 000. |
| `evaluation.schedule.enabled` | `false` | Enregistre l'horaire `phil_trust_levels`, avec symfony/scheduler installé. |
| `evaluation.schedule.every` | `1 day` | La période de l'évaluation de tous les membres : une durée relative positive, comme `12 hours`. |
| `evaluation.schedule.time` | `03:00` | L'heure UTC du jour, `HH:MM`, à laquelle le premier passage commence. |
| `lock.factory` | `lock.factory` | Le service, un `LockFactory` de Symfony, du verrou par membre. Quand il vaut `null`, ou que le service n'existe pas, les changements d'un membre s'exécutent sans verrou. |
| `lock.ttl` | `30` | Les secondes que dure un verrou quand son processus meurt avant de le libérer ; 1 au minimum. |
| `pseudonyms.key` | `null` | La clé d'au moins 32 octets avec laquelle les pseudonymes sont tirés. Lisez-la dans le coffre des secrets, ne l'écrivez jamais dans le fichier. Sans elle, le service `Pseudonyms` n'est pas enregistré. |
| `pseudonyms.privilege` | `pseudonym` | Le privilège qui ouvre les pseudonymes. |
| `moderation.enabled` | `true` | Donne à phil/moderation-bundle, s'il est installé, les membres de confiance pour masquer un contenu. |
| `moderation.privilege` | `hide_content` | Le privilège qui permet à un membre de masquer un contenu jusqu'à la révision de la modération. |
| `privacy.enabled` | `true` | Répond à l'exportation et à l'effacement de phil/privacy-bundle, s'il est installé, pour le magasin `doctrine`. |
| `notifications.enabled` | `true` | Dit à un membre, par phil/notifications-bundle quand son bundle est enregistré, que son niveau a monté ou baissé. |

Les privilèges sont des noms de 1 à 64 lettres minuscules, chiffres ou `_`, qui commencent par une lettre ; un
privilège que l'échelle n'ouvre pas n'est permis à personne.
