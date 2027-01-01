<!-- phil-dev source-sha256=12c9abdf41125a64996d1b3dab6262fb2eee68f72fa674f7a870a6c9dc0b5ab8 -->
# Configuration

Chaque option de `phil_identity_provider_microsoft`, avec sa valeur par défaut.

```yaml
phil_identity_provider_microsoft:
    enabled: true
    client_id: ~  # required
    client_secret: ~  # required
    tenant: common
    profile: false
    prompt: select_account
    attempt_lifetime: 600
    clock_skew: 60
    http_client: ~
    cache_pool: cache.app
    clock: clock
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle. |
| `client_id` | obligatoire | L'identifiant de l'application chez Microsoft. |
| `client_secret` | obligatoire | Son secret, lu dans les secrets de Symfony. |
| `tenant` | `common` | Les comptes de qui se connectent : `common` pour tout compte Microsoft, `organizations` pour les comptes professionnels et scolaires, `consumers` pour les comptes personnels, ou l'identifiant d'un locataire, un GUID en minuscules. L'inscription chez Microsoft doit les accepter aussi. |
| `profile` | `false` | Si le nom de la personne est remis au bundle. |
| `prompt` | `select_account` | Le `prompt` envoyé à Microsoft : `login`, `consent`, `select_account`, ou `~` pour n'en envoyer aucun. |
| `attempt_lifetime` | `600` | Les secondes pendant lesquelles une connexion attend que Microsoft renvoie la personne, de 60 à 3600. |
| `clock_skew` | `60` | Les secondes d'écart permises entre l'horloge de Microsoft et celle de l'application, de 0 à 300. |
| `http_client` | aucun | Le client HTTP avec lequel Microsoft est appelé ; phil/safe-http l'enveloppe, et apporte le sien par défaut. |
| `cache_pool` | `cache.app` | Le bassin de cache du document de découverte de Microsoft, gardé 24 heures, et de ses clés, gardées aussi longtemps que Microsoft le dit. |
| `clock` | `clock` | L'horloge PSR-20 des vérifications de temps. |

Tant que le document ou les clés de Microsoft ne peuvent pas être relus après leur expiration, les connexions avec
Microsoft sont refusées ; les autres façons de se connecter ne sont pas touchées.
