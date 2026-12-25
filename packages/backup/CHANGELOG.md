# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/backup` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.0-alpha.

### Fixed

- A backup is on the disk before it takes its name: `BackupDirectory::publish()` synchronizes the temporary file, then
  the directory on the systems that can. After a power failure, a named backup could be empty, and the rotation then
  removed the good one. A content the disk does not take fails the backup.
- `TarWriter::close()` fails when the last bytes of the archive cannot be written, on a full disk for instance, and
  leaves the archive already in place. The failure was ignored and the file cut short took the path.

### Security

- A restored media file is whole, or the one in place stays. A copy that the disk did not take whole, or from an archive
  cut short meanwhile, took the path of the file before the failure showed at the next header.
- `MediaArchive::extract()` extracts the archive it verified, opened once: it opened the file a second time, so an archive
  put in its place meanwhile was written without being checked. `TarReader` opens its archive when it is built, and
  refuses there one that cannot be read. A file written over in place is not covered: keep the backups where only the
  application writes.
- An entry announced longer than what is left of the archive is refused before anything of it is copied.
- A media archive holds `maxEntries` files and directories, 1,000,000 by default, the last argument of `MediaArchive`:
  verifying one costs memory for each, so an archive of tiny entries could exhaust it. One over it is neither read nor
  written: raise it for more media files than that.
- **Break.** `Backups` takes `requireSetManifest`, true by default: `restore()` and `verify()` refuse an encrypted file
  without the manifest of its set, written before 0.3. Two such files renamed from two sets were restored together, which
  nothing could tell. Pass `requireSetManifest: false` while the rotation still keeps such sets.

## 0.3.0-alpha - 2026-12-16

### Security

- The files of an encrypted set are bound to each other: each is encrypted with a `BackupManifest`, authenticated with
  every chunk, that states the set's random identifier, the file's role and whether the set holds a media archive.
  `restore()` and `verify()` refuse, before anything is written, a media archive in the place of the database file or
  the other way round, a database file and a media archive of two sets, and a set whose media archive is gone, unless
  its database is restored alone with `media: false`. Anyone able to write to the backup storage could rename files
  so that a restore paired a dump with another set's archive, or skipped its media without a word. Files encrypted
  before, without a manifest, are read only beside one another.
- A restored media file is written to a temporary file of its directory, readable by its owner alone, given its mode,
  which is checked, then renamed to its path in one step. It was written in place with the process's default mode
  before its own was given, so that other users of the machine could read a private file while it was restored; a
  file system that ignores the mode now fails the restore instead of leaving the file open.
- The restore keeps the restrictions of the media directories: the named directory is archived with its own mode
  instead of `0755`, a directory the restore creates is created readable by its owner alone then given its archived
  mode, and one that exists is narrowed to that mode, never widened. Directories were created `0755` whatever they
  were, so that a private directory became readable by every user of the machine.

### Added

- `BackupManifest` and `BackupComponent`: `BackupCipher::encrypt()` takes a manifest as its third argument and writes
  it in format version 3; `decrypt()` gives it back, null for a file of version 1 or 2.

## 0.2.0-alpha - 2026-12-11

### Added

- A media archive ends with its manifest, `.phil-manifest`: the SHA-256 of every file by path, and the path of every
  file removed after its directory was listed (VA35). `MediaArchive::verify()`, and so `extract()`, a restore and a
  restore test, compare the files the archive holds with it before anything is written, and refuse an archive that does
  not match, naming each path with its reason: missing from the archive, not in the manifest, different from it,
  listed twice, or archived though it vanished. A file replaced by another of the same size no longer passes. An
  archive written by an earlier release, without a manifest, is still read.
- A media file removed while the archive is written is left out and noted with its path instead of failing the backup
  (VA34): `write()` and `verify()` give a `MediaInventory` (`files`, `vanished`, `inventoried()`), which
  `BackupSet::$mediaInventory` gives for the set `create()` returns and `Verification::$mediaInventory` at the restore
  test. A file still there that cannot be read fails the backup with its own message,
  `The media file … is there but cannot be read.`
- A media directory removed while the archive is written, between the listing of its parent and its own, is left out
  and noted the same way, its path ending with a slash, `vanished uploads/2025/`, instead of failing the backup; it
  counts for no file in `inventoried()`. Each directory is listed before it is archived, so the archive never holds a
  directory that vanished. A configured directory removed before it is listed is archived empty.
- `MediaArchive` takes `requireManifest` as its second argument, false by default: true, `verify()`, `extract()`, a
  restore and a restore test refuse an archive written before manifests, which cannot show that no file was replaced
  or removed.
- `TarWriter::addFile()` and the new `addStream()` give the SHA-256 of the content written, read back from the archive;
  `TarReader::read()` gives its visitor a digest function too, and its copy function also copies into a stream.

### Changed

- `MediaArchive::write()` and `verify()` give a `MediaInventory` instead of the number of files, which is its `files`.
  `TarWriter::addFile()` gives null for a source that no longer exists, instead of failing.
- An encrypted backup names its algorithm: format version 2 adds, after the version, a byte of `BackupAlgorithm`, `1`
  for libsodium's secret stream, authenticated with every chunk (DM-1, cryptographic agility). A later algorithm, such
  as a hybrid post-quantum one, becomes a new case rather than a new guess. A file of an unknown algorithm is refused
  with `… is encrypted with an algorithm this version does not read.` Files of version 1 still decrypt; files of
  version 2 do not decrypt with an earlier release.
- The alias of the `main` branch is `0.2.x-dev`, the minor version these changes open, so that the packages that
  require 0.2 install beside the main branch.

## 0.1.6-alpha - 2026-12-08

### Security

- On a file system without hard links, `BackupDirectory::publish()` no longer lets two backups of one name overwrite
  each other: it checked that the name was free, then renamed the temporary file, and a backup published between the
  two was replaced. The name is now claimed first by an empty file created only when no file has it, which the
  temporary file then replaces; the second backup fails, and a failure leaves no claim behind.

## 0.1.5-alpha - 2026-11-29

### Security

- `MediaArchive::extract()` clears the write bit for other users, and the setuid, setgid and sticky bits, of every
  file it restores, whatever mode the archive holds: a crafted or careless archive no longer leaves a file anyone on
  the machine can rewrite.

## 0.1.4-alpha - 2026-11-24

### Added

- The [rotation guide](doc/rotation.md#labelled-sets-and-their-retention) gives labelled sets a retention period, by
  count or by age, and says that a copy labelled `anonymized` is still personal information; it also says that
  `Backups` takes no lock, and when an application needs one.

### Changed

- `MediaArchive::verify()`, and so `extract()` and `Backups::verify()`, refuse an archive that holds a path twice —
  two files, two directories, a file and a directory of the same place, or one place under two media names —, which
  `TarWriter` never writes and a restore would settle by keeping whichever came last.

## 0.1.3-alpha - 2026-11-20

Restoring a tar archive never creates a directory outside its media directory.

### Changed

- `MediaArchive::verify()`, `extract()` and `prune()` refuse an archive path holding a backslash, or a segment that
  opens with a drive letter, as one holding a `..` segment: neither names the same place on every system.
- `MediaArchive::extract()` checks that the nearest directory that exists above a missing one lies inside its media
  directory, through its links, before creating anything: a link out of the media directory no longer receives the
  empty directories of the archive before the path is refused.

## 0.1.2-alpha - 2026-11-18

Every file of a backup is readable by its owner alone from the moment it exists, and
an open backup directory is narrowed to its owner. See [The directory](doc/backup-sets.md#the-directory).

### Added

- `BackupDirectory`'s argument `tightenOpenDirectory`, true by default: false refuses a directory open to its group or
  to other users instead of narrowing it.
- `BackupCipher`'s argument `tightenOpenDirectory`, true by default: false refuses a target directory open to its group
  or to other users instead of narrowing it.
- `BackupDirectory::publish()`: a temporary file of the directory takes its final name in one step, by a hard link,
  never over an existing file, or by a rename on a file system without hard links.
- `TarWriter::discard()`: the archive given up, its temporary file removed; a writer neither closed nor discarded
  removes it when it is destroyed.

### Changed

- `BackupDirectory` narrows an existing directory open to its group or to other users to `0700` before anything is
  written in it, and refuses it, with a `BackupFailed` naming the directory and its mode, when it cannot be narrowed.
  Reading sets never changes the mode.
- `Backups::create()` writes each file of a set, encrypted or in clear, as a temporary file of the directory created
  `0600`, then gives it its name; a set that fails removes only its own files, never a file another backup gave the
  same name.
- `TarWriter::create()` and `MediaArchive::write()` write the archive as a temporary file beside its path, created
  `0600`, which takes the path when the archive is closed; a failure leaves the path as it was.
- `BackupCipher::encrypt()` and `decrypt()` write the target as a temporary file of its directory, created `0600`,
  then rename it to the target, replacing a file of that name; a failure leaves the target as it was and removes the
  temporary file. A missing directory is created `0700`; an existing one open to its group or to other users is
  narrowed to `0700`, or refused with a `BackupFailed` naming it and its mode when it cannot be.
- `BackupDirectory::temporary()` creates its file in the directory a symbolic link points to, and removes the file
  `tempnam()` creates in the system's temporary directory when it cannot write in the backup directory.

### Security

- A backup in clear, or a media archive, was written at its final path with the default mode, then narrowed to
  `0600`: another user of the machine could read it while it was written, from a directory open to them. No byte of
  a backup is readable by another user at any moment.
- `BackupCipher` opened its target with the default mode, then narrowed it to `0600`, and a decryption that failed
  left the authenticated beginning of the file at the target: a copy in clear or encrypted written outside a backup
  directory could be read by another user while it was written. The target is now readable by its owner alone from
  the moment it exists, and receives the copy whole or not at all.

## 0.1.1-alpha - 2026-11-14

### Fixed

- `TarReader`: the end of an archive is two empty blocks; an archive cut after its first empty block, or one whose
  empty block is followed by anything but a second, is refused as damaged by `MediaArchive::verify()` and
  `extract()` instead of being read as complete. NUL padding after the end block, up to the 10 240-byte record, is
  ignored; any other byte after it is refused.

### Changed

- `MediaArchive::write()` walks the media directories one directory at a time as it writes the archive, instead of
  holding every path of the tree in memory: each directory is followed by its entries sorted by name, in byte order.
  An archive of the same files stays the same from one backup to the next; next to the order by whole path of
  0.1.0-alpha, only sibling names that extend another with a byte below `/`, such as `a` and `a-b`, are ordered
  differently.
- `TarReader` computes each header's checksum by counting its byte values instead of building an array of one
  element per byte: reading an archive of 100,000 small entries takes about a third of the time.

## 0.1.0-alpha - 2026-11-11

### Added

- `DatabaseIdentity`: the platform, host and name of a database, `describe()`, `isFile()` and `typedName()`, the
  name a person types again to confirm a restore.
- `DatabaseClient` and `CommandRunner` (ports): backup, restore, `withDatabase()` for a restore into another
  database, and `check()` after a restore; tools found and run by the application, their output given back.
- `SqliteClient`, `MysqlClient` and `PostgresqlClient` over the client tools: MySQL and MariaDB read their
  credentials from an owner-only option file, the only one they read, removed once the tool has run, and restore
  with their shell commands turned off (`--sandbox`, `--system-command=OFF`), a client able to do neither refused;
  PostgreSQL reads its credentials from the tool's environment;
  a SQLite file name that would end a dot command is refused, a missing SQLite backup is never restored, and a
  restored SQLite copy passes `PRAGMA integrity_check`.
- `BackupKey` and `BackupCipher`: 32-byte keys in base64, files encrypted by libsodium's secret stream in chunks of
  64 KiB under a versioned header, every chunk authenticated and the last one marked final, so that another key, an
  altered, reordered, cut or extended file is refused.
- `TarWriter`, `TarReader` and `TarEntry`: POSIX ustar archives of directories and regular files, long paths split into
  prefix and name, checksums verified, links and other entries refused.
- `MediaArchive`: named media directories archived sorted, links and special files left out, a missing directory
  archived empty; an archive verified whole before anything is written, written back over files of the same path,
  never through a link and never out of its directory; `prune()` removing what the directories hold and the archive
  does not, links unfollowed.
- `BackupDirectory` and `BackupSet`: sets named after the database, the time in UTC and an optional label, the
  database file and the media archive of the same encryption beside it; the sets and the latest set without a
  label of one encryption, a set of any file given by its
  path, temporary files owner-only in the directory; a stem already taken gets a copy number, `_2` and up, so that
  two sets of the same label within the same second never overwrite each other.
- `RotationPolicy`: the latest backups and the most recent of each of the latest days, ISO weeks and months, in
  UTC; labelled sets never rotated.
- `RestoreGuard`: a restore refused in production unless `PHIL_BACKUP_ALLOW_PRODUCTION_RESTORE` holds the name of
  the database, then without its confirmation, then without the name typed again.
- `Backups`: `create()` encrypting each file on the way and removing a set left half written, `prune()`,
  `keepLatest()` bounding the sets of one label, `find()`, `restore()` reading the media archive whole before the
  database is touched, pruning the media on demand, with its `Restoration`, and `verify()` with its
  `Verification`, the restore test in a copy of the database; with a key, a set in clear refused by `find()`,
  `restore()` and `verify()` unless `$allowUnencrypted` accepts it.
- `BackupError`, `BackupFailed`, `InvalidBackupValue` and `RestoreRefused`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
