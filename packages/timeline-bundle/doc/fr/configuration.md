<!-- phil-dev source-sha256=6c7395471622ef9f24210a2e6eee672923a5b46730a666a0bd3fa65e15d9e0f2 -->
# Configuration

La configuration du bundle se trouve sous `phil_timeline` :

```yaml
# config/packages/phil_timeline.yaml
phil_timeline:
    enabled: true
    store: doctrine
    connection: default
    table_prefix: phil_timeline_
    chronicle: true
    timelines:
        career:
            title: 'Career'
            sources: [entered, talks]
            max_entries: 500
            threads:
                work: 'Work'
                talks: 'Talks'
            eras:
                - { id: studies, title: 'Studies', start: '1994', end: '1999' }
                - { id: freelance, title: 'Freelance', start: '2012-04', end: ~, thread: work }
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `none` | Où sont gardées les entrées saisies à la main : `doctrine`, `memory` pour les tests, ou `none` quand chaque ligne du temps ne lit que des sources de l'application. |
| `connection` | `default` | La connexion DBAL du magasin `doctrine`. |
| `table_prefix` | `phil_timeline_` | Le préfixe de la table du magasin `doctrine` : une lettre minuscule, puis jusqu'à 39 lettres minuscules, chiffres ou `_`. |
| `chronicle` | `false` | Enregistre la vue chronique et ses fonctions Twig. |
| `timelines` | `{}` | Les lignes du temps, par nom : une lettre minuscule, puis jusqu'à 63 lettres minuscules, chiffres, `_` ou `-`. |

Chaque ligne du temps :

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `title` | obligatoire | Son titre, l'intertitre de ses gabarits. |
| `sources` | `[entered]` | Les noms des sources d'où viennent ses entrées, dans l'ordre ; `entered` est celle du magasin. |
| `max_entries` | `500` | Le nombre maximal d'entrées qu'elle montre, de 1 à 10 000 ; chaque source est lue jusqu'à une entrée de plus. |
| `threads` | `{}` | Ses fils, identifiant et libellé, dans l'ordre où ils sont montrés. |
| `eras` | `[]` | Ses ères : `id`, `title`, `start`, `end` (`~` tant qu'elle dure) et `thread` (`~` pour tous les fils). |

Le début et la fin d'une ère sont des dates dans la notation de [Dates](dates.md).

## Ce qui arrête la construction

La configuration est lue à la construction du conteneur : une erreur arrête la construction plutôt que la première page
qui montre une ligne du temps. Sont refusés un nom, un titre ou un identifiant hors de sa règle, une date que la
notation ne lit pas, une ère qui finit avant de commencer ou qui nomme un fil que sa ligne du temps n'a pas, un fil ou
une ère nommé deux fois, un mauvais préfixe, et une ligne du temps qui lit `entered` quand `store` vaut `none`.
