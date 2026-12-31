<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

use Phil\WalletPasses\Exception\InvalidIdentity;
use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Exception\SigningFailed;
use Phil\WalletPasses\Internal\PassDocument;
use Phil\WalletPasses\Internal\StringsTable;
use Phil\WalletPasses\Internal\WorkDirectory;
use Psr\Clock\ClockInterface;
use ZipArchive;

/**
 * Makes the `.pkpass` file of a pass: its content, its texts by language, its images, the manifest of them all and its
 * signature, zipped. The files needed on disk go to a private directory, removed at once; the private key never goes
 * there.
 */
final readonly class PassPackager
{
    /** The type to send the file with: a phone opens the pass by it. */
    public const string MEDIA_TYPE = 'application/vnd.apple.pkpass';

    public const int MAX_BYTES = 5_242_880;

    /**
     * @param string|null $temporaryDirectory an existing directory; that of the system when null
     */
    public function __construct(
        private SigningIdentity $identity,
        private ClockInterface $clock,
        private ?string $temporaryDirectory = null,
    ) {
    }

    /**
     * The pass type of every pass made here.
     */
    public function passTypeIdentifier(): string
    {
        return $this->identity->passTypeIdentifier;
    }

    /**
     * @return string the bytes of the file
     *
     * @throws PassRefused     when the file is larger than `MAX_BYTES`
     * @throws InvalidIdentity when the certificate expired since it was read
     * @throws SigningFailed   when the file cannot be signed or written
     */
    public function package(ApplePass $pass): string
    {
        $this->identity->checkValidAt($this->clock->now());

        $strings = new StringsTable();
        $files = ['pass.json' => $this->json(new PassDocument($strings)->of($pass, $this->identity))] + $pass->artwork->images + $strings->files();
        $files['manifest.json'] = $this->json(array_map(
            static fn (string $content): string => hash('sha1', $content), // @phpstan-ignore disallowed.function (Apple reads SHA-1 in a manifest; the signature over it uses SHA-256)
            $files,
        ));

        $bytes = WorkDirectory::with($this->temporaryDirectory, function (string $directory) use ($files): string {
            WorkDirectory::write($directory.'/manifest', $files['manifest.json']);
            $this->identity->sign($directory.'/manifest', $directory.'/signature');

            return $this->zip($directory.'/pass', $files + ['signature' => WorkDirectory::read($directory.'/signature')]);
        });

        if (\strlen($bytes) > self::MAX_BYTES) {
            throw PassRefused::because(\sprintf('The pass is larger than %d bytes: use smaller images.', self::MAX_BYTES));
        }

        return $bytes;
    }

    /**
     * @param array<string, string> $files
     */
    private function zip(string $path, array $files): string
    {
        $zip = new ZipArchive();

        if (true !== $zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL)) {
            throw SigningFailed::because('The archive of the pass cannot be created.');
        }

        foreach ($files as $name => $content) {
            if (!$zip->addFromString($name, $content)) {
                throw SigningFailed::because('A file cannot be added to the archive of the pass.');
            }
        }

        if (!@$zip->close()) {
            throw SigningFailed::because('The archive of the pass cannot be written.');
        }

        return WorkDirectory::read($path);
    }

    /**
     * @param array<string, mixed> $content
     */
    private function json(array $content): string
    {
        return json_encode($content, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }
}
