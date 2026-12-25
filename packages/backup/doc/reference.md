# API reference

Every type under `Phil\Backup\`. "Implemented" means implemented and covered by unit tests.

| Type | Role | State |
|---|---|---|
| `Backups` | constructor `(…, $allowUnencrypted = false, $requireSetManifest = true)`; `client()`, `directory()`, `create()`, `prune()`, `keepLatest()`, `find()`, `restore()`, `verify()` | Implemented |
| `Restoration` | `$mediaFiles`, `$removedFiles` | Implemented |
| `Verification` | `$restoredInto` (`?DatabaseIdentity`), `$mediaFiles` (`?int`), `$mediaInventory` (`?MediaInventory`) | Implemented |
| `Database\DatabaseIdentity` | `$platform`, `$host`, `$name`; `describe()`, `isFile()`, `typedName()` | Implemented |
| `Database\DatabaseClient` | `identity()`, `extension()`, `backup()`, `restore()`, `withDatabase()`, `check()` | Port; three clients |
| `Database\CommandRunner` | `find($candidates)`, `run($command, $environment, $input)` | Port |
| `Database\SqliteClient`, `MysqlClient`, `PostgresqlClient` | The client of each platform | Implemented |
| `Encryption\BackupKey` | `fromBase64()`, `generate()`, `toBase64()`, `$bytes` | Implemented |
| `Encryption\BackupCipher` | `__construct($key, $tightenOpenDirectory = true)`; `encrypt($source, $target, $manifest = null)`, `decrypt($source, $target)`, which gives the manifest back, each through a temporary file readable by its owner alone; `EXTENSION` | Implemented |
| `Encryption\BackupManifest` | `create($withMedia)`, the database file's of a new set; `of($component)`; `encode()`, `decode($bytes)`; `set`, `component`, `withMedia` | Implemented |
| `Encryption\BackupComponent` | `Database`, `Media`; `describe()` | Implemented |
| `Media\MediaArchive` | constructor `($directories, $requireManifest = false, $maxEntries = 1_000_000)`; `isEmpty()`, `write()`, `verify()`, `extract()`, `prune()` | Implemented |
| `Media\MediaInventory` | `$files`, `$vanished`, `$manifest`; `inventoried()` | Implemented |
| `Media\TarWriter` | `create()`, `addDirectory()`, `addFile()` (null for a file gone, else its SHA-256), `addStream()`, `close()`, `discard()` | Implemented |
| `Media\TarReader` | `read($visitor)`, the visitor given each entry, a copy function and a digest function | Implemented |
| `Media\TarEntry` | `$name`, `$directory`, `$mode`, `$size`, `$modified` | Implemented |
| `Storage\BackupDirectory` | `path()`, `newStem()`, `file()`, `temporary()`, `publish()`, `sets()`, `labelled()`, `latest()`, `set()`, `remove()`; `MEDIA`, `COPIES` | Implemented |
| `Storage\BackupSet` | `$stem`, `$time`, `$label`, `$database`, `$media`, `$copy`, `$mediaInventory` (only on the set `create()` returns); `isLabelled()`, `files()`, `isEncrypted($file)`, `compare()` | Implemented |
| `Rotation\RotationPolicy` | `$last`, `$daily`, `$weekly`, `$monthly`; `expired($sets)` | Implemented |
| `Restore\RestoreGuard` | `checkEnvironment()`, `check()`; `VARIABLE` | Implemented |
| `Exception\BackupError` | Interface of every exception of the library | Implemented |
| `Exception\BackupFailed` | `RuntimeException`; `missing()`, `failed()`, `because()` | Implemented |
| `Exception\InvalidBackupValue` | `InvalidArgumentException`; `because()` | Implemented |
| `Exception\RestoreRefused` | `RuntimeException`; `inProduction()`, `unconfirmed()`, `untyped()`, `mistyped()` | Implemented |
