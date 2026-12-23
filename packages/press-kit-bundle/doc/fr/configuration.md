<!-- phil-dev source-sha256=6355d4ffbd0df48d139cb8351ac6eba418bf4599149cb8c28d2193e647af5255 -->
# Configuration

La configuration du bundle se trouve sous `phil_press_kit` :

```yaml
# config/packages/phil_press_kit.yaml
phil_press_kit:
    enabled: true
    store: doctrine
    connection: default
    table_prefix: phil_press_kit_
    template: '@PhilPressKit/page.html.twig'
    archive:
        max_bytes: 104857600
        headings:
            facts: Fiche
            contact: Relations de presse
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où les trousses sont gardées : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL de la table. |
| `table_prefix` | `phil_press_kit_` | Le préfixe de la table, `<prefix>kit` : une lettre minuscule puis jusqu'à 39 lettres minuscules, chiffres ou `_`. |
| `template` | `@PhilPressKit/page.html.twig` | Le gabarit de la page d'une trousse, qui la reçoit sous `press_kit` ; incluez `@PhilPressKit/kit.html.twig` dans une mise en page à vous. |
| `archive.max_bytes` | `104857600` | Le plus d'octets que les fichiers des médias d'une archive peuvent peser ensemble ; au-delà, l'archive répond une erreur. |
| `archive.headings` | `{}` | Les intertitres de `press-kit.md`, par section — `facts`, `description`, `history`, `features`, `logos`, `team`, `quotes`, `awards`, `links`, `contact` —, dans la langue des trousses. |

Une valeur dont le bundle ne peut rien faire — un magasin inconnu, un préfixe qui n'en est pas un, un gabarit vide,
une taille sous 1 octet, un intertitre d'une section inconnue — arrête la construction du conteneur.
