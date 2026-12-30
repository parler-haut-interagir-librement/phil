<?php

declare(strict_types=1);

/*
 * The classes of Rector, for the PHPStan of the monorepo. The autoloader of vendor-bin/rector is left alone: it would
 * also declare the polyfills that the other packages are analysed without.
 */
$files = require dirname(__DIR__, 3).'/vendor-bin/rector/vendor/rector/rector/vendor/composer/autoload_classmap.php';

spl_autoload_register(static function (string $class) use ($files): void {
    if (!is_array($files) || (!str_starts_with($class, 'Rector\\') && !str_starts_with($class, 'RectorPrefix'))) {
        return;
    }

    $file = $files[$class] ?? null;

    if (is_string($file)) {
        require_once $file;
    }
});
