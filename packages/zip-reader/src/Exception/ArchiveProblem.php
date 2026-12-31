<?php

declare(strict_types=1);

namespace Phil\ZipReader\Exception;

/**
 * Why an archive, or one of its files, is refused. An application translates it for the person who sent the archive.
 */
enum ArchiveProblem
{
    /** The file is missing or cannot be read. */
    case Unreadable;

    case ArchiveTooLarge;

    case NotZip;

    case TooManyEntries;

    /** An entry of the directory of the archive cannot be read, or announces an impossible size. */
    case InvalidEntry;

    /** A name that is absolute, leaves the archive, or is not a plain path. */
    case UnsafePath;

    /** Two files of the same name, or whose names differ only by the case of their letters. */
    case DuplicateName;

    case SymbolicLink;

    case Encrypted;

    case EntryTooLarge;

    /** All the files together are larger than the limit once uncompressed. */
    case ContentsTooLarge;

    /** A file compressed more than any honest one: a compression bomb. */
    case CompressedTooMuch;

    /** The entries announce more compressed bytes than the archive holds: they share them, or lie. */
    case OverlappingEntries;

    case MissingEntry;

    /** The data does not match the size or the checksum announced, ends early, or cannot be uncompressed. */
    case Corrupt;

    /** More bytes were read of the archive than the limit, the files read twice counted twice. */
    case TooManyBytesRead;

    case TooManyJsonValues;
}
