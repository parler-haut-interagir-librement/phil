# Reference

Every public type of the package, with its role. The classes of `Phil\ZipReader\Internal` may change at any version.

| Type | Role |
|---|---|
| `ZipReader` | Opens an archive from a file, or from its bytes. |
| `Limits` | What an archive may cost to read. |
| `Archive` | Lists the files, reads one whole or in pieces, and closes. |
| `Entry` | A file as the archive announces it: name, position, sizes and checksum. |
| `EntryPath` | The rule of a safe path, with `check()`, `isSafe()` and `isSystemFile()`. |
| `JsonValues` | Counts the values of JSON texts before they are decoded. |
| `Exception\ZipReaderException` | The interface of every exception of the package. |
| `Exception\ArchiveRefused`, `Exception\ArchiveProblem` | An archive or a file refused, and why. |
| `Exception\ArchiveClosed` | A reading after `close()`. |
| `Exception\InvalidLimits` | A limit below 1. |
| `Exception\TemporaryFileFailed` | The temporary file of `openString()` cannot be written. |
