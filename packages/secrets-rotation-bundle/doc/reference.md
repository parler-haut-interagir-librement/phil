# Reference

Every public type of the bundle, with its role. The library's own types are in its reference.

| Type | Role |
|---|---|
| `PhilSecretsRotationBundle` | The bundle and its configuration `phil_secrets_rotation`. |
| `Application\KeyRings` | The rings of the inventory for the services that sign: `ring()`, `materials()`, `readingMaterials()`, `current()`. |
| `Application\SecretsAdvancer` | Advances secrets one by one, a failure logged without stopping the others. |
| `Application\Exception\EmptyStore` | The store holds no ring at all, and nobody said the installation is new. |
| `Application\AdvanceSecrets` | The message of the daily schedule; it carries nothing. |
| `Infrastructure\Console\AdvanceCommand` | `phil:secrets-rotation:advance`. |
| `Infrastructure\Console\RotateCommand` | `phil:secrets-rotation:rotate`. |
| `Infrastructure\Console\CompromiseCommand` | `phil:secrets-rotation:compromise`. |
| `Infrastructure\Console\StatusCommand` | `phil:secrets-rotation:status`. |
| `Integration\Mate\SecretsRotationCapabilities` | The Mate tool `phil-secrets-rotation-status`. |
| `Infrastructure\Scheduler\SecretsRotationSchedule` | The schedule `phil_secrets_rotation`. |
| `Infrastructure\DependencyInjection\InventoryFactory` | Builds the `Inventory` of the configuration. |
| `Infrastructure\Store\KeyRingDirectory` | Opens the `FileKeyRingStore` of a directory, created for its owner only. |
