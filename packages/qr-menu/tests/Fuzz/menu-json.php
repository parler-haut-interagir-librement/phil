<?php

declare(strict_types=1);

/*
 * Any bytes read as a stored menu: refused with InvalidMenu, or read into a menu whose writing reads back to the same
 * writing, and which the page and the JSON-LD render.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\Format\MenuJson;
use Phil\QrMenu\Html\MenuHtml;
use Phil\QrMenu\JsonLd\MenuJsonLd;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $menu = MenuJson::decode($input);
    } catch (InvalidMenu) {
        return;
    }

    $written = MenuJson::encode($menu);

    if (MenuJson::encode(MenuJson::decode($written)) !== $written) {
        throw new LogicException('A menu does not read back as it was written.');
    }

    MenuHtml::render($menu);
    MenuJsonLd::encode($menu, 'https://example.com/menu');
});
