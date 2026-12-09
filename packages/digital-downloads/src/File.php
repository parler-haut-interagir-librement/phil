<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads;

use Phil\DigitalDownloads\Exception\InvalidDownload;

/**
 * A file of a product, in one or more formats, at its current version: buyers always download the current one.
 *
 * A withdrawn file is no longer sold, and stays with those who bought it. A file added after some sales goes to those
 * earlier buyers as well, as an update would, unless it is kept for later buyers (`forEarlierBuyers: false`): an
 * add-on included only in the copies sold from now on.
 */
final readonly class File
{
    /**
     * @param string       $id      the application's identifier of the file within its product
     * @param string       $title   what the buyer reads, 1 to 200 characters
     * @param string       $version the current version, 1 to 64 characters: `1.2`, `2026-12-05`, `second printing`
     * @param list<Format> $formats each of its own name
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $version,
        public array $formats,
        public bool $forEarlierBuyers = true,
        public bool $withdrawn = false,
    ) {
        Identifier::check($id, 'a file');

        foreach (['title' => [$title, 200], 'version' => [$version, 64]] as $what => [$text, $length]) {
            if ('' === trim($text) || !mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > $length || 1 === preg_match('/\p{Cc}/u', $text)) {
                throw InvalidDownload::because(\sprintf('The %s of a file holds 1 to %d characters, without a control character.', $what, $length));
            }
        }

        $names = array_map(static fn (Format $format): string => $format->name, $formats);

        if ([] === $formats || \count(array_unique($names)) !== \count($names)) {
            throw InvalidDownload::because(\sprintf('File %s needs one format at least, each of its own name.', $id));
        }
    }

    public function format(string $name): ?Format
    {
        return array_find($this->formats, static fn (Format $format): bool => $name === $format->name);
    }

    /**
     * The file, at a new version, with its new formats: a corrected PDF, a new edition. Those who own it download the
     * new version from now on.
     *
     * @param list<Format> $formats
     */
    public function revised(string $version, array $formats): self
    {
        return new self($this->id, $this->title, $version, $formats, $this->forEarlierBuyers, $this->withdrawn);
    }

    /**
     * The file, no longer sold; those who bought it keep it.
     */
    public function withdraw(): self
    {
        return new self($this->id, $this->title, $this->version, $this->formats, $this->forEarlierBuyers, true);
    }
}
