<?php

declare(strict_types=1);

/*
 * The reader of shadcn/ui stylesheets on any bytes: a theme the application can keep, or UnreadableThemeFile, nothing
 * else.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\ThemeBuilder\Exception\UnreadableThemeFile;
use Phil\ThemeBuilder\Format\ShadcnFormat;
use Phil\ThemeBuilder\ThemeBuilder;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

// A sheet of a few tokens, one of each type, so that a run spends its time on the reader.
$builder = new ThemeBuilder(['--phil-color-text: oklch(0 0 0); --phil-color-surface: oklch(1 0 0); --phil-color-shadow: oklch(0 0 0 / 0.1); --phil-space: 1rem; --phil-scale-radius: 1; --phil-radius-unit: 1rem; --phil-lead: 1; --phil-ease: cubic-bezier(0, 0, 1, 1); --phil-font-body: serif; --phil-shadow-md: 0 0 1px var(--phil-color-shadow);']);
$format = new ShadcnFormat($builder);

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($builder, $format): void {
    try {
        $theme = $format->read($input)->theme;
    } catch (UnreadableThemeFile) {
        return;
    }

    if ($builder->theme($theme->declarations)->declarations !== $theme->declarations) {
        throw new LogicException('A theme read from a file is not one the application can keep.');
    }

    if (1 === preg_match('/[;{}<>@\\\\]/', implode('', $theme->declarations))) {
        throw new LogicException('A value of a file reached the stylesheet as it was written.');
    }
});
