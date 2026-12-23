# Encryption

## Keys

A `BackupKey` is 32 random bytes. `BackupKey::generate()` draws one, and `toBase64()` writes it for the place the
application keeps its secrets; `BackupKey::fromBase64($value)` reads it back, white space around it ignored. A value
that is not 32 bytes of standard base64 is refused with `InvalidBackupValue`:

```sh
php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
```

**Whoever holds the key reads every backup; whoever loses it reads none.** Keep it apart from the backups — in a
secret store, not in the same bucket — and keep a copy where a disaster that takes the server does not take the key.
To change keys, keep the old one until the last set encrypted with it has been rotated out.

## The format

`BackupCipher::encrypt($source, $target, $manifest)` writes:

| Bytes | Content |
|---|---|
| 7 | the magic `PHILBAK` |
| 1 | the format version, `3` with a manifest, `2` without |
| 1 | the algorithm, `1`: libsodium's secret stream (`BackupAlgorithm::SecretStream`) |
| version 3: 16 | the random identifier of the set the file belongs to |
| version 3: 1 | the file's role in its set, `BackupComponent`: `1` the database file, `2` the media archive |
| version 3: 1 | whether the set holds a media archive, `1`, or not, `0` |
| 24 | the header of libsodium's secret stream (XChaCha20-Poly1305) |
| for each chunk: 4 | the length of the chunk's ciphertext, big-endian |
| for each chunk: length | the ciphertext of up to 64 KiB of the file, with its 17 bytes of tag and authentication |

Each chunk is authenticated with everything before the stream's header as additional data, and the last one carries
the stream's final tag; an empty file is one empty final chunk. A file of any size passes through a fixed amount of
memory.

The algorithm byte lets a later algorithm, such as a hybrid post-quantum one, be added without a reader mistaking its
files for these. Files of version 1, written before 0.2.0-alpha without the algorithm byte, still decrypt: their
algorithm is the secret stream, and their additional data the magic and the version alone.

## What is refused

`decrypt($source, $target)` refuses, with `BackupFailed`:

- a file that does not start with the magic: `… is not an encrypted backup.`;
- another version: `… is encrypted in a format this version does not read.`;
- a manifest that names no role, or whose media flag is neither `0` nor `1`, like any changed byte below;
- an algorithm this version does not know: `… is encrypted with an algorithm this version does not read.`;
- another key, a changed byte, chunks reordered, a file cut short — even at a chunk boundary, since the final tag is
  then missing —, or bytes after the final chunk: `… cannot be decrypted: the key is not the one it was encrypted
  with, or the file is damaged.`

`decrypt()` gives the `BackupManifest` back, or null for a file of version 1 or 2. `Backups` decrypts into a temporary
file it removes whatever happens, and restores nothing from a file that failed.

## The target

`encrypt()` and `decrypt()` write the target as a temporary file of its directory, created readable by its owner
alone, then rename it to the target in one step, replacing a file of that name. No other user of the machine can read
a byte of the copy at any moment, the target never holds a part of it, and a file that fails to decrypt, or a copy
that cannot be written whole, leaves the target as it was and no temporary file behind.

The directory is created with mode `0700` when it is missing. One that exists and is open to its group or to other
users is narrowed to `0700` before anything is written in it; when it cannot be narrowed, such as the system's shared
temporary directory, the call is refused with a `BackupFailed` naming the directory and its mode. The second argument
of `BackupCipher`, `$tightenOpenDirectory`, true by default, refuses an open directory instead of narrowing it:

```php
$cipher = new BackupCipher(BackupKey::fromBase64($key), tightenOpenDirectory: false);
```

## Encrypted sets

With a cipher, `Backups::create()` writes each file of the set to a temporary file in clear, encrypts it to its
place with the `.enc` extension, and removes the clear copy. A set is read by its files' extensions: without a key, a
set in clear restores, and an encrypted set is refused with `The backup … is encrypted, and no backup key is given.`

**With a key, a file in clear is refused**, whether `find()` is given it, or `restore()` or `verify()` reads it, with
`The backup … is in clear, and a backup key is given: sets in clear are refused unless they are allowed.` Anyone able
to write to the backup storage could have put it there, and nothing authenticates it: a dump dated in the future would
otherwise be the latest set, and an archive in clear beside a genuine `.sql.enc` would write chosen files into the
media directories. `find(null)` looks at the encrypted sets alone, and a database file is paired only with a media
archive of the same encryption. The sixth argument of `Backups`, `$allowUnencrypted`, accepts the sets in clear again,
for those written before the key was given.

**The files of a set are bound to each other.** `create()` draws a random identifier for the set and encrypts each of
its files with a `BackupManifest`: the identifier, the file's role, and whether the set holds a media archive, all
authenticated with every chunk. A name in the backup storage proves nothing, since anyone able to write there can
rename files; before anything is written, `restore()` and `verify()` refuse:

- a file in the place of another role, such as a media archive renamed `.sqlite.enc`:
  `The backup … is the media archive of its set, not its database file: its files were renamed.`;
- a database file and a media archive of two sets, such as last month's archive renamed beside today's dump:
  `The backup … and the media archive … are not of the same set.`;
- a set whose media archive is gone: `The media archive of the backup … is missing: restore its database alone,
  without media, or find the archive.` `restore($set, media: false)` restores the database alone.

Files encrypted before 0.3, in version 1 or 2, have no manifest: nothing tells two of them, renamed from two sets, from
those of one set, so `restore()` and `verify()` refuse them. While the rotation still keeps such sets,
`new Backups(…, requireSetManifest: false)` reads them, never one of them beside a file that has a manifest; or restore
the last of them once, then take a new backup.
