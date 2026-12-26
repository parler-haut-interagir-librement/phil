<!-- phil-dev source-sha256=90f0b92edb88169e715b3f8e948a863b90ef58b6be3afbccb9923a9861b6bac7 -->
# Référence

Chaque type public du bundle, avec son rôle. Les types de la bibliothèque sont dans sa propre référence.

| Type | Rôle |
|---|---|
| `PhilSecretsRotationBundle` | Le bundle et sa configuration `phil_secrets_rotation`. |
| `Application\KeyRings` | Les anneaux de l'inventaire pour les services qui signent : `ring()`, `materials()`, `readingMaterials()`, `current()`. |
| `Application\SecretsAdvancer` | Avance les secrets un à un, un échec journalisé sans arrêter les autres. |
| `Application\Exception\EmptyStore` | Le magasin ne contient aucun anneau, et personne n'a dit que l'installation est neuve. |
| `Application\AdvanceSecrets` | Le message du calendrier quotidien ; il ne porte rien. |
| `Infrastructure\Console\AdvanceCommand` | `phil:secrets-rotation:advance`. |
| `Infrastructure\Console\RotateCommand` | `phil:secrets-rotation:rotate`. |
| `Infrastructure\Console\CompromiseCommand` | `phil:secrets-rotation:compromise`. |
| `Infrastructure\Console\StatusCommand` | `phil:secrets-rotation:status`. |
| `Integration\Mate\SecretsRotationCapabilities` | L'outil Mate `phil-secrets-rotation-status`. |
| `Infrastructure\Scheduler\SecretsRotationSchedule` | Le calendrier `phil_secrets_rotation`. |
| `Infrastructure\DependencyInjection\InventoryFactory` | Construit l'`Inventory` de la configuration. |
| `Infrastructure\Store\KeyRingDirectory` | Ouvre le `FileKeyRingStore` d'un dossier, créé pour son seul propriétaire. |
