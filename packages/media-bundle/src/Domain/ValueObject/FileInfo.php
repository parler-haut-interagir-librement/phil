<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Domain\ValueObject;

use Phil\MediaBundle\Domain\Exception\InvalidMedia;

/**
 * What is known of a file: its name, its media type, its size in bytes, and its dimensions when it is an image.
 */
final readonly class FileInfo
{
    /**
     * The extension an original is stored under, by the type found in its bytes. A type left out — a page, a script,
     * an SVG or XML document, anything unknown — is stored as `bin`, which no web server runs and no browser opens as
     * a page.
     */
    public const array STORED_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
        'image/bmp' => 'bmp',
        'image/tiff' => 'tif',
        'image/heic' => 'heic',
        'application/pdf' => 'pdf',
        'text/plain' => 'txt',
        'text/csv' => 'csv',
        'application/json' => 'json',
        'application/zip' => 'zip',
        'application/msword' => 'doc',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'application/vnd.oasis.opendocument.text' => 'odt',
        'application/vnd.oasis.opendocument.spreadsheet' => 'ods',
        'application/vnd.oasis.opendocument.presentation' => 'odp',
        'audio/mpeg' => 'mp3',
        'audio/ogg' => 'ogg',
        'audio/x-wav' => 'wav',
        'audio/flac' => 'flac',
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
    ];

    /**
     * @param int<0, max>      $size
     * @param int<1, max>|null $width
     * @param int<1, max>|null $height
     */
    private function __construct(
        public string $filename,
        public string $mimeType,
        public int $size,
        public ?int $width,
        public ?int $height,
    ) {
    }

    public static function of(string $filename, string $mimeType, int $size, ?int $width = null, ?int $height = null): self
    {
        $filename = trim($filename);

        if ('' === $filename || mb_strlen($filename) > 255 || str_contains($filename, '/') || str_contains($filename, '\\')) {
            throw InvalidMedia::because(\sprintf('A file name is 1 to 255 characters, without a slash; "%s" is not.', $filename));
        }

        if (1 !== preg_match('{^[a-z]+/[a-z0-9.+-]+$}D', $mimeType)) {
            throw InvalidMedia::because(\sprintf('"%s" is not a media type.', $mimeType));
        }

        if ($size < 0 || (null !== $width && $width < 1) || (null !== $height && $height < 1)) {
            throw InvalidMedia::because('A size is 0 or more, and dimensions 1 or more.');
        }

        return new self($filename, $mimeType, $size, $width, $height);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mimeType, 'image/');
    }

    /**
     * The name reduced to letters, digits, `.`, `_` and `-`, for a storage key.
     */
    public function safeFilename(): string
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '-', $this->filename) ?? '';
        $safe = trim($safe, '-.');

        return '' === $safe ? 'file' : $safe;
    }

    /**
     * The name an original is stored under: the safe name up to its first dot, then the extension of the type found
     * in its bytes. The name sent never gives the extension, and no other dot is kept, since Apache runs
     * `photo.php.jpg` as PHP when a handler is mapped to `.php` anywhere in the name.
     */
    public function storedFilename(): string
    {
        return explode('.', $this->safeFilename(), 2)[0].'.'.(self::STORED_EXTENSIONS[$this->mimeType] ?? 'bin');
    }
}
