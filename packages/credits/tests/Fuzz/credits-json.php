<?php

declare(strict_types=1);

/*
 * The stored form of the credits, read strictly: any input is refused with InvalidCredits alone, never with an error;
 * credits that are read are written, read again the same, and published in every form.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\Credits\Exception\InvalidCredits;
use Phil\Credits\Export\EpubCredits;
use Phil\Credits\Export\HtmlCredits;
use Phil\Credits\Export\PdfCredits;
use Phil\Credits\Export\SchemaOrgCredits;
use Phil\Credits\Format\CreditsJson;
use Phil\Credits\Terms;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$terms = Terms::french();
$page = new HtmlCredits($terms);

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($terms, $page): void {
    try {
        $credits = CreditsJson::decode($input);
    } catch (InvalidCredits) {
        return;
    }

    $json = CreditsJson::encode($credits);

    if (CreditsJson::encode(CreditsJson::decode($json)) !== $json) {
        throw new LogicException('Stored credits are not read back the same.');
    }

    $page->render($credits);
    EpubCredits::creators($credits);
    PdfCredits::author($credits);
    json_encode(SchemaOrgCredits::properties($credits, $terms), \JSON_THROW_ON_ERROR);
});
$config->setMaxLen(4096);
