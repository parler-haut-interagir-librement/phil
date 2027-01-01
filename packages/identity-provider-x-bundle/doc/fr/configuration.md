<!-- phil-dev source-sha256=d03b3ccb12462ccbb0306bf429177c527c7e5711dff50498e1cd4f74740b4fbd -->
# Configuration

Chaque option de `phil_identity_provider_x`, avec sa valeur par défaut.

```yaml
phil_identity_provider_x:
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
| `client_id` | obligatoire | L'identifiant de l'application chez X. |
| `client_secret` | obligatoire | Son secret, lu dans les secrets de Symfony. |
| `profile` | `false` | Si le nom de la personne est remis au bundle. |
| `attempt_lifetime` | `600` | Les secondes pendant lesquelles une connexion attend que X renvoie la personne, de 60 à 3600. |
| `http_client` | aucun | Le client HTTP avec lequel X est appelé ; phil/safe-http l'enveloppe, et apporte le sien par défaut. |
| `clock` | `clock` | L'horloge PSR-20 des vérifications de temps. |
