<!-- phil-dev source-sha256=f77f28c28454b5e5fd85e94f20ad41fe7f67cd028112ac3bdcc7944e4cdd283b -->
# Configuration

Chaque option de `phil_identity_provider_facebook`, avec sa valeur par défaut.

```yaml
phil_identity_provider_facebook:
    enabled: true
    client_id: ~  # required
    client_secret: ~  # required
    profile: false
    attempt_lifetime: 600
    clock: clock
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle. |
| `client_id` | obligatoire | L'identifiant de l'application chez Facebook. |
| `client_secret` | obligatoire | Son secret, lu dans les secrets de Symfony. |
| `profile` | `false` | Si le nom de la personne est remis au bundle. |
| `attempt_lifetime` | `600` | Les secondes pendant lesquelles une connexion attend que Facebook renvoie la personne, de 60 à 3600. |
| `clock` | `clock` | L'horloge PSR-20 des vérifications de temps. |

Aucune option ne donne de client HTTP : voir l'[installation](installation.md#lapplication-chez-facebook).
