<?php

declare(strict_types=1);

namespace Phil\Backup\Encryption;

/**
 * What an encrypted file of format version 3 states about its set, authenticated with every chunk: the set's random
 * identifier, the file's role in it, and whether the set holds a media archive. Files renamed, swapped between sets
 * or between roles, or a media archive removed, are told this way: a name in the backup storage proves nothing.
 */
final readonly class BackupManifest
{
    public const int LENGTH = self::SET_LENGTH + 2;

    private const int SET_LENGTH = 16;

    private function __construct(
        public string $set,
        public BackupComponent $component,
        public bool $withMedia,
    ) {
    }

    /**
     * The manifest of the database file of a new set.
     */
    public static function create(bool $withMedia): self
    {
        return new self(random_bytes(self::SET_LENGTH), BackupComponent::Database, $withMedia);
    }

    /**
     * The manifest of another file of the same set.
     */
    public function of(BackupComponent $component): self
    {
        return new self($this->set, $component, $this->withMedia);
    }

    public function encode(): string
    {
        return $this->set.\chr($this->component->value).($this->withMedia ? "\1" : "\0");
    }

    /**
     * The manifest the bytes encode, or null when they encode none: of another length, of an unknown role, or with a
     * flag other than 0 or 1.
     */
    public static function decode(string $bytes): ?self
    {
        if (self::LENGTH !== \strlen($bytes)) {
            return null;
        }

        $component = BackupComponent::tryFrom(\ord($bytes[self::SET_LENGTH]));
        $withMedia = $bytes[self::SET_LENGTH + 1];

        if (null === $component || ("\0" !== $withMedia && "\1" !== $withMedia)) {
            return null;
        }

        return new self(substr($bytes, 0, self::SET_LENGTH), $component, "\1" === $withMedia);
    }
}
