<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads;

use Phil\DigitalDownloads\Exception\InvalidDownload;

/**
 * One way a file is offered, among which the buyer chooses: `pdf`, `epub`, `mp3`, `flac`, `zip`. The key names the
 * bytes in the application's storage; the file name is the one the browser saves.
 */
final readonly class Format
{
    public const string PDF = 'application/pdf';

    /**
     * @param string $name      the format, up to 16 lowercase letters and digits
     * @param string $key       where the application keeps the bytes, up to 1 024 bytes, no control character
     * @param string $mediaType the media type the bytes are served with, such as `application/pdf`
     * @param string $filename  the name the browser saves, up to 255 bytes, without a slash, a backslash or a control
     *                          character
     * @param int    $bytes     the size, shown to the buyer before they download
     */
    public function __construct(
        public string $name,
        public string $key,
        public string $mediaType,
        public string $filename,
        public int $bytes,
    ) {
        if (1 !== preg_match('/^[a-z0-9]{1,16}$/D', $name)) {
            throw InvalidDownload::because(\sprintf('"%s" is not a format: up to 16 lowercase letters and digits.', mb_scrub(substr($name, 0, 40))));
        }

        if ('' === $key || \strlen($key) > 1024 || 1 === preg_match('/[\x00-\x1F\x7F]/', $key)) {
            throw InvalidDownload::because('A storage key holds 1 to 1024 bytes, without a control character.');
        }

        if (1 !== preg_match('~^[a-z0-9][a-z0-9!#$&^_.+-]{0,126}/[a-z0-9][a-z0-9!#$&^_.+-]{0,126}$~D', $mediaType)) {
            throw InvalidDownload::because(\sprintf('"%s" is not a media type.', mb_scrub(substr($mediaType, 0, 80))));
        }

        if ('' === $filename || \strlen($filename) > 255 || !mb_check_encoding($filename, 'UTF-8') || 1 === preg_match('~[/\\\\\x00-\x1F\x7F]~', $filename)) {
            throw InvalidDownload::because('A file name holds 1 to 255 bytes of UTF-8, without a slash, a backslash or a control character.');
        }

        if ($bytes < 0) {
            throw InvalidDownload::because('A file has no negative size.');
        }
    }

    /**
     * Whether the format is a PDF, by its media type, its legacy `application/x-pdf` included, or by the extension of
     * the file the buyer saves: a PDF served under another type is stamped all the same.
     */
    public function isPdf(): bool
    {
        return \in_array($this->mediaType, [self::PDF, 'application/x-pdf'], true) || str_ends_with(strtolower($this->filename), '.pdf');
    }
}
