<!-- phil-dev source-sha256=36d53dc268a3bc74c58d1af717293650619496f90641d17901c4b98256e22f12 -->
# Configuration

```yaml
# config/packages/phil_milestones.yaml
phil_milestones:
    goals:
        pledges:
            counter: amount
            milestones:
                - { id: first-thousand, threshold: 100000, label: 'A thousand dollars' }
                - { id: secret-chapter, threshold: 250000, visibility: hidden, reward_term: until_close }
                - { id: printed-book, threshold: 500000, unlock: by_administration }
            count:
                - { event: App\Event\OrderPaid }
                - { event: App\Event\OrderRefunded }
        launch-week:
            counter: day
            start: '2026-12-01 00:00'
            timezone: America/Toronto
            milestones:
                - { id: day-three, threshold: 3 }
                - { id: last-day, threshold: 7 }
```

## `goals`

Les objectifs, par identifiant : une lettre minuscule ou un chiffre, puis jusqu'à 63 lettres minuscules, chiffres, `-`
ou `_`. La configuration définit jusqu'à 1 000 objectifs ; un objectif mal défini fait échouer la construction du
conteneur.

| Option | Défaut | Sens |
|---|---|---|
| `counter` | requise | Ce que compte le compteur : `amount` dans la plus petite unité d'une devise, `people`, `day` de l'objectif depuis son début, ou une valeur `entered` saisie à la main. |
| `start` | `null` | Le premier instant d'un objectif qui compte des jours, lu dans `timezone` ; un tel objectif en demande un, et aucun autre objectif n'en prend. |
| `timezone` | `UTC` | Le fuseau horaire de `start`, dont les minuits commencent les jours. |
| `milestones` | requise | Les paliers, 1 à 200, dans n'importe quel ordre : ils sont triés par seuil. |
| `count` | `[]` | Les événements de l'application qui comptent vers l'objectif ; un objectif qui compte des jours n'en prend aucun. |

## `goals.*.milestones`

| Option | Défaut | Sens |
|---|---|---|
| `id` | requise | L'identifiant du palier, unique dans l'objectif, de la même forme que celui d'un objectif. |
| `threshold` | requise | La valeur du compteur qui atteint le palier, 1 ou plus. |
| `unlock` | `automatic` | `automatic` quand le compteur l'atteint, ou `by_administration`. |
| `visibility` | `published` | `published`, ou `hidden` jusqu'à son déblocage. |
| `reward_term` | `kept` | Si sa récompense est gardée (`kept`) après la fermeture de l'objectif, ou dure jusqu'à la fermeture (`until_close`). |
| `label` | `null` | Les mots affichés pour le palier, de 1 à 200 caractères ; son identifiant s'il est omis. |

## `goals.*.count`

| Option | Défaut | Sens |
|---|---|---|
| `event` | requise | La classe de l'événement, exactement : une sous-classe se branche à part. |
| `by` | `1` | Ce que chaque événement ajoute, de -1 000 000 000 à 1 000 000 000, sous 0 pour retirer ; un événement qui implémente `CountsTowardGoalsInterface` le dit lui-même. |

Le bundle écoute chaque classe branchée sur le répartiteur d'événements. Voir [Objectifs et comptes](goals.md).
