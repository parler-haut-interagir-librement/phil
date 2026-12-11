<!-- phil-dev source-sha256=670cab6283f219f84942b0609350fcbd3f2b72e7340fc773dbc395fed55b976d -->
# Configuration

La configuration du bundle vit sous `phil_matchmaking` :

```yaml
# config/packages/phil_matchmaking.yaml
phil_matchmaking:
    kind: partners
    store: doctrine
    connection: default
    table_prefix: phil_matchmaking_
    lifetime_days: 30
    reminder_days: 3
    extension_days: 30
    max_extensions: 3
    moderation: after_publication
    reports_to_hide: 3
    minimum_age: ~
    max_open_responses: 100
    participation: guardian_consent
    guardian_feature: matchmaking
    default_acceptance: application
    answer_days: 7
    response_time: false
    contact_secret: '%kernel.secret%'
    contact_url: 'https://example.com/contact'
    contact_code_minutes: 15
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `kind` | `partners` | La sorte d'annonce qu'est une recherche de partenaires ; segments ASCII en minuscules. |
| `store` | `service` | `service` : les `PartnerListings`, `ResponseRecords`, `ResponseStore` et `ContactExchanges` de l'application ; `doctrine` : quatre tables Doctrine DBAL ; `memory` : les magasins en mémoire, pour les tests. |
| `connection` | `default` | Avec `doctrine`, la connexion Doctrine DBAL des tables. |
| `table_prefix` | `phil_matchmaking_` | Avec `doctrine`, le préfixe de `<prefix>listing`, `<prefix>response`, `<prefix>response_record` et `<prefix>contact_exchange` : une lettre minuscule puis jusqu'à 39 lettres minuscules, chiffres ou `_`. |
| `lifetime_days` | `30` | Combien de temps une recherche reste publiée, de 1 à 365 jours. |
| `reminder_days` | `3` | Combien de jours avant son expiration son auteur reçoit un rappel ; `0` pour aucun rappel ; moins que la durée de vie. |
| `extension_days` | `30` | Combien de jours ajoute une prolongation, de 1 à 365. |
| `max_extensions` | `3` | Combien de fois une recherche peut être prolongée, de 0 à 52. |
| `moderation` | `after_publication` | `before_publication` : un modérateur approuve chaque recherche avant qu'elle paraisse. |
| `reports_to_hide` | `3` | Combien de signalements de membres distincts cachent une recherche jusqu'à la décision d'un modérateur, de 1 à 100. |
| `minimum_age` | `null` | L'âge le plus jeune qui peut répondre à toute recherche, de 0 à 120 ; une recherche peut en demander un plus élevé. |
| `max_open_responses` | `100` | Combien de réponses en attente et acceptées prend une recherche, de 1 à 10 000. |
| `participation` | `guardian_consent` | `guardian_consent` : un mineur participe une fois qu'un tuteur a consenti ; `adults_only` : un membre d'âge connu au moins égal à `adult_age`. |
| `guardian_feature` | `matchmaking` | La fonction de `phil/guardian-consent` à laquelle un tuteur consent. |
| `adult_age` | `18` | Avec `adults_only`, l'âge le plus jeune qui participe, de 18 à 120. |
| `default_acceptance` | `application` | Comment une recherche dont l'auteur n'a choisi aucun mode prend ses réponses : `application` ou `instant`. |
| `answer_days` | `7` | Combien de jours un auteur a pour répondre à une candidature avant qu'elle échoie, de 1 à 30. |
| `response_time` | `false` | `true` : montre le temps de réponse des auteurs qui l'ont choisi par le `ResponseTimeOptIns` de l'application. |
| `contact_secret` | `%kernel.secret%` | Le secret sous lequel les codes QR qui offrent un contact sont signés, 16 octets au moins ; les codes sont signés sous une clé qui en est dérivée, jamais sous le secret lui-même. |
| `contact_url` | `/matchmaking/contact` | La page de l'application qui lit un code scanné : un chemin absolu, ou une adresse http(s) d'au plus 255 octets, sans requête ni fragment. Avec une adresse, l'appareil photo d'un téléphone ouvre la page. |
| `contact_code_minutes` | `15` | Combien de temps un tel code fonctionne, de 1 à 1 440 minutes. |

Une borne hors limites échoue à la construction du conteneur, pas à la première requête.

## Le magasin Doctrine

Avec `store: doctrine`, le bundle garde ses données dans quatre tables de la connexion, ajoutées au schéma que l'ORM
génère quand `doctrine/orm` est installé, pour que `doctrine:migrations:diff` les crée. Les instants sont gardés en
UTC, à la seconde. Sous MySQL et MariaDB, les identifiants se comparent octet par octet (`utf8mb4_bin`). Le rôle de
l'application a besoin de `SELECT`, `INSERT`, `UPDATE` et `DELETE` sur les quatre tables.
