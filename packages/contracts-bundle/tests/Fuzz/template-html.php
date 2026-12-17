<?php

declare(strict_types=1);

/*
 * Any value filled into any HTML body: the first line of the input is the value, the rest the body. Rendering refuses
 * the template, or adds no markup: the document holds exactly the "<" of the body.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\ContractsBundle\Domain\Exception\ContractRefused;
use Phil\ContractsBundle\Domain\Template\ContractTemplate;
use Phil\ContractsBundle\Domain\Template\DocumentFormat;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    [$value, $body] = explode("\n", $input, 2) + ['', ''];

    try {
        $template = new ContractTemplate('fuzz', 1, 'Fuzz', DocumentFormat::Html, $body, ['signer']);
    } catch (ContractRefused) {
        return;
    }

    $document = $template->render(array_fill_keys($template->fields(), $value));

    if (substr_count($document, '<') !== substr_count($body, '<')) {
        throw new LogicException('A value added markup to an HTML document.');
    }
});
