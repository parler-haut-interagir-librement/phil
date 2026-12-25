# Media files

## Named directories

`MediaArchive` takes the media directories of the application, each by a name:

```php
new MediaArchive([
    'uploads' => '/srv/shop/public/uploads',
    'invoices' => '/srv/shop/var/invoices',
]);
```

A name is letters, digits, `-` and `_`; another is refused with `InvalidBackupValue`. The archive holds each
directory's files under its name — `uploads/2026/11/poster.jpg` — and never its path, so a backup taken on one
machine restores on another whose directories are elsewhere, provided the names are the same.

## What is archived

`write($file)` writes one POSIX ustar archive, readable by its owner alone from its first byte, and gives its
`MediaInventory` back (see [The manifest](#the-manifest)). The archive is written as a temporary file beside `$file`, `.phil-tar-` followed by random characters,
created `0600`, and takes its path in one step once it is complete; a failure removes the temporary file and leaves
`$file` as it was. `TarWriter` does the same on its own: `close()` gives the archive its path, `discard()` gives it up,
and a writer neither closed nor discarded removes its temporary file when it is destroyed. The archive holds:

- every directory and regular file under each directory, each directory followed by its entries sorted by name, in
  byte order, so that the same files give the same archive, with their permission bits and modification times, the
  named directory's own included;
- **no symbolic link**, which could point anywhere on the machine, and no socket, pipe or device;
- a directory that does not exist yet, as an empty directory: a fresh installation without uploads backs up;
- its manifest, `.phil-manifest`, last.

A path longer than 100 bytes is split at a slash into the archive's 155-byte prefix and its name; one that cannot
be split, or a file of 8 GiB or more, is refused, as is a file whose size changes while it is archived. A directory
that cannot be read whole is named in the error.

**A file removed while the archive is written** — listed with its directory, gone before it could be read, as when an
editor deletes an old poster during the backup — is left out and noted: the manifest keeps its path as `vanished`, and
the inventory names it, so that 80 files listed and one removed give `files` 79, `vanished` `['uploads/poster.jpg']`
and `inventoried()` 80. A file still there that cannot be read is another matter: the backup fails with
`The media file /srv/shop/public/uploads/poster.jpg is there but cannot be read.`

**A directory removed while the archive is written** is noted and skipped the same way. Each directory is listed
before it is archived: one gone between the listing of its parent and its own is left out, with whatever it held, and
the manifest keeps its path with a trailing slash, `vanished uploads/2025/`. Its files were never listed, so it counts
for none in `inventoried()`. A directory gone before it could even be told from a file is noted as a file, without the
slash. A configured directory removed before it is listed is archived empty, as one that does not exist yet, and one
still there that cannot be listed fails the backup.

The tree is walked one directory at a time, as the archive is written: only the names of the directories being
walked are held in memory, never the whole tree, so the memory an archive takes follows the size of the directories
on the way, not the number of files in the store.

## Writing back

`extract($file)` first reads the whole archive — every header checksum, every path — and refuses it, before writing
anything, when a path names a directory the archive was not given, or holds an empty, `.` or `..` segment, a
backslash, or a segment that opens with a drive letter (`C:`): none of them names the same place on every system. Then
each file is written to its directory:

- over the file of the same path, with the permission bits and modification time it was archived with, except that
  a file is never left writable by other users, nor setuid, setgid or sticky: those bits are cleared, whatever the
  archive holds;
- through a temporary file of its directory, `.phil-media-` followed by random characters, created readable by its
  owner alone, given its mode, which is then checked, and only then renamed to its path in one step: no other user
  reads a private file while it is written, and a file system that ignores the mode fails the restore with
  `The media file … cannot be given its mode 0600.` instead of leaving it open;
- a symbolic link in the way of a file is replaced, never written through;
- a directory the restore creates is created readable by its owner alone, then given the mode it was archived with,
  its owner keeping every right; one that already exists is narrowed to that mode, never widened, so that a private
  directory stays private;
- a directory that leads out of its media directory through a link is refused;
- missing directories are created, once the nearest directory that exists above them is found inside the media
  directory: nothing is created through a link that leads out of it. Those the archive does not name, such as the
  parents of the media directory, are readable by their owner alone.

Files the archive does not hold are left: a restore brings back what was backed up, and leaves what was added since.

`prune($file)` removes them, after `extract()`, so that each directory is left as it was backed up. It reads the
archive whole first — a path naming no configured directory is refused before anything is removed — then, in each
directory the archive names, removes every file, symbolic link and special file the archive does not hold, the link
itself and never what it points to, and the directories left empty, deepest first. A directory the archive holds is
kept even when empty, and a configured directory the archive does not name is left whole. It gives the number of
entries removed back, directories aside. Pruning is off unless asked for: a file uploaded after the backup is gone
once it runs, so take a backup of the current content first.

`verify($file)` reads the archive whole, as the first step of `extract()`, without writing anything, compares it with
its manifest, and gives its `MediaInventory` back. It refuses a path the archive holds twice — two files, two directories, a file and a directory
of the same place, or the same place under two names that point to one directory —: `TarWriter` never writes one,
and a restore would keep whichever came last, so such an archive was written by something else, or tampered with. The
message names the path: `The media archive holds uploads/2026/11/poster.jpg twice.` Each path read is kept as a
16-byte digest until the end of the archive, so the memory a check takes grows with the number of entries — about a
hundred bytes each, some 100 MB for a million files —, never with the length of their names; the SHA-256 of each
file is kept with it, for the manifest.

An archive holds `maxEntries` files and directories at most, 1,000,000 by default, the last argument of the
constructor: over it, `verify()`, `extract()` and `prune()` refuse it, and `write()` does not write it, since it could
not be restored. The manifest is not counted. Raise it, and the memory limit of PHP with it, for more media files.

`extract()` opens the archive once, to verify it then to extract it: another file put in its place meanwhile is not
read. An archive written over in place, by a process that has it open, is not covered: keep the backups where only the
application writes. A content that is not copied whole fails the restore, and the media file in place stays.

## The manifest

The last entry of an archive, `.phil-manifest`, lists what `write()` found: a header line, `phil-media-manifest 1`,
then one line per file in the order written, `file <SHA-256> <path>` for a file archived and `vanished <path>` for one
removed before it could be read, or a directory removed before it could be listed, its path ending with a slash. A path escapes `%`, line feed and carriage return as `%25`, `%0A` and `%0D`, as
BagIt manifests do, so that one line always holds one path. Its name cannot be a media name, which holds no dot.

`verify()`, and so `extract()` and a restore, compare the files the archive holds with it before anything is written,
and refuse an archive that does not match, naming each path with its reason, the first ten of them:

```text
The media archive /srv/backups/shop-20261125-031500.media.tar does not match its manifest: uploads/rules.pdf is
missing from the archive; uploads/poster.pdf is not in the manifest.
```

The reasons are `is missing from the archive`, `is not in the manifest`, `differs from its manifest` (same path,
other content: the count and the total size can match and still hide a replaced file), `is listed twice in the
manifest`, and `is in the archive, though its manifest says it vanished`. An entry after the manifest, or a manifest
whose lines do not follow the format, is refused too. The manifest stays in the archive, so that support can explain
a gap against what was there the night of the backup.

`MediaInventory` gives `files`, the files archived, `vanished`, the paths removed while the archive was written, and
`inventoried()`, the files archived and the files removed, directories aside. An archive written before manifests
existed is read without one: `manifest` is false, and nothing is known of the files that vanished from it. To refuse
such an archive at the test and the restore, give `requireManifest: true`:

```php
new MediaArchive(['uploads' => '/srv/shop/public/uploads'], requireManifest: true);
```

`verify()`, `extract()` and a restore then fail before anything is written, with
`The media archive … holds no manifest: written by an earlier release, it cannot show that no file was replaced or
removed, and this configuration requires one.` Turn it on once every set kept was written by 0.2.0-alpha or later.

## The tar format

`TarWriter` and `TarReader` are written from the format's description: one 512-byte header per entry, the content
padded to 512 bytes, two empty blocks at the end. The reader accepts directories and regular files — a NUL type is a
regular file, as in old archives — and refuses links and every other kind of entry, an archive without its end
block, a header whose checksum or `ustar` magic is wrong, and an archive cut short. Content left unread by the
reader's visitor is skipped without being read.

The end block is two empty blocks. An archive that holds one empty block alone, followed by nothing, by part of a
block or by anything but a second empty block, is damaged, and `verify()` and `extract()` refuse it. NUL bytes after
the end block, up to the 10 240-byte record that `tar` pads its archives to, are ignored; any other byte after it,
or more padding than that, is refused.
