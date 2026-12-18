<!-- phil-dev source-sha256=5edb0dee5042094a658d931331738d0cff6e61c809b6b1d63356377324853b97 -->
# Référence

Chaque type public du bundle, avec son rôle. Les types de la bibliothèque sont dans sa propre référence.

| Type | Rôle |
|---|---|
| `PhilSecretsRotationBundle` | Le bundle et sa configuration `phil_secrets_rotation`. |
| `Application\KeyRings` | Les anneaux de l'inventaire pour les services qui signent : `ring()`, `materials()`, `current()`. |
| `Application\SecretsAdvancer` | Avance les secrets un à un, un échec journalisé sans arrêter les autres. |
| `Application\AdvanceSecrets` | Le message du calendrier quotidien ; il ne porte rien. |
| `Infrastructure\Console\AdvanceCommand` | `phil:secrets-rotation:advance`. |
| `Infrastructure\Console\RotateCommand` | `phil:secrets-rotation:rotate`. |
| `Infrastructure\Console\CompromiseCommand` | `phil:secrets-rotation:compromise`. |
| `Infrastructure\Console\StatusCommand` | `phil:secrets-rotation:status`. |
| `Integration\Mate\SecretsRotationCapabilities` | L'outil Mate `phil-secrets-rotation-status`. |
| `Infrastructure\Scheduler\SecretsRotationSchedule` | Le calendrier `phil_secrets_rotation`. |
| `Infrastructure\DependencyInjection\InventoryFactory` | Construit l'`Inventory` de la configuration. |
| `Infrastructure\Store\KeyRingDirectory` | Ouvre le `FileKeyRingStore` d'un dossier, créé pour son seul propriétaire. |
