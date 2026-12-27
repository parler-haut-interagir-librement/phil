<?php

declare(strict_types=1);

/*
 * The reading of archives nobody wrote: each input gives an archive or InvalidArchive, never another exception nor a
 * warning; one read is written again and reads back the same.
 *
 * An input is the ZIP file itself, or, when it starts with `{`, the manifest of an archive that holds the files it names:
 * the fuzzer would never find a checksum.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\ContentArchive\ArchiveReader;
use Phil\ContentArchive\ArchiveWriter;
use Phil\ContentArchive\BodySource;
use Phil\ContentArchive\Exception\InvalidArchive;
use Phil\ContentArchive\Limits;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$zip = static function (string $input): string {
    $text = "---\ntitle: x\n---\n\nTexte [x](x.md)\n";
    $files = ['manifest.json' => $input, 'index.md' => 'x', 'content/page/a.json' => '{"kind":"page","id":"1","fields":{"title":"T","body":{"blocks":[]}}}', 'content/page/a.md' => $text];
    $path = (string) tempnam(sys_get_temp_dir(), 'fuzz');
    $archive = new ZipArchive();
    $archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    foreach ($files as $name => $bytes) {
        $archive->addFromString($name, str_replace('$', hash('sha256', $files['content/page/a.json']), $bytes));
    }

    $archive->close();
    $bytes = (string) file_get_contents($path);
    unlink($path);

    return $bytes;
};

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($zip): void {
    $limits = new Limits(1_000_000, 50, 1_000_000, 2_000_000);

    try {
        $archive = new ArchiveReader(limits: $limits)->read(str_starts_with($input, '{') ? $zip($input) : $input, BodySource::EditedMarkdown);
    } catch (InvalidArchive) {
        return;
    }

    if ($archive->package !== new ArchiveReader()->read(new ArchiveWriter()->write($archive->package)->bytes)->package) {
        throw new LogicException('An archive read does not read back the same.');
    }
});
$config->setMaxLen(4096);
