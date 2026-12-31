<?php

declare(strict_types=1);

namespace Phil\ZipReader\Exception;

use RuntimeException;

/**
 * An archive, or one of its files, that is not read. `$reason` says why; the message is for a developer, and names the
 * entry.
 */
final class ArchiveRefused extends RuntimeException implements ZipReaderException
{
    private const int SHOWN = 120;

    /** The name of the entry, its control and invisible characters replaced, and cut: still a text the archive chose. */
    public readonly ?string $entry;

    /**
     * @param int|null $limit the limit that was passed, for a problem that has one
     */
    public function __construct(
        public readonly ArchiveProblem $reason,
        ?string $entry = null,
        public readonly ?int $limit = null,
    ) {
        $this->entry = null === $entry ? null : $this->shown($entry);
        $limit ??= 0;

        $message = match ($reason) {
            ArchiveProblem::Unreadable => 'The archive is missing or cannot be read.',
            ArchiveProblem::ArchiveTooLarge => \sprintf('The archive is larger than %d bytes.', $limit),
            ArchiveProblem::NotZip => 'The file is not a ZIP archive.',
            ArchiveProblem::TooManyEntries => \sprintf('The archive holds more than %d entries.', $limit),
            ArchiveProblem::InvalidEntry => 'An entry of the archive cannot be read.',
            ArchiveProblem::UnsafePath => 'The name of an entry is not a safe relative path.',
            ArchiveProblem::DuplicateName => 'Two files have the same name, whatever the case of their letters.',
            ArchiveProblem::SymbolicLink => 'An entry is a symbolic link.',
            ArchiveProblem::Encrypted => 'An entry is encrypted.',
            ArchiveProblem::EntryTooLarge => \sprintf('A file is larger than %d bytes once uncompressed.', $limit),
            ArchiveProblem::ContentsTooLarge => \sprintf('The files are larger than %d bytes once uncompressed.', $limit),
            ArchiveProblem::CompressedTooMuch => \sprintf('A file is compressed more than %d times.', $limit),
            ArchiveProblem::OverlappingEntries => 'The entries announce more compressed bytes than the archive holds.',
            ArchiveProblem::MissingEntry => 'The archive has no such file.',
            ArchiveProblem::Corrupt => 'A file does not match the size or the checksum its entry announces, or cannot be uncompressed.',
            ArchiveProblem::TooManyBytesRead => \sprintf('More than %d bytes would be read of the archive.', $limit),
            ArchiveProblem::TooManyJsonValues => \sprintf('The JSON of the archive holds more than %d values.', $limit),
        };

        parent::__construct(null === $this->entry ? $message : \sprintf('%s Entry: "%s".', $message, $this->entry));
    }

    private function shown(string $name): string
    {
        return mb_strimwidth(preg_replace('/\p{C}/u', '?', mb_scrub($name, 'UTF-8')) ?? '', 0, self::SHOWN, '…', 'UTF-8');
    }
}
