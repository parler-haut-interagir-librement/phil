<?php

declare(strict_types=1);

/*
 * The list reader on any JSON: a list is read or refused with InvalidCuratedList, nothing else; a list read keeps its
 * bounds — a title of 1 to 100 characters on one line, a description of 1 000 at most, no control character but a line
 * break in the description, nothing to trim — and reads back the same through toArray().
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\ListDefinition;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $decoded = json_decode($input, true, 16, \JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return;
    }

    if (!is_array($decoded)) {
        return;
    }

    try {
        $definition = ListDefinition::fromArray($decoded);
    } catch (InvalidCuratedList) {
        return;
    }

    $title = mb_strlen($definition->title, 'UTF-8');

    if ($title < 1 || $title > ListDefinition::MAX_TITLE_LENGTH || 1 === preg_match('/\p{C}/u', $definition->title)) {
        throw new LogicException('A list read holds a title out of its bounds.');
    }

    if (mb_strlen($definition->description, 'UTF-8') > ListDefinition::MAX_DESCRIPTION_LENGTH || 1 === preg_match('/[^\P{C}\n]/u', $definition->description)) {
        throw new LogicException('A list read holds a description out of its bounds.');
    }

    if (trim($definition->title) !== $definition->title || trim($definition->description) !== $definition->description) {
        throw new LogicException('A list read keeps white space around its title or its description.');
    }

    if (ListDefinition::fromArray($definition->toArray())->toArray() !== $definition->toArray()) {
        throw new LogicException('A list does not read back the same.');
    }
});
