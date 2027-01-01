<!-- phil-dev source-sha256=e615616ed852b0e6961a6c8c1b994af27dde8ed9b3886454928b1485c4b037e8 -->
# Configuration

Chaque option de `phil_identity_provider_discord`, avec sa valeur par défaut.

```yaml
phil_identity_provider_discord:
    enabled: true
    client_id: ~  # required
    client_secret: ~  # required
    profile: false
    attempt_lifetime: 600
    http_client: ~
    clock: clock
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle. |
| `client_id` | obligatoire | L'identifiant de l'application chez Discord. |
| `client_secret` | obligatoire | Son secret, lu dans les secrets de Symfony. |
| `profile` | `false` | Si le nom de la personne est remis au bundle. |
| `attempt_lifetime` | `600` | Les secondes pendant lesquelles une connexion attend que Discord renvoie la personne, de 60 à 3600. |
| `http_client` | aucun | Le client HTTP avec lequel Discord est appelé ; phil/safe-http l'enveloppe, et apporte le sien par défaut. |
| `clock` | `clock` | L'horloge PSR-20 des vérifications de temps. |
