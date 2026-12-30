<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Domain\ValueObject;

use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\String\UnicodeString;

/**
 * What is known of a file: its name, its media type, its size in bytes, and its dimensions when it is an image.
 */
final readonly class FileInfo
{
    /**
     * The extension an original is stored under, by the type found in its bytes: images, office documents, audio,
     * video and archives that hold no program. A type left out — a page, a script, an SVG or XML document, a Java
     * archive, a document with macros, anything unknown — is stored as `bin`, which no web server runs and no browser
     * opens as a page.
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
        'application/vnd.ms-powerpoint' => 'ppt',
        'application/vnd.oasis.opendocument.graphics' => 'odg',
        'application/rtf' => 'rtf',
        'text/rtf' => 'rtf',
        'application/epub+zip' => 'epub',
        'text/calendar' => 'ics',
        'audio/mpeg' => 'mp3',
        'audio/ogg' => 'ogg',
        'audio/x-wav' => 'wav',
        'audio/wav' => 'wav',
        'audio/flac' => 'flac',
        'audio/x-flac' => 'flac',
        'audio/aac' => 'aac',
        'audio/mp4' => 'm4a',
        'audio/x-m4a' => 'm4a',
        'audio/webm' => 'weba',
        'audio/x-aiff' => 'aif',
        'audio/midi' => 'mid',
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
        'video/x-m4v' => 'm4v',
        'video/x-msvideo' => 'avi',
        'video/x-matroska' => 'mkv',
        'video/mpeg' => 'mpg',
        'video/ogg' => 'ogv',
        'video/3gpp' => '3gp',
        'application/gzip' => 'gz',
        'application/x-gzip' => 'gz',
        'application/x-tar' => 'tar',
        'application/x-bzip2' => 'bz2',
        'application/x-xz' => 'xz',
        'application/zstd' => 'zst',
        'application/x-7z-compressed' => '7z',
        'application/vnd.rar' => 'rar',
        'application/x-rar' => 'rar',
    ];

    private const int STORED_NAME_LENGTH = 200;

    /**
     * What a spreadsheet runs as a formula at the start of a cell (OWASP, CSV injection); a tab and a carriage return,
     * the rest of that list, are control characters, refused anywhere.
     */
    private const string FORMULA_STARTS = '=+-@';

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

    /**
     * A file as it is sent. Its name is refused when it holds a control or format character — a null byte that cuts
     * it, a bidirectional mark that hides its real extension, a line break that forges a log line — or starts as a
     * formula, and is kept in its composed Unicode form, so that `é` is one character however it was typed.
     *
     * @throws InvalidMedia
     */
    public static function of(string $filename, string $mimeType, int $size, ?int $width = null, ?int $height = null): self
    {
        if (1 !== preg_match('/^[^\p{Cc}\p{Cf}]*$/Du', $filename)) {
            throw InvalidMedia::because('A file name holds no control or format character, such as a null byte, a line break or a bidirectional mark.');
        }

        $filename = trim(new UnicodeString($filename)->normalize(UnicodeString::NFC)->toString());

        if ('' !== $filename && str_contains(self::FORMULA_STARTS, $filename[0])) {
            throw InvalidMedia::because(\sprintf('A file name does not start with "=", "+", "-" or "@", which a spreadsheet runs as a formula; "%s" does.', $filename));
        }

        return self::recorded($filename, $mimeType, $size, $width, $height);
    }

    /**
     * A file as it was recorded, its name read back as it was accepted, even under rules made stricter since.
     *
     * @throws InvalidMedia
     */
    public static function recorded(string $filename, string $mimeType, int $size, ?int $width = null, ?int $height = null): self
    {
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
     * The name in ASCII letters, digits, `.` and `-`, for a storage key and the browsers that ignore `filename*`: each
     * part between dots becomes its ASCII slug, so `Été (1).jpg` gives `Ete-1.jpg` rather than losing its letters.
     */
    public function safeFilename(): string
    {
        $slugger = new AsciiSlugger();
        $parts = array_map(static fn (string $part): string => $slugger->slug($part)->toString(), explode('.', $this->filename));
        $safe = trim(implode('.', $parts), '-.');

        return '' === $safe ? 'file' : $safe;
    }

    /**
     * The name an original is stored under: the safe name up to its first dot, then the extension of the type found
     * in its bytes. The name sent never gives the extension, and no other dot is kept, since Apache runs
     * `photo.php.jpg` as PHP when a handler is mapped to `.php` anywhere in the name. It is cut to
     * `STORED_NAME_LENGTH`: a character may become several in ASCII, `双` gives `shuang`, and a disk refuses a name of
     * more than 255 bytes.
     */
    public function storedFilename(): string
    {
        return rtrim(substr(explode('.', $this->safeFilename())[0], 0, self::STORED_NAME_LENGTH), '-').'.'.(self::STORED_EXTENSIONS[$this->mimeType] ?? 'bin');
    }
}
