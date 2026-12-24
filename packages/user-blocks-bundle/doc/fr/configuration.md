<!-- phil-dev source-sha256=928cd359c32b0125dbfde8c0f80640bb57dbe9fa6e4ff420aa66844e034b5955 -->
# Configuration

Chaque option de `phil_user_blocks`, avec sa valeur par défaut :

```yaml
phil_user_blocks:
    enabled: true
    store: doctrine               # or memory, for tests
    connection: default           # the Doctrine DBAL connection of the tables
    table_prefix: phil_user_blocks_
    purge:
        schedule:
            enabled: false
            every: '1 day'
            time: '04:00'         # UTC
    instance:
        enabled: true             # the measures of the instance count
    settings:
        enabled: false            # the member's settings page
        layout: '@PhilUserBlocks/layout.html.twig'
        current_member: null      # the user identifier of the security token
    privacy:
        enabled: true
```

| Option | Par défaut | Sens |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle ; `false` n'en inscrit aucun. |
| `store` | `doctrine` | Où sont gardés les mesures et les filtres de mots : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables, `doctrine.dbal.<name>_connection`. |
| `table_prefix` | `phil_user_blocks_` | Le préfixe de `<prefix>restriction` et de `<prefix>filter` : une lettre minuscule, puis jusqu'à 39 lettres minuscules, chiffres ou `_`. |
| `purge.schedule.enabled` | `false` | Purge les mesures et les filtres finis selon l'horaire `phil_user_blocks`, avec symfony/scheduler. `schedule: true` le met en marche avec les valeurs par défaut. |
| `purge.schedule.every` | `1 day` | La période de la purge, un temps relatif positif comme `6 hours`. |
| `purge.schedule.time` | `04:00` | L'heure UTC du jour, `HH:MM`, où commence la première exécution. |
| `instance.enabled` | `true` | Compte les [mesures de l'instance](instance.md), gardées dans le même magasin, comme des mesures que tient chaque membre, sauf s'il en lève une. |
| `settings.enabled` | `false` | Inscrit la [page de réglages](settings.md) du membre ; elle demande SecurityBundle et TwigBundle. |
| `settings.layout` | `@PhilUserBlocks/layout.html.twig` | Le gabarit que la page étend, en remplissant ses blocs `title` et `main`. |
| `settings.current_member` | `null` | Le service, un `CurrentMemberInterface`, qui nomme le membre connecté ; `null` prend l'identifiant d'utilisateur du jeton de sécurité. |
| `privacy.enabled` | `true` | Répond à l'export et à l'effacement de phil/privacy-bundle, quand il est installé et que le magasin est `doctrine`. |

Une valeur fautive — un magasin inconnu, un préfixe avec une majuscule, une période qui n'avance pas le temps, une heure
hors de la journée — arrête la construction du conteneur, pas la première requête.

Les limites de la librairie ne sont pas des options : 10 000 mesures et 50 filtres de mots par membre, 1 000
destinataires par avis vérifiés à la fois, comme `phil/user-blocks` les fixe.

## Tests

```yaml
# config/packages/test/phil_user_blocks.yaml
phil_user_blocks:
    store: memory
```

Le magasin `memory` garde tout dans le processus : un worker le partagerait entre les requêtes, ne l'employez donc
jamais en production.
