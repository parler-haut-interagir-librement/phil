<!-- phil-dev source-sha256=0f76923b3821cf7a89f842c5c18d14dc857ff058c16d4d02a0b6914a55171bfb -->
# Configuration

```yaml
# config/packages/phil_secrets_rotation.yaml
phil_secrets_rotation:
    # The directory of the key rings, created on first use for its owner only.
    directory: '%kernel.project_dir%/var/secrets-rotation'
    # A KeyRingStoreInterface service of the application, in place of the directory.
    store: null
    # The daily schedule phil_secrets_rotation, with symfony/scheduler.
    schedule: true
    secrets:
        remember-me:                      # 1 to 64 lower-case letters, digits, dots, dashes and underscores
            retirement: after             # immediately, after, after_rewrap or forever; required
            retirement_window: P90D       # with after, required; with after_rewrap, none by default
            max_age: P30D                 # null rotates on demand or on compromise only
            propagation: PT10M            # how long a staged key takes to reach every instance
            generator: bytes              # bytes or text (base64url)
            length: null                  # 32 bytes or 43 characters by default
            impact: 'Members signed in by a cookie older than 90 days sign in again.'
            placement: false              # true: a new key waits for a person to place it before it is staged
            testers: []                   # ids of KeyTesterInterface services
            rewrap: null                  # the id of a RewrapProgressInterface service, with after_rewrap
```

Les durées sont des durées ISO 8601, vérifiées à la lecture de la configuration. La bibliothèque vérifie le reste au
premier usage de l'inventaire : un âge maximal qui n'est pas positif, une longueur hors des bornes du générateur, un
impact de plus de 1 000 caractères.

## Services

| Service | Ce qu'il est |
|---|---|
| `Phil\SecretsRotation\Inventory` | Les secrets de la configuration, construits au premier usage |
| `Phil\SecretsRotation\Contract\KeyRingStoreInterface` | Le `FileKeyRingStore` de `directory`, ou un alias de `store` |
| `Phil\SecretsRotation\Rotator` | Sur l'inventaire, le magasin, le `clock` et, s'il y en a un, l'`event_dispatcher` |
| `Phil\SecretsRotationBundle\Application\KeyRings` | Public ; les matériaux d'un secret, pour les services qui signent |
| `Phil\SecretsRotationBundle\Application\SecretsAdvancer` | Avance les secrets un à un, journalise sur le canal `secrets_rotation` ; le gestionnaire d'`AdvanceSecrets` avec le calendrier |
| `Phil\SecretsRotationBundle\Infrastructure\Scheduler\SecretsRotationSchedule` | Avec `symfony/scheduler` et `schedule: true` ; le calendrier `phil_secrets_rotation` |
| Les quatre commandes | Avec `symfony/console` ; voir les [commandes](commands.md) |

Le `Rotator` distribue les événements de la bibliothèque, `KeyCreated`, `KeyStaged`, `KeyPromoted`, `KeyRetired` et
`SecretCompromised`, qui nomment un secret et des versions, jamais un matériau.

## Ce qui est journalisé

`SecretsAdvancer` journalise, sur le canal `secrets_rotation`, les étapes qu'un secret a franchies et la version qui
signe (`info`), une clé préparée qu'un testeur a refusée (`warning`), et un secret qui n'a pas pu avancer, par la classe
et le message de l'exception (`error`), jamais sa pile d'appels, dont les arguments pourraient contenir une clé. Une
exception venue d'ailleurs que de la bibliothèque est journalisée par sa classe et son endroit, sans son message. Un
magasin sans aucun anneau est une erreur (`error`) à chaque passage du calendrier. Rien n'est journalisé quand rien
n'était dû.
