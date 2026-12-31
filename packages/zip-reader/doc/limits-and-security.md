# Limits and security

An archive that somebody sends may be made to harm the server that reads it. The library treats every archive that way.

## The limits

| Argument of `Limits` | Default | Bounds |
|---|---|---|
| `archiveBytes` | 512 MiB | The size of the archive itself |
| `entries` | 10,000 | Its entries, directories included |
| `entryBytes` | 256 MiB | The size of one file once uncompressed |
| `totalBytes` | 2 GiB | The size of all the files once uncompressed |
| `ratio` | 200 | How many times a file larger than 1 MiB may be compressed |
| `readBytes` | 4 GiB | The bytes read of one opened archive |

A file read twice counts twice in `readBytes`: a manifest that names the same large file a thousand times is stopped.
Each limit is accepted at its exact value. **The defaults are high**: set what your application expects. For the
documents of strangers, this is a start:

```php
use Phil\ZipReader\Limits;
use Phil\ZipReader\ZipReader;

$reader = new ZipReader(new Limits(
    archiveBytes: 20 * 1024 * 1024,
    entries: 1_000,
    entryBytes: 20 * 1024 * 1024,
    totalBytes: 100 * 1024 * 1024,
    readBytes: 100 * 1024 * 1024,
));
```

`ratio` rarely needs a change: lower it when the files are already compressed, images say. PHP bounds an upload before
the library sees it: set `upload_max_filesize` and `post_max_size` too.

The zip extension reads the whole directory of the archive when it opens it, before the number of entries is known. That
memory is outside `memory_limit`, and only `archiveBytes` bounds it. Keep that limit low for the files of strangers.

## What refuses an archive

| Check | Refused |
|---|---|
| Name of an entry | Empty, longer than 1,024 bytes, deeper than 32 segments, not UTF-8, absolute, with a `.` or `..` segment, a backslash, a colon or a control character |
| Two names | The same, or different only by the case of their letters |
| Symbolic link | Any |
| Encrypted entry | Any |
| Sizes and ratio | Past the limits, or negative |
| Compressed sizes | More, together, than the archive holds: entries that share the same data |

An unsafe path is refused, never cleaned up. The library never writes a file under a name the archive chose.

The name checked is the one the zip extension gives, which `Entry` then holds: cut at a null byte if it has one, and
read as CP437, the encoding of DOS, when the archive does not say it is UTF-8 and it is not. Another program may show
the raw name.

## What refuses a file

A file is read up to the size its entry announces, and the reading stops at the first piece past it. A size or a
checksum that does not match, or data that cannot be uncompressed, gives `ArchiveProblem::Corrupt`. The warnings of the
zip extension never reach the error handler of the application.

## What is not checked

- **What a file contains.** An image may be a script. Check its type, and scan it if you serve it.
- **Names in other forms.** Two names that a person reads as the same, one with a composed accent and one with a
  separate one, are two files. So are names that Windows reserves, such as `CON`, and names with invisible characters or
  that change the direction of the text, which can hide an extension. Do not store a file under its own name.
- **A file with the name of a folder.** An archive may hold both `a` and `a/b`.
- **Who made the archive.** A checksum shows that a file is whole, not that it is honest.
