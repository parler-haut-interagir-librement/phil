<!-- phil-dev source-sha256=075f60fa75574918d7e40e20cd32d1cdb4c18b59dd1f162c51c1124b3bedc99d -->
# Configuration

La configuration du bundle se trouve sous `phil_profiles` :

```yaml
# config/packages/phil_profiles.yaml
phil_profiles:
    store: doctrine
    entity_manager: default
    name_history: 20
    fields:
        city: { type: line, max_length: 80, filterable: true }
        website: { type: url, default_audience: public }
        level: { type: choice, choices: [beginner, expert], filterable: true }
        about_work: { type: text, max_length: 2000 }
    access: ~
    user_blocks: Phil\UserBlocks\UserBlocks
    link_verification:
        enabled: true
        checker: ~
        http_client: http_client
        user_agent: 'profiles-bundle link verification'
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où les profils sont gardés : `doctrine`, ou `memory` pour les tests. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine des tables. |
| `name_history` | `20` | Les noms qu'un membre a quittés et que l'historique garde pour les modérateurs, de 1 à 100. |
| `fields` | `{}` | Les champs qu'offre chaque profil, par nom, dans l'ordre de la page ; cinquante au plus. |
| `fields.*.type` | `line` | `line`, `text`, `url` ou `choice`. |
| `fields.*.max_length` | `120` | La plus longue valeur : des caractères pour une ligne, des octets pour un texte, jusqu'à 255 pour une ligne et 5 000 pour un texte. Une adresse compte 255 caractères au plus quoi que dise cette option ; un choix l'ignore. |
| `fields.*.choices` | `[]` | Les valeurs d'un choix, chacune un nom en minuscules, 100 au plus ; un choix en liste une au moins. |
| `fields.*.filterable` | `false` | Si l'annuaire filtre sur le champ ; une ligne ou un choix seulement. |
| `fields.*.default_audience` | `members` | Qui voit une valeur à laquelle son membre ne donne aucune audience : `public`, `members` ou `only_me`. |
| `access` | `null` | Un service qui implémente `ProfileAccessInterface` et cache un profil à un lecteur au-delà de son audience ; il remplace `user_blocks`. |
| `user_blocks` | `null` | Un service `Phil\UserBlocks\UserBlocks` dont les blocages cachent un profil aux membres bloqués ; sans lui et sans `access`, aucun profil n'est caché au-delà de son audience. |
| `link_verification.enabled` | `false` | Enregistre `LinkVerifier`. |
| `link_verification.checker` | `null` | Un service qui implémente `LinkCheckerInterface` ; le vérificateur HTTP du bundle quand la valeur est nulle. |
| `link_verification.http_client` | `http_client` | Le client HTTP que le vérificateur du bundle enveloppe dans `NoPrivateNetworkHttpClient`. |
| `link_verification.user_agent` | `profiles-bundle link verification` | Le `User-Agent` des requêtes. |

Un nom de champ, comme un choix, est une lettre minuscule suivie d'au plus 63 lettres minuscules, chiffres ou `_`.

Les événements vont au service `event_dispatcher` quand l'application en a un, et nulle part sinon.
