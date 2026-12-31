<!-- phil-dev source-sha256=72e695ca8e29f951d2454bd936560354d97d0f6b0ffd045a71c46eb3d958de8c -->
# Référence

Chaque type public du paquet, avec son rôle. Les classes de `Phil\ZipReader\Internal` peuvent changer à toute version.

| Type | Rôle |
|---|---|
| `ZipReader` | Ouvre une archive depuis un fichier, ou depuis ses octets. |
| `Limits` | Ce que la lecture d'une archive peut coûter. |
| `Archive` | Liste les fichiers, en lit un en entier ou par morceaux, et se ferme. |
| `Entry` | Un fichier tel que l'archive l'annonce : nom, position, tailles et somme de contrôle. |
| `EntryPath` | La règle d'un chemin sûr, avec `check()`, `isSafe()` et `isSystemFile()`. |
| `JsonValues` | Compte les valeurs de textes JSON avant leur décodage. |
| `Exception\ZipReaderException` | L'interface de chaque exception du paquet. |
| `Exception\ArchiveRefused`, `Exception\ArchiveProblem` | Une archive ou un fichier refusé, et pourquoi. |
| `Exception\ArchiveClosed` | Une lecture après `close()`. |
| `Exception\InvalidLimits` | Une limite sous 1. |
| `Exception\TemporaryFileFailed` | Le fichier temporaire d'`openString()` ne peut pas être écrit. |
