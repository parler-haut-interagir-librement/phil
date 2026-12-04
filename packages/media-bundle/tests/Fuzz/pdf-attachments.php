<?php

declare(strict_types=1);

/*
 * The reader of the attachments of a PDF document, on bytes no writer made: whatever it reads, it lists at most its
 * limit of files, each name one line of at most its limit of characters in valid UTF-8, and never throws.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\MediaBundle\Application\Pdf\PdfAttachments;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $attachments = PdfAttachments::of($input);

    if (count($attachments->files) > PdfAttachments::MAX_FILES) {
        throw new LogicException('More files than the limit.');
    }

    foreach ($attachments->files as $file) {
        if (!mb_check_encoding($file->name, 'UTF-8') || mb_strlen($file->name) > PdfAttachments::MAX_TEXT || 1 === preg_match('/[\x00-\x1F]/', $file->name)) {
            throw new LogicException('A name that is not one line of valid UTF-8.');
        }
    }
});
$config->setMaxLen(4096);
