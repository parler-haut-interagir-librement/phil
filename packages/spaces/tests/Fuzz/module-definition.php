<?php

declare(strict_types=1);

/*
 * The module reader on any JSON a configuration file could give: it reads a registry or refuses it with InvalidModule
 * or InvalidModuleRegistry, nothing else; a registry read has its tabs ordered, each tab once, and every dependency
 * installed.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\Spaces\Exception\InvalidModule;
use Phil\Spaces\Exception\InvalidModuleRegistry;
use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\Tab;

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

    if (!is_array($decoded) || !array_is_list($decoded)) {
        return;
    }

    foreach ($decoded as $definition) {
        if (!is_array($definition)) {
            return;
        }
    }

    try {
        $registry = ModuleRegistry::fromArray($decoded);
    } catch (InvalidModule|InvalidModuleRegistry) {
        return;
    }

    $tabbed = array_keys(array_filter($registry->all(), static fn (ModuleDefinition $module): bool => $module->tab instanceof Tab));
    $order = $registry->tabOrder();
    sort($tabbed);
    $sorted = $order;
    sort($sorted);

    if ($tabbed !== $sorted) {
        throw new LogicException('The tab order of a registry read misses or repeats a tab.');
    }

    $position = array_flip($order);

    foreach ($registry->all() as $module) {
        foreach ($module->requires as $required) {
            if (!$registry->has($required)) {
                throw new LogicException('A registry read has a dependency it does not install.');
            }
        }

        foreach ($module->tab?->before ?? [] as $other) {
            if (isset($position[$other]) && $position[$module->name] > $position[$other]) {
                throw new LogicException('A tab comes after a module it is placed before.');
            }
        }

        foreach ($module->tab?->after ?? [] as $other) {
            if (isset($position[$other]) && $position[$module->name] < $position[$other]) {
                throw new LogicException('A tab comes before a module it is placed after.');
            }
        }
    }
});
