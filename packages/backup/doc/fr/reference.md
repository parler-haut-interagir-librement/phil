<!-- phil-dev source-sha256=e7ad1d0d0277088f0ed98f01d66ce4f8cab1e701e9cc64fdfe7cf6da3de4e0b1 -->
# Référence de l'API

Chaque type sous `Phil\Backup\`. « Implémenté » signifie implémenté et couvert par des tests unitaires.

| Type | Rôle | État |
|---|---|---|
| `Backups` | constructeur `(…, $allowUnencrypted = false, $requireSetManifest = true)` ; `client()`, `directory()`, `create()`, `prune()`, `keepLatest()`, `find()`, `restore()`, `verify()` | Implémenté |
| `Restoration` | `$mediaFiles`, `$removedFiles` | Implémenté |
| `Verification` | `$restoredInto` (`?DatabaseIdentity`), `$mediaFiles` (`?int`), `$mediaInventory` (`?MediaInventory`) | Implémenté |
| `Database\DatabaseIdentity` | `$platform`, `$host`, `$name` ; `describe()`, `isFile()`, `typedName()` | Implémenté |
| `Database\DatabaseClient` | `identity()`, `extension()`, `backup()`, `restore()`, `withDatabase()`, `check()` | Port ; trois clients |
| `Database\CommandRunner` | `find($candidates)`, `run($command, $environment, $input)` | Port |
| `Database\SqliteClient`, `MysqlClient`, `PostgresqlClient` | Le client de chaque plateforme | Implémenté |
| `Encryption\BackupKey` | `fromBase64()`, `generate()`, `toBase64()`, `$bytes` | Implémenté |
| `Encryption\BackupCipher` | `__construct($key, $tightenOpenDirectory = true)` ; `encrypt($source, $target, $manifest = null)`, `decrypt($source, $target)`, qui rend le manifeste, chacun par un fichier temporaire lisible par son seul propriétaire ; `EXTENSION` | Implémenté |
| `Encryption\BackupManifest` | `create($withMedia)`, celui du fichier de base de données d'un nouveau jeu ; `of($component)` ; `encode()`, `decode($bytes)` ; `set`, `component`, `withMedia` | Implémenté |
| `Encryption\BackupComponent` | `Database`, `Media` ; `describe()` | Implémenté |
| `Media\MediaArchive` | constructeur `($directories, $requireManifest = false, $maxEntries = 1_000_000)` ; `isEmpty()`, `write()`, `verify()`, `extract()`, `prune()` | Implémenté |
| `Media\MediaInventory` | `$files`, `$vanished`, `$manifest` ; `inventoried()` | Implémenté |
| `Media\TarWriter` | `create()`, `addDirectory()`, `addFile()` (null pour un fichier disparu, sinon son SHA-256), `addStream()`, `close()`, `discard()` | Implémenté |
| `Media\TarReader` | `read($visitor)`, le visiteur recevant chaque entrée, une fonction de copie et une fonction d'empreinte | Implémenté |
| `Media\TarEntry` | `$name`, `$directory`, `$mode`, `$size`, `$modified` | Implémenté |
| `Storage\BackupDirectory` | `path()`, `newStem()`, `file()`, `temporary()`, `publish()`, `sets()`, `labelled()`, `latest()`, `set()`, `remove()` ; `MEDIA`, `COPIES` | Implémenté |
| `Storage\BackupSet` | `$stem`, `$time`, `$label`, `$database`, `$media`, `$copy`, `$mediaInventory` (seulement sur le jeu que retourne `create()`) ; `isLabelled()`, `files()`, `isEncrypted($file)`, `compare()` | Implémenté |
| `Rotation\RotationPolicy` | `$last`, `$daily`, `$weekly`, `$monthly` ; `expired($sets)` | Implémenté |
| `Restore\RestoreGuard` | `checkEnvironment()`, `check()` ; `VARIABLE` | Implémenté |
| `Exception\BackupError` | Interface de chaque exception de la bibliothèque | Implémenté |
| `Exception\BackupFailed` | `RuntimeException` ; `missing()`, `failed()`, `because()` | Implémenté |
| `Exception\InvalidBackupValue` | `InvalidArgumentException` ; `because()` | Implémenté |
| `Exception\RestoreRefused` | `RuntimeException` ; `inProduction()`, `unconfirmed()`, `untyped()`, `mistyped()` | Implémenté |
